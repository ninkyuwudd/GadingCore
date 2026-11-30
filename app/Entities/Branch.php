<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Model;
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
        'is_active'
    ];

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function cities()
    {
        return $this->belongsToMany(City::class);
    }
}
