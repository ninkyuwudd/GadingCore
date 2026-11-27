<?php

namespace App\Repositories;

use Prettus\Repository\Contracts\RepositoryInterface;
use App\Entities\Module;
use Illuminate\Support\Collection;

/**
 * Interface ModuleRepository.
 *
 * @package namespace App\Repositories;
 */
interface ModuleRepository extends RepositoryInterface
{
    public function getModules(array $options = []): ?Collection;
}
