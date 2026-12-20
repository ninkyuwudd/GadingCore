<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Model;
use Prettus\Repository\Contracts\Transformable;
use Prettus\Repository\Traits\TransformableTrait;
use App\Constants\Status;

/**
 * Class Service.
 *
 * @package namespace App\Entities;
 */
class Service extends Model implements Transformable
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
        'booking_code',
        'machine_id',
        'branch_id',
        'booking_datetime',
        'user_customer_id',
        'status',
        'approved_by',
        'assigned_by',
        'service_cost',
        'total_cost',
        'due_date',
        'user_head_technician_id',
        'user_technician_id',
        'user_admin_id',
        'service_type'
    ];

    protected $appends = ['status_label'];

    public function list()
    {
        return $this->hasMany(ServiceList::class, 'service_id', 'id');
    }

    public function photos()
    {
        return $this->hasMany(ServicePhoto::class, 'service_id', 'id');
    }

    public function statusPhotos()
    {
        return $this->photos()->get()->groupBy('service_status_label');
    }

    public function logs()
    {
        return $this->hasMany(ServiceLog::class, 'service_id', 'id');
    }

    public function cancel()
    {
        return $this->hasOne(ServiceProgress::class, 'service_id', 'id')->where('service_status', Status::CANCELED);
    }

    public function reject()
    {
        return $this->hasOne(ServiceProgress::class, 'service_id', 'id')->where('service_status', Status::REJECTED);
    }

    public function detail()
    {
        return $this->hasOne(ServiceDetail::class, 'service_id', 'id');
    }

    public function machine()
    {
        return $this->belongsTo(Machine::class, 'machine_id', 'id')->withTrashed();
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class, 'branch_id')->withTrashed();
    }

    public function reviews()
    {
        return $this->hasMany(ServiceReview::class, 'service_id', 'id');
    }

    public function customer()
    {
        return $this->belongsTo(User::class, 'user_customer_id', 'id')->withTrashed();
    }

    public function technician()
    {
        return $this->belongsTo(User::class, 'user_technician_id', 'id')->withTrashed();
    }

    public function ApprovedByUser()
    {
        return $this->belongsTo(User::class, 'approved_by', 'id')->withTrashed();
    }

    public function AssignedByUser()
    {
        return $this->belongsTo(User::class, 'assigned_by', 'id')->withTrashed();
    }

    public function geoLocationLogs()
    {
        return $this->hasMany(LocationTrackingLog::class, 'service_id', 'id');
    }

    public function latestGeoLocationLog()
    {
        return $this->hasOne(LocationTrackingLog::class, 'service_id', 'id')
            ->whereNotNull('location_tracking_logs.recorded_at')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('location_tracking_logs as later_location')
                    ->whereColumn('later_location.service_id', 'location_tracking_logs.service_id')
                    ->where(function ($query) {
                        $query->whereColumn('later_location.recorded_at', '>', 'location_tracking_logs.recorded_at')
                            ->orWhere(function ($query) {
                                $query->whereColumn('later_location.recorded_at', 'location_tracking_logs.recorded_at')
                                    ->whereColumn('later_location.id', '>', 'location_tracking_logs.id');
                            });
                    });
            });
    }

    public function getStatusAttribute($value)
    {
        return (int) $value;
    }

    public function getStatusLabelAttribute()
    {
        return Status::$labels[$this->status];
    }
}
