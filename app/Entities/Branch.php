<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Prettus\Repository\Contracts\Transformable;
use Prettus\Repository\Traits\TransformableTrait;

/**
 * Class Branch.
 *
 * @package namespace App\Entities;
 */
class Branch extends Model implements Transformable
{
    use TransformableTrait;
    // Deleted rows stay so bookings and history that point to them keep working.
    use SoftDeletes;

    public $incrementing = false;

    protected $keyType = 'string';
    protected $perPage = 10;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'id',
        'name',
        'description',
        'is_active',
        'code',
    ];

    protected static function booted(): void
    {
        // Every branch has a 3-digit code (001, 002, …) used in its order numbers.
        static::creating(function (Branch $branch) {
            if (empty($branch->code)) {
                $branch->code = \App\Support\BookingCode::nextBranchCode();
            }
        });
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function cities()
    {
        return $this->belongsToMany(City::class);
    }
}
