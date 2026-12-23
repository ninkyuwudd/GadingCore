<?php

namespace App\Http\Controllers\Admin;

use App\Constants\Role;
use App\Entities\Machine;
use App\Entities\Service;
use App\Entities\User;
use App\Http\Controllers\Controller;
use App\Traits\ResponseAPI;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Admin management of a customer's machines, from the customer detail page.
 * Adding / editing / removing a machine here is part of maintaining the
 * customer's own data (a machine belongs to the customer). Removal is a soft
 * delete so bookings and service history that point to the unit keep working.
 */
class CustomerMachineController extends Controller
{
    use ResponseAPI;

    /**
     * Ensure the signed-in admin may manage this customer's machines, and
     * return the customer. Super Admin sees all; Admin must share a branch
     * with the customer (registered-in-branch or an existing service there).
     */
    private function authorizeCustomer(string $id): User
    {
        $viewer = auth()->user();
        abort_unless(in_array($viewer->type, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN], true), 403);
        $customer = User::with('branches')->where('type', Role::TYPE_CUSTOMER)->findOrFail($id);
        if ($viewer->type !== Role::TYPE_SUPER_ADMIN) {
            $branchIds = $viewer->branches->pluck('id')->all();
            $registered = $customer->branches->pluck('id')->intersect($branchIds)->isNotEmpty();
            $hasService = Service::where('user_customer_id', $id)->whereIn('branch_id', $branchIds)->exists();
            abort_unless($registered || $hasService, 403);
        }
        return $customer;
    }

    public function store(Request $request, string $id)
    {
        try {
            $this->authorizeCustomer($id);
            $data = $request->validate([
                'master_machine_id' => 'required|string|exists:mst_machines,id',
                'serial_number' => 'required|string',
                'purchased_date' => 'nullable|date',
            ]);

            $machine = Machine::create([
                'id' => (string) Str::uuid(),
                'user_id' => $id,
                'master_machine_id' => $data['master_machine_id'],
                'serial_number' => $data['serial_number'],
                'purchased_date' => $data['purchased_date'] ?? null,
            ]);

            return $this->success(trans('messages.data_created'), [
                'machine' => $machine->load('masterMachine'),
            ]);
        } catch (ValidationException $e) {
            $first = collect($e->errors())->flatten()->first() ?? trans('messages.validation_error');
            return $this->error($first, $e->errors(), 422);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function update(Request $request, string $id, string $machineId)
    {
        try {
            $this->authorizeCustomer($id);
            $data = $request->validate([
                'master_machine_id' => 'required|string|exists:mst_machines,id',
                'serial_number' => 'required|string',
                'purchased_date' => 'nullable|date',
            ]);

            $machine = Machine::query()->where('user_id', $id)->whereKey($machineId)->firstOrFail();
            $machine->update([
                'master_machine_id' => $data['master_machine_id'],
                'serial_number' => $data['serial_number'],
                'purchased_date' => $data['purchased_date'] ?? null,
            ]);

            return $this->success(trans('messages.data_updated'), [
                'machine' => $machine->load('masterMachine'),
            ]);
        } catch (ValidationException $e) {
            $first = collect($e->errors())->flatten()->first() ?? trans('messages.validation_error');
            return $this->error($first, $e->errors(), 422);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function destroy(string $id, string $machineId)
    {
        try {
            $this->authorizeCustomer($id);
            $machine = Machine::query()->where('user_id', $id)->whereKey($machineId)->firstOrFail();
            // Soft delete: history and bookings keep resolving the unit via withTrashed.
            $machine->delete();

            return $this->success(trans('messages.data_deleted'), []);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }
}
