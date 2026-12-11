<?php

namespace App\UseCases;

use App\Repositories\BranchRepository;

class Branch
{
    public BranchRepository $branchRepo;

    public function __construct(BranchRepository $branchRepo)
    {
        $this->branchRepo = $branchRepo;
    }

    public function getList($request)
    {
        return $this->branchRepo->getList($request);
    }

    public function find(string $branch_id)
    {
        return $this->branchRepo->with('cities')->find($branch_id);
    }

    public function create(array $data)
    {
        return $this->branchRepo->createNew($data);
    }

    public function update(string $branch_id, array $data)
    {
        return $this->branchRepo->updateWithCities($branch_id, $data);
    }

    public function getByCity($params)
    {
        $city_id = $params['city_id'] ?? null;
        $city = $params['city'] ?? null;

        $branches = [];
        if (!empty($city_id)) {
            $branches = $this->branchRepo->getByCityID($city_id);
        }
        if ((!$branches || $branches->isEmpty()) && !empty($city)) {
            $branches = !empty($params['coverage_only'])
                ? $this->branchRepo->getByCityNameExact($city)
                : $this->branchRepo->getByCityName($city);
        }

        if ((empty($branches) || $branches->isEmpty()) && empty($params['coverage_only'])) {
            $branches = $this->branchRepo->findWhere(['is_active' => true]);
        }

        return $branches;
    }

}
