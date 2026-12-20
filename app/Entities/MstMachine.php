<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Prettus\Repository\Contracts\Transformable;
use Prettus\Repository\Traits\TransformableTrait;

/**
 * Class MstMachine.
 *
 * @package namespace App\Entities;
 */
class MstMachine extends Model implements Transformable
{
    use TransformableTrait;
    // Deleted rows stay so bookings and history that point to them keep working.
    use SoftDeletes;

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
        'code',
        'name',
        'photo_img',
        'barcode_img',
        'machine_category_id',
        'is_active',
        'barcode_code'
    ];

    protected $appends = ['photo_image_path_full', 'barcode_image_path_full'];

    public function machineCategory() {
        return $this->belongsTo(MachineCategory::class, 'machine_category_id');
    }

    public function getPhotoImagePathFullAttribute()
    {
        if (!empty($this->photo_img)) {
            return asset('storage/' . $this->photo_img);
        }

        return null;
    }

    public function getBarcodeImagePathFullAttribute()
    {
        if (!empty($this->barcode_img)) {
            return asset('storage/' . $this->barcode_img);
        }

        return null;
    }
}
