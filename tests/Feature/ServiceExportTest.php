<?php

namespace Tests\Feature;

use App\Entities\User;
use App\Entities\ServiceLog;
use App\Repositories\ServiceRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class ServiceExportTest extends TestCase
{
    use DatabaseTransactions;

    public function test_activity_export_scopes_events_by_activity_date_and_preserves_recorded_role(): void
    {
        $a = (string) Str::uuid();
        $b = (string) Str::uuid();
        foreach ([$a => 'Cabang A', $b => 'Cabang B'] as $id => $name) {
            DB::table('branches')->insert(['id' => $id, 'name' => $name, 'is_active' => true]);
        }
        $ho = $this->user('SUPER_ADMIN');
        $admin = $this->user('ADMIN', [$a]);
        $admin->assignRole('admin_branch');
        $noBranch = $this->user('ADMIN');
        $technician = $this->user('TECH', [$a]);
        DB::table('user_technicians')->insert(['user_id' => $technician->id]);
        $customerA = $this->user('CUSTOMER', [$a]);
        $customerB = $this->user('CUSTOMER', [$b]);
        $this->booking($customerA, 'activity-a', '2034-01-01 10:00:00', 600, $technician);
        $this->booking($customerB, 'activity-b', '2034-01-01 10:00:00', 600);
        $serviceA = DB::table('services')->where('booking_code', 'activity-a')->value('id');
        $serviceB = DB::table('services')->where('booking_code', 'activity-b')->value('id');
        ServiceLog::create(['id' => (string) Str::uuid(), 'service_id' => $serviceA, 'user_id' => $admin->id,
            'service_status' => 200, 'timestamp' => '2035-04-01 12:00:00']);
        DB::table('service_logs')->insert(['id' => (string) Str::uuid(), 'service_id' => $serviceA, 'user_id' => $admin->id,
            'service_status' => 600, 'timestamp' => '2035-04-02 23:59:59', 'actor_role' => null]);
        ServiceLog::create(['id' => (string) Str::uuid(), 'service_id' => $serviceB, 'user_id' => $ho->id,
            'service_status' => 600, 'timestamp' => '2035-04-02 12:00:00']);
        $admin->update(['type' => 'HEAD_TECH']);

        $query = '?activity_from=2035-04-01&activity_to=2035-04-02';
        $response = $this->get('/api/v1/admin/service/export-activity' . $query, $this->auth($ho));
        $response->assertOk();
        $book = $this->readWorkbook($response->streamedContent());
        $sheet = $book->getActiveSheet();
        $this->assertSame(4, $sheet->getHighestDataRow());
        $this->assertSame('activity-a', $sheet->getCell('B2')->getValue());
        $this->assertSame('Diterima', $sheet->getCell('G2')->getValue());
        $this->assertSame('Admin Cabang', $sheet->getCell('I2')->getValue());
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('A2')->getDataType());
        $this->assertNull($sheet->getCell('I4')->getValue());
        $book->disconnectWorksheets();

        $this->assertActivityCount($admin, $query, 2);
        $this->assertActivityCount($noBranch, $query, 0);
        $this->assertActivityCount($technician, $query, 2);
        $this->assertActivityCount($ho, '?activity_from=2035-04-02&activity_to=2035-04-02&branch_id=' . $a, 1);
        $this->getJson('/api/v1/admin/service/export-activity' . $query . '&branch_id=' . $b, $this->auth($admin))->assertForbidden();
        $this->getJson('/api/v1/admin/service/export-activity' . $query, $this->auth($customerA))->assertForbidden();
    }

    public function test_booking_edits_record_actual_status_and_actor_role(): void
    {
        $customer = $this->user('CUSTOMER');
        $this->booking($customer, 'activity-edit', '2035-04-01 10:00:00', 200);
        $id = DB::table('services')->where('booking_code', 'activity-edit')->value('id');
        DB::table('service_details')->insert(['id' => (string) Str::uuid(), 'service_id' => $id]);
        app(ServiceRepository::class)->customerUpdateBooking($id, [
            'booking_date' => '2035-04-02', 'booking_time' => '10:00:00', 'service_type' => 'SERVICES',
        ], $customer->id);
        $this->assertDatabaseHas('service_logs', ['service_id' => $id, 'user_id' => $customer->id,
            'service_status' => 200, 'actor_role' => 'CUSTOMER']);
        try {
            app(ServiceRepository::class)->updateStatus($id, 600, (string) Str::uuid());
            $this->fail('Perubahan tanpa petugas yang valid harus gagal.');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertDatabaseHas('services', ['id' => $id, 'status' => 200]);
        }
    }

    private function assertActivityCount(User $user, string $query, int $expected): void
    {
        $response = $this->get('/api/v1/admin/service/export-activity' . $query, $this->auth($user));
        $response->assertOk();
        $book = $this->readWorkbook($response->streamedContent());
        $this->assertSame($expected + 1, $book->getActiveSheet()->getHighestDataRow());
        $book->disconnectWorksheets();
    }

    public function test_export_matches_filters_and_authorized_scope(): void
    {
        $a = (string) Str::uuid();
        $b = (string) Str::uuid();
        foreach ([$a => 'Cabang A', $b => 'Cabang B'] as $id => $name) {
            DB::table('branches')->insert(['id' => $id, 'name' => $name, 'is_active' => true]);
        }
        $ho = $this->user('SUPER_ADMIN');
        $admin = $this->user('ADMIN', [$a]);
        $noBranch = $this->user('ADMIN');
        $head = $this->user('HEAD_TECH', [$a]);
        $technician = $this->user('TECH', [$a]);
        DB::table('user_technicians')->insert(['user_id' => $technician->id]);
        $customerA = $this->user('CUSTOMER', [$a], '=1+1');
        $customerB = $this->user('CUSTOMER', [$b]);
        foreach ([$customerA, $customerB] as $customer) {
            DB::table('user_customers')->insert(['user_id' => $customer->id, 'company_name' => 'Perusahaan uji']);
            DB::table('user_profiles')->insert(['user_id' => $customer->id]);
        }
        $this->booking($customerA, 'export-a1', '2035-04-01 10:00:00', 100, $technician);
        $this->booking($customerA, 'export-a2', '2035-04-02 18:00:00', 600, $technician);
        $this->booking($customerB, 'export-b', '2035-04-02 12:00:00', 600);
        $query = '?from_booking_date=2035-04-01&to_booking_date=2035-04-02&size=1&page=1';

        $response = $this->get('/api/v1/admin/service/export' . $query, $this->auth($ho));
        $response->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $book = $this->readWorkbook($response->streamedContent());
        $sheet = $book->getActiveSheet();
        $this->assertSame(4, $sheet->getHighestDataRow());
        $this->assertSame('No. Booking', $sheet->getCell('A1')->getValue());
        for ($row = 2; $row <= 4; $row++) {
            if ($sheet->getCell('A' . $row)->getValue() === 'export-a2') {
                $this->assertSame('=1+1', $sheet->getCell('D' . $row)->getValue());
                $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('D' . $row)->getDataType());
                $this->assertSame('Perusahaan uji', $sheet->getCell('E' . $row)->getValue());
                $this->assertSame('Cabang A', $sheet->getCell('F' . $row)->getValue());
                $this->assertSame('Finish', $sheet->getCell('K' . $row)->getValue());
                $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('C' . $row)->getDataType());
            }
        }
        $book->disconnectWorksheets();

        $this->assertExportCodes($admin, $query, ['export-a1', 'export-a2']);
        $this->assertExportCodes($noBranch, $query, []);
        $this->assertExportCodes($ho, $query . '&branch_id=' . $b, ['export-b']);
        $this->assertExportCodes($ho, $query . '&status=finish', ['export-a2', 'export-b']);
        $this->assertExportCodes($ho, '?from_booking_date=2035-04-02&to_booking_date=2035-04-02', ['export-a2', 'export-b']);
        $this->assertExportCodes($head, $query . '&status=pending', []);
        $this->assertExportCodes($technician, $query, ['export-a2']);
        $this->getJson('/api/v1/admin/service/export' . $query . '&branch_id=' . $b, $this->auth($admin))->assertForbidden();
        $this->getJson('/api/v1/admin/service/export' . $query, $this->auth($customerA))->assertForbidden();
        $this->getJson('/api/v1/admin/service' . $query, $this->auth($noBranch))
            ->assertOk()->assertJsonPath('data_body.services_paginated.total', 0);
    }

    private function assertExportCodes(User $user, string $query, array $expected): void
    {
        $response = $this->get('/api/v1/admin/service/export' . $query, $this->auth($user));
        $response->assertOk();
        $book = $this->readWorkbook($response->streamedContent());
        $sheet = $book->getActiveSheet();
        $codes = [];
        for ($i = 2; $i <= $sheet->getHighestDataRow(); $i++) $codes[] = $sheet->getCell('A' . $i)->getValue();
        sort($codes);
        sort($expected);
        $this->assertSame($expected, $codes);
        $book->disconnectWorksheets();
    }

    private function readWorkbook(string $bytes): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'export-test');
        file_put_contents($path, $bytes);
        try { return (new Xlsx())->load($path); } finally { @unlink($path); }
    }

    private function auth(User $user): array
    {
        return ['Authorization' => 'Bearer ' . JWTAuth::fromUser($user), 'Accept' => 'application/json'];
    }

    private function user(string $type, array $branches = [], string $name = 'User uji'): User
    {
        $id = (string) Str::uuid();
        $user = User::create(['id' => $id, 'name' => $name, 'email' => $id . '@example.test', 'password' => bcrypt('password'),
            'mobile_number' => '08123456789', 'type' => $type, 'is_active' => true]);
        $user->branches()->attach($branches);
        return $user;
    }

    private function booking(User $customer, string $code, string $date, int $status, ?User $technician = null): void
    {
        $machine = (string) Str::uuid();
        DB::table('machines')->insert(['id' => $machine, 'name' => 'Mesin uji', 'type' => 'Printer', 'user_id' => $customer->id]);
        DB::table('services')->insert(['id' => (string) Str::uuid(), 'booking_code' => $code, 'status' => $status,
            'branch_id' => $customer->branches()->first()?->id,
            'user_customer_id' => $customer->id, 'user_technician_id' => $technician?->id, 'machine_id' => $machine,
            'booking_datetime' => $date, 'created_at' => $date, 'updated_at' => $date]);
    }
}
