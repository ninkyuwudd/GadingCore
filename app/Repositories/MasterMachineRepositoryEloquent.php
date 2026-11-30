<?php

namespace App\Repositories;

use Prettus\Repository\Eloquent\BaseRepository;
use Prettus\Repository\Criteria\RequestCriteria;
use App\Repositories\MasterMachineRepository;
use App\Entities\MstMachine;
use App\Validators\MasterMachineValidator;
use Illuminate\Support\Str;

/**
 * Class MasterMachineRepositoryEloquent.
 *
 * @package namespace App\Repositories;
 */
class MasterMachineRepositoryEloquent extends BaseRepository implements MasterMachineRepository
{
    /**
     * Specify Model class name
     *
     * @return string
     */
    public function model()
    {
        return MstMachine::class;
    }

    /**
    * Specify Validator class name
    *
    * @return mixed
    */
    public function validator()
    {

        return MasterMachineValidator::class;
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
        $model = $this->model->with('machineCategory')->orderBy('created_at', 'desc');

        if (!empty($data['search'])) {
            $model = $model->where(function ($model) use ($data) {
                $model->where('name', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%' . $data['search'] . '%')
                    ->orWhere('code', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%' . $data['search'] . '%');
            });
        }

        if (!empty($data['machine_category_id'])) {
            $model = $model->where('machine_category_id', $data['machine_category_id']);
        }

        if (!empty($data['is_active'])) {
            $model = $model->where('is_active', strtolower($data['is_active']) == 'true');
        }

        $page = $data['page'] ?? 1;
        $size = $data['size'] ?? null;

        return $model->paginate($size, ['*'], 'page', $page ?? 1);
    }

    public function create($data)
    {
        $item = $this->model->create([
            'id' => Str::uuid(),
            'code' => $data['code'],
            'name' => $data['name'],
            'photo_img' => $data['photo_img'] ?? null,
            'barcode_img' => $data['barcode_img'] ?? null,
            'machine_category_id' => $data['machine_category_id'],
            'is_active' => $data['is_active'],
            'barcode_code' => $data['barcode_code'] ?? null
        ]);

        return $item;
    }

    public function update ($data, $id)
    {
        $item = $this->model->find($id);

        $item->update([
            'code' => $data['code'],
            'name' => $data['name'],
            'photo_img' => $data['photo_img'] ?? null,
            'barcode_img' => $data['barcode_img'] ?? null,
            'machine_category_id' => $data['machine_category_id'],
            'is_active' => $data['is_active'],
            'barcode_code' => $data['barcode_code'] ?? null
        ]);

        return $item;
    }
}
