<?php

namespace Tests\Feature;

use App\Constants\Status;
use App\Entities\User;
use App\Http\Controllers\Admin\ServiceBranchController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ServiceBranchTrackingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.foreign_key_constraints' => true]);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('type'); $t->string('name'); });
        Schema::create('branches', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('name'); $t->boolean('is_active'); });
        Schema::create('services', function (Blueprint $t) { $t->uuid('id')->primary(); $t->integer('status'); $t->uuid('user_customer_id')->nullable(); $t->uuid('user_technician_id')->nullable(); $t->timestamps(); });
        Schema::create('users_branches', function (Blueprint $t) { $t->uuid('user_id'); $t->uuid('branch_id'); });
        (require database_path('migrations/2026_11_28_000001_add_service_branch_tracking.php'))->up();
        DB::table('users')->insert(['id' => 'ho', 'type' => 'SUPER_ADMIN', 'name' => 'HO']);
        DB::table('branches')->insert([['id' => 'a', 'name' => 'A', 'is_active' => true], ['id' => 'b', 'name' => 'B', 'is_active' => true]]);
        DB::table('services')->insert(['id' => 'wo', 'status' => Status::ACCEPTED, 'branch_id' => 'a', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(User::findOrFail('ho'));
    }

    public function test_transfer_records_history_and_preserves_prior_branch(): void
    {
        $response = app(ServiceBranchController::class)->transfer(Request::create('/', 'PUT', ['branch_id' => 'b', 'reason' => 'Pindah wilayah']), 'wo');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertDatabaseHas('services', ['id' => 'wo', 'branch_id' => 'b']);
        $this->assertDatabaseHas('service_branch_history', ['service_id' => 'wo', 'from_branch_id' => 'a', 'to_branch_id' => 'b', 'user_id' => 'ho']);
    }

    public function test_transfer_rejects_incompatible_technician_without_changing_data(): void
    {
        DB::table('users')->insert(['id' => 'tech', 'type' => 'TECH', 'name' => 'Teknisi']);
        DB::table('services')->where('id', 'wo')->update(['user_technician_id' => 'tech']);
        try {
            app(ServiceBranchController::class)->transfer(Request::create('/', 'PUT', ['branch_id' => 'b', 'reason' => 'Pindah']), 'wo');
            $this->fail('Pemindahan seharusnya ditolak.');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertDatabaseHas('services', ['id' => 'wo', 'branch_id' => 'a']);
            $this->assertDatabaseCount('service_branch_history', 0);
        }
    }

    public function test_branch_filter_uses_work_order_branch_and_does_not_guess_legacy_branch(): void
    {
        DB::table('users')->insert(['id' => 'customer', 'type' => 'CUSTOMER', 'name' => 'Customer']);
        DB::table('users_branches')->insert([['user_id' => 'customer', 'branch_id' => 'a'], ['user_id' => 'customer', 'branch_id' => 'b']]);
        DB::table('services')->where('id', 'wo')->update(['user_customer_id' => 'customer']);
        DB::table('services')->insert(['id' => 'legacy', 'status' => Status::ACCEPTED, 'branch_id' => null, 'user_customer_id' => 'customer', 'created_at' => now(), 'updated_at' => now()]);
        $repository = app(\App\Repositories\ServiceRepository::class);
        $method = new \ReflectionMethod($repository, 'buildListQuery');
        $method->setAccessible(true);
        $ids = $method->invoke($repository, ['branches' => ['b']])->pluck('services.id')->all();
        $this->assertSame([], $ids);
        $ids = $method->invoke($repository, ['branches' => ['a']])->pluck('services.id')->all();
        $this->assertSame(['wo'], $ids);
        $ids = $method->invoke($repository, ['branch_unknown' => true])->pluck('services.id')->all();
        $this->assertSame(['legacy'], $ids);
    }
}
