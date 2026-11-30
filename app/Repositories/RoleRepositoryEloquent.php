<?php

namespace App\Repositories;

use Prettus\Repository\Eloquent\BaseRepository;
use Prettus\Repository\Criteria\RequestCriteria;
use App\Repositories\RoleRepository;
use App\Entities\Role;
use Illuminate\Support\Str;

/**
 * Class RoleRepositoryEloquent.
 *
 * @package namespace App\Repositories;
 */
class RoleRepositoryEloquent extends BaseRepository implements RoleRepository
{
    /**
     * Specify Model class name
     *
     * @return string
     */
    public function model()
    {
        return Role::class;
    }

    /**
     * Boot up the repository, pushing criteria
     */
    public function boot()
    {
        $this->pushCriteria(app(RequestCriteria::class));
    }

    public function getList(array $request) {
        $model = $this->model;
        if (!empty($request['keyword'])) {
            $model = $model->where('name_alias', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%' . $request['keyword'] . '%');
        }
        if (isset($request['is_active'])) {
            $model = $model->where('is_active', $request['is_active']);
        }
        $model = $model->select(['id', 'name', 'name_alias', 'is_active', 'description'])->orderBy('created_at', 'desc');

        return $model->get();
    }

    public function createNew(array $request)
    {
        $request['name'] = Str::slug($request['name_alias']);
        $request['guard_name'] = 'api';

        $role = $this->model->create($request);

        return $role;
    }

    public function updateWithPermissions(int $role_id, array $request)
    {
        $role = $this->model->find($role_id);

        $this->model->getConnection()->beginTransaction();

        try {
            $role->update([
                'name_alias' => $request['name_alias'],
                'description' => $request['description'],
                'is_active' => $request['is_active'],
                'access_menus' => $request['access_menus'] ?? ''
            ]);
            // $role->permissions()->sync($request['permission_ids']);
            // $role->permissions;

            $this->model->getConnection()->commit();

            return $role->refresh(['permissions']);
        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }
    }

}
