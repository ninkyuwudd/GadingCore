<?php

namespace App\UseCases;

use App\Repositories\PermissionRepository;

class Permission
{
    public PermissionRepository $permissionRepo;

    public function __construct(PermissionRepository $permissionRepo)
    {
        $this->permissionRepo = $permissionRepo;
    }

    public function groupByModule() {
        return $this->permissionRepo->groupByModule();
    }
}
