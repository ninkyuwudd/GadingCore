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

            if (!empty($data['machines'])) {
                foreach ($data['machines'] as $machineItem) {
                    Machine::create([
                        'id' => Str::uuid(),
                        'serial_number' => $item['serial_number'],
                        'purchased_date' => $item['purchased_date'],
                        'user_id' => $item->id,
                        'master_machine_id' => $machineItem['master_machine_id']
                    ]);
                }
            }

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

            $item->machines()->delete();

            if (!empty($data['machines'])) {
                foreach ($data['machines'] as $machineItem) {
                    Machine::create([
                        'id' => Str::uuid(),
                        'serial_number' => $item['serial_number'],
                        'purchased_date' => $item['purchased_date'],
                        'user_id' => $item->id,
                        'master_machine_id' => $machineItem['master_machine_id']
                    ]);
                }
            }

            $item->branches()->sync($data['branch_id']);
            DB::commit();

            return $item;
        } catch (Exception $e) {
            DB::rollBack();

            throw $e;
        }
    }
}
