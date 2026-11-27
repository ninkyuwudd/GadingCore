<?php

namespace App\UseCases;

use App\Repositories\ModuleRepository;

class Module
{
    public ModuleRepository $moduleRepo;

    public function __construct(ModuleRepository $moduleRepo)
    {
        $this->moduleRepo = $moduleRepo;
    }

    public function getList()
    {
        return $this->moduleRepo->with('permissions')->get();
    }

    public function find(string $module_id)
    {
        return $this->moduleRepo->with('permissions')->find($module_id);
    }

    public function create(array $data)
    {
        return $this->moduleRepo->createNew($data);
    }

    public function update(string $module_id, array $data)
    {
        return $this->moduleRepo->update($data, $module_id);
    }
}
