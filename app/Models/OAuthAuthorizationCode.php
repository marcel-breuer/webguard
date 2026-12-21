<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OAuthAuthorizationCode extends Model
{

    protected $primaryKey = 'code_hash';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $table = 'oauth_authorization_codes';

    protected $fillable = ['code_hash', 'client_id', 'user_id', 'redirect_uri', 'code_challenge', 'scopes', 'resource', 'expires_at', 'used_at', 'grant_id'];

    protected function casts(): array
    {
        return ['scopes' => 'array', 'expires_at' => 'immutable_datetime', 'used_at' => 'immutable_datetime'];
    }
}
