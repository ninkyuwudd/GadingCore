<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Model;
use Prettus\Repository\Contracts\Transformable;
use Prettus\Repository\Traits\TransformableTrait;

/**
 * Class UserTechnician.
 *
 * @package namespace App\Entities;
 */
class UserTechnician extends Model implements Transformable
{
    use TransformableTrait;

    public $incrementing = false;

    public $primaryKey = 'user_id';

    protected $keyType = 'string';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'location',
        'avg_rating',
        'geo_latitude',
        'geo_longitude',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
