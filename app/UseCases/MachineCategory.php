<?php

namespace App\UseCases;

use App\Repositories\MachineCategoryRepository;
use Exception;

class MachineCategory
{
    public MachineCategoryRepository $repo;

    public function __construct(MachineCategoryRepository $repo)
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
        return $this->repo->find($id);
    }

    public function delete($id)
    {
        return $this->repo->delete($id);
    }
}
