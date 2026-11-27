<?php

namespace App\Repositories;

use Prettus\Repository\Contracts\RepositoryInterface;

/**
 * Interface MachineRepository.
 *
 * @package namespace App\Repositories;
 */
interface MachineRepository extends RepositoryInterface
{
    public function index($data);
}
