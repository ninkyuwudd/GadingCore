<?php

namespace App\Repositories;

use Prettus\Repository\Contracts\RepositoryInterface;
use App\Entities\User;

/**
 * Interface UserRepository.
 *
 * @package namespace App\Repositories;
 */
interface UserRepository extends RepositoryInterface
{
    public function getCustomerProfile(string $user_id): ?User;
    public function getCustomers(array $options = []);
    public function createCustomer(array $data): ?User;
    public function updateCustomerData(string $user_id, array $data): ?User;
    public function customerCompletingData(string $user_id, array $data): ?User;
    public function updateDeviceToken($user_id, $device_token, $platform = 'MOBILE');
}
