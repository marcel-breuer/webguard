<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class OAuthGrant extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $table = 'oauth_grants';

    protected $fillable = ['user_id', 'client_id', 'scopes', 'revoked_at', 'last_used_at', 'refresh_token_hash', 'previous_refresh_token_hash', 'refresh_expires_at', 'personal_access_token_id'];

    public function revoke(): void
    {
        $this->forceFill(['revoked_at' => now(), 'refresh_token_hash' => null, 'previous_refresh_token_hash' => null])->save();
        PersonalAccessToken::query()->whereKey($this->personal_access_token_id)->delete();
    }

    protected function casts(): array
    {
        return ['scopes' => 'array', 'revoked_at' => 'immutable_datetime', 'last_used_at' => 'immutable_datetime', 'refresh_expires_at' => 'immutable_datetime'];
    }
}
