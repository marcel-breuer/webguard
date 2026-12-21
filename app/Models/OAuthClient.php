<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OAuthClient extends Model
{
    /** @use HasFactory<\Database\Factories\OAuthClientFactory> */
    use HasFactory;
    use HasUlids;

    public $timestamps = false;

    protected $table = 'oauth_clients';

    protected $fillable = ['name', 'redirect_uris', 'client_secret_hash', 'registered_at', 'last_used_at'];

    protected function casts(): array
    {
        return ['redirect_uris' => 'array', 'registered_at' => 'immutable_datetime', 'last_used_at' => 'immutable_datetime'];
    }
}
