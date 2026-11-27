<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Model;
use Prettus\Repository\Contracts\Transformable;
use Prettus\Repository\Traits\TransformableTrait;

/**
 * Class UserCustomer.
 *
 * @package namespace App\Entities;
 */
class UserCustomer extends Model implements Transformable
{
    use TransformableTrait;

    public $incrementing = false;

    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'user_id',
        'company_name',
        'geo_latitude',
        'geo_longitude',
        'geo_url',
        'is_completed',
        'is_otp_verified',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
