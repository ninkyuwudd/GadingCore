<?php

namespace App\Http\Controllers;

use App\Constants\Role;
use App\Constants\Status;
use App\Entities\Machine;
use App\Entities\MstMachine;
use App\Entities\Service;
use App\Traits\ResponseAPI;
use Illuminate\Http\Request;

/**
 * Scanning the QR sticker of a machine ("<kode barang>|<SN>").
 *
 *   GET /api/v1/machine-scan?code=...         what the QR points to
 *   GET /api/v1/machine/{id}/history          service history of one unit
 *
 * Customers: their own unit -> its details; a unit nobody has yet -> they may
 * add it; a unit of another customer -> refused. Staff: any unit, with owner.
 */
class MachineScanController extends Controller
{
    use ResponseAPI;

    private const STAFF = [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN, Role::TYPE_HEAD_TECH, Role::TYPE_TECH];

    public function scan(Request $request)
    {
        $raw = trim((string) $request->query('code', ''));
        if ($raw === '') {
            return $this->error('Isi QR kosong.', [], 400);
        }
        [$code, $serial] = $this->parse($raw);
        $user = auth()->user();
        $isStaff = in_array($user->type, self::STAFF, true);

        $master = $code !== null
            ? MstMachine::query()->whereRaw('UPPER(code) = ?', [$code])->first(['id', 'code', 'name', 'photo_img'])
            : null;

        // A unit QR: kode barang + SN.
        if ($serial !== null) {
            $machine = $this->findUnit($code, $serial);
            if ($machine) {
                if ($isStaff) {
                    return $this->success(trans('messages.success'), ['result' => 'found', 'machine' => $this->present($machine, true)]);
                }
                if ($machine->user_id === $user->id) {
                    return $this->success(trans('messages.success'), ['result' => 'own', 'machine' => $this->present($machine, false)]);
                }
                return $this->error('Mesin ini sudah terdaftar atas nama customer lain.', ['result' => 'other_owner'], 403);
            }
            if ($master && !$isStaff) {
                // Not registered yet: the customer can add it with these values.
                return $this->success(trans('messages.success'), ['result' => 'new', 'master_machine' => $master, 'serial_number' => $serial]);
            }
            return $this->error('Mesin tidak ditemukan.', ['result' => 'unknown'], 404);
        }

        // Only a kode barang (e.g. a factory barcode).
        if ($master) {
            $units = Machine::query()->with(['masterMachine:id,code,name,photo_img', 'user:id,name'])
                ->where('master_machine_id', $master->id)
                ->when(!$isStaff, fn ($q) => $q->where('user_id', $user->id))
                ->limit(50)->get();
            if (!$isStaff && $units->count() === 1) {
                return $this->success(trans('messages.success'), ['result' => 'own', 'machine' => $this->present($units->first(), false)]);
            }
            if ($units->isNotEmpty()) {
                // Several units of this type: ask which serial number.
                return $this->success(trans('messages.success'), ['result' => 'choose', 'machines' => $units->map(fn ($m) => $this->present($m, $isStaff))->values()]);
            }
            if (!$isStaff) {
                return $this->success(trans('messages.success'), ['result' => 'new', 'master_machine' => $master, 'serial_number' => null]);
            }
        }
        return $this->error('Mesin tidak ditemukan.', ['result' => 'unknown'], 404);
    }

    public function history(string $id)
    {
        $user = auth()->user();
        $machine = Machine::query()->with(['masterMachine:id,code,name,photo_img', 'user:id,name,mobile_number', 'user.profile'])->find($id);
        if (!$machine) {
            return $this->error('Mesin tidak ditemukan.', [], 404);
        }
        $isStaff = in_array($user->type, self::STAFF, true);
        if (!$isStaff && $machine->user_id !== $user->id) {
            return $this->error('Tidak memiliki akses ke mesin ini.', [], 403);
        }

        $services = Service::query()
            ->with(['detail', 'list', 'technician:id,name'])
            ->where('machine_id', $machine->id)
            ->whereNotIn('status', [Status::REJECTED, Status::CANCELED])
            ->orderByDesc('booking_datetime')
            ->get();

        return $this->success(trans('messages.success'), [
            'machine' => $this->present($machine, $isStaff),
            'services' => $services->map(fn ($s) => [
                'service_id' => $s->id,
                'booking_code' => $s->booking_code,
                'service_type' => $s->service_type,
                'status' => Status::$labels[$s->status] ?? 'undefined',
                // Finished date when known, else the booked date (stored as text).
                'date' => (string) ($s->detail?->finish_datetime ?: $s->booking_datetime),
                'problem' => $s->detail?->problem,
                'description' => $s->detail?->description,
                'items' => $s->list->map(fn ($i) => [
                    'type' => $i->type, 'name' => $i->sparepart_name, 'note' => $i->note, 'amount' => $i->amount,
                ])->values(),
                'technician_name' => $s->technician?->name,
            ])->values(),
        ]);
    }

    /**
     * Link to the printable label page on the web (7 days), so a customer can
     * print or save their sticker from the phone's browser.
     */
    public function labelLink(string $id)
    {
        $user = auth()->user();
        $machine = Machine::query()->find($id);
        if (!$machine || (!in_array($user->type, self::STAFF, true) && $machine->user_id !== $user->id)) {
            return $this->error('Mesin tidak ditemukan.', [], 404);
        }
        if (!$machine->qr_code) {
            return $this->error('Mesin ini belum punya QR. Lengkapi nomor serinya dulu.', [], 422);
        }
        $signed = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'machine-label.public', now()->addDays(7), ['id' => $machine->id], false
        );
        $query = parse_url($signed, PHP_URL_QUERY);
        return $this->success(trans('messages.success'), [
            'url' => rtrim(config('app.web_url'), '/') . '/label/' . $machine->id . '?' . $query,
        ]);
    }

    /**
     * Link to the printable page for several labels at once (one, selected or
     * all of the customer's machines): GET machine/label-link?ids=a,b or ?all=1
     */
    public function labelsLink(Request $request)
    {
        $user = auth()->user();
        $query = Machine::query()->whereNotNull('qr_code');
        if ($request->boolean('all')) {
            $query->where('user_id', $user->id);
        } else {
            $ids = array_values(array_filter(explode(',', (string) $request->query('ids', ''))));
            if (!$ids) {
                return $this->error('Pilih minimal satu mesin.', [], 422);
            }
            $query->whereIn('id', $ids);
            if (!in_array($user->type, self::STAFF, true)) {
                $query->where('user_id', $user->id);
            }
        }
        $ids = $query->orderBy('created_at')->limit(100)->pluck('id')->all();
        if (!$ids) {
            return $this->error('Tidak ada mesin dengan QR untuk dicetak. Lengkapi nomor serinya dulu.', [], 422);
        }
        $signed = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'machine-labels.public', now()->addDays(7), ['ids' => implode(',', $ids)], false
        );
        return $this->success(trans('messages.success'), [
            'url' => rtrim(config('app.web_url'), '/') . '/labels?' . parse_url($signed, PHP_URL_QUERY),
            'count' => count($ids),
        ]);
    }

    /** Public, signed: the data of several labels (no owner details). */
    public function publicLabels(Request $request)
    {
        $ids = array_values(array_filter(explode(',', (string) $request->query('ids', ''))));
        $machines = Machine::query()->with('masterMachine:id,code,name')
            ->whereIn('id', array_slice($ids, 0, 100))->whereNotNull('qr_code')->orderBy('created_at')->get();
        return $this->success(trans('messages.success'), ['labels' => $machines->map(fn ($m) => [
            'machine_id' => $m->id,
            'name' => $m->masterMachine?->name ?? $m->name,
            'code' => $m->masterMachine?->code,
            'serial_number' => $m->serial_number,
            'qr_code' => $m->qr_code,
        ])->values()]);
    }

    /** Public, signed: the data of one label (no owner details). */
    public function publicLabel(string $id)
    {
        $machine = Machine::query()->with('masterMachine:id,code,name')->find($id);
        if (!$machine || !$machine->qr_code) {
            return $this->error('Label tidak ditemukan.', [], 404);
        }
        return $this->success(trans('messages.success'), ['label' => [
            'machine_id' => $machine->id,
            'name' => $machine->masterMachine?->name ?? $machine->name,
            'code' => $machine->masterMachine?->code,
            'serial_number' => $machine->serial_number,
            'qr_code' => $machine->qr_code,
        ]]);
    }

    /** [code|null, serial|null] from "KODE|SN", a legacy JSON QR or a plain kode barang. */
    private function parse(string $raw): array
    {
        if (str_contains($raw, '|')) {
            [$code, $serial] = array_map('trim', explode('|', $raw, 2));
            return [$code !== '' ? strtoupper($code) : null, $serial !== '' ? strtoupper(preg_replace('/\s+/', '', $serial)) : null];
        }
        $json = json_decode($raw, true);
        if (is_array($json) && isset($json[2])) {
            // Old app format ["name","type","serial"]: only the serial is usable.
            return [null, strtoupper((string) $json[2])];
        }
        return [strtoupper(preg_replace('/\s+/', '', $raw)), null];
    }

    private function findUnit(?string $code, string $serial): ?Machine
    {
        $q = Machine::query()->with(['masterMachine:id,code,name,photo_img', 'user:id,name,mobile_number', 'user.profile']);
        if ($code !== null) {
            $hit = (clone $q)->where('qr_code', Machine::buildQrCode($code, $serial))->first();
            if ($hit) return $hit;
            // Machines saved before QR existed.
            return (clone $q)->whereRaw('UPPER(serial_number) = ?', [$serial])
                ->whereHas('masterMachine', fn ($m) => $m->whereRaw('UPPER(code) = ?', [$code]))->first();
        }
        return $q->whereRaw('UPPER(serial_number) = ?', [$serial])->first();
    }

    private function present(Machine $m, bool $withOwner): array
    {
        $last = Service::query()->where('machine_id', $m->id)->where('status', Status::FINISHED)->latest('updated_at')->first(['updated_at']);
        $data = [
            'id' => $m->id,
            'name' => $m->masterMachine?->name ?? $m->name,
            'code' => $m->masterMachine?->code,
            'serial_number' => $m->serial_number,
            'qr_code' => $m->qr_code,
            'purchased_date' => $m->purchased_date,
            'image' => $m->image_path_full ?? $m->masterMachine?->photo_image_path_full,
            'service_count' => Service::query()->where('machine_id', $m->id)->whereNotIn('status', [Status::REJECTED, Status::CANCELED])->count(),
            'last_service_at' => $last?->updated_at?->toIso8601String(),
        ];
        if ($withOwner) {
            $data['owner'] = [
                'id' => $m->user?->id,
                'name' => $m->user?->profile?->full_name ?: $m->user?->name,
                'mobile_number' => $m->user?->mobile_number,
                'address' => trim(implode(', ', array_filter([$m->user?->profile?->address_detail, $m->user?->profile?->address_city])), ', '),
            ];
        }
        return $data;
    }
}
