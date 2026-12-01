<?php

namespace Tests\Feature;

use App\Entities\User;
use App\Http\Controllers\Admin\SlaBillingController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SlaBillingTest extends TestCase
{
    private string $ho = '00000000-0000-4000-8000-000000000001';
    private string $branch = '00000000-0000-4000-8000-000000000002';
    private string $service = '00000000-0000-4000-8000-000000000003';
    protected function setUp(): void
    {
        parent::setUp(); config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']); DB::purge('sqlite');
        Schema::create('users', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('name'); $t->string('type'); });
        Schema::create('branches', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('name'); });
        Schema::create('services', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('booking_code'); $t->uuid('branch_id'); $t->integer('status'); $t->timestamps(); });
        Schema::create('service_lists', function (Blueprint $t) { $t->uuid('id'); $t->uuid('service_id'); $t->integer('type'); $t->string('sparepart_name'); $t->decimal('total_cost', 16, 2); });
        (require database_path('migrations/2026_12_01_000003_create_sla_billing_tables.php'))->up();
        DB::table('users')->insert(['id' => $this->ho, 'name' => 'HO', 'type' => 'SUPER_ADMIN']);
        DB::table('branches')->insert(['id' => $this->branch, 'name' => 'Cabang']);
        DB::table('services')->insert(['id' => $this->service, 'booking_code' => 'WO', 'branch_id' => $this->branch, 'status' => 600, 'created_at' => now()]);
        DB::table('service_lists')->insert([
            ['id' => 'j', 'service_id' => $this->service, 'type' => 2, 'sparepart_name' => 'Jasa', 'total_cost' => 600000],
            ['id' => 'p', 'service_id' => $this->service, 'type' => 1, 'sparepart_name' => 'Part', 'total_cost' => 400000],
        ]);
        $this->actingAs(User::findOrFail($this->ho));
    }

    public function test_snapshot_partial_payment_and_void_are_auditable(): void
    {
        $ctl = app(SlaBillingController::class);
        $invoice = $ctl->issue(Request::create('/', 'POST', ['service_id' => $this->service]))->getData(true)['data_body']['id'];
        $this->assertDatabaseHas('service_billing_invoices', ['id' => $invoice, 'service_cents' => 60000000, 'parts_cents' => 40000000, 'total_cents' => 100000000]);
        $ctl->recordPayment(Request::create('/', 'POST', ['amount' => '400000', 'paid_at' => now()->format('Y-m-d H:i:s'), 'method' => 'transfer']), $invoice);
        $receipt = DB::table('service_billing_receipts')->first();
        $this->assertEquals(40000000, $receipt->amount_cents);
        try { $ctl->recordPayment(Request::create('/', 'POST', ['amount' => '700000', 'paid_at' => now()->format('Y-m-d H:i:s'), 'method' => 'tunai']), $invoice); $this->fail('Pembayaran berlebih harus ditolak.'); }
        catch (HttpException $e) { $this->assertSame(422, $e->getStatusCode()); }
        $ctl->voidEntry(Request::create('/', 'POST', ['reason' => 'Koreksi']), 'receipt', $receipt->id);
        $this->assertDatabaseHas('service_billing_receipts', ['id' => $receipt->id, 'void_reason' => 'Koreksi', 'voided_by' => $this->ho]);
        $ctl->voidEntry(Request::create('/', 'POST', ['reason' => 'Tagihan dibatalkan']), 'invoice', $invoice);
        $this->assertDatabaseHas('service_billing_invoices', ['id' => $invoice, 'void_reason' => 'Tagihan dibatalkan']);
        $replacement = $ctl->issue(Request::create('/', 'POST', ['service_id' => $this->service]))->getData(true)['data_body']['id'];
        $this->assertNotSame($invoice, $replacement);
    }
}
