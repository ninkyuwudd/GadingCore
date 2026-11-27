<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Prettus\Repository\Contracts\Transformable;
use Prettus\Repository\Traits\TransformableTrait;

class ServiceDetail extends Model implements Transformable
{
    use HasFactory, TransformableTrait;

    public $incrementing = false;

    protected $primaryKey = 'id';

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'service_id',
        'schedule_datetime',
        'assign_datetime',
        'tech_departure_datetime',
        'tech_arrive_datetime',
        'start_datetime',
        'finish_datetime',
        'cust_finish_approval_datetime',
        'problem',
        'feedback',
        'description',
        'created_by',
        'updated_by'
    ];

    public function service()
    {
        return $this->belongsTo(Service::class, 'service_id', 'id');
    }
}
