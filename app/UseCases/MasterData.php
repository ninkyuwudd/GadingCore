<?php

namespace App\UseCases;

use App\Entities\MstMachine;
use App\Repositories\CityRepository;
use App\Repositories\MstMachineRepository;

class MasterData
{
    public CityRepository $cityRepo;
    public MstMachineRepository $mstMachineRepo;

    const DEFAULT_LIMIT = 10;

    public function __construct(CityRepository $cityRepo, MstMachineRepository $mstMachineRepo)
    {
        $this->cityRepo = $cityRepo;
        $this->mstMachineRepo = $mstMachineRepo;
    }

    public function getCities($request) {
        $builder = $this->cityRepo;
        if (isset($request['keyword'])) {
            $builder = $builder->where('name', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%'.$request['keyword'].'%');
        }
        $page = $request['page'] ?? 1;
        $size = $request['size'] ?? self::DEFAULT_LIMIT;

        return $builder->simplePaginate($size, ['id', 'name', 'province_id'], 'page', $page ?? 1);
    }

    public function searchMstMachines($params) {
        $keyword = $params['keyword'] ?? null;
        $limit = (int) $params['limit'] ?? self::DEFAULT_LIMIT;

        return $this->mstMachineRepo->search($limit, $keyword);
    }

    public function findMstMachineByBarcode($barcode) {
        return $this->mstMachineRepo->where('barcode_code', $barcode)->first();
    }
}
