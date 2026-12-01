<?php

namespace Tests\Unit;

use App\UseCases\SlaCalculator;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class SlaCalculatorTest extends TestCase
{
    private function policy(): object { return (object) ['timezone' => 'Asia/Jakarta', 'work_start' => '08:00', 'work_end' => '17:00', 'response_minutes' => 240, 'resolution_minutes' => 1620]; }

    public function test_working_time_skips_weekend_and_holiday(): void
    {
        $calc = new SlaCalculator();
        $start = Carbon::parse('2026-12-04 16:00:00', 'Asia/Jakarta');
        $end = Carbon::parse('2026-12-08 10:00:00', 'Asia/Jakarta');
        $this->assertSame(10800, $calc->workingSeconds($start, $end, $this->policy(), ['2026-12-07' => true]));
    }

    public function test_waiting_for_customer_is_paused_and_missing_history_is_unknown(): void
    {
        $calc = new SlaCalculator(); $created = Carbon::parse('2026-12-01 08:00:00', 'Asia/Jakarta');
        $logs = collect([(object) ['service_status' => 100, 'timestamp' => '2026-12-01 08:00:00'], (object) ['service_status' => 200, 'timestamp' => '2026-12-01 10:00:00'], (object) ['service_status' => 500, 'timestamp' => '2026-12-01 12:00:00'], (object) ['service_status' => 600, 'timestamp' => '2026-12-02 10:00:00']]);
        $result = $calc->calculate($created, $logs, Carbon::parse('2026-12-02 11:00:00', 'Asia/Jakarta'), $this->policy(), []);
        $this->assertSame('met', $result['response_state']);
        $this->assertEquals(120, $result['response_minutes']);
        $this->assertEquals(120, $result['resolution_minutes']);
        $this->assertEquals(420, $result['paused_minutes']);
        $this->assertSame('unknown', $calc->calculate($created, collect(), $created->copy()->addDay(), $this->policy(), [])['response_state']);
    }
}
