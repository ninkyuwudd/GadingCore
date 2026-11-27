<?php

namespace App\Repositories;

use Prettus\Repository\Contracts\RepositoryInterface;
use App\Entities\Branch;

/**
 * Interface BranchRepository.
 *
 * @package namespace App\Repositories;
 */
interface BranchRepository extends RepositoryInterface
{
    //
    public function createNew(array $data): ?Branch;
}
