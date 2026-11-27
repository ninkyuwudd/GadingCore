<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Model;
use Prettus\Repository\Contracts\Transformable;
use Prettus\Repository\Traits\TransformableTrait;
use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * Class Permission.
 *
 * @package namespace App\Entities;
 */
class Permission extends SpatiePermission implements Transformable
{
    use TransformableTrait;

    public function module()
    {
        return $this->belongsTo(Module::class);
    }

}
