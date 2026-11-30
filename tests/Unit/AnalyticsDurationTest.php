<?php

namespace Tests\Unit;

use App\Repositories\BranchRepository;
use App\Repositories\CityRepository;
use App\Repositories\MachineRepository;
use App\Repositories\ServiceRepository;
use App\UseCases\Analytics;
use Mockery;
use Tests\TestCase;

class AnalyticsDurationTest extends TestCase
{
    public function test_durations_are_calculated_from_timestamps_including_more_than_one_day(): void
    {
        $service = (object) [
            'id' => 's', 'branch_id' => 'b', 'user_customer_id' => 'c',
            'created_at' => '2026-01-01 08:00:00', 'created_date' => '2026-01-01',
            'approved_datetime' => '2026-01-01 10:00:00', 'assign_datetime' => '2026-01-01 11:30:00',
            'start_datetime' => '2026-01-01 12:00:00', 'finish_datetime' => '2026-01-02 14:00:00',
            'machine_type' => 'Printer', 'booking_code' => 'S1', 'user_customer_name' => 'Customer',
            'machine_name' => 'Machine', 'master_machine_name' => 'Master', 'status' => 100,
        ];
        $services = Mockery::mock(ServiceRepository::class);
        $services->shouldReceive('getForAnalytics')->once()->andReturn(collect([$service]));
        $services->shouldReceive('getRatingByServiceIds')->once()->andReturn(collect());
        $services->shouldReceive('getCostByServiceIds')->once()->andReturn(collect());
        $branches = Mockery::mock(BranchRepository::class);
        $branches->shouldReceive('GetWithCity')->once()->andReturn(collect([['id' => 'b']]));

        $analytics = new Analytics($services, Mockery::mock(MachineRepository::class), Mockery::mock(CityRepository::class), $branches);
        $result = $analytics->analytics([]);

        $this->assertSame('02:00:00', $result['avg_approve_time']);
        $this->assertSame('01:30:00', $result['avg_assign_time']);
        $this->assertSame('26:00:00', $result['avg_completion_time']);
    }
}
