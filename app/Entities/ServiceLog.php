<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Prettus\Repository\Contracts\Transformable;
use Prettus\Repository\Traits\TransformableTrait;
use App\Constants\Status;

class ServiceLog extends Model implements Transformable
{
    use HasFactory, TransformableTrait;

    public $incrementing = false;

    protected $table = 'service_logs';

    protected $primaryKey = 'id';

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'service_id',
        'user_id',
        'service_status',
        'timestamp',
        'actor_role',
    ];

    protected static function booted(): void
    {
        static::creating(function (ServiceLog $log) {
            if ($log->actor_role === null && $log->user_id) {
                $user = User::with('roles')->find($log->user_id);
                $role = $user?->roles->first();
                $log->actor_role = $role?->name_alias ?: ($role?->name ?: $user?->type);
            }
        });
    }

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
