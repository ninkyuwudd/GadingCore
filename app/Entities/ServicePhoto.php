<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Prettus\Repository\Contracts\Transformable;
use Prettus\Repository\Traits\TransformableTrait;
use App\Constants\Status;

class ServicePhoto extends Model implements Transformable
{
    use HasFactory, TransformableTrait;

    public $incrementing = false;

    protected $primaryKey = 'id';

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'service_id',
        'service_status',
        'image_path',
        'caption',
    ];

    protected $appends = ['service_status_label', 'image_path_full'];

    public function service()
    {
        return $this->belongsTo(Service::class, 'service_id', 'id');
    }

    public function getServiceStatusLabelAttribute()
    {
        return Status::$labels[$this->service_status];
    }

    public function getImagePathFullAttribute()
    {
        return asset('storage/' . $this->image_path);
    }
}
