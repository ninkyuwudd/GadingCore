<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Prettus\Repository\Contracts\Transformable;
use Prettus\Repository\Traits\TransformableTrait;
use App\Constants\Status;

class LocationTrackingLog extends Model implements Transformable
{
    use HasFactory, TransformableTrait;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'user_id',
        'service_id',
        'service_status',
        'location',
        'geo_longitude',
        'geo_latitude',
        'accuracy_meters',
        'recorded_at',
    ];

    protected $appends = ['service_status_label'];


    public function service()
    {
        return $this->belongsTo(Service::class, 'service_id', 'id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id')->withTrashed();
    }

    public function getServiceStatusLabelAttribute()
    {
        return Status::$labels[$this->service_status];
    }
}
