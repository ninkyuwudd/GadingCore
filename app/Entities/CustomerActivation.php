<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One-time code that lets a pre-registered customer activate their account
 * (printed as "QR Aktivasi" and handed to the technician).
 */
class CustomerActivation extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'user_id', 'code', 'expires_at', 'used_at', 'created_by'];

    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime'];

    /** Days a new activation code stays valid. */
    public const VALID_DAYS = 30;

    protected static function booted(): void
    {
        static::creating(function (self $activation) {
            $activation->id = $activation->id ?: (string) Str::uuid();
            $activation->code = $activation->code ?: self::newCode();
            $activation->expires_at = $activation->expires_at ?: now()->addDays(self::VALID_DAYS);
        });
    }

    /** e.g. GM-7K3QX9: no 0/O/1/I so it can be typed from paper. */
    public static function newCode(): string
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        do {
            $code = 'GM-';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (self::query()->where('code', $code)->exists());
        return $code;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isUsable(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture();
    }
}
