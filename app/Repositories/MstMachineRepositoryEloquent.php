<?php

namespace App\Repositories;

use Prettus\Repository\Eloquent\BaseRepository;
use Prettus\Repository\Criteria\RequestCriteria;
use App\Repositories\MstMachineRepository;
use App\Entities\MstMachine;
use App\Validators\MstMachineValidator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Class MstMachineRepositoryEloquent.
 *
 * @package namespace App\Repositories;
 */
class MstMachineRepositoryEloquent extends BaseRepository implements MstMachineRepository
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

        return MstMachineValidator::class;
    }

    /**
     * Boot up the repository, pushing criteria
     */
    public function boot()
    {
        $this->pushCriteria(app(RequestCriteria::class));
    }

    public function search(int $limit, string $keyword = null): LengthAwarePaginator
    {
        $query = $this->model->select(['id', 'name', 'type', 'barcode_code' ]);
        if ($keyword !== null) {
            $query = $query->where('name', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%'.$keyword.'%');
            $query = $query->orWhere('type', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%'.$keyword.'%');
        }

        return $query->paginate($limit);
    }

}
