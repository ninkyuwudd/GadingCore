<?php

namespace Tests\Feature;

use App\Entities\Inbox;
use App\Entities\User;
use App\UseCases\Notification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class BranchGpsNotificationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_branch_activity_and_first_assignment_notifications(): void
    {
        $a = $this->branch('Cabang Uji Aktif');
        $b = $this->branch('Cabang Uji Nonaktif');
        DB::table('branches')->where('id', $b)->update(['is_active' => false]);
        $ho = $this->user('SUPER_ADMIN');
        $head = $this->user('HEAD_TECH', [$a]);
        $customer = $this->user('CUSTOMER', [$a]);
        $technician = $this->user('TECH', [$a]);
        $replacement = $this->user('TECH', [$a]);
        $outsider = $this->user('TECH', [$b]);
        DB::table('user_technicians')->insert([['user_id' => $technician->id], ['user_id' => $replacement->id], ['user_id' => $outsider->id], ['user_id' => $head->id]]);
        $service = $this->service($customer, $technician);
        DB::table('services')->where('id', $service)->update(['user_technician_id' => null, 'status' => 200]);
        DB::table('service_details')->insert(['id' => (string) Str::uuid(), 'service_id' => $service]);
        $assign = '/api/v1/admin/service/' . $service . '/assign';
        $this->putJson($assign, ['user_technician_id' => $outsider->id], $this->auth($head))->assertForbidden();
        $this->putJson($assign, ['user_technician_id' => $technician->id], $this->auth($head))->assertOk();
        $this->assertDatabaseHas('inboxes', ['user_id' => $technician->id, 'type' => 'NEW_ASSIGN']);
        $this->assertDatabaseHas('inboxes', ['user_id' => $customer->id, 'type' => 'BOOKING_ASSIGNED_TECHNICIAN']);
        $this->putJson($assign, ['user_technician_id' => $replacement->id], $this->auth($head))->assertOk();
        $this->assertDatabaseHas('inboxes', ['user_id' => $technician->id, 'type' => 'TECHNICIAN_REASSIGN']);
        $this->assertDatabaseHas('inboxes', ['user_id' => $replacement->id, 'type' => 'TECHNICIAN_REASSIGN']);
        $this->getJson('/api/v1/admin/branch?keyword=Cabang%20Uji&is_active=false', $this->auth($ho))
            ->assertOk()->assertJsonCount(1, 'data_body.branches_paginated.data')
            ->assertJsonPath('data_body.branches_paginated.data.0.id', $b);
    }

    public function test_status_notification_reaches_involved_roles_without_cross_branch_delivery(): void
    {
        $a = $this->branch('Status A');
        $b = $this->branch('Status B');
        $admin = $this->user('ADMIN', [$a]);
        $head = $this->user('HEAD_TECH', [$a]);
        $technician = $this->user('TECH', [$a]);
        $customer = $this->user('CUSTOMER', [$a]);
        $otherAdmin = $this->user('ADMIN', [$b]);
        DB::table('user_technicians')->insert([['user_id' => $technician->id], ['user_id' => $head->id]]);
        $id = $this->service($customer, $technician);
        DB::table('services')->where('id', $id)->update(['user_admin_id' => $admin->id, 'user_head_technician_id' => $head->id]);
        $service = \App\Entities\Service::findOrFail($id);
        app(Notification::class)->serviceStatusChanged($service, $admin->id, 'Ditolak', 'ditolak');
        foreach ([$head, $technician, $customer] as $recipient) {
            $this->assertSame(1, Inbox::where('user_id', $recipient->id)->where('type', 'SERVICE_STATUS_CHANGED')->count());
        }
        $this->assertSame(0, Inbox::whereIn('user_id', [$admin->id, $otherAdmin->id])->where('type', 'SERVICE_STATUS_CHANGED')->count());
    }

    public function test_push_gateway_and_token_refresh_use_the_existing_account(): void
    {
        $branch = $this->branch('Push A');
        $admin = $this->user('ADMIN', [$branch]);
        $customer = $this->user('CUSTOMER', [$branch]);
        $this->postJson('/api/v1/auth/device-token', ['device_token' => 'test-device-token'], $this->auth($admin))->assertOk();
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'device_token' => 'test-device-token']);
        config(['services.notification.url' => 'https://notifications.test']);
        Http::fake(['notifications.test/*' => Http::response([], 200)]);
        app(Notification::class)->bookingNewEntry($customer->id, (string) Str::uuid(), 'PUSH-TEST');
        Http::assertSent(fn ($request) => $request->url() === 'https://notifications.test/notification'
            && $request['notification'][0]['data']['token'] === 'test-device-token');
    }

    public function test_location_is_recorded_by_assigned_technician_and_visible_only_to_authorized_branches(): void
    {
        $a = $this->branch('GPS A');
        $b = $this->branch('GPS B');
        $ho = $this->user('SUPER_ADMIN');
        $adminA = $this->user('ADMIN', [$a]);
        $adminB = $this->user('ADMIN', [$b]);
        $withoutBranch = $this->user('ADMIN');
        $customer = $this->user('CUSTOMER', [$a]);
        $technician = $this->user('TECH', [$a]);
        $otherTechnician = $this->user('TECH', [$b]);
        DB::table('user_technicians')->insert(['user_id' => $technician->id]);
        $service = $this->service($customer, $technician);
        $url = '/api/v1/admin/service/' . $service . '/geo-location';
        $position = ['location' => 'Lokasi uji', 'geo_latitude' => -7.25, 'geo_longitude' => 112.75, 'accuracy_meters' => 15.5];

        $this->postJson($url, $position, $this->auth($otherTechnician))->assertForbidden();
        $this->postJson($url, array_merge($position, ['geo_latitude' => 120]), $this->auth($technician))->assertStatus(400);
        $this->postJson($url, $position, $this->auth($technician))->assertOk();
        $this->assertDatabaseHas('location_tracking_logs', ['service_id' => $service, 'user_id' => $technician->id]);
        $path = '/api/v1/admin/service/technician-locations';
        $this->getJson($path . '?branch_id=' . $a, $this->auth($ho))->assertOk()->assertJsonCount(1, 'data_body.locations')
            ->assertJsonPath('data_body.locations.0.technician_id', $technician->id)
            ->assertJsonPath('data_body.locations.0.accuracy_meters', 15.5);
        $this->getJson($path, $this->auth($adminA))->assertOk()->assertJsonCount(1, 'data_body.locations');
        $this->getJson($path, $this->auth($adminB))->assertOk()->assertJsonCount(0, 'data_body.locations');
        $this->getJson($path, $this->auth($withoutBranch))->assertOk()->assertJsonCount(0, 'data_body.locations');
        $this->getJson($path . '?branch_id=' . $a, $this->auth($adminB))->assertForbidden();
        $this->getJson($path, $this->auth($customer))->assertForbidden();
        DB::table('user_technicians')->insert(['user_id' => $otherTechnician->id]);
        DB::table('services')->where('id', $service)->update(['user_technician_id' => $otherTechnician->id]);
        $this->getJson($path . '?branch_id=' . $a, $this->auth($ho))->assertOk()->assertJsonCount(0, 'data_body.locations');
        DB::table('location_tracking_logs')->where('service_id', $service)->update(['recorded_at' => '2020-01-01 00:00:00']);
        $this->postJson($url, $position, $this->auth($otherTechnician))->assertOk();
        $this->getJson($path . '?branch_id=' . $a, $this->auth($ho))->assertOk()
            ->assertJsonPath('data_body.locations.0.technician_id', $otherTechnician->id);
        $this->postJson($url, array_merge($position, ['location' => 'Lokasi terbaru']), $this->auth($otherTechnician))->assertOk();
        $this->getJson($path . '?branch_id=' . $a, $this->auth($ho))->assertOk()
            ->assertJsonPath('data_body.locations.0.location', 'Lokasi terbaru');
    }

    public function test_inbox_delivery_is_branch_scoped_and_read_requires_ownership(): void
    {
        $a = $this->branch('Notif A');
        $b = $this->branch('Notif B');
        $adminA = $this->user('ADMIN', [$a]);
        $adminB = $this->user('ADMIN', [$b]);
        $customer = $this->user('CUSTOMER', [$a]);
        $customerNoBranch = $this->user('CUSTOMER');
        app(Notification::class)->bookingNewEntry($customerNoBranch->id, (string) Str::uuid(), 'NO-BRANCH');
        $this->assertSame(0, Inbox::where('user_id', $adminA->id)->count());
        app(Notification::class)->bookingNewEntry($customer->id, (string) Str::uuid(), 'BOOKING-A');
        $inbox = Inbox::where('user_id', $adminA->id)->where('type', 'NEW_BOOKING_ENTRY')->firstOrFail();
        $this->assertDatabaseMissing('inboxes', ['user_id' => $adminB->id, 'type' => 'NEW_BOOKING_ENTRY']);
        $this->postJson('/api/v1/inbox/read/' . $inbox->id, [], $this->auth($adminB))->assertNotFound();
        $this->assertDatabaseHas('inboxes', ['id' => $inbox->id, 'is_read' => false]);
        $this->postJson('/api/v1/inbox/read/' . $inbox->id, [], $this->auth($adminA))->assertOk();
        $this->assertDatabaseHas('inboxes', ['id' => $inbox->id, 'is_read' => true]);
    }

    private function branch(string $name): string
    {
        $id = (string) Str::uuid();
        DB::table('branches')->insert(['id' => $id, 'name' => $name, 'is_active' => true]);
        return $id;
    }

    private function user(string $type, array $branches = []): User
    {
        $id = (string) Str::uuid();
        $user = User::create(['id' => $id, 'name' => 'Test user', 'email' => $id . '@example.test',
            'password' => bcrypt('password'), 'mobile_number' => '08123456789', 'type' => $type, 'is_active' => true]);
        $user->branches()->attach($branches);
        return $user;
    }

    private function service(User $customer, User $technician): string
    {
        $id = (string) Str::uuid();
        $machine = (string) Str::uuid();
        DB::table('machines')->insert(['id' => $machine, 'name' => 'Test', 'user_id' => $customer->id]);
        DB::table('services')->insert(['id' => $id, 'booking_code' => 'TEST-GPS', 'status' => 300,
            'user_customer_id' => $customer->id, 'user_technician_id' => $technician->id, 'machine_id' => $machine]);
        return $id;
    }

    private function auth(User $user): array
    {
        return ['Authorization' => 'Bearer ' . JWTAuth::fromUser($user)];
    }
}
