<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Model;
use Prettus\Repository\Contracts\Transformable;
use Prettus\Repository\Traits\TransformableTrait;

/**
 * Class UserProfile.
 *
 * @package namespace App\Entities;
 */
class UserProfile extends Model implements Transformable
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
        'full_name',
        'image_path',
        'address_detail',
        'address_city',
        'address_district',
        'address_village',
        'address_province',
        'address_city_id',
        'address_province_id',
        'address_district_id',
        'address_village_id',
        'address_postal_code'
    ];

    protected $appends = ['image_path_full'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getImagePathFullAttribute()
    {
        return asset('storage/' . $this->image_path);
    }
}
