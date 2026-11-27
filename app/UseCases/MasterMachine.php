<?php

namespace App\UseCases;

use App\Repositories\MasterMachineRepository;
use Exception;

class MasterMachine
{
    public MasterMachineRepository $repo;

    public function __construct(MasterMachineRepository $repo)
    {
        $this->repo = $repo;
    }

    public function index($request)
    {
        return $this->repo->index($request);
    }

    public function create($data)
    {
        return $this->repo->create($data);
    }

    public function update($data, $id)
    {
        return $this->repo->update($data, $id);
    }

    public function find($id)
    {
        return $this->repo->with('machineCategory')->find($id);
    }

    public function delete($id)
    {
        return $this->repo->delete($id);
    }
}
