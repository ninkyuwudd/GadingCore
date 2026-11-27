<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Model;
use Prettus\Repository\Contracts\Transformable;
use Prettus\Repository\Traits\TransformableTrait;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Class Role.
 *
 * @package namespace App\Entities;
 */
class Role extends SpatieRole implements Transformable
{
    use TransformableTrait;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name',
        'name_alias',
        'guard_name',
        'description',
        'is_active',
        'access_menus'
    ];

    protected $casts = [
        'access_menus' => 'array'
    ];

    /* public function getAccessMenusAttribute($value)
    {
        return json_decode($value);
    } */
}
