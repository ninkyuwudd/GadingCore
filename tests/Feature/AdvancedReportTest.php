<?php

namespace Tests\Feature;

use App\Entities\User;
use App\Http\Controllers\Admin\AdvancedReportController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdvancedReportTest extends TestCase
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
        Schema::create('service_logs', function (Blueprint $t) { $t->uuid('id')->primary(); $t->uuid('service_id'); $t->integer('service_status'); $t->dateTime('timestamp'); });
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
        Schema::create('service_reviews', function (Blueprint $t) {
            $t->uuid('id')->primary(); $t->uuid('service_id'); $t->uuid('user_id');
            $t->float('rating'); $t->text('review')->nullable(); $t->timestamps();
        });
        DB::table('services')->insert(['id' => 'repeat', 'booking_code' => 'repeat', 'status' => 100, 'branch_id' => 'b',
            'user_customer_id' => 'customer', 'user_technician_id' => null, 'machine_id' => 'm', 'service_type' => 'SERVICES', 'created_at' => '2026-02-09 10:00:00']);
        DB::table('service_logs')->insert(['id' => 'l4', 'service_id' => 'repeat', 'service_status' => 100, 'timestamp' => '2026-02-09 10:00:00']);
        DB::table('service_reviews')->insert([
            ['id' => 'r1', 'service_id' => 'old', 'user_id' => 'customer', 'rating' => 5, 'review' => 'Baik', 'created_at' => '2026-02-04 11:00:00'],
            ['id' => 'r2', 'service_id' => 'old', 'user_id' => 'customer', 'rating' => 0, 'review' => null, 'created_at' => '2026-02-05 11:00:00'],
        ]);
    }

    public function test_repeat_matches_completed_prior_order_across_branches_and_excludes_unknown(): void
    {
        $request = Request::create('/?date_from=2026-02-01&date_to=2026-02-10&branch_ids[]=b');
        $data = app(AdvancedReportController::class)->index($request)->getData(true)['data_body'];
        $this->assertSame(1, $data['repeat_service']['candidates']);
        $this->assertSame(1, $data['repeat_service']['eligible_orders']);
        $this->assertSame(1, $data['repeat_service']['unknown_status']);
        $this->assertSame('old', $data['repeat_service']['items'][0]['previous_booking']);
        $this->assertSame(1, $data['customers']['active']);
        $this->assertSame(0, $data['customers']['new']);
        $this->assertSame(1, $data['customers']['repeat']);
        $shortWindow = app(AdvancedReportController::class)->index(Request::create('/?date_from=2026-02-01&date_to=2026-02-10&branch_ids[]=b&repeat_days=1'))->getData(true)['data_body'];
        $this->assertSame(0, $shortWindow['repeat_service']['candidates']);
    }

    public function test_ratings_exclude_zero_and_inactivity_uses_all_branches(): void
    {
        $controller = app(AdvancedReportController::class);
        $data = $controller->index(Request::create('/?date_from=2026-02-01&date_to=2026-02-10'))->getData(true)['data_body'];
        $this->assertSame(2, $data['satisfaction']['review_count']);
        $this->assertSame(1, $data['satisfaction']['valid_ratings']);
        $this->assertEquals(5, $data['satisfaction']['average']);
        $this->assertSame(1, $data['satisfaction']['invalid_or_unrated']);
        $inactive = $controller->index(Request::create('/?date_from=2026-05-01&date_to=2026-06-01&branch_ids[]=a'))->getData(true)['data_body'];
        $this->assertSame(1, $inactive['customers']['inactive_count']);
        $this->assertSame('2026-02-09 10:00:00', $inactive['customers']['inactive'][0]['last_order']);
    }

    public function test_only_super_admin_can_view_analysis(): void
    {
        $this->actingAs(User::findOrFail('tech'));
        $this->expectException(HttpException::class);
        app(AdvancedReportController::class)->index(Request::create('/?date_from=2026-02-01&date_to=2026-02-10'));
    }

    public function test_export_preserves_report_filters_and_does_not_treat_zero_as_rating(): void
    {
        $response = app(AdvancedReportController::class)->export(Request::create('/?date_from=2026-02-01&date_to=2026-02-10'));
        ob_start(); $response->sendContent(); $bytes = ob_get_clean();
        $path = tempnam(sys_get_temp_dir(), 'advanced-report'); file_put_contents($path, $bytes);
        try {
            $book = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($path);
            $this->assertSame(['Top 20 Pelanggan', 'Pelanggan Tidak Aktif', 'Kandidat Service Ulang', 'Review', 'Rating Cabang', 'Rating Teknisi', 'Keterangan'], $book->getSheetNames());
            $this->assertSame('repeat', $book->getSheetByName('Kandidat Service Ulang')->getCell('A2')->getValue());
            $this->assertNull($book->getSheetByName('Review')->getCell('D2')->getValue());
            $book->disconnectWorksheets();
        } finally { @unlink($path); }
        $this->assertDatabaseHas('service_export_audits', ['user_id' => 'ho', 'report' => 'advanced_analysis']);
    }
}
