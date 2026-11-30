<?php

namespace App\Repositories;

use Prettus\Repository\Eloquent\BaseRepository;
use Prettus\Repository\Criteria\RequestCriteria;
use App\Repositories\MachineCategoryRepository;
use App\Entities\MachineCategory;
use App\Validators\MachineCategoryValidator;
use Illuminate\Support\Str;

/**
 * Class MachineCategoryRepositoryEloquent.
 *
 * @package namespace App\Repositories;
 */
class MachineCategoryRepositoryEloquent extends BaseRepository implements MachineCategoryRepository
{
    /**
     * Specify Model class name
     *
     * @return string
     */
    public function model()
    {
        return MachineCategory::class;
    }

    /**
    * Specify Validator class name
    *
    * @return mixed
    */
    public function validator()
    {

        return MachineCategoryValidator::class;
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
        $model = $this->model->orderBy('created_at', 'desc');

        if (!empty($data['search'])) {
            $model = $model->where(function ($model) use ($data) {
                $model->where('name', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%' . $data['search'] . '%');
            });
        }

        if (!empty($data['is_active'])) {
            $model = $model->where('is_active', $data['is_active'] == 'true');
        }

        $page = $data['page'] ?? 1;
        $size = $data['size'] ?? null;

        return $model->paginate($size, ['*'], 'page', $page ?? 1);
    }

    public function create($data)
    {
        $item = $this->model->create([
            'id' => Str::uuid(),
            'name' => $data['name'],
            'is_active' => $data['is_active']
        ]);

        return $item;
    }

    public function update ($data, $id)
    {
        $item = $this->model->find($id);

        $item->update([
            'name' => $data['name'],
            'is_active' => $data['is_active']
        ]);

        return $item;
    }
}
