<?php

namespace App\Http\Controllers\Admin;

use App\Constants\Role;
use App\Entities\CustomerActivation;
use App\Entities\Machine;
use App\Entities\User;
use App\Entities\UserCustomer;
use App\Entities\UserProfile;
use App\Http\Controllers\Controller;
use App\Traits\ResponseAPI;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Admin side of the QR flow.
 *
 *   POST /api/v1/admin/customer/pre-register     customer + machines, no e-mail / phone yet
 *   GET  /api/v1/admin/customer/{id}/activation  the code to print (QR Aktivasi)
 *   POST /api/v1/admin/customer/{id}/activation  a new code (the old one stops working)
 *   GET  /api/v1/admin/machine-labels            machines to print stickers for
 */
class CustomerActivationController extends Controller
{
    use ResponseAPI;

    public function preRegister(Request $request)
    {
        abort_unless(in_array(auth()->user()->type, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN], true), 403);
        try {
            $data = $request->validate([
                'full_name' => 'required|string|max:255',
                'company_name' => 'nullable|string|max:64',
                'branch_id' => 'nullable|exists:branches,id',
                'address_detail' => 'nullable|string',
                'address_province' => 'nullable|string', 'address_province_id' => 'nullable|integer',
                'address_city' => 'nullable|string', 'address_city_id' => 'nullable|integer',
                'address_district' => 'nullable|string', 'address_district_id' => 'nullable|integer',
                'address_village' => 'nullable|string', 'address_village_id' => 'nullable|integer',
                'address_postal_code' => 'nullable|string',
                'machines' => 'required|array|min:1',
                'machines.*.master_machine_id' => 'required|exists:mst_machines,id',
                'machines.*.serial_number' => 'required|string|max:32',
                'machines.*.purchased_date' => 'nullable|date',
            ]);

            $result = DB::transaction(function () use ($data) {
                $user = User::create([
                    'id' => (string) Str::uuid(),
                    'name' => $data['full_name'],
                    'email' => null,
                    'password' => Hash::make(Str::random(40)), // replaced at activation
                    'mobile_number' => '',
                    'type' => Role::TYPE_CUSTOMER,
                    'is_activated' => false,
                    'is_otp_verified' => false,
                    'is_default_password' => true,
                    'created_by' => auth()->id(),
                ]);
                UserCustomer::create(['user_id' => $user->id, 'company_name' => $data['company_name'] ?? null, 'is_completed' => true]);
                UserProfile::create(['user_id' => $user->id, 'full_name' => $data['full_name']] + array_intersect_key($data, array_flip([
                    'address_detail', 'address_province', 'address_province_id', 'address_city', 'address_city_id',
                    'address_district', 'address_district_id', 'address_village', 'address_village_id', 'address_postal_code',
                ])));
                foreach ($data['machines'] as $row) {
                    Machine::create([
                        'id' => (string) Str::uuid(),
                        'user_id' => $user->id,
                        'master_machine_id' => $row['master_machine_id'],
                        'serial_number' => $row['serial_number'],
                        'purchased_date' => $row['purchased_date'] ?? null,
                    ]);
                }
                $user->assignRole('customer');
                if (!empty($data['branch_id'])) {
                    $user->branches()->sync([$data['branch_id']]);
                }
                $activation = CustomerActivation::create(['user_id' => $user->id, 'created_by' => auth()->id()]);
                return [$user, $activation];
            });

            [$user, $activation] = $result;
            return $this->success('Customer berhasil dibuat. Cetak QR Aktivasi untuk dibawa teknisi.', [
                'user' => ['id' => $user->id, 'name' => $user->name],
                'activation' => $this->presentActivation($activation),
            ]);
        } catch (ValidationException $e) {
            return $this->error(collect($e->errors())->flatten()->first() ?? trans('messages.validation_error'), $e->errors(), 422);
        }
    }

    public function show(string $id)
    {
        $user = $this->customerOr404($id);
        $activation = $user->activations()->whereNull('used_at')->where('expires_at', '>', now())->latest()->first();
        return $this->success(trans('messages.success'), [
            'is_activated' => (bool) $user->is_activated,
            'activation' => $activation ? $this->presentActivation($activation) : null,
        ]);
    }

    public function regenerate(string $id)
    {
        abort_unless(in_array(auth()->user()->type, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN], true), 403);
        $user = $this->customerOr404($id);
        if ($user->is_activated) {
            return $this->error('Akun ini sudah aktif, tidak perlu kode aktivasi.', [], 422);
        }
        $user->activations()->whereNull('used_at')->update(['expires_at' => now()]);
        $activation = CustomerActivation::create(['user_id' => $user->id, 'created_by' => auth()->id()]);
        return $this->success('Kode aktivasi baru dibuat. Kode lama tidak berlaku lagi.', ['activation' => $this->presentActivation($activation)]);
    }

    public function labels(Request $request)
    {
        $request->validate([
            'customer_id' => 'nullable|uuid',
            'machine_ids' => 'nullable|array',
            'machine_ids.*' => 'uuid',
        ]);
        $machines = Machine::query()->with(['masterMachine:id,code,name', 'user:id,name'])
            ->when($request->filled('customer_id'), fn ($q) => $q->where('user_id', $request->input('customer_id')))
            ->when($request->filled('machine_ids'), fn ($q) => $q->whereIn('id', $request->input('machine_ids')))
            ->when(!$request->filled('customer_id') && !$request->filled('machine_ids'), fn ($q) => $q->whereRaw('1 = 0'))
            ->orderBy('created_at')
            ->get();
        return $this->success(trans('messages.success'), [
            'labels' => $machines->map(fn ($m) => [
                'machine_id' => $m->id,
                'name' => $m->masterMachine?->name ?? $m->name,
                'code' => $m->masterMachine?->code,
                'serial_number' => $m->serial_number,
                'qr_code' => $m->qr_code,
                'customer_name' => $m->user?->name,
            ])->values(),
        ]);
    }

    private function customerOr404(string $id): User
    {
        $user = User::query()->where('type', Role::TYPE_CUSTOMER)->find($id);
        abort_unless($user, 404, 'Customer tidak ditemukan');
        return $user;
    }

    private function presentActivation(CustomerActivation $a): array
    {
        return [
            'code' => $a->code,
            // The QR holds this text; the app recognises the "GMACT:" prefix.
            'qr_value' => 'GMACT:' . $a->code,
            'expires_at' => $a->expires_at->toIso8601String(),
        ];
    }
}
