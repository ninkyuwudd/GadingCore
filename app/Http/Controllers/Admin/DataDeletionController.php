<?php

namespace App\Http\Controllers\Admin;

use App\Constants\Role;
use App\Constants\Status;
use App\Entities\Branch;
use App\Entities\Machine;
use App\Entities\MstMachine;
use App\Entities\User;
use App\Http\Controllers\Controller;
use App\Support\MenuAccess;
use App\Traits\ResponseAPI;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

/**
 * Deleting master data from the web admin.
 *
 * Nothing is removed from the database: rows are marked deleted (soft delete),
 * so bookings, reports and history that point to them keep working and keep
 * showing the old name. A deleted row disappears from lists, pickers and
 * search, and a deleted user can no longer log in or be assigned.
 *
 * Deletion is refused while the data is still in use by bookings that are not
 * finished yet, so no running job ends up without its customer, technician or
 * branch.
 *
 *   DELETE /api/v1/admin/customer/{id}        menu "customer", action DELETE
 *   DELETE /api/v1/admin/master-machine/{id}  menu "machine", action DELETE
 *   DELETE /api/v1/admin/user/{id}            menu "userSetting", action DELETE
 *   DELETE /api/v1/admin/branch/{id}          menu "userSetting", action DELETE
 */
class DataDeletionController extends Controller
{
    use ResponseAPI;

    private const OPEN_STATUSES = [
        Status::PENDING, Status::ACCEPTED, Status::ONGOING, Status::ONGOING2,
        Status::PROCESSING, Status::VALIDATING,
    ];

    private function authorizeMenu(string $menu): void
    {
        if (!MenuAccess::allows(auth()->user(), $menu, 'DELETE')) {
            $this->fail('Anda tidak memiliki hak untuk menghapus data ini.', 403);
        }
    }

    /** Stops the request with a message the web shows as is. */
    private function fail(string $message, int $status): void
    {
        throw new HttpResponseException($this->error($message, [], $status));
    }

    private function refuse(string $message)
    {
        return $this->error($message, [], 422);
    }

    /** Frees the e-mail for a new account and blocks every further login. */
    private function retireUser(User $user): void
    {
        DB::transaction(function () use ($user) {
            if ($user->email) {
                $user->email = 'deleted.' . now()->timestamp . '.' . $user->email;
            }
            $user->is_active = false;
            $user->device_token = null;
            $user->web_device_token = null;
            $user->deleted_by = auth()->id();
            $user->save();
            $user->delete();
        });
    }

    public function customer(string $id)
    {
        $this->authorizeMenu('customer');
        $user = User::where('type', Role::TYPE_CUSTOMER)->find($id);
        if (!$user) {
            $this->fail('Customer tidak ditemukan.', 404);
        }

        $open = DB::table('services')->where('user_customer_id', $id)->whereIn('status', self::OPEN_STATUSES)->count();
        if ($open) {
            return $this->refuse("Customer masih punya {$open} pesanan yang belum selesai. Selesaikan atau batalkan pesanan itu dulu.");
        }

        DB::transaction(function () use ($user) {
            Machine::where('user_id', $user->id)->update(['deleted_by' => auth()->id()]);
            Machine::where('user_id', $user->id)->delete();
            DB::table('customer_activations')->where('user_id', $user->id)->whereNull('used_at')->delete();
            $this->retireUser($user);
        });

        return $this->success('Customer berhasil dihapus.', []);
    }

    public function user(string $id)
    {
        $this->authorizeMenu('userSetting');
        $user = User::where('type', '!=', Role::TYPE_CUSTOMER)->find($id);
        if (!$user) {
            $this->fail('Pengguna tidak ditemukan.', 404);
        }

        if ($user->id === auth()->id()) {
            return $this->refuse('Akun yang sedang dipakai tidak bisa dihapus.');
        }
        if ($user->type === Role::TYPE_SUPER_ADMIN && auth()->user()->type !== Role::TYPE_SUPER_ADMIN) {
            return $this->refuse('Hanya Super Admin yang bisa menghapus akun Super Admin.');
        }
        if ($user->type === Role::TYPE_SUPER_ADMIN
            && User::where('type', Role::TYPE_SUPER_ADMIN)->where('is_active', true)->count() <= 1) {
            return $this->refuse('Ini satu-satunya Super Admin aktif, jadi tidak bisa dihapus.');
        }

        $open = DB::table('services')->whereIn('status', self::OPEN_STATUSES)
            ->where(fn ($q) => $q->where('user_technician_id', $id)->orWhere('user_head_technician_id', $id))
            ->count();
        if ($open) {
            return $this->refuse("Pengguna ini masih menangani {$open} pekerjaan yang belum selesai. Pindahkan pekerjaannya ke teknisi lain dulu.");
        }

        $this->retireUser($user);

        return $this->success('Pengguna berhasil dihapus.', []);
    }

    public function branch(string $id)
    {
        $this->authorizeMenu('userSetting');
        $branch = Branch::find($id);
        if (!$branch) {
            $this->fail('Cabang tidak ditemukan.', 404);
        }

        $open = DB::table('services')->where('branch_id', $id)->whereIn('status', self::OPEN_STATUSES)->count();
        if ($open) {
            return $this->refuse("Cabang masih punya {$open} pesanan yang belum selesai. Pindahkan pesanan itu ke cabang lain dulu.");
        }

        DB::transaction(function () use ($branch) {
            // Users and cities no longer point to it; customers without a
            // branch are then handled by every admin (as before).
            DB::table('users_branches')->where('branch_id', $branch->id)->delete();
            DB::table('branch_city')->where('branch_id', $branch->id)->delete();
            $branch->is_active = false;
            $branch->deleted_by = auth()->id();
            $branch->save();
            $branch->delete();
        });

        return $this->success('Cabang berhasil dihapus.', []);
    }

    public function masterMachine(string $id)
    {
        $this->authorizeMenu('machine');
        $machine = MstMachine::find($id);
        if (!$machine) {
            $this->fail('Mesin tidak ditemukan.', 404);
        }

        // Customer machines of this type keep their link (and name); the type
        // just can no longer be picked for new machines.
        $machine->deleted_by = auth()->id();
        $machine->save();
        $machine->delete();

        return $this->success('Mesin berhasil dihapus.', []);
    }
}
