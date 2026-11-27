<?php

namespace App\Repositories;

use Prettus\Repository\Contracts\RepositoryInterface;

/**
 * Interface UserRepository.
 *
 * @package namespace App\Repositories;
 */
interface InboxRepository extends RepositoryInterface
{
    public function index($data);
    public function read($id, $userId);
    public function readAll($data);
}
