<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Cache\Limiters\LimiterTimeoutException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;
use Throwable;

/**
 * @property string $api_key_hash
 */
#[Fillable([
    'code',
    'display_name',
    'country_code',
    'region',
    'ip_address',
    'api_key_hash',
    'is_active',
    'last_seen_at',
    'last_health_alert_status',
    'last_health_alerted_at',
])]
#[Hidden([
    'api_key_hash',
])]
#[WithoutIncrementing]
class ServerInstance extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    use HasUlids;

    private const int CONCURRENT_HASH_CHECKS = 2;

    private const int HASH_SLOT_EXPIRY_SECONDS = 10;

    private const int HASH_SLOT_WAIT_SECONDS = 3;

    private const int HASH_SLOT_POLL_MILLISECONDS = 50;

    private const int REJECTED_KEY_TTL_SECONDS = 60;

    protected $keyType = 'string';

    /**
     * @return HasMany<Monitoring, $this>
     */
    public function monitorings(): HasMany
    {
        return $this->hasMany(Monitoring::class, 'preferred_location', 'code');
    }

    /**
     * True or false for a valid or invalid key, null when no bcrypt slot came free in time.
     *
     * Scanners authenticate on every call and bcrypt costs ~250 ms, so both verdicts are remembered. Nothing here
     * counts other callers' failures or looks at client addresses: a correct key can only be delayed, never refused.
     */
    public function verifyApiKey(string $apiKey): ?bool
    {
        $proof = $this->apiKeyProof($apiKey);
        $remembered = $this->rememberedVerdict($proof);

        if ($remembered !== null) {
            return $remembered;
        }

        try {
            // Bounds the CPU that guessing keys can take.
            return Cache::funnel('instance-auth-slot:' . $this->getKey())
                ->limit(self::CONCURRENT_HASH_CHECKS)
                ->releaseAfter(self::HASH_SLOT_EXPIRY_SECONDS)
                ->block(self::HASH_SLOT_WAIT_SECONDS)
                ->sleep(self::HASH_SLOT_POLL_MILLISECONDS)
                // Looked up again: a parallel request may have settled this key while we waited.
                ->then(fn (): bool => $this->rememberedVerdict($proof) ?? $this->hashCheckAndRemember($apiKey, $proof));
        } catch (LimiterTimeoutException) {
            return null;
        } catch (Throwable $throwable) {
            // A cache outage must not lock scanners out.
            report($throwable);

            return Hash::check($apiKey, $this->api_key_hash);
        }
    }

    public function recordSeen(?CarbonInterface $timestamp = null): void
    {
        $timestamp ??= Date::now();
        $throttleSeconds = max(0, (int) config('monitoring.instance_seen_write_throttle_seconds', 60));

        if ($throttleSeconds > 0 && $this->last_seen_at?->greaterThan($timestamp->copy()->subSeconds($throttleSeconds))) {
            return;
        }

        $this->forceFill(['last_seen_at' => $timestamp])->saveQuietly();
    }

    public function healthStatus(?CarbonInterface $timestamp = null): string
    {
        if (! $this->is_active) {
            return 'inactive';
        }

        if (! $this->last_seen_at) {
            return 'never_seen';
        }

        $timestamp ??= Date::now();
        $staleAfterMinutes = max(1, (int) config('monitoring.instance_stale_after_minutes', 10));

        if ($this->last_seen_at->lessThan($timestamp->copy()->subMinutes($staleAfterMinutes))) {
            return 'stale';
        }

        return 'healthy';
    }

    /**
     * Scope a query to active server instances.
     *
     * @param  Builder<ServerInstance>  $builder
     * @return Builder<ServerInstance>
     */
    #[Scope]
    protected function active(Builder $builder): Builder
    {
        return $builder->where('is_active', true);
    }

    /**
     * Hash plain-text API keys before persisting.
     *
     * @return Attribute<mixed, string>
     */
    protected function apiKeyHash(): Attribute
    {
        return Attribute::make(set: function (string $value) {
            return ['api_key_hash' => Hash::make($value)];
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ip_address' => 'string',
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
            'last_health_alerted_at' => 'datetime',
        ];
    }

    private function rememberedVerdict(string $proof): ?bool
    {
        return rescue(function () use ($proof): ?bool {
            $verified = Cache::get('instance-auth:' . $this->getKey());

            if (is_string($verified) && hash_equals($verified, $proof)) {
                return true;
            }

            return Cache::has('instance-auth-rejected:' . $proof) ? false : null;
        });
    }

    private function hashCheckAndRemember(string $apiKey, string $proof): bool
    {
        $valid = Hash::check($apiKey, $this->api_key_hash);

        rescue(fn (): bool => $valid
            ? Cache::forever('instance-auth:' . $this->getKey(), $proof)
            : Cache::put('instance-auth-rejected:' . $proof, true, self::REJECTED_KEY_TTL_SECONDS));

        return $valid;
    }

    /**
     * Keys may be user-chosen, so the stored hash stays bcrypt and what is cached is an HMAC under the app key.
     * The stored hash is part of the message: rotating a key discards both verdicts at once.
     */
    private function apiKeyProof(string $apiKey): string
    {
        return hash_hmac('sha256', $this->api_key_hash . "\0" . $apiKey, (string) config('app.key'));
    }
}
