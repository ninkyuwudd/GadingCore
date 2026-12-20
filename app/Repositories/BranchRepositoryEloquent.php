<?php

namespace App\Repositories;

use Prettus\Repository\Eloquent\BaseRepository;
use Prettus\Repository\Criteria\RequestCriteria;
use App\Repositories\BranchRepository;
use App\Entities\Branch;
use App\Validators\BranchValidator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Class BranchRepositoryEloquent.
 *
 * @package namespace App\Repositories;
 */
class BranchRepositoryEloquent extends BaseRepository implements BranchRepository
{
    /**
     * Specify Model class name
     *
     * @return string
     */
    public function model()
    {
        return Branch::class;
    }



    /**
     * Boot up the repository, pushing criteria
     */
    public function boot()
    {
        $this->pushCriteria(app(RequestCriteria::class));
    }

    public function getList(array $data) {
        $model = $this->model;

        if (!empty($data['keyword'])) {
            $model = $model->where('name', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%' . $data['keyword'] . '%');
        }

        if (isset($data['is_active'])) {
            $model = $model->where('is_active', filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        $model = $model->orderBy('created_at', 'desc');

        $page = $data['page'] ?? 1;
        $size = $data['size'] ?? null;

        return $model->paginate($size, ['*'], 'page', $page ?? 1);
    }


    public function createNew(array $data): ?Branch
    {
        $this->model->getConnection()->beginTransaction();

        try {
            $branch = $this->model->create([
                'id' => Str::uuid(),
                'name' => $data['name'],
                'description' => $data['description'],
                'is_active' => $data['is_active'],
                'code' => $data['code'] ?? null,
            ]);

            if (count($data['city_ids']) > 0) {
                $branch->cities()->sync($data['city_ids']);
            }

            $this->model->getConnection()->commit();

            return $branch->refresh(['cities']);
        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }

    }

    public function updateWithCities(string $id, array $data): ?Branch
    {
        // database transaction
        $branch = $this->model->with('cities')->find($id);

        $this->model->getConnection()->beginTransaction();

        try {
            $branch->update(array_merge([
                'name' => $data['name'],
                'description' => $data['description'],
                'is_active' => $data['is_active'],
            ], !empty($data['code']) ? ['code' => $data['code']] : []));

            $branch->cities()->sync($data['city_ids']);

            $this->model->getConnection()->commit();

            return $branch->refresh(['cities']);
        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }

    }

    public function getByCityID(string $city_id)
    {
        return $this->model->where('is_active', true)->whereHas('cities', function ($query) use ($city_id) {
            $query->where('city_id', $city_id);
        })->get();
    }

    public function getByCityName(string $city_name)
    {
        return $this->model->where('is_active', true)->whereHas('cities', function ($query) use ($city_name) {
            $query->where('name', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%'.$city_name.'%');
        })->get();
    }

    public function getByCityNameExact(string $city_name)
    {
        return $this->model->where('is_active', true)->whereHas('cities', function ($query) use ($city_name) {
            $query->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($city_name))]);
        })->get();
    }

    public function GetWithCity(string $id = ''): Collection
    {
        $records = $this->model->select('branches.id', 'branches.name', 'cities.id as city_id', 'cities.name as city_name', 'cities.latitude', 'cities.longitude')
            ->join('branch_city', 'branches.id', '=', 'branch_city.branch_id')
            ->join('cities', 'cities.id', '=', 'branch_city.city_id')
            ->where('branches.is_active', true);

        if (!empty($id)) {
            $records = $records->where('branches.id', $id);
        }
        return $records->get();
    }
}
