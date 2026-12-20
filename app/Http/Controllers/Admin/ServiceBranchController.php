<?php

namespace App\Http\Controllers\Admin;

use App\Constants\Role;
use App\Constants\Status;
use App\Entities\Service;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\UseCases\Notification;

class ServiceBranchController extends Controller
{
    public function transfer(Request $request, string $id)
    {
        abort_unless(auth()->user()->type === Role::TYPE_SUPER_ADMIN, 403);
        $data = $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'reason' => 'required|string|max:1000',
        ]);
        $result = DB::transaction(function () use ($data, $id) {
            $service = Service::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_if($service->status === Status::PENDING, 422, 'Pilih cabang saat menerima booking.');
            abort_if(!DB::table('branches')->where('id', $data['branch_id'])->where('is_active', true)->exists(), 422, 'Cabang tidak aktif.');
            abort_if($service->branch_id === $data['branch_id'], 422, 'Cabang tujuan sama dengan cabang saat ini.');
            // Do not silently remove a technician or invalidate active work.
            if ($service->user_technician_id) {
                abort_unless(DB::table('users_branches')->where('user_id', $service->user_technician_id)
                    ->where('branch_id', $data['branch_id'])->exists(), 422,
                    'Teknisi yang ditugaskan belum terdaftar pada cabang tujuan.');
            }
            DB::table('service_branch_history')->insert([
                'service_id' => $service->id, 'from_branch_id' => $service->branch_id,
                'to_branch_id' => $data['branch_id'], 'user_id' => auth()->id(),
                'reason' => $data['reason'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            $previousBranchId = $service->branch_id;
            $service->branch_id = $data['branch_id'];
            // The order number follows its branch: next number of the new branch.
            $service->booking_code = \App\Support\BookingCode::forBranch($service->booking_code, \App\Entities\Branch::find($data['branch_id']));
            $service->save();
            return [$service, $previousBranchId];
        });
        app(Notification::class)->serviceStatusChanged($result[0], auth()->id(), 'Perubahan Cabang', 'dialihkan ke cabang lain', [], [$result[1]]);
        return response()->json(['message' => 'Cabang berhasil diperbarui']);
    }
}
