<?php

namespace App\Repositories;

use App\Entities\Service;
use Prettus\Repository\Contracts\RepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;
/**
 * Interface ServiceRepository.
 *
 * @package namespace App\Repositories;
 */
interface ServiceRepository extends RepositoryInterface
{
    // get method from App\Repositories\ServiceRepositoryEloquent
    public function getPaginated(array $request) : LengthAwarePaginator;
    public function getDetail(string $id) : ?Service;
    public function createNew(array $request) : Service;
    public function updateDataByAdmin(string $service_id, array $data, string $user_id) : ?Service;
    public function customerBooking(array $request, string $user_id) : ?Service;
    public function updateList(string $service_id, array $data, string $user_id): ?Service;
    public function logGeoLocation(string $service_id, array $data): ?Service;
    public function updateStatus(string $service_id, int $status, string $user_id): ?Service;
    public function acceptBooking(string $service_id, string $user_id): ?Service;
    public function assignTechnician(string $service_id, array $data, string $user_id): ?Service;
    public function processing(string $service_id, array $data, string $user_id): ?Service;
    public function toApproval(string $service_id, array $data, string $user_id): ?Service;
    public function complete(string $service_id, array $data, string $user_id): ?Service;
    public function reject(string $service_id, array $data, string $user_id): ?Service;
    public function cancel(string $service_id, array $data, string $user_id): ?Service;
}
