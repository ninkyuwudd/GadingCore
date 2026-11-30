<?php

namespace App\UseCases;

use App\Repositories\ServiceRepository;
use App\Constants\Status;
use App\Entities\City;
use App\Repositories\CityRepository;
use App\Repositories\MachineRepository;
use App\Repositories\BranchRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class Analytics
{
    public ServiceRepository $serviceRepo;
    public MachineRepository $machineRepo;
    public CityRepository $cityRepo;
    public BranchRepository $branchRepo;

    public function __construct(
        ServiceRepository $serviceRepo,
        MachineRepository $machineRepo,
        CityRepository $cityRepo,
        BranchRepository $branchRepo
    )
    {
        $this->serviceRepo = $serviceRepo;
        $this->machineRepo = $machineRepo;
        $this->cityRepo = $cityRepo;
        $this->branchRepo = $branchRepo;
    }

    public function analytics(array $params) {
        // Get required data
        // get city data by branch
        // Get branches with city
        $branch_id = $params['branch_id'] ?? '';
        $branches = $this->branchRepo->GetWithCity($branch_id);
        if (array_key_exists('allowed_branch_ids', $params)) {
            $branches = $branches->whereIn('id', $params['allowed_branch_ids']);
        }
        $branches = $branches->keyBy('id')->toArray();

        // get all services by params
        $services = $this->serviceRepo->getForAnalytics($params);

        // extract service id
        $service_ids = $services->pluck('id')->toArray();
        // get rating by service ids
        $ratings = $this->serviceRepo->getRatingByServiceIds($service_ids);
        // get service cost by service ids
        $costs = $this->serviceRepo->getCostByServiceIds($service_ids);

        // service distribution through branches
        $distribution = $services->groupBy('branch_id')->map(function($branch) {
            return $branch->count();
        });
        foreach ($branches as &$branch) {
            $branch['service_count'] = $distribution[$branch['id']] ?? 0;
        }

        // dd($services);

        // total cost of services
        $total_cost = $costs->sum('total_cost');

        // average assign time
        $duration_in_seconds = array();
        foreach ($services as $service) {
            if (!empty($service->assign_datetime) && !empty($service->approved_datetime)) {
                array_push($duration_in_seconds, \Carbon\Carbon::parse($service->approved_datetime)->diffInSeconds($service->assign_datetime, false));
            }
        }
        $avg_assign_time = '00:00:00';
        if (count($duration_in_seconds) > 0) {
            $avg_assign_seconds = array_sum($duration_in_seconds) / count($duration_in_seconds);
            $avg_assign_time = \secondsToTime($avg_assign_seconds);
        }

        // average complete time
        $duration_in_seconds = array();
        foreach ($services as $service) {
            if (!empty($service->finish_datetime) && !empty($service->start_datetime)) {
                array_push($duration_in_seconds, \Carbon\Carbon::parse($service->start_datetime)->diffInSeconds($service->finish_datetime, false));
            }
        }
        $avg_completion_time = '00:00:00';
        if (count($duration_in_seconds) > 0) {
            $avg_completion_seconds = array_sum($duration_in_seconds) / count($duration_in_seconds);
            $avg_completion_time = \secondsToTime($avg_completion_seconds);
        }

        // average approved datetime
        $duration_in_seconds = array();
        foreach ($services as $service) {
            if (!empty($service->approved_datetime) && !empty($service->created_at)) {
                array_push($duration_in_seconds, \Carbon\Carbon::parse($service->created_at)->diffInSeconds($service->approved_datetime, false));
            }
        }
        $avg_approve_time = '00:00:00';
        if (count($duration_in_seconds) > 0) {
            $avg_approve_seconds = array_sum($duration_in_seconds) / count($duration_in_seconds);
            $avg_approve_time = \secondsToTime($avg_approve_seconds);
        }

        // average rating
        $avg_rating = $ratings->avg('rating');

        // total unique customers
        $total_customers = $services->pluck('user_customer_id')->filter()->unique()->count();
        // total services grouped by days
        $services_by_days = $services->groupBy('created_date')->map(function($service) {
            return array(
                'date' => $service->first()->created_date,
                'count' => $service->count(),
            );
        });
        // count service by machine_type
        $services_by_machine = $services->groupBy('machine_type')->map(function($service) {
            return array(
                'machine_type' => $service->first()->machine_type,
                'count' => $service->count(),
            );
        });
        // simplify services data
        $booking_services = array();

        foreach ($services as $s) {
            $booking_services[] = [
                'id' => $s->id,
                'booking_code' => $s->booking_code,
                'customer_name' => $s->user_customer_name,
                'machine_name' => $s->machine_name,
                'master_machine_name' => $s->master_machine_name,
                'status' => $s->status,
                'status_label' => Status::$labels[$s->status] ?? 'undefined',
            ];
        }
        // count by status of services
        $services_by_status = $services->groupBy('status')->map(function($service) {
            return array(
                'count' => $service->count(),
                'status' => $service->first()->status,
                'status_label' => Status::$labels[$service->first()->status] ?? 'undefined',
            );
        });

        // convert array object to array
        $branches = \array_values($branches);
        $services_by_days = \array_values($services_by_days->toArray());
        $services_by_machine = \array_values($services_by_machine->toArray());
        $services_by_status = \array_values($services_by_status->toArray());

        return \compact(
            'branches',
            'avg_assign_time',
            'avg_completion_time',
            'avg_approve_time',
            'avg_rating',
            'total_cost',
            'total_customers',
            'services_by_days',
            'services_by_machine',
            'booking_services',
            'services_by_status'
        );
    }

}
