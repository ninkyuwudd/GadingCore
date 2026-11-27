<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Model;
use Prettus\Repository\Contracts\Transformable;
use Prettus\Repository\Traits\TransformableTrait;

/**
 * Class Machine.
 *
 * @package namespace App\Entities;
 */
class Machine extends Model implements Transformable
{
    use TransformableTrait;

    public $incrementing = false;

    protected $primaryKey = 'id';

    protected $keyType = 'string';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'id',
        'name',
        'type',
        'serial_number',
        'purchased_date',
        'image_path',
        'user_id',
        'master_machine_id'
    ];

    protected $appends = [ 'image_path_full'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function masterMachine()
    {
        return $this->hasOne(MstMachine::class, 'id', 'master_machine_id');
    }

    public function getImagePathFullAttribute()
    {
        if (!empty($this->image_path)) {
            return asset('storage/' . $this->image_path);
        }

        return null;
    }
}
