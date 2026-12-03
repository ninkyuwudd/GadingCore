<?php

namespace App\Repositories;

use Prettus\Repository\Eloquent\BaseRepository;
use Prettus\Repository\Criteria\RequestCriteria;
use App\Repositories\UserRepository;
use App\Entities\User;
use App\Validators\UserValidator;
use Illuminate\Support\Str;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use App\Constants\Role;

/**
 * Class UserRepositoryEloquent.
 *
 * @package namespace App\Repositories;
 */
class UserRepositoryEloquent extends BaseRepository implements UserRepository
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

        return UserValidator::class;
    }

    /**
     * Boot up the repository, pushing criteria
     */
    public function boot()
    {
        $this->pushCriteria(app(RequestCriteria::class));
    }

    public function getPaginated ($request)
    {
        $model = $this->model->with(['branches' => function($query) {
            $query->select('branches.id', 'branches.name');
        }, 'roles' => function($query) {
            $query->select('roles.id', 'roles.name', 'roles.name_alias');
        }, 'customer', 'profile'])
        ->orderBy('users.created_at', 'desc');

        if (!empty($request['keyword'])) {
            $model = $model->where('name', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%' . $request['keyword'] . '%');
        }
        if (isset($request['is_active'])) {
            $model = $model->where('is_active', (bool) $request['is_active']);
        }
        if (!empty($request['type'])) {
            $model = $model->where('type', $request['type']);

            if ($request['type'] === Role::TYPE_TECH) {
                $model = $model->has('technician');
            }
        }

        if (!empty($request['role_id'])) {
            $model = $model->whereHas('roles', function($query) use ($request) {
                $query->where('roles.id', $request['role_id']);
            });
        }

        if (!empty($request['branch_id'])) {
            $model = $model->whereHas('branches', function($query) use ($request) {
                $query->where('branches.id', $request['branch_id']);
            });
        }

        if (array_key_exists('branch_ids', $request)) {
            $model = $model->whereHas('branches', function($query) use ($request) {
                $query->whereIn('branches.id', $request['branch_ids']);
            });
        }

        if (!empty($request['order_by'])) {
            $model = $model->orderBy($request['order_by'], $request['order_type'] ?? 'asc');
        }

        $page = $request['page'] ?? 1;
        $size = $request['size'] ?? null;

        return $model->paginate($size, ['*'], 'page', $page ?? 1);
    }

    // get list of customers
    public function getCustomers(array $options = [])
    {
        return $this->model
            ->select('users.*', 'user_profiles.full_name', 'user_customers.company_name')
            ->join('user_profiles', 'users.id', '=', 'user_profiles.user_id')
            ->join('user_customers', 'users.id', '=', 'customers.user_id')
            ->where('type', 'CUSTOMER')->get();
    }

    public function getCustomerProfile(string $user_id): ?User
    {
        return $this->model->with(['profile', 'customer', 'branches', 'roles'])->find($user_id);
    }

    public function createFromAdmin(array $data) {
        try {
            $this->model->getConnection()->beginTransaction();

            // $data['type'] = 'ADMIN';

            $user = new $this->model;
            $user->id = Str::uuid();
            $user->name = $data['full_name'];
            $user->email = $data['email'];
            $user->password = bcrypt($data['password']);
            $user->is_default_password = true;
            $user->type = $data['type'];
            $user->mobile_number = $data['mobile_number'];
            $user->save();

            $user->profile()->create([
                'user_id' => $user->id,
                'full_name' => $data['full_name'],
            ]);

            if ($data['role_id']) {
                $user->roles()->attach($data['role_id']);
            }

            if ($data['branch_ids']) {
                $user->branches()->attach($data['branch_ids']);
            }

            if ($data['type'] == Role::TYPE_TECH || $data['type'] == Role::TYPE_HEAD_TECH) {
                $user->technician()->create([
                    'user_id' => $user->id,
                ]);
            }

            if ($user) {
                $user->markEmailAsVerified();
            }

            $this->model->getConnection()->commit();
            return $user;

        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }
    }

    public function createCustomer(array $data): ?User
    {
        // use transaction to rollback if any error
        $this->model->getConnection()->beginTransaction();
        try {
            $data['type'] = Role::TYPE_CUSTOMER;

            $user = new $this->model;
            $user->id = Str::uuid();
            $user->name = $data['full_name'];
            $user->email = $data['email'];
            $user->password = bcrypt($data['password']);
            $user->is_default_password = false;
            $user->type = $data['type'];
            $user->mobile_number = $data['mobile_number'];
            $user->save();

            // assign role with guard name
            $user->assignRole('customer');

            $user->profile()->create([
                'user_id' => $user->id,
                'full_name' => $data['full_name'],
            ]);

            $user->customer()->create([
                'user_id' => $user->id,
                'mobile_number' => $data['mobile_number'],
                'company_name' => $data['company_name'] ?? null
            ]);

            // event(new Registered($user));

            $this->model->getConnection()->commit();
            return $user;
        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }

    }

    public function updateFromAdmin(string $user_id, array $data): ?User
    {
        // db transaction
        $this->model->getConnection()->beginTransaction();

        try {
            $user = $this->model->with('technician')->find($user_id);

            if (!$user) {
                return null;
            }

            $user->update([
                'name' => $data['full_name'],
                'mobile_number' => $data['mobile_number'],
                'email' => $data['email'],
                'is_active' => (bool) $data['is_active'],
                'type' => $data['type']
            ]);


            $user->profile()->update([
                'user_id' => $user->id,
                'full_name' => $data['full_name'],
            ]);

            if ($data['role_id']) {
                $user->roles()->sync($data['role_id']);
            }

            if ($data['branch_ids']) {
                $user->branches()->sync($data['branch_ids']);
            }

            if ($data['type'] == Role::TYPE_TECH || $data['type'] == Role::TYPE_HEAD_TECH) {
                if ($user->technician === null) {
                    $user->technician()->create([
                        'user_id' => $user->id,
                    ]);
                }
            }

            $this->model->getConnection()->commit();

            return $user->refresh(['roles', 'branches']);

        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }

    }

    public function updateCustomerData(string $user_id, array $data): ?User
    {
        $user = $this->model->find($user_id);

        if (!$user) {
            return null;
        }

        // use DB transaction
        try {
            $this->model->getConnection()->beginTransaction();

            $user->profile()->upsert([
                'full_name' => $data['name'],
                'address_province' => $data['address_province'],
                'address_detail' => $data['address_detail'],
            ]);
            $user->customer()->upsert([
                'company_name' => $data['company_name'] ?? null,
                'geo_latitude' => $data['geo_latitude'],
                'geo_longitude' => $data['geo_longitude'],
                'geo_url' => $data['geo_url'],
                'is_completed' => true
            ]);

            $this->model->getConnection()->commit();

            return $user->refresh(['profile', 'customer']);

        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }
    }

    public function customerCompletingData(string $user_id, array $data): ?User
    {
        $user = $this->model->with(['profile', 'customer', 'branches'])->find($user_id);

        if (!$user) {
            return null;
        }

        // using DB Transaction
        try {
            $this->model->getConnection()->beginTransaction();

            // filter user data
            if (isset($data['full_name'])) {
                $data['name'] = $data['full_name'];
            }
            $data = collect($data)->filter(function($value, $key) {
                return !empty($value);
            })->toArray();

            $user->fill($data);
            $user->save();

            $profile = $user->profile;
            $profile->fill($data);
            $profile->save();

            $customer = $user->customer;
            $customer->fill($data);
            $customer->is_completed = true;
            $customer->save();

            if (isset($data['branch_id'])) {
                $user->branches()->sync($data['branch_id']);
            }

            $this->model->getConnection()->commit();

            return $user->refresh(['profile', 'customer', 'branches']);

        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }
    }

    public function adminUpdateProfile(string $user_id, array $data): ?User
    {
        $user = $this->model->find($user_id);

        if (!$user) {
            return null;
        }

        // using DB Transaction
        try {
            $this->model->getConnection()->beginTransaction();

            $user->name = $data['full_name'];
            $user->email = $data['email'];
            $user->mobile_number = $data['mobile_number'];
            $user->save();

            $profile = $user->profile;
            $profile->full_name = $data['full_name'];
            if (!empty($data['image_path'])) {
                $profile->image_path = $data['image_path'] ?? $profile->image_path;
            }
            $profile->save();

            $this->model->getConnection()->commit();

            return $user->refresh('profile');

        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }
    }

    public function setAsVerified(string $user_id): ?User
    {
        $user = $this->model->find($user_id);
        if (!$user) {
            return null;
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
            $user->is_otp_verified = true;
            $user->save();
        }

        return $user;
    }

    public function simpleSearch(string $keyword, string $type, $branches = [], $is_active = true)
    {
        $query = $this->model->where(function ($query) use ($keyword) {
                $query->where('name', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%' . $keyword . '%')
                ->orWhere('email', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%' . $keyword . '%');
            })->where('type', $type)
            ->where('is_active', $is_active)
            ->select('id', 'name', 'email', 'is_active', 'type');

        if (!empty($branches)) {
            $query = $query->whereHas('branches', function($query) use ($branches) {
                $query->whereIn('branches.id', $branches);
            });
        }

        if ($type === Role::TYPE_TECH) {
            $query = $query->with('technician')->has('technician');
        }

        return $query->get();
    }

    public function updatePassword(string $user_id, string $password): ?User
    {
        $user = $this->model->find($user_id);
        if (!$user) {
            return null;
        }

        $user->password = bcrypt($password);
        $user->is_default_password = false;
        $user->save();

        return $user;
    }

    public function updateDeviceToken($user_id, $device_token, $platform = 'MOBILE') {
        $user = $this->model->find($user_id);
        if (!$user || $device_token === null || $device_token === "") {
            return null;
        }

        // Mobile app and web dashboard keep separate tokens so one login
        // does not stop push notifications on the other.
        if (strtoupper((string) $platform) === 'WEB') {
            $user->web_device_token = $device_token;
        } else {
            $user->device_token = $device_token;
        }
        $user->save();

        return $user;
    }

    public function findUserByBranchesAndType($branches, $type)
    {
        $branchIds = collect($branches)->filter()->values()->all();
        $query = $this->model->where('type', $type)->where('is_active', true)
            ->whereHas('branches', function ($query) use ($branchIds) {
                $query->whereIn('branches.id', $branchIds)->where('branches.is_active', true);
            });

        if ($type === Role::TYPE_TECH) {
            $query = $query->has('technician');
        }

        return $query->get();
    }

    public function findOne($id) {
        return $this->model->find($id);
    }
}
