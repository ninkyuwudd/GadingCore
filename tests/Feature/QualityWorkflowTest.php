<?php

namespace Tests\Feature;

use App\Entities\User;
use App\Http\Controllers\Admin\QualityWorkflowController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class QualityWorkflowTest extends TestCase
{
    private string $ho = '00000000-0000-4000-8000-000000000001';
    private string $admin = '00000000-0000-4000-8000-000000000002';
    private string $branch = '00000000-0000-4000-8000-000000000003';
    private string $machine = '00000000-0000-4000-8000-000000000004';
    private string $old = '00000000-0000-4000-8000-000000000005';
    private string $current = '00000000-0000-4000-8000-000000000006';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']); DB::purge('sqlite');
        Schema::create('users', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('name'); $t->string('type'); $t->boolean('is_active')->default(true); });
        Schema::create('branches', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('name'); });
        Schema::create('users_branches', function (Blueprint $t) { $t->uuid('user_id'); $t->uuid('branch_id'); });
        Schema::create('services', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('booking_code'); $t->uuid('branch_id')->nullable(); $t->uuid('user_customer_id')->nullable(); $t->uuid('machine_id')->nullable(); $t->integer('status'); $t->timestamps(); });
        Schema::create('service_logs', function (Blueprint $t) { $t->uuid('service_id'); $t->integer('service_status'); $t->timestamp('timestamp'); });
        Schema::create('service_reviews', function (Blueprint $t) { $t->uuid('id'); $t->uuid('service_id'); });
        Schema::create('service_export_audits', function (Blueprint $t) { $t->id(); $t->uuid('user_id'); $t->string('report'); $t->text('filters'); $t->timestamps(); });
        (require database_path('migrations/2026_12_01_000001_create_service_quality_workflows.php'))->up();
        (require database_path('migrations/2026_12_01_000002_create_warranty_policy_history.php'))->up();
        DB::table('users')->insert([['id' => $this->ho, 'name' => 'HO', 'type' => 'SUPER_ADMIN'], ['id' => $this->admin, 'name' => 'Admin', 'type' => 'ADMIN']]);
        DB::table('branches')->insert(['id' => $this->branch, 'name' => 'A']);
        DB::table('users_branches')->insert(['user_id' => $this->admin, 'branch_id' => $this->branch]);
        DB::table('services')->insert([
            ['id' => $this->old, 'booking_code' => 'lama', 'branch_id' => $this->branch, 'machine_id' => $this->machine, 'status' => 600, 'created_at' => '2026-01-01 09:00:00'],
            ['id' => $this->current, 'booking_code' => 'baru', 'branch_id' => $this->branch, 'machine_id' => $this->machine, 'status' => 200, 'created_at' => '2026-01-20 09:00:00'],
        ]);
        DB::table('service_logs')->insert(['service_id' => $this->old, 'service_status' => 600, 'timestamp' => '2026-01-02 09:00:00']);
        $this->actingAs(User::findOrFail($this->ho));
    }

    public function test_complaint_has_assignee_and_audited_resolution(): void
    {
        $controller = app(QualityWorkflowController::class);
        $created = $controller->createComplaint(Request::create('/', 'POST', ['service_id' => $this->current, 'description' => 'Perlu pemeriksaan', 'assigned_to' => $this->admin]))->getData(true)['data_body'];
        $controller->updateComplaint(Request::create('/', 'PUT', ['status' => 'resolved', 'assigned_to' => $this->admin, 'note' => 'Sudah ditangani']), $created['id']);
        $this->assertDatabaseHas('service_complaints', ['id' => $created['id'], 'status' => 'resolved', 'resolution' => 'Sudah ditangani']);
        $this->assertSame(2, DB::table('service_complaint_history')->where('complaint_id', $created['id'])->count());
        $this->assertSame('Admin', $controller->history('complaints', $created['id'])->getData(true)['data_body'][1]['assignee']);
    }

    public function test_claim_requires_confirmation_and_is_audited(): void
    {
        $controller = app(QualityWorkflowController::class);
        $result = $controller->createClaim(Request::create('/', 'POST', ['service_id' => $this->current, 'previous_service_id' => $this->old, 'parts_warranty_note' => 'Sesuai vendor']))->getData(true)['data_body'];
        $this->assertTrue($result['within_warranty']);
        try {
            $controller->decideClaim(Request::create('/', 'PUT', ['status' => 'approved']), $result['id']);
            $this->fail('Konfirmasi wajib.');
        } catch (HttpException $e) { $this->assertSame(422, $e->getStatusCode()); }
        $controller->decideClaim(Request::create('/', 'PUT', ['status' => 'approved', 'same_issue' => true]), $result['id']);
        $this->assertDatabaseHas('service_warranty_claims', ['id' => $result['id'], 'status' => 'approved', 'same_issue_confirmed' => true, 'parts_warranty_note' => 'Sesuai vendor']);
        $this->assertSame(2, DB::table('service_warranty_claim_history')->where('claim_id', $result['id'])->count());
    }

    public function test_out_of_warranty_cannot_be_approved(): void
    {
        DB::table('services')->where('id', $this->current)->update(['created_at' => '2026-03-01 09:00:00']);
        $controller = app(QualityWorkflowController::class);
        $claim = $controller->createClaim(Request::create('/', 'POST', ['service_id' => $this->current, 'previous_service_id' => $this->old]))->getData(true)['data_body'];
        $this->assertFalse($claim['within_warranty']);
        $this->expectException(HttpException::class);
        $controller->decideClaim(Request::create('/', 'PUT', ['status' => 'approved', 'same_issue' => true]), $claim['id']);
    }

    public function test_policy_change_only_applies_to_services_finished_after_change(): void
    {
        \Carbon\Carbon::setTestNow('2026-01-15 09:00:00');
        try {
            $controller = app(QualityWorkflowController::class);
            $controller->updatePolicy(Request::create('/', 'PUT', ['days' => 45]));
            $claim = $controller->createClaim(Request::create('/', 'POST', ['service_id' => $this->current, 'previous_service_id' => $this->old]))->getData(true)['data_body'];
            $this->assertDatabaseHas('service_warranty_claims', ['id' => $claim['id'], 'warranty_days' => 30]);
            DB::table('service_warranty_claim_history')->where('claim_id', $claim['id'])->delete();
            DB::table('service_warranty_claims')->where('id', $claim['id'])->delete();
            DB::table('service_logs')->where('service_id', $this->old)->update(['timestamp' => '2026-01-16 09:00:00']);
            $newClaim = $controller->createClaim(Request::create('/', 'POST', ['service_id' => $this->current, 'previous_service_id' => $this->old]))->getData(true)['data_body'];
            $this->assertDatabaseHas('service_warranty_claims', ['id' => $newClaim['id'], 'warranty_days' => 45]);
        } finally { \Carbon\Carbon::setTestNow(); }
    }

    public function test_branch_admin_cannot_access_another_branch_order(): void
    {
        $this->actingAs(User::findOrFail($this->admin));
        DB::table('services')->where('id', $this->current)->update(['branch_id' => null]);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        app(QualityWorkflowController::class)->createComplaint(Request::create('/', 'POST', ['service_id' => $this->current, 'assigned_to' => $this->admin, 'description' => 'Komplain']));
    }
}
