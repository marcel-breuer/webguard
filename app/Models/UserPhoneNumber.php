<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property string $phone_number
 * @property string $phone_hash
 * @property string|null $verification_code_hash
 * @property Carbon|null $verification_expires_at
 * @property Carbon|null $verified_at
 */
#[Fillable(['user_id', 'phone_number', 'phone_hash', 'verification_code_hash', 'verification_expires_at', 'verified_at'])]
#[Table(name: 'user_phone_numbers', key: 'id', keyType: 'string')]
#[WithoutIncrementing]
class UserPhoneNumber extends Model
{
    use HasUlids;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'phone_number' => 'encrypted',
            'verification_expires_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }
}
