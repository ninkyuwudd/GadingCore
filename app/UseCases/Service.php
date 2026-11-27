<?php

namespace App\UseCases;

use App\Repositories\ServiceRepository;
use App\Constants\Status;
use App\Repositories\MachineRepository;
use App\Repositories\CustomerRepository;

class Service
{
    public ServiceRepository $serviceRepo;
    public MachineRepository $machineRepo;
    public CustomerRepository $customerRepo;

    public function __construct(ServiceRepository $serviceRepo, MachineRepository $machineRepo, CustomerRepository $customerRepo)
    {
        $this->serviceRepo = $serviceRepo;
        $this->machineRepo = $machineRepo;
        $this->customerRepo = $customerRepo;
    }

    public function getPaginated(array $request)
    {
        return $this->serviceRepo->getPaginated($request);
    }

    public function getForExport(array $request)
    {
        return $this->serviceRepo->getForExport($request);
    }

    public function getActivityForExport(array $request)
    {
        return $this->serviceRepo->getActivityForExport($request);
    }

    public function find(string $service_id, $detail = false)
    {
        if ($detail) {
            return $this->serviceRepo->getDetail($service_id);
        } else {
            return $this->serviceRepo->find($service_id);
        }
    }

    public function customerBooking(array $request, $user_id) {
        // validate machine with user ID
        $machine = $this->machineRepo->find($request['machine_id']);

        if (empty($machine) || $machine->user_id != $request['user_customer_id']) {
            throw new \Exception('Machine not valid for this user');
        }

        return $this->serviceRepo->customerBooking($request, $user_id);
    }

    public function updateBooking(string $service_id, array $data, string $user_id) {
        return $this->serviceRepo->customerUpdateBooking($service_id, $data, $user_id);
    }

    public function updateDataByAdmin(string $service_id, array $data, string $user_id) {
        return $this->serviceRepo->updateDataByAdmin($service_id, $data, $user_id);
    }

    public function progressUpdate(int $status, string $service_id, string $user_id, array $request = null) {
        switch ($status) {
            case Status::REJECTED:
                return $this->serviceRepo->reject($service_id, $request, $user_id);
                break;
            case Status::ACCEPTED:
                return $this->serviceRepo->acceptBooking($service_id, $user_id);
                break;
            case Status::CANCELED:
                return $this->serviceRepo->cancel($service_id, $request, $user_id);
                break;
            case Status::ONGOING:
                if (empty($request['user_technician_id'])) {
                    throw new \Exception('User technician id is required');
                }
                return $this->serviceRepo->assignTechnician($service_id, $request, $user_id);
                break;
            case Status::PROCESSING:
                return $this->serviceRepo->processing($service_id, $request, $user_id);
                break;
            case Status::VALIDATING:
                return $this->serviceRepo->toApproval($service_id, $request, $user_id);
                break;
            case Status::FINISHED:
                return $this->serviceRepo->complete($service_id, $request, $user_id);
                break;
            default:
                break;
        }
    }

    public function create(array $data)
    {
        return $this->serviceRepo->createNew($data);
    }

    public function update(string $service_id, array $data)
    {
        return $this->serviceRepo->updateData($service_id, $data);
    }

    public function delete(string $service_id)
    {
        return $this->serviceRepo->delete($service_id);
    }

    public function updateList(string $service_id, array $data, string $user_id)
    {
        return $this->serviceRepo->updateList($service_id, $data, $user_id);
    }

    public function logGeoLocation(string $service_id, array $data)
    {
        return $this->serviceRepo->logGeoLocation($service_id, $data);
    }

    public function getLogs(string $service_id)
    {
        return $this->serviceRepo->getLogs($service_id);
    }

    public function checkEmailOrMobileNumberWithoutId($data, $id)
    {
        if (isset($data['customer']['email']) || isset($data['customer']['mobile_number'])) {
            $item = $this->customerRepo
            ->where(function ($query) use ($data) {
                $query->where(function ($query) use ($data) {
                    $query->when(isset($data['customer']['email']), function ($query) use ($data) {
                        $query->where('email', $data['customer']['email']);
                    });
                })->orWhere(function ($query) use ($data) {
                    $query->when(isset($data['customer']['mobile_number']), function ($query) use ($data) {
                        $query->where('mobile_number', $data['customer']['mobile_number']);
                    });
                });
            })
            ->where('id', '!=', $id)
            ->first();

            return $item !== null;
        }

        return false;
    }
}
