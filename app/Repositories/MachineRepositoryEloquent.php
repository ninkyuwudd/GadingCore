<?php

namespace App\Repositories;

use Prettus\Repository\Eloquent\BaseRepository;
use Prettus\Repository\Criteria\RequestCriteria;
use App\Repositories\MachineRepository;
use App\Entities\Machine;
use App\Entities\MstMachine;
use App\Validators\MachineValidator;
use Illuminate\Support\Str;

/**
 * Class MachineRepositoryEloquent.
 *
 * @package namespace App\Repositories;
 */
class MachineRepositoryEloquent extends BaseRepository implements MachineRepository
{
    /**
     * Specify Model class name
     *
     * @return string
     */
    public function model()
    {
        return Machine::class;
    }

    /**
    * Specify Validator class name
    *
    * @return mixed
    */
    public function validator()
    {

        return MachineValidator::class;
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
        $model = $this->model->with('masterMachine.machineCategory');

        if (!empty($data['search'])) {
            $model = $model->where(function ($model) use ($data) {
                $model->where(function ($model) use ($data) {
                    $model->whereHas('masterMachine', function ($model) use ($data) {
                        $model->where('name', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%' . $data['search'] . '%')
                                ->orWhere('code', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%' . $data['search'] . '%');
                    });
                })->orWhere(function ($model) use ($data) {
                    $model->where('serial_number', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%' . $data['search'] . '%');
                });
            });
        }

        if (!empty($data['user_id'])) {
            $model = $model->where('user_id', $data['user_id']);
        }

        if (!empty($data['master_machine_id'])) {
            $model = $model->where('master_machine_id', $data['master_machine_id']);
        }

        $model = $model->orderBy('created_at', 'desc');

        $page = $data['page'] ?? 1;
        $size = $data['size'] ?? 10;

        return $model->paginate($size, ["*"], 'page', $page ?? 1);
    }

    public function create($data)
    {
        $item = $this->model->create([
            'id' => Str::uuid(),
            'serial_number' => $data['serial_number'],
            'purchased_date' => $data['purchased_date'],
            'master_machine_id' => $data['master_machine_id'],
            'user_id' => $data['user_id'],
        ]);

        return $item;
    }

    public function update ($data, $id)
    {
        $item = $this->model->find($id);

        $item->update([
            'serial_number' => $data['serial_number'],
            'purchased_date' => $data['purchased_date'],
            'master_machine_id' => $data['master_machine_id'],
        ]);

        return $item;
    }

    public function simpleSearch(string $user_id, string $keyword)
    {
        $model = $this->model->with(['user' => function($query) {
            $query->select('users.id', 'users.name');
        }])->orderBy('machines.updated_at', 'desc');

        if (!empty($keyword)) {
            $model = $model->where(function ($query) use ($keyword) {
                $query->where('machines.name', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%' . $keyword . '%')
                    ->orWhere('machines.serial_number', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%' . $keyword . '%');
            });
        }
        if (!empty($user_id)) {
            $model = $model->where('user_id', $user_id);
        }
        $model = $model->select('machines.id', 'machines.name', 'machines.user_id', 'machines.type', 'machines.serial_number', 'machines.purchased_date', 'machines.image_path');

        return $model->get();
    }
}
