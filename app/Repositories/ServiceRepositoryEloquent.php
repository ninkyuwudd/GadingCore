<?php

namespace App\Repositories;

use Prettus\Repository\Eloquent\BaseRepository;
use Prettus\Repository\Criteria\RequestCriteria;
use App\Repositories\ServiceRepository;
use App\Entities\Service;
use App\Validators\ServiceValidator;
use Illuminate\Support\Str;
use App\Constants\Status;
use App\Constants\Service as ServiceConstant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use App\Entities\Machine;
use App\Entities\ServiceCancel;
use App\Entities\ServiceProgress;
use App\UseCases\Notification;

/**
 * Class ServiceRepositoryEloquent.
 *
 * @package namespace App\Repositories;
 */
class ServiceRepositoryEloquent extends BaseRepository implements ServiceRepository
{
    /**
     * Specify Model class name
     *
     * @return string
     */
    public function model()
    {
        return Service::class;
    }

    /**
     * Specify Validator class name
     *
     * @return mixed
     */
    public function validator()
    {

        return ServiceValidator::class;
    }


    /**
     * Boot up the repository, pushing criteria
     */
    public function boot()
    {
        $this->pushCriteria(app(RequestCriteria::class));
    }

    public function getPaginated(array $data): LengthAwarePaginator
    {
        $model = $this->buildListQuery($data);
        $page = $data['page'] ?? 1;
        $size = $data['size'] ?? null;

        return $model->paginate($size, ['*'], 'page', $page ?? 1);
    }

    public function getForExport(array $data): Collection
    {
        return $this->buildListQuery($data)->with(['logs', 'customer' => function ($query) {
            $query->with(['branches', 'customer']);
        }])->get();
    }

    public function getActivityForExport(array $data): Collection
    {
        $serviceIds = $this->buildListQuery($data)->select('services.id')->reorder();
        $logs = \App\Entities\ServiceLog::query()
            ->whereIn('service_id', $serviceIds)
            ->with(['user', 'service.branch', 'service.customer.branches', 'service.machine.masterMachine', 'service.technician'])
            ->orderBy('timestamp')->orderBy('id');
        if (!empty($data['activity_from'])) $logs->where('timestamp', '>=', $data['activity_from'] . ' 00:00:00');
        if (!empty($data['activity_to'])) $logs->where('timestamp', '<', \Carbon\Carbon::parse($data['activity_to'])->addDay()->startOfDay());
        return $logs->get();
    }

    private function buildListQuery(array $data)
    {
        $model = $this->model->with(['branch', 'machine', 'customer' => function ($query) {
            $query->select(
                    'users.id',
                    'users.name',
                    'users.email',
                    'users.mobile_number',
                    'b.name AS branch_name',
                    'uc.company_name',
                    'up.address_province_id',
                    'up.address_city_id',
                    'up.address_district_id',
                    'up.address_village_id',
                    'up.address_detail',
                    'up.address_village',
                    'up.address_district',
                    'up.address_city',
                    'up.address_province',
                    'up.address_postal_code',
                )
                ->join('users_branches AS ub', 'ub.user_id', '=', 'users.id', 'left')
                ->join('branches AS b', 'b.id', '=', 'ub.branch_id', 'left')
                ->join('user_customers AS uc', 'uc.user_id', '=', 'users.id')
                ->join('user_profiles AS up', 'up.user_id', '=', 'users.id');
        }, 'detail', 'technician' => function ($query) {
            $query->select('users.id', 'users.name', 'b.name AS branch_name')
             ->join('users_branches AS ub', 'ub.user_id', '=', 'users.id', 'left')
             ->join('branches AS b', 'b.id', '=', 'ub.branch_id', 'left');
        },
        'machine.masterMachine.machineCategory',
        'approvedByUser', 'assignedByUser'])
        ->orderBy('created_at', 'desc');

        if (!empty($data['booking_code'])) {
            $model = $model->where('booking_code', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%' . $data['booking_code'] . '%');
        }

        if (!empty($data['user_customer_id'])) {
            $model = $model->where('user_customer_id', $data['user_customer_id']);
        }

        if (!empty($data['machine_id'])) {
            $model->where('services.machine_id', $data['machine_id']);
        }

        if (!empty($data['user_technician_id'])) {
            $model = $model->where('user_technician_id', $data['user_technician_id']);
        }

        // filter by range of booking_datetime
        if (!empty($data['from_booking_date']) && !empty($data['to_booking_date'])) {
            $from_booking_datetime = $data['from_booking_date'] . ' 00:00:00';
            $to_booking_datetime = $data['to_booking_date'] . ' 23:59:59';
            $model = $model->whereBetween('booking_datetime', [  $from_booking_datetime , $to_booking_datetime ]);
        }
        if (!empty($data['from_created_date'])) $model->where('services.created_at', '>=', $data['from_created_date'] . ' 00:00:00');
        if (!empty($data['to_created_date'])) $model->where('services.created_at', '<', \Carbon\Carbon::parse($data['to_created_date'])->addDay()->startOfDay());

        // filtering with customer name
        if (!empty($data['customer_name'])) {
            $model = $model->whereHas('customer', function ($query) use ($data) {
                $query->where('name', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%' . $data['customer_name'] . '%');
            });
        }

        // filtering with technician name
        if (!empty($data['technician_name'])) {
            $model = $model->whereHas('technician', function ($query) use ($data) {
                $query->where('name', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%' . $data['technician_name'] . '%');
            });
        }

        if (!empty($data['service_type'])) {
            $model->where('service_type', $data['service_type']);
        }
        if (!empty($data['branch_unknown'])) $model->whereNull('services.branch_id');

        $model = $model->whereNotIn('status', $data['status_filtered'] ?? []);
        if (isset($data['status']) && Status::getKey($data['status'])) {
            $statuses = array_keys(Status::$labels, $data['status'], true);
            $model = $model->whereIn('status', $statuses);
        }

        if (array_key_exists('branches', $data)) {
            $model = $model->where(function ($query) use ($data) {
                $query->whereIn('services.branch_id', $data['branches']);
                // Pending requests have not yet been assigned; route them to
                // admins linked to the customer without inventing a WO branch.
                if (!empty($data['include_unassigned_pending'])) {
                    $query->orWhere(function ($q) use ($data) {
                        $q->whereNull('services.branch_id')->where('services.status', Status::PENDING)
                          ->where(function ($q) use ($data) {
                              $q->whereHas('customer.branches', fn ($b) => $b->whereIn('branches.id', $data['branches']))
                                // Customer chose no branch (none in their city):
                                // every branch admin sees the request.
                                ->orWhereDoesntHave('customer.branches');
                          });
                    });
                }
            });
        }

        // Reports: branch A–Z (no branch last), then oldest first.
        if (($data['sort'] ?? null) === 'branch_time') {
            $model = $model->reorder()
                ->orderByRaw('(SELECT LOWER(b_sort.name) FROM branches AS b_sort WHERE b_sort.id = services.branch_id) ASC NULLS LAST')
                ->orderBy('services.created_at')->orderBy('services.id');
        }

        return $model;
    }

    public function getDetail(string $id): ?Service
    {
        $service = $this->model->with(['branch', 'detail', 'list', 'reviews', 'customer' => function ($query) {
            $query->select(['users.id', 'users.name', 'users.email', 'users.mobile_number',
                    'up.address_province_id', 'up.address_city_id', 'up.address_district_id', 'up.address_village_id',
                    'up.address_detail', 'up.address_village', 'up.address_district', 'up.address_city',
                    'up.address_province', 'up.address_postal_code', 'uc.company_name' ])
                ->join('user_customers AS uc', 'uc.user_id', '=', 'users.id')
                ->join('user_profiles AS up', 'up.user_id', '=', 'users.id');
        }, 'machine.masterMachine.machineCategory', 'technician' => function($query) {
            $query->join('user_technicians AS ut', 'users.id', '=', 'ut.user_id')
                ->select('users.id', 'users.name', 'users.mobile_number', 'users.email', 'ut.location', 'ut.geo_latitude', 'ut.geo_longitude');
        }, 'approvedByUser' => function($query) {
            $query->select('id', 'name', 'mobile_number');
        }, 'assignedByUser' => function($query) {
            $query->select('id', 'name', 'mobile_number');
        }, 'logs' => function($query) {
            $query->with(['user' => function($query) {
                    $query->select('id', 'name');
                }])->orderBy('timestamp', 'asc');
        }, 'cancel', 'reject'])->find($id);

        if (empty($service)) {
            return null;
        }

        $service->status_photos = $service->statusPhotos();

        if ($service->customer) {
            $service->customer->branches;
            $service->customer->detail = $service->customer->customer()->first();
        }

        $log_data = array(
            'booking_code' => $service->booking_code,
            'customer_name' => $service->customer->name,
            'technician_name' => $service->technician->name ?? null,
            'approved_by' => $service->approvedByUser->name ?? null,
            'assigned_by' => $service->assignedByUser->name ?? null,
        );
        $service->status_logs = $this->statusLogs($service->logs, $log_data);
        unset($service->logs);

        if ($service->technician) {
            if ($service->detail) {
                $service->technician->arrive_datetime = $service->detail->tech_arrive_datetime;
            }
            $process_status = Status::$labels[Status::PROCESSING];
            if (isset($service->status_photos[$process_status])) {
                $service->technician->processing_photos = $service->status_photos[$process_status];
            }
        }

        return $service;
    }

    public function createNew(array $data): Service
    {
        $service = $this->model->create($data);

        return $service;
    }

    public function updateDataByAdmin(string $service_id, array $data, $user_id): ?Service
    {
        $service = $this->model->with(['detail', 'customer'])->find($service_id);
        // $service->update($data);

        // using db transaction
        $this->model->getConnection()->beginTransaction();

        try {
            $updateData = collect($data);
            if ($updateData->has(['service_type'])) {
                $service->update($updateData->only(['service_type'])->toArray());
            }

            // Update service detail
            $detail = $service->detail()->first();
            $detail->fill($data);
            $detail->updated_by = $user_id;
            $detail->save();

            // Update customer data
            if (isset($data['customer'])) {
                $customer_data = array_filter($data['customer'], function ($value) {
                    return !empty($value);
                });
                $user = $service->customer()->first();
                $profile = $user->profile()->first();
                $customer = $user->customer()->first();
                $user->fill($customer_data);
                $user->save();
                $profile->fill($customer_data);
                $profile->save();
                $customer->fill($customer_data);
                $customer->save();
            }

            // Update machine data
            if (isset($data['machine'])) {
                $machine_data = array_filter($data['machine'], function ($value) {
                    return !empty($value);
                });

                $machine_id = isset($machine_data['machine_id']) ? $machine_data['machine_id'] : $service->machine_id;

                $service->update([
                    'machine_id' =>  $machine_id
                ]);

                Machine::where('id', $machine_id)->update(collect($machine_data)->except('machine_id')->toArray());
            }

            $this->model->getConnection()->commit();

            return $service;

        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }
    }

    public function customerBooking(array $data, string $user_id): ?Service
    {
        // using DB transaction
        $this->model->getConnection()->beginTransaction();
        try {
            // Order number <branch code>-<YYMM><no>, from the customer's branch.
            $customer = \App\Entities\User::with('branches')->find($data['user_customer_id']);
            $branch = $customer?->branches->first();
            $booking_code = $branch ? \App\Support\BookingCode::next($branch) : $this->generateBookingCode();

            $booking_datetime = $data['booking_date'] . ' ' . $data['booking_time'];

            $id = Str::uuid();

            $service = $this->model->create([
                'id' => $id,
                'booking_code' => $booking_code,
                'machine_id' => $data['machine_id'],
                'booking_datetime' => $booking_datetime,
                'user_customer_id' => $data['user_customer_id'],
                'status' => Status::PENDING,
                'service_type' => $data['service_type']
            ]);

            $service->detail()->create([
                'id' => Str::uuid(),
                'location' => $data['location'] ?? null,
                'problem' => $data['problem'] ?? null,
                'created_by' => $user_id,
            ]);

            if (isset($data['photos']) && is_array($data['photos'])) {
                $photos = array_map(function ($photo) use ($id) {
                    return [
                        'id' => Str::uuid(),
                        'service_status' => Status::PENDING,
                        'image_path' => $photo,
                    ];
                }, $data['photos']);

                $service->photos()->createMany($photos);
            }

            // record service log
            $service->logs()->create([
                'id' => Str::uuid(),
                'timestamp' => now(),
                'service_status' => Status::PENDING,
                'user_id' => $user_id,
            ]);

            $this->model->getConnection()->commit();

            return $service;
        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }
    }

    public function customerUpdateBooking($service_id, $data, $user_id): ?Service
    {
        $service = $this->model->find($service_id);

        $this->model->getConnection()->beginTransaction();
        try {
            $service->booking_datetime = $data['booking_date'] . ' ' . $data['booking_time'];
            $service->service_type = $data['service_type'];
            $service->save();

            $detail = $service->detail()->first();
            $detail->location = $data['location'] ?? null;
            $detail->problem = $data['problem'] ?? null;
            $detail->updated_by = $user_id;
            $detail->save();

            if (isset($data['photos']) && is_array($data['photos'])) {
                $service->photos()->delete();

                $photos = array_map(function ($photo) {
                    return [
                        'id' => Str::uuid(),
                        'service_status' => Status::PENDING,
                        'image_path' => $photo,
                    ];
                }, $data['photos']);

                $service->photos()->createMany($photos);
            }

            $service->logs()->create([
                'id' => Str::uuid(),
                'timestamp' => now(),
                'service_status' => $service->status,
                'user_id' => $user_id,
            ]);

            $this->model->getConnection()->commit();

            return $service;
        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }
    }

    public function updateList(string $service_id, array $data, string $user_id): ?Service
    {
        $service = $this->model->with(['list'])->find($service_id);

        $this->model->getConnection()->beginTransaction();
        try {
            $service->service_cost = $data['service_cost'];

            $list = array_map(function ($list) {
                $total_cost = $list['cost'] * $list['amount'];
                $type = ServiceConstant::getKey($list['type']) ?? 1;
                return [
                    'id' => isset($list['id']) ? $list['id'] : Str::uuid(),
                    'sparepart_name' => $list['sparepart_name'],
                    'cost' => $list['cost'],
                    'amount' => $list['amount'],
                    'type' => $type,
                    'total_cost' => $total_cost,
                ];
            }, $data['list']);
            $service->list()->delete();
            $service->list()->createMany($list);

            $detail = $service->detail()->first();
            $detail->updated_by = $user_id;
            $detail->save();

            // calculate cost
            $total_cost = 0;
            foreach ($data['list'] as $list) {
                $total_cost += $list['cost'] * $list['amount'];
            }
            $service->total_cost = $total_cost;
            $service->save();

            $this->model->getConnection()->commit();

            return $service->refresh(['list']);
        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }
    }

    public function logGeoLocation(string $service_id, array $data): ?Service
    {
        return DB::transaction(function () use ($service_id, $data) {
        $service = $this->model->with(['geoLocationLogs'])->findOrFail($service_id);
        $service->geoLocationLogs()->create([
            'id' => Str::uuid(),
            'user_id' => $data['user_id'], // 'user_id' => 'user_technician_id
            'location' => $data['location'],
            'geo_latitude' => $data['geo_latitude'],
            'geo_longitude' => $data['geo_longitude'],
            'accuracy_meters' => $data['accuracy_meters'] ?? null,
            'recorded_at' => now()->format('Y-m-d H:i:s.u'),
            'service_status' => $service->status,
        ]);

        $user = $service->technician()->first();
        $technician = $user->technician()->first();
        $technician->location = $data['location'];
        $technician->geo_longitude = $data['geo_longitude'];
        $technician->geo_latitude = $data['geo_latitude'];
        $technician->save();

        return $service->refresh(['geoLocationLogs']);
        });
    }

    public function updateStatus(string $service_id, int $status, string $user_id): ?Service
    {
        return DB::transaction(function () use ($service_id, $status, $user_id) {
            $service = $this->model->findOrFail($service_id);
            $service->status = $status;
            $service->save();
            $service->logs()->create([
                'id' => Str::uuid(), 'timestamp' => now(), 'service_status' => $status, 'user_id' => $user_id,
            ]);
            return $service;
        });
    }

    public function acceptBooking(string $service_id, string $user_id): ?Service
    {
        $status = Status::ACCEPTED;
        $service = $this->model->find($service_id);

        if (empty($service)) {
            return null;
        }

        $this->model->getConnection()->beginTransaction();
        try {
            $service->status = $status;
            $service->approved_by = $user_id;
            $service->user_admin_id = $user_id;
            $service->save();

            $service->logs()->create([
                'id' => Str::uuid(),
                'timestamp' => now(),
                'service_status' => $status,
                'user_id' => $user_id,
            ]);
            $this->model->getConnection()->commit();

            return $service->refresh(['logs']);
        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }
    }

    public function assignTechnician(string $service_id, array $data, string $user_id): ?Service
    {
        $status = Status::ONGOING;
        $service = $this->model->find($service_id);

        $this->model->getConnection()->beginTransaction();
        try {
            $previousTechnicianId = $service->user_technician_id;
            $service->user_head_technician_id = $user_id;
            $service->user_technician_id = $data['user_technician_id'];
            $service->assigned_by = $user_id;
            $service->status = $status;
            $service->save();

            if ($previousTechnicianId !== $data['user_technician_id']) {
                DB::table('service_assignment_audits')->insert([
                    'service_id' => $service_id, 'user_id' => $user_id,
                    'previous_technician_id' => $previousTechnicianId, 'technician_id' => $data['user_technician_id'],
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            $service->logs()->create([
                'id' => Str::uuid(),
                'timestamp' => now(),
                'service_status' => $status,
                'user_id' => $user_id,
            ]);

            $detail = $service->detail()->first();
            $detail->assign_datetime = now();
            $detail->save();

            $this->model->getConnection()->commit();

            return $service->refresh(['logs']);
        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }
    }

    public function processing(string $service_id, array $data, string $user_id): ?Service
    {
        $service = $this->model->find($service_id);
        $status = Status::PROCESSING;
        $this->model->getConnection()->beginTransaction();
        try {
            $service->status = $status;
            $service->save();

            $photos = array_map(function ($photo) use ($status) {
                return [
                    'id' => Str::uuid(),
                    'service_status' => $status,
                    'image_path' => $photo,
                ];
            }, $data['photos']);

            $service->photos()->createMany($photos);

            $detail = $service->detail()->first();
            $detail->tech_arrive_datetime = now();
            $detail->start_datetime = now();
            $detail->save();

            $data['location_log']['user_id'] = $user_id;
            $log_location = $this->logGeoLocation($service_id, $data['location_log']);

            $service->logs()->create([
                'id' => Str::uuid(),
                'timestamp' => now(),
                'service_status' => $status,
                'user_id' => $user_id,
            ]);

            $this->model->getConnection()->commit();

            return $service->refresh(['logs', 'photos']);
        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }
    }

    public function toApproval(string $service_id, array $data, string $user_id): ?Service
    {
        $service = $this->model->with('detail')->find($service_id);
        $this->model->getConnection()->beginTransaction();
        try {
            $status = Status::VALIDATING;
            $service->status = $status;
            $service->save();

            $detail = $service->detail()->first();
            $detail->feedback = $data['feedback'];
            $detail->description = $data['description'];
            $detail->updated_by = $user_id;
            $detail->save();

            $photos = array_map(function ($photo) use ($status) {
                return [
                    'id' => Str::uuid(),
                    'service_status' => $status,
                    'image_path' => $photo,
                ];
            }, $data['photos']);
            $service->photos()->createMany($photos);

            $detail = $service->detail()->first();
            $detail->finish_datetime = now();
            $detail->save();

            $service->logs()->create([
                'id' => Str::uuid(),
                'timestamp' => now(),
                'service_status' => $status,
                'user_id' => $user_id,
            ]);
            $this->model->getConnection()->commit();
            return $service->refresh(['logs', 'photos', 'detail']);
        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }
    }

    public function complete(string $service_id, array $data, string $user_id): ?Service
    {
        $service = $this->model->find($service_id);
        $status = Status::FINISHED;
        $this->model->getConnection()->beginTransaction();
        try {
            $service->status = $status;
            $service->save();

            $service->logs()->create([
                'id' => Str::uuid(),
                'timestamp' => now(),
                'service_status' => $status,
                'user_id' => $user_id,
            ]);

            $detail = $service->detail()->first();
            $detail->cust_finish_approval_datetime = now();
            $detail->save();

            // review and rating service
            $review = $data['review'] ?? [];
            $service->reviews()->create([
                'id' => Str::uuid(),
                'rating' => $review['rating'] ?? 0,
                'review' => $review['review'] ?? null,
                'user_id' => $user_id,
            ]);

            $this->model->getConnection()->commit();

            return $service->refresh(['logs', 'review']);
        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }
    }

    public function reject(string $service_id, array $data, string $user_id): ?Service
    {
        $service = $this->model->find($service_id);
        $status = Status::REJECTED;
        $this->model->getConnection()->beginTransaction();
        try {
            $service->status = $status;
            $service->save();

            ServiceProgress::create([
                'id' => Str::uuid(),
                'service_id' => $service->id,
                'service_status' => Status::REJECTED,
                'reason' => $data['reason'] ?? null,
                'datetime' => now(),
                'user_id' => $user_id,
            ]);

            $service->logs()->create([
                'id' => Str::uuid(),
                'timestamp' => now(),
                'service_status' => $status,
                'user_id' => $user_id,
            ]);
            $this->model->getConnection()->commit();

            return $service->refresh(['logs', 'reject']);
        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }
    }

    public function cancel(string $service_id, array $data, string $user_id): ?Service
    {
        $service = $this->model->find($service_id);
        $status = Status::CANCELED;
        $this->model->getConnection()->beginTransaction();

        try {
            $service->status = Status::CANCELED;
            $service->save();

            ServiceProgress::create([
                'id' => Str::uuid(),
                'service_id' => $service->id,
                'service_status' => Status::CANCELED,
                'reason' => $data['reason'] ?? null,
                'datetime' => now(),
                'user_id' => $user_id,
            ]);

            $service->logs()->create([
                'id' => Str::uuid(),
                'timestamp' => now(),
                'service_status' => $status,
                'user_id' => $user_id,
            ]);

            $this->model->getConnection()->commit();
            return $service->refresh(['logs', 'cancel']);
        } catch (\Exception $e) {
            $this->model->getConnection()->rollBack();
            throw $e;
        }
    }

    public function statusLogs($service_logs, $data_log)
    {
        foreach ($service_logs as &$log) {
            $log->title = trans(sprintf("messages.booking_status_%s_title", $log->service_status_label ));
            $template = trans(sprintf("messages.booking_status_%s_template", $log->service_status_label ));
            switch ($log->service_status) {
                case Status::PENDING:
                    $log->caption = sprintf($template, $data_log['customer_name']);
                    break;
                case Status::ACCEPTED:
                    $log->caption = sprintf($template, $data_log['booking_code'], $log->timestamp, $data_log['approved_by']);
                    break;
                case Status::REJECTED:
                    $log->caption = sprintf($template, $data_log['booking_code'], $log->timestamp, $log->user->name);
                    break;
                case Status::CANCELED:
                    $log->caption = sprintf($template, $data_log['booking_code'], $log->timestamp, $log->user->name);
                    break;
                case Status::ONGOING:
                    $log->caption = sprintf($template, $data_log['booking_code'], $data_log['technician_name']);
                    break;
                case Status::PROCESSING:
                    $log->caption = sprintf($template, $data_log['booking_code'], $data_log['technician_name']);
                    break;
                case Status::VALIDATING:
                    $log->caption = $template;
                    break;
                case Status::FINISHED:
                    $log->caption = sprintf($template, $data_log['booking_code']);
                    break;
                default:
                    break;
            }
        }

        return $service_logs;
    }

    public function generateBookingCode()
    {
        // Demo bookings use a distinct prefix and must not affect real numbering.
        // Old-style numbers only (customers without a branch); branch numbers
        // (001-26120001) are made by App\Support\BookingCode.
        $lastService = $this->model->select('booking_code')->where('booking_code', 'not like', 'DEMO%')
            ->where('booking_code', 'not like', '%-%')->orderBy('created_at', 'desc')->first();
        $lastBookingCode = isset($lastService->booking_code) ? $lastService->booking_code : '00000000';
        $lastBookingCode = substr($lastBookingCode, 4);

        $newBookingCode = date('ym') . str_pad($lastBookingCode + 1, 4, '0', STR_PAD_LEFT);

        return $newBookingCode;
    }

    /**
     * Get service for analytics
     *
     * @param array $params = [ 'date_from' => 'Y-m-d', 'date_to' => 'Y-m-d', 'branch_id', 'technician_id']
     * @return Collection
     */
    public function getForAnalytics(array $params): Collection {
        $acceptedLogs = DB::table('service_logs')
            ->select('service_id', DB::raw('MIN(timestamp) as timestamp'))
            ->where('service_status', Status::ACCEPTED)
            ->groupBy('service_id');

        $model = $this->model
            ->select(
                [
                    'booking_code',
                    'services.id',
                    'status',
                    'user_technician_id',
                    'user_customer_id',
                    'users.name as user_customer_name',
                    'services.branch_id',
                    'machine_id',
                    'machines.type as machine_type',
                    'machines.name as machine_name',
                    'mst_machines.name as master_machine_name',
                    'services.created_at',
                    'booking_datetime',
                    'sl.timestamp as approved_datetime',
                    'assign_datetime',
                    'tech_departure_datetime',
                    'tech_arrive_datetime',
                    'start_datetime',
                    'finish_datetime',
                    DB::raw('date(services.created_at) as created_date'),
                ]
            )
            ->join('service_details AS sd', 'services.id', '=', 'sd.service_id', 'left')
            ->leftJoinSub($acceptedLogs, 'sl', 'services.id', '=', 'sl.service_id')
            ->join('machines', 'services.machine_id', '=', 'machines.id', 'left')
            ->join('mst_machines', 'machines.master_machine_id', '=', 'mst_machines.id', 'left')
            ->join('users', 'services.user_customer_id', '=', 'users.id', 'left');

        if (array_key_exists('allowed_branch_ids', $params)) $model->whereIn('services.branch_id', $params['allowed_branch_ids']);
        if (!empty($params['branch_id'])) $model->where('services.branch_id', $params['branch_id']);

        if (!empty($params['technician_id'])) {
            $model = $model->where('user_technician_id', $params['technician_id']);
        }

        if (!empty($params['date_from'])) {
            $model->where('services.created_at', '>=', $params['date_from'] . ' 00:00:00');
        }
        if (!empty($params['date_to'])) {
            $model->where('services.created_at', '<', \Carbon\Carbon::parse($params['date_to'])->addDay()->startOfDay());
        }

        return $model->get();
    }

    public function getRatingByServiceIds(array $service_ids): Collection
    {
        return $this->model->select('service_id', 'rating', 'review')
            ->join('service_reviews AS sr', 'services.id', '=', 'sr.service_id')
            ->whereIn('service_id', $service_ids)
            ->get();
    }

    public function getCostByServiceIds(array $service_ids): Collection
    {
        return $this->model->select('service_id', 'sl.total_cost')
            ->join('service_lists AS sl', 'services.id', '=', 'sl.service_id')
            ->whereIn('service_id', $service_ids)
            ->get();
    }

    public function getServiceLogs(string $service_id, int $status): Collection
    {
        return $this->model->find($service_id)->logs()
            ->where('status', $status)
            ->orderBy('timestamp', 'asc')->get();
    }
}
