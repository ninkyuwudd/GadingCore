<?php

namespace App\Entities;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Prettus\Repository\Contracts\Transformable;
use Prettus\Repository\Traits\TransformableTrait;
use Tymon\JWTAuth\Contracts\JWTSubject;
use Spatie\Permission\Traits\HasRoles;
use App\Traits\Entity\CreatedUpdatedBy;

class User extends Authenticatable implements JWTSubject, Transformable, MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles, TransformableTrait, Notifiable;
    use CreatedUpdatedBy;
    // Deleted users stay in the table so their bookings and history keep working.
    use SoftDeletes;

    public $incrementing = false;

    protected $primaryKey = 'id';

    protected $keyType = 'string';

    /**
     * Get the identifier that will be stored in the subject claim of the JWT.
     *
     * @return mixed
     */
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    /**
     * Return a key value array, containing any custom claims to be added to the JWT.
     *
     * @return array
     */
    public function getJWTCustomClaims()
    {
        return [];
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'id',
        'name',
        'email',
        'password',
        'mobile_number',
        'is_otp_verified',
        'is_default_password',
        'is_active',
        'type',
        'created_by',
        'updated_by',
        'device_token',
        'web_device_token',
        'is_activated',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'web_device_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_otp_verified' => 'boolean',
        'is_default_password' => 'boolean',
        'is_activated' => 'boolean',
        'password' => 'hashed',
    ];

    public function role()
    {
        return $this->roles()->first();
    }

    public function profile()
    {
        return $this->hasOne(UserProfile::class);
    }

    public function customer()
    {
        return $this->hasOne(UserCustomer::class);
    }

    public function activations()
    {
        return $this->hasMany(CustomerActivation::class);
    }

    public function machines()
    {
        return $this->hasMany(Machine::class);
    }

    public function branches()
    {
        return $this->belongsToMany(Branch::class, 'users_branches');
    }

    public function technician()
    {
        return $this->hasOne(UserTechnician::class);
    }
}
