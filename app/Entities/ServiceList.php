<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Prettus\Repository\Contracts\Transformable;
use Prettus\Repository\Traits\TransformableTrait;
use App\Constants\Service;

class ServiceList extends Model implements Transformable
{
    use HasFactory, TransformableTrait;

    public $incrementing = false;

    protected $primaryKey = 'id';

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'service_id',
        'sparepart_name',
        'type',
        'cost',
        'amount',
        'total_cost',
        'note',
    ];

    public function service()
    {
        return $this->belongsTo(Service::class, 'service_id', 'id');
    }

    public function getTypeAttribute($value)
    {
        return Service::$listTypeLabels[$value];
    }
}
