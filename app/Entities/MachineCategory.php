<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Prettus\Repository\Contracts\Transformable;
use Prettus\Repository\Traits\TransformableTrait;

class MachineCategory extends Model implements Transformable
{
    use TransformableTrait;

    use HasFactory;

    public $incrementing = false;

    protected $table = 'machine_categories';

    protected $primaryKey = 'id';

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'name',
        'is_active'
    ];

    public function machine() {
        return $this->hasMany(MstMachine::class, 'machine_category_id');
    }
}
