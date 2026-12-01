<?php

namespace Tests\Feature;

use App\Entities\User;
use App\Http\Controllers\Admin\OperationsReportController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class OperationsReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('name'); $t->string('type'); });
        Schema::create('branches', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('name'); });
        Schema::create('machines', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('name'); $t->string('serial_number')->nullable(); });
        Schema::create('services', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('booking_code'); $t->uuid('branch_id')->nullable(); $t->uuid('machine_id')->nullable(); $t->uuid('user_customer_id')->nullable(); $t->timestamps(); });
        Schema::create('service_details', function (Blueprint $t) { $t->uuid('service_id'); $t->text('problem')->nullable(); $t->text('description')->nullable(); });
        Schema::create('service_issue_classifications', function (Blueprint $t) { $t->uuid('service_id')->primary(); $t->string('issue_category')->nullable(); $t->string('action_category')->nullable(); $t->uuid('updated_by'); $t->timestamps(); });
        Schema::create('service_classification_audits', function (Blueprint $t) { $t->id(); $t->uuid('service_id'); $t->uuid('user_id'); $t->string('old_issue')->nullable(); $t->string('new_issue')->nullable(); $t->string('old_action')->nullable(); $t->string('new_action')->nullable(); $t->timestamps(); });
        Schema::create('service_assignment_audits', function (Blueprint $t) { $t->id(); $t->uuid('service_id'); $t->uuid('user_id'); $t->uuid('previous_technician_id')->nullable(); $t->uuid('technician_id'); $t->timestamps(); });
        Schema::create('service_logs', function (Blueprint $t) { $t->uuid('id'); $t->uuid('service_id'); $t->uuid('user_id'); $t->integer('service_status'); $t->string('actor_role')->nullable(); $t->timestamp('timestamp'); });
        Schema::create('service_branch_history', function (Blueprint $t) { $t->id(); $t->uuid('service_id'); $t->uuid('user_id'); $t->uuid('from_branch_id')->nullable(); $t->uuid('to_branch_id'); $t->string('reason')->nullable(); $t->timestamps(); });
        Schema::create('service_export_audits', function (Blueprint $t) { $t->id(); $t->uuid('user_id'); $t->string('report'); $t->text('filters'); $t->timestamps(); });
        DB::table('users')->insert([['id' => 'ho', 'name' => 'HO', 'type' => 'SUPER_ADMIN'], ['id' => 'tech', 'name' => 'Teknisi', 'type' => 'TECH']]);
        DB::table('branches')->insert(['id' => 'b', 'name' => 'Cabang']);
        DB::table('machines')->insert(['id' => 'm', 'name' => 'Mesin', 'serial_number' => 'S1']);
        DB::table('services')->insert(['id' => 's', 'booking_code' => 'WO1', 'branch_id' => 'b', 'machine_id' => 'm', 'created_at' => '2026-01-02 10:00:00']);
        DB::table('service_details')->insert(['service_id' => 's', 'problem' => 'Kertas macet', 'description' => '=uji']);
        DB::table('service_logs')->insert(['id' => 'l', 'service_id' => 's', 'user_id' => 'ho', 'service_status' => 100, 'timestamp' => '2026-01-03 10:00:00']);
        $this->actingAs(User::findOrFail('ho'));
    }

    public function test_categories_are_manual_and_changes_are_audited_once(): void
    {
        $controller = app(OperationsReportController::class);
        $query = Request::create('/?date_from=2026-01-01&date_to=2026-01-31');
        $before = $controller->index($query)->getData(true)['data_body'];
        $this->assertNull($before['issues'][0]['issue_category']);
        $this->assertSame('Kertas macet', $before['issues'][0]['problem']);
        $edit = Request::create('/', 'PUT', ['issue_category' => 'paper_jam', 'action_category' => 'repair']);
        $controller->classify($edit, 's');
        $controller->classify($edit, 's');
        $this->assertSame(1, DB::table('service_classification_audits')->count());
        $this->assertDatabaseHas('service_issue_classifications', ['service_id' => 's', 'issue_category' => 'paper_jam', 'action_category' => 'repair']);
        $this->assertSame(1, $controller->index($query)->getData(true)['data_body']['issue_counts'][1]['count']);
    }

    public function test_non_ho_is_forbidden(): void
    {
        $this->actingAs(User::findOrFail('tech'));
        $this->expectException(HttpException::class);
        app(OperationsReportController::class)->index(Request::create('/?date_from=2026-01-01&date_to=2026-01-31'));
    }

    public function test_assignment_events_keep_technician_change_and_branch_filter(): void
    {
        DB::table('service_assignment_audits')->insert(['service_id' => 's', 'user_id' => 'ho', 'previous_technician_id' => null, 'technician_id' => 'tech', 'created_at' => '2026-01-10 09:00:00']);
        $query = Request::create('/?date_from=2026-01-01&date_to=2026-01-31&branch_ids[]=b&event_type=assignment');
        $data = app(OperationsReportController::class)->index($query)->getData(true)['data_body'];
        $this->assertSame(1, $data['activity_total']);
        $this->assertSame(1, $data['activity_counts']['assignment']);
        $this->assertSame('assignment', $data['activities'][0]['type']);
        $this->assertStringContainsString('Belum ditugaskan → Teknisi', $data['activities'][0]['detail']);
    }

    public function test_issue_export_preserves_free_text_as_text(): void
    {
        $response = app(OperationsReportController::class)->export(Request::create('/?date_from=2026-01-01&date_to=2026-01-31&kind=issues'));
        ob_start(); $response->sendContent(); $bytes = ob_get_clean();
        $path = tempnam(sys_get_temp_dir(), 'issue-report');
        file_put_contents($path, $bytes);
        try {
            $book = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($path);
            $cell = $book->getActiveSheet()->getCell('H2');
            $this->assertSame('=uji', $cell->getValue());
            $this->assertSame('s', $cell->getDataType());
            $book->disconnectWorksheets();
        } finally { @unlink($path); }
    }

    public function test_activity_counts_include_events_beyond_the_first_page(): void
    {
        for ($i = 0; $i < 30; $i++) {
            DB::table('service_logs')->insert(['id' => 'extra-'.$i, 'service_id' => 's', 'user_id' => 'ho', 'service_status' => 100, 'timestamp' => '2026-01-03 10:00:00']);
        }
        $data = app(OperationsReportController::class)->index(Request::create('/?date_from=2026-01-01&date_to=2026-01-31'))->getData(true)['data_body'];
        $this->assertSame(31, $data['activity_counts']['status']);
        $this->assertCount(25, $data['activities']);
    }
}
