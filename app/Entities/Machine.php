<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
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
        'name',
        'type',
        'serial_number',
        'purchased_date',
        'image_path',
        'user_id',
        'master_machine_id',
        'qr_code'
    ];

    protected $appends = [ 'image_path_full'];

    /**
     * QR content of one unit: "<kode barang>|<serial number>", upper case,
     * without spaces. Null while either part is missing.
     */
    public static function buildQrCode(?string $code, ?string $serial): ?string
    {
        $code = strtoupper(preg_replace('/\s+/', '', (string) $code));
        $serial = strtoupper(preg_replace('/\s+/', '', (string) $serial));
        return ($code !== '' && $serial !== '') ? $code . '|' . $serial : null;
    }

    protected static function booted(): void
    {
        // Every unit gets its QR automatically, whoever adds it (admin or customer).
        static::saving(function (self $machine) {
            if ($machine->isDirty(['serial_number', 'master_machine_id']) || empty($machine->qr_code)) {
                $code = $machine->master_machine_id
                    ? MstMachine::query()->whereKey($machine->master_machine_id)->value('code')
                    : null;
                $machine->qr_code = self::buildQrCode($code, $machine->serial_number);
            }
            if ($machine->qr_code && self::query()->where('qr_code', $machine->qr_code)
                ->when($machine->exists, fn ($q) => $q->whereKeyNot($machine->getKey()))->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'serial_number' => 'Nomor seri ' . $machine->serial_number . ' sudah terdaftar untuk mesin lain dengan kode yang sama.',
                ]);
            }
        });
    }

    public function services()
    {
        return $this->hasMany(Service::class, 'machine_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function masterMachine()
    {
        return $this->hasOne(MstMachine::class, 'id', 'master_machine_id')->withTrashed();
    }

    public function getImagePathFullAttribute()
    {
        if (!empty($this->image_path)) {
            return asset('storage/' . $this->image_path);
        }

        return null;
    }
}
