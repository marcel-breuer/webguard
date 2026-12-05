<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Copies monitoring-scoped legacy subscribers from `status_page_subscribers` into `status_page_subscriptions`.
 *
 * The legacy table is intentionally left untouched as a deprecated rollback copy and will be dropped in a later release.
 */
return new class() extends Migration
{
    private const string SUBSCRIPTIONS = 'status_page_subscriptions';

    private const string LEGACY_SUBSCRIBERS = 'status_page_subscribers';

    private const string MONITORING_EMAIL_UNIQUE = 'status_page_subscriptions_monitoring_id_email_unique';

    private const int CHUNK_SIZE = 500;

    public function up(): void
    {
        if (! Schema::hasColumn(self::SUBSCRIPTIONS, 'monitoring_id')) {
            Schema::table(self::SUBSCRIPTIONS, function (Blueprint $table): void {
                $table->foreignUlid('monitoring_id')->nullable()->after('status_page_id')->constrained('monitorings')->cascadeOnDelete();
            });
        }

        Schema::table(self::SUBSCRIPTIONS, function (Blueprint $table): void {
            $table->ulid('status_page_id')->nullable()->change();
        });

        if (! Schema::hasIndex(self::SUBSCRIPTIONS, self::MONITORING_EMAIL_UNIQUE, 'unique')) {
            Schema::table(self::SUBSCRIPTIONS, function (Blueprint $table): void {
                $table->unique(['monitoring_id', 'email'], self::MONITORING_EMAIL_UNIQUE);
            });
        }

        if (! Schema::hasTable(self::LEGACY_SUBSCRIBERS)) {
            return;
        }

        DB::transaction(function (): void {
            DB::table(self::LEGACY_SUBSCRIBERS)->orderBy('id')->chunk(self::CHUNK_SIZE, function (Collection $subscribers): void {
                $this->copyLegacySubscribers($subscribers);
            });
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn(self::SUBSCRIPTIONS, 'monitoring_id')) {
            return;
        }

        DB::transaction(function (): void {
            if (Schema::hasTable(self::LEGACY_SUBSCRIBERS)) {
                // After up() the subscription table is authoritative: it holds every copied legacy subscriber plus
                // sign-ups made since, and no longer holds subscribers who unsubscribed in the meantime.
                DB::table(self::LEGACY_SUBSCRIBERS)->delete();

                DB::table(self::SUBSCRIPTIONS)
                    ->whereNotNull('monitoring_id')
                    ->orderBy('id')
                    ->chunk(self::CHUNK_SIZE, function (Collection $subscriptions): void {
                        DB::table(self::LEGACY_SUBSCRIBERS)->insert($subscriptions->map(static fn (object $subscription): array => [
                            'id' => $subscription->id,
                            'monitoring_id' => $subscription->monitoring_id,
                            'email' => $subscription->email,
                            'confirmation_token_hash' => $subscription->confirmation_token_hash,
                            'unsubscribe_token' => $subscription->unsubscribe_token,
                            'verified_at' => $subscription->verified_at,
                            'created_at' => $subscription->created_at,
                            'updated_at' => $subscription->updated_at,
                        ])->all());
                    });
            }

            DB::table(self::SUBSCRIPTIONS)->whereNotNull('monitoring_id')->delete();
        });

        // MySQL/MariaDB may back the foreign key with the composite unique index, so the constraint has to go first.
        Schema::table(self::SUBSCRIPTIONS, function (Blueprint $table): void {
            $table->dropForeign(['monitoring_id']);
        });

        if (Schema::hasIndex(self::SUBSCRIPTIONS, self::MONITORING_EMAIL_UNIQUE, 'unique')) {
            Schema::table(self::SUBSCRIPTIONS, function (Blueprint $table): void {
                $table->dropUnique(self::MONITORING_EMAIL_UNIQUE);
            });
        }

        Schema::table(self::SUBSCRIPTIONS, function (Blueprint $table): void {
            $table->dropColumn('monitoring_id');
        });

        Schema::table(self::SUBSCRIPTIONS, function (Blueprint $table): void {
            $table->ulid('status_page_id')->nullable(false)->change();
        });
    }

    /**
     * @param  Collection<int, object>  $subscribers
     */
    private function copyLegacySubscribers(Collection $subscribers): void
    {
        $alreadyCopied = DB::table(self::SUBSCRIPTIONS)
            ->whereIn('monitoring_id', $subscribers->pluck('monitoring_id')->unique()->values()->all())
            ->get(['monitoring_id', 'email'])
            ->map(static fn (object $subscription): string => $subscription->monitoring_id . '|' . Str::lower($subscription->email))
            ->flip();
        $takenIds = DB::table(self::SUBSCRIPTIONS)
            ->whereIn('id', $subscribers->pluck('id')->all())
            ->pluck('id')
            ->flip();
        $takenUnsubscribeTokens = DB::table(self::SUBSCRIPTIONS)
            ->whereIn('unsubscribe_token', $subscribers->pluck('unsubscribe_token')->all())
            ->pluck('unsubscribe_token')
            ->flip();

        $rows = $subscribers
            ->reject(static fn (object $subscriber): bool => $alreadyCopied->has($subscriber->monitoring_id . '|' . Str::lower($subscriber->email)))
            ->map(static fn (object $subscriber): array => [
                // Subscription ids never appear in links, so an id already used by a status page subscription is replaced.
                'id' => $takenIds->has($subscriber->id) ? (string) Str::ulid() : $subscriber->id,
                'status_page_id' => null,
                'monitoring_id' => $subscriber->monitoring_id,
                'email' => $subscriber->email,
                'confirmation_token_hash' => $subscriber->confirmation_token_hash,
                // A token collision is practically impossible, but must neither abort the migration nor make one legacy
                // unsubscribe link resolve to someone else's subscription.
                'unsubscribe_token' => $takenUnsubscribeTokens->has($subscriber->unsubscribe_token)
                    ? Str::random(48)
                    : $subscriber->unsubscribe_token,
                'verified_at' => $subscriber->verified_at,
                'created_at' => $subscriber->created_at,
                'updated_at' => $subscriber->updated_at,
            ])
            ->values();

        if ($rows->isNotEmpty()) {
            DB::table(self::SUBSCRIPTIONS)->insert($rows->all());
        }
    }
};
