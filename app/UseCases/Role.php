<?php

namespace App\UseCases;

use App\Repositories\RoleRepository;

class Role
{
    public RoleRepository $roleRepo;

    public function __construct(RoleRepository $roleRepo)
    {
        $this->roleRepo = $roleRepo;
    }

    public function getList($request)
    {
        return $this->roleRepo->getList($request);
    }

    public function find(string $role_id)
    {
        return $this->roleRepo->find($role_id);
    }

    public function create(array $request)
    {
        return $this->roleRepo->createNew($request);
    }

    public function update(string $role_id, array $request)
    {
        return $this->roleRepo->update($request, $role_id);
    }
}
