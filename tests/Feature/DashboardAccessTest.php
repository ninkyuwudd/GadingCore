<?php

namespace Tests\Feature;

use App\Entities\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class DashboardAccessTest extends TestCase
{
    use DatabaseTransactions;

    public function test_dashboard_scopes_bookings_to_authorized_branches_and_date_range(): void
    {
        $branchA = (string) Str::uuid();
        $branchB = (string) Str::uuid();
        foreach ([$branchA, $branchB] as $id) {
            DB::table('branches')->insert(['id' => $id, 'name' => 'Test branch', 'is_active' => 1]);
        }

        $ho = $this->makeUser('SUPER_ADMIN');
        $admin = $this->makeUser('ADMIN', [$branchA]);
        $noBranch = $this->makeUser('ADMIN');
        $technician = $this->makeUser('TECH', [$branchA]);
        $otherTechnician = $this->makeUser('TECH', [$branchA]);
        DB::table('user_technicians')->insert(['user_id' => $technician->id]);
        $customerA = $this->makeUser('CUSTOMER', [$branchA]);
        $customerB = $this->makeUser('CUSTOMER', [$branchB]);
        $customerA->branches()->attach($branchB);
        $this->makeBooking($customerA, 'test-a', '2035-04-01 10:00:00', 100, $branchA);
        $this->makeBooking($customerB, 'test-b', '2035-04-02 18:00:00', 600, $branchB);
        DB::table('services')->where('booking_code', 'test-a')->update(['user_technician_id' => $technician->id]);

        $query = '?date_from=2035-04-01&date_to=2035-04-02';
        $hoResponse = $this->getJson('/api/v1/admin/dashboard' . $query, $this->headers($ho));
        $hoResponse->assertOk()->assertJsonCount(2, 'data_body.booking_services')
            ->assertJsonPath('data_body.total_customers', 2);

        $adminResponse = $this->getJson('/api/v1/admin/dashboard' . $query, $this->headers($admin));
        $adminResponse->assertOk()->assertJsonCount(1, 'data_body.booking_services')
            ->assertJsonPath('data_body.booking_services.0.booking_code', 'test-a')
            ->assertJsonPath('data_body.total_customers', 1);

        $this->getJson('/api/v1/admin/dashboard' . $query . '&branch_id=' . $branchB, $this->headers($admin))->assertStatus(403);
        $this->getJson('/api/v1/admin/dashboard' . $query, $this->headers($noBranch))
            ->assertOk()->assertJsonCount(0, 'data_body.booking_services');
        $this->getJson('/api/v1/admin/dashboard' . $query, $this->headers($customerA))->assertStatus(403);

        $this->getJson('/api/v1/admin/dashboard' . $query . '&branch_id=' . $branchB, $this->headers($ho))
            ->assertOk()->assertJsonCount(1, 'data_body.booking_services');
        $this->getJson('/api/v1/admin/dashboard?date_from=2035-04-02&date_to=2035-04-02', $this->headers($ho))
            ->assertOk()->assertJsonCount(1, 'data_body.booking_services')
            ->assertJsonPath('data_body.booking_services.0.booking_code', 'test-b');
        $this->getJson('/api/v1/admin/user/search?type=TECH', $this->headers($noBranch))
            ->assertOk()->assertJsonCount(0, 'data_body.users');
        $this->getJson('/api/v1/admin/dashboard' . $query, $this->headers($technician))
            ->assertOk()->assertJsonCount(1, 'data_body.booking_services');
        $this->getJson('/api/v1/admin/dashboard' . $query . '&technician_id=' . $otherTechnician->id, $this->headers($technician))
            ->assertStatus(403);
    }

    private function makeUser(string $type, array $branches = []): User
    {
        $id = (string) Str::uuid();
        $user = User::create([
            'id' => $id, 'name' => 'Dashboard test', 'email' => $id . '@example.test',
            'password' => bcrypt('test-password'), 'mobile_number' => '08123456789',
            'type' => $type, 'is_active' => true,
        ]);
        $user->branches()->attach($branches);
        return $user;
    }

    private function makeBooking(User $customer, string $code, string $date, int $status, string $branch): void
    {
        $machine = (string) Str::uuid();
        DB::table('machines')->insert(['id' => $machine, 'name' => 'Test machine', 'type' => 'Printer', 'user_id' => $customer->id]);
        DB::table('services')->insert([
            'id' => (string) Str::uuid(), 'booking_code' => $code, 'status' => $status,
            'user_customer_id' => $customer->id, 'machine_id' => $machine,
            'branch_id' => $branch,
            'created_at' => $date, 'updated_at' => $date,
        ]);
    }

    private function headers(User $user): array
    {
        return ['Authorization' => 'Bearer ' . JWTAuth::fromUser($user)];
    }
}
