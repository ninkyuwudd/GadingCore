<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ServiceProgress extends Model
{
    use HasFactory;

    public $incrementing = false;

    protected $table = 'service_progress';

    protected $primaryKey = 'id';

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'service_id',
        'service_status',
        'reason',
        'datetime',
        'user_id'
    ];
}
