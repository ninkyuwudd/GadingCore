<?php

namespace Tests\Feature;

use App\Entities\User;
use App\Http\Controllers\Admin\CustomerReportController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CustomerReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.foreign_key_constraints' => true]);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('type'); $t->string('name'); $t->string('email')->nullable(); $t->string('mobile_number')->nullable(); $t->timestamps(); });
        Schema::create('branches', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('name'); $t->boolean('is_active'); });
        Schema::create('users_branches', function (Blueprint $t) { $t->uuid('user_id'); $t->uuid('branch_id'); });
        Schema::create('user_customers', function (Blueprint $t) { $t->uuid('user_id')->primary(); $t->string('company_name')->nullable(); });
        Schema::create('user_profiles', function (Blueprint $t) { $t->uuid('user_id')->primary(); $t->string('image_path')->nullable(); $t->string('address_detail')->nullable(); $t->string('address_city')->nullable(); });
        Schema::create('mst_machines', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('name'); });
        Schema::create('machines', function (Blueprint $t) { $t->uuid('id')->primary(); $t->uuid('user_id'); $t->uuid('master_machine_id')->nullable(); $t->string('name'); $t->string('image_path')->nullable(); });
        Schema::create('services', function (Blueprint $t) { $t->uuid('id')->primary(); $t->uuid('user_customer_id'); $t->uuid('machine_id'); $t->integer('status'); $t->timestamps(); });
        (require database_path('migrations/2026_11_28_000001_add_service_branch_tracking.php'))->up();
        DB::table('users')->insert([
            ['id' => 'ho', 'type' => 'SUPER_ADMIN', 'name' => 'HO'],
            ['id' => 'admin', 'type' => 'ADMIN', 'name' => 'Admin'],
            ['id' => 'outsider', 'type' => 'ADMIN', 'name' => 'Other'],
            ['id' => 'customer', 'type' => 'CUSTOMER', 'name' => 'Customer'],
        ]);
        DB::table('branches')->insert([['id' => 'a', 'name' => 'A', 'is_active' => true], ['id' => 'b', 'name' => 'B', 'is_active' => true], ['id' => 'c', 'name' => 'C', 'is_active' => true]]);
        DB::table('users_branches')->insert([['user_id' => 'admin', 'branch_id' => 'a'], ['user_id' => 'outsider', 'branch_id' => 'c'], ['user_id' => 'customer', 'branch_id' => 'a'], ['user_id' => 'customer', 'branch_id' => 'b']]);
        DB::table('machines')->insert([['id' => 'm1', 'user_id' => 'customer', 'name' => 'Satu'], ['id' => 'm2', 'user_id' => 'customer', 'name' => 'Dua'], ['id' => 'm3', 'user_id' => 'customer', 'name' => 'Belum diservis']]);
        DB::table('services')->insert([
            ['id' => 's1', 'user_customer_id' => 'customer', 'machine_id' => 'm1', 'branch_id' => 'a', 'status' => 600, 'created_at' => '2026-01-01 10:00:00'],
            ['id' => 's2', 'user_customer_id' => 'customer', 'machine_id' => 'm2', 'branch_id' => 'b', 'status' => 600, 'created_at' => '2026-02-01 10:00:00'],
            ['id' => 's3', 'user_customer_id' => 'customer', 'machine_id' => 'm2', 'branch_id' => null, 'status' => 600, 'created_at' => '2026-03-01 10:00:00'],
        ]);
    }

    public function test_overview_limits_branch_and_machine_counts_to_visible_orders(): void
    {
        $controller = app(CustomerReportController::class);
        $this->actingAs(User::findOrFail('admin'));
        $data = $controller->overview(Request::create('/'), 'customer')->getData(true)['data_body'];
        $this->assertSame(1, $data['summary']['machine_count']);
        $this->assertSame(1, $data['summary']['service_count']);
        $this->assertSame('2026-01-01 10:00:00', $data['summary']['last_service_at']);
        $this->assertSame('m1', $data['machines_paginated']['data'][0]['id']);
        $this->assertSame(1, $data['machines_paginated']['data'][0]['service_count']);
        $this->actingAs(User::findOrFail('ho'));
        $data = $controller->overview(Request::create('/'), 'customer')->getData(true)['data_body'];
        $this->assertSame(3, $data['summary']['machine_count']);
        $this->assertSame(3, $data['summary']['service_count']);
        $this->assertSame('2026-03-01 10:00:00', $data['summary']['last_service_at']);
    }

    public function test_customer_outside_authorized_branches_is_denied(): void
    {
        $this->actingAs(User::findOrFail('outsider'));
        $this->expectException(HttpException::class);
        app(CustomerReportController::class)->overview(Request::create('/'), 'customer');
    }

    public function test_machine_filter_matches_only_selected_unit_and_branch_scope(): void
    {
        $repository = app(\App\Repositories\ServiceRepository::class);
        $method = new \ReflectionMethod($repository, 'buildListQuery');
        $method->setAccessible(true);
        $query = $method->invoke($repository, ['user_customer_id' => 'customer', 'machine_id' => 'm2', 'branches' => ['a']]);
        $this->assertSame([], $query->pluck('services.id')->all());
        $query = $method->invoke($repository, ['user_customer_id' => 'customer', 'machine_id' => 'm2']);
        $ids = $query->pluck('services.id')->all();
        sort($ids);
        $this->assertSame(['s2', 's3'], $ids);
    }

    public function test_profile_export_records_download_and_contains_scoped_summary(): void
    {
        $this->actingAs(User::findOrFail('admin'));
        $response = app(CustomerReportController::class)->export('customer');
        ob_start();
        $response->sendContent();
        $bytes = ob_get_clean();
        $path = tempnam(sys_get_temp_dir(), 'customer-report');
        file_put_contents($path, $bytes);
        try {
            $book = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($path);
            $sheet = $book->getActiveSheet();
            $this->assertSame('customer', $sheet->getCell('A2')->getValue());
            $this->assertSame(1, $sheet->getCell('J2')->getValue());
            $this->assertSame(1, $sheet->getCell('K2')->getValue());
            $book->disconnectWorksheets();
        } finally { @unlink($path); }
        $this->assertDatabaseHas('service_export_audits', ['user_id' => 'admin', 'report' => 'customer_profile']);
    }

    public function test_master_export_obeys_customer_search_and_branch_scope(): void
    {
        $this->actingAs(User::findOrFail('admin'));
        $request = Request::create('/?keyword=Customer');
        $response = app(CustomerReportController::class)->exportMaster($request);
        ob_start();
        $response->sendContent();
        $bytes = ob_get_clean();
        $path = tempnam(sys_get_temp_dir(), 'customer-master');
        file_put_contents($path, $bytes);
        try {
            $book = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($path);
            $sheet = $book->getActiveSheet();
            $this->assertSame(2, $sheet->getHighestDataRow());
            $this->assertSame('customer', $sheet->getCell('A2')->getValue());
            $this->assertSame('A', $sheet->getCell('F2')->getValue());
            $this->assertSame(1, $sheet->getCell('K2')->getValue());
            $book->disconnectWorksheets();
        } finally { @unlink($path); }
        $this->assertDatabaseHas('service_export_audits', ['user_id' => 'admin', 'report' => 'customer_master']);
    }

    public function test_empty_authorized_branch_list_returns_no_customers(): void
    {
        $repository = app(\App\Repositories\UserRepository::class);
        $this->assertSame(0, $repository->getPaginated(['type' => 'CUSTOMER', 'branch_ids' => [], 'size' => 10])->total());
    }
}
