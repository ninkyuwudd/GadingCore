<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Model;
use Prettus\Repository\Contracts\Transformable;
use Prettus\Repository\Traits\TransformableTrait;

/**
 * Class Module.
 *
 * @package namespace App\Entities;
 */
class Module extends Model implements Transformable
{
    use TransformableTrait;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [];

    public $incrementing = false;

    public function permissions()
    {
        return $this->hasMany(Permission::class);
    }
}
