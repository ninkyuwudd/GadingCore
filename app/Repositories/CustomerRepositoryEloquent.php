<?php

namespace App\Repositories;

use App\Constants\Role;
use Prettus\Repository\Eloquent\BaseRepository;
use Prettus\Repository\Criteria\RequestCriteria;
use App\Repositories\CustomerRepository;
use App\Entities\User;
use App\Validators\CustomerValidator;
use Illuminate\Support\Str;
use App\Entities\UserCustomer;
use App\Entities\UserProfile;
use App\Entities\Machine;
use Illuminate\Support\Facades\DB;
use Exception;

/**
 * Class CustomerRepositoryEloquent.
 *
 * @package namespace App\Repositories;
 */
class CustomerRepositoryEloquent extends BaseRepository implements CustomerRepository
{
    /**
     * Specify Model class name
     *
     * @return string
     */
    public function model()
    {
        return User::class;
    }

    /**
    * Specify Validator class name
    *
    * @return mixed
    */
    public function validator()
    {

        return CustomerValidator::class;
    }


    /**
     * Boot up the repository, pushing criteria
     */
    public function boot()
    {
        $this->pushCriteria(app(RequestCriteria::class));
    }

    public function index($data)
    {
        $model = $this->model
            ->with('customer', 'profile')
            ->where('type', Role::TYPE_CUSTOMER)
            ->orderBy('created_at', 'desc');

        if (!empty($data['search'])) {
            $model = $model->where(function ($model) use ($data) {
                $model->where('name', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%' . $data['search'] . '%');
            });
        }

        $page = $data['page'] ?? 1;
        $size = $data['size'] ?? null;

        return $model->paginate($size, ['*'], 'page', $page ?? 1);
    }

    public function create($data)
    {
        DB::beginTransaction();
        try {
            $item = $this->model->create([
                'id' => Str::uuid(),
                'name' => $data['full_name'],
                'email' => $data['email'],
                'is_default_password' => true,
                'password' => bcrypt($data['password']),
                'type' => Role::TYPE_CUSTOMER,
                'mobile_number' => $data['mobile_number']
            ]);

            UserCustomer::create([
                'user_id' => $item->id,
                'company_name' => $data['company_name'],
                'is_completed' => true
            ]);

            UserProfile::create([
                'user_id' => $item->id,
                'full_name' => $data['full_name'],
                'address_detail' => $data['address_detail'] ?? null,
                'address_city' => $data['address_city'] ?? null,
                'address_district' => $data['address_district'] ?? null,
                'address_village' => $data['address_village'] ?? null,
                'address_province' => $data['address_province'] ?? null,
                'address_city_id' => $data['address_city_id'] ?? null,
                'address_province_id' => $data['address_province_id'] ?? null,
                'address_district_id' => $data['address_district_id'] ?? null,
                'address_village_id' => $data['address_village_id'] ?? null,
                'address_postal_code' => $data['address_postal_code'] ?? null,
            ]);

            $this->syncMachines($item, $data['machines'] ?? []);

            $item->assignRole('customer');

            $item->branches()->sync($data['branch_id']);

            DB::commit();

            return $item;
        } catch (Exception $e) {
            DB::rollBack();

            throw $e;
        }
    }

    public function update ($data, $id)
    {
        DB::beginTransaction();
        try {
            $item = $this->model->find($id);

            $item->update([
                'name' => $data['full_name'],
                'email' => $data['email'],
                'mobile_number' => $data['mobile_number']
            ]);

            $item->customer()->update([
                'company_name' => $data['company_name'],
            ]);

            $item->profile()->update([
                'full_name' => $data['full_name'],
                'address_detail' => $data['address_detail'] ?? null,
                'address_city' => $data['address_city'] ?? null,
                'address_district' => $data['address_district'] ?? null,
                'address_village' => $data['address_village'] ?? null,
                'address_province' => $data['address_province'] ?? null,
                'address_city_id' => $data['address_city_id'] ?? null,
                'address_province_id' => $data['address_province_id'] ?? null,
                'address_district_id' => $data['address_district_id'] ?? null,
                'address_village_id' => $data['address_village_id'] ?? null,
                'address_postal_code' => $data['address_postal_code'] ?? null,
            ]);

            // Only touch machines when the caller actually sent them. The
            // "Edit Profil" form omits machines, and machine add/edit/delete is
            // handled by its own endpoints, so a profile-only update must not
            // remove the customer's machines.
            if (array_key_exists('machines', $data)) {
                $this->syncMachines($item, $data['machines'], true);
            }

            if (!empty($data['branch_id'])) {
                $item->branches()->sync($data['branch_id']);
            }
            DB::commit();

            return $item;
        } catch (Exception $e) {
            DB::rollBack();

            throw $e;
        }
    }

    /**
     * Save the customer's machines from the admin form. Rows with an "id" are
     * updated in place (keeps their QR and service history); rows without one
     * are added. On update, machines left out of the form are removed unless
     * they already have services.
     */
    private function syncMachines($user, array $machines, bool $removeMissing = false): void
    {
        $keptIds = [];
        foreach ($machines as $row) {
            $values = [
                'master_machine_id' => $row['master_machine_id'] ?? null,
                'serial_number' => $row['serial_number'] ?? null,
                'purchased_date' => $row['purchased_date'] ?? null,
            ];
            $machine = !empty($row['id'])
                ? Machine::query()->where('user_id', $user->id)->whereKey($row['id'])->first()
                : null;
            if ($machine) {
                $machine->update($values);
            } else {
                $machine = Machine::create($values + ['id' => (string) Str::uuid(), 'user_id' => $user->id]);
            }
            $keptIds[] = $machine->id;
        }

        if ($removeMissing) {
            Machine::query()->where('user_id', $user->id)
                ->whereNotIn('id', $keptIds)
                ->whereDoesntHave('services')
                ->get()->each->delete();
        }
    }
}
