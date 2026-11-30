<?php

namespace Tests\Feature;

use App\Entities\User;
use App\Http\Controllers\Admin\PerformanceReportController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PerformanceReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('name'); $t->string('type'); });
        Schema::create('branches', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('name'); });
        Schema::create('machines', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('name'); $t->string('serial_number')->nullable(); $t->string('image_path')->nullable(); });
        Schema::create('services', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('booking_code'); $t->integer('status'); $t->uuid('branch_id')->nullable(); $t->uuid('user_customer_id'); $t->uuid('user_technician_id')->nullable(); $t->uuid('machine_id'); $t->string('service_type'); $t->timestamps(); });
        Schema::create('service_details', function (Blueprint $t) { $t->uuid('id')->primary(); $t->uuid('service_id'); $t->dateTime('schedule_datetime')->nullable(); $t->dateTime('tech_arrive_datetime')->nullable(); $t->dateTime('finish_datetime')->nullable(); });
        Schema::create('service_logs', function (Blueprint $t) { $t->uuid('id')->primary(); $t->uuid('service_id'); $t->integer('service_status'); $t->dateTime('timestamp'); });
        Schema::create('location_tracking_logs', function (Blueprint $t) { $t->uuid('id')->primary(); $t->uuid('service_id'); $t->dateTime('recorded_at')->nullable(); });
        Schema::create('service_export_audits', function (Blueprint $t) { $t->id(); $t->uuid('user_id'); $t->string('report'); $t->text('filters'); $t->timestamps(); });
        DB::table('users')->insert([['id' => 'ho', 'name' => 'HO', 'type' => 'SUPER_ADMIN'], ['id' => 'customer', 'name' => 'Customer', 'type' => 'CUSTOMER'], ['id' => 'tech', 'name' => 'Teknisi', 'type' => 'TECH']]);
        DB::table('branches')->insert([['id' => 'a', 'name' => 'A'], ['id' => 'b', 'name' => 'B']]);
        DB::table('machines')->insert(['id' => 'm', 'name' => 'Mesin']);
        DB::table('services')->insert([
            ['id' => 'old', 'booking_code' => 'old', 'status' => 600, 'branch_id' => 'a', 'user_customer_id' => 'customer', 'user_technician_id' => 'tech', 'machine_id' => 'm', 'service_type' => 'SERVICES', 'created_at' => '2026-01-01 10:00:00'],
            ['id' => 'open', 'booking_code' => 'open', 'status' => 200, 'branch_id' => 'a', 'user_customer_id' => 'customer', 'user_technician_id' => 'tech', 'machine_id' => 'm', 'service_type' => 'SERVICES', 'created_at' => '2026-02-02 10:00:00'],
            ['id' => 'unknown', 'booking_code' => 'unknown', 'status' => 600, 'branch_id' => 'b', 'user_customer_id' => 'customer', 'user_technician_id' => null, 'machine_id' => 'm', 'service_type' => 'SERVICES', 'created_at' => '2026-02-03 10:00:00'],
        ]);
        DB::table('service_logs')->insert([
            ['id' => 'l1', 'service_id' => 'old', 'service_status' => 100, 'timestamp' => '2026-01-01 10:00:00'],
            ['id' => 'l2', 'service_id' => 'old', 'service_status' => 600, 'timestamp' => '2026-02-04 10:00:00'],
            ['id' => 'l3', 'service_id' => 'open', 'service_status' => 200, 'timestamp' => '2026-02-02 11:00:00'],
        ]);
        $this->actingAs(User::findOrFail('ho'));
    }

    public function test_cohort_backlog_and_unknown_history_are_separate(): void
    {
        $request = Request::create('/?date_from=2026-02-01&date_to=2026-02-10');
        $data = app(PerformanceReportController::class)->index($request)->getData(true)['data_body'];
        $this->assertSame(2, $data['summary']['incoming']);
        $this->assertSame(0, $data['summary']['completed_cohort']);
        $this->assertSame(1, $data['summary']['backlog']);
        $this->assertSame(1, $data['summary']['unknown_status']);
        $this->assertNull($data['summary']['completion_rate']);
        $this->assertSame(1, $data['technicians'][0]['completed_in_period']);
        $this->assertCount(2, $data['branches']);
        $this->assertNull($data['summary']['sla']);
    }

    public function test_filter_by_branch_and_reject_non_ho(): void
    {
        $request = Request::create('/?date_from=2026-02-01&date_to=2026-02-10&branch_ids[]=a');
        $data = app(PerformanceReportController::class)->index($request)->getData(true)['data_body'];
        $this->assertSame(1, $data['summary']['incoming']);
        $this->assertSame(1, $data['summary']['backlog']);
        $this->assertSame(0, $data['summary']['unknown_status']);
        $this->actingAs(User::findOrFail('tech'));
        $this->expectException(HttpException::class);
        app(PerformanceReportController::class)->index($request);
    }

    public function test_export_contains_branch_and_technician_results_and_audit(): void
    {
        $request = Request::create('/?date_from=2026-02-01&date_to=2026-02-10&branch_ids[]=a');
        $response = app(PerformanceReportController::class)->export($request);
        ob_start(); $response->sendContent(); $bytes = ob_get_clean();
        $path = tempnam(sys_get_temp_dir(), 'performance-report');
        file_put_contents($path, $bytes);
        try {
            $book = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($path);
            $this->assertSame(['Cabang', 'Teknisi', 'Kunjungan', 'Detail Teknisi', 'Riwayat Mesin', 'Detail Mesin', 'Keterangan'], $book->getSheetNames());
            $this->assertSame('A', $book->getSheetByName('Cabang')->getCell('A2')->getValue());
            $this->assertSame(1, $book->getSheetByName('Cabang')->getCell('B2')->getValue());
            $this->assertSame(1, $book->getSheetByName('Teknisi')->getCell('C2')->getValue());
            $book->disconnectWorksheets();
        } finally { @unlink($path); }
        $this->assertDatabaseHas('service_export_audits', ['user_id' => 'ho', 'report' => 'performance']);
    }

    public function test_cohort_completion_uses_status_at_cutoff(): void
    {
        DB::table('services')->insert(['id' => 'new', 'booking_code' => 'new', 'status' => 600, 'branch_id' => 'a', 'user_customer_id' => 'customer', 'user_technician_id' => 'tech', 'machine_id' => 'm', 'service_type' => 'SERVICES', 'created_at' => '2026-02-01 10:00:00']);
        DB::table('service_logs')->insert([
            ['id' => 'l4', 'service_id' => 'new', 'service_status' => 200, 'timestamp' => '2026-02-01 11:00:00'],
            ['id' => 'l5', 'service_id' => 'new', 'service_status' => 600, 'timestamp' => '2026-02-05 10:00:00'],
        ]);
        $data = app(PerformanceReportController::class)->index(Request::create('/?date_from=2026-02-01&date_to=2026-02-03&branch_ids[]=a'))->getData(true)['data_body'];
        $this->assertSame(2, $data['summary']['incoming']);
        $this->assertSame(0, $data['summary']['completed_cohort']);
        $this->assertSame(3, $data['summary']['backlog']);
        $data = app(PerformanceReportController::class)->index(Request::create('/?date_from=2026-02-01&date_to=2026-02-10&branch_ids[]=a'))->getData(true)['data_body'];
        $this->assertSame(1, $data['summary']['completed_cohort']);
        $this->assertEquals(50, $data['summary']['completion_rate']);
        $this->assertSame(1, $data['summary']['backlog']);
    }

    public function test_repeated_finished_log_does_not_count_as_another_completion(): void
    {
        DB::table('service_logs')->insert(['id' => 'repeat', 'service_id' => 'old', 'service_status' => 600, 'timestamp' => '2026-02-09 10:00:00']);
        $data = app(PerformanceReportController::class)->index(Request::create('/?date_from=2026-02-08&date_to=2026-02-10&branch_ids[]=a'))->getData(true)['data_body'];
        $this->assertSame(0, $data['technicians'][0]['completed_in_period']);
    }

    public function test_scheduled_visits_without_arrival_and_machine_repeat_candidates_are_reported(): void
    {
        DB::table('service_details')->insert(['id' => 'd', 'service_id' => 'open', 'schedule_datetime' => '2026-02-05 09:00:00']);
        DB::table('services')->insert(['id' => 'repeat', 'booking_code' => 'repeat', 'status' => 200, 'branch_id' => 'a', 'user_customer_id' => 'customer', 'user_technician_id' => 'tech', 'machine_id' => 'm', 'service_type' => 'SERVICES', 'created_at' => '2026-02-08 10:00:00']);
        DB::table('service_logs')->insert(['id' => 'repeat-log', 'service_id' => 'repeat', 'service_status' => 200, 'timestamp' => '2026-02-08 11:00:00']);
        $data = app(PerformanceReportController::class)->index(Request::create('/?date_from=2026-02-01&date_to=2026-02-10&branch_ids[]=a'))->getData(true)['data_body'];
        $this->assertSame('Belum ada check-in', $data['visits'][0]['visit_status']);
        $this->assertSame(2, $data['machines'][0]['service_count']);
        $this->assertSame(1, $data['machines'][0]['repeat_candidates']);
        $this->assertTrue($data['machines'][0]['history'][0]['repeat_candidate']);
        $this->assertCount(3, $data['technician_orders']);
    }
}
