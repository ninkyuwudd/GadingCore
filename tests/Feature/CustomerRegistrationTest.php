<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerRegistrationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_customer_can_register_with_required_role_and_profile(): void
    {
        Mail::fake();
        Role::firstOrCreate(['name' => 'customer', 'guard_name' => 'api'], ['name_alias' => 'Pelanggan']);
        $email = 'registration-'.Str::random(12).'@example.test';
        $phone = '089'.random_int(100000000, 999999999);
        $response = $this->postJson('/api/v1/auth/register', [
            'full_name' => 'Test Pelanggan', 'email' => $email,
            'mobile_number' => $phone, 'password' => 'Password-Test123',
        ]);
        $response->assertOk()->assertJsonPath('data_body.user_type', 'CUSTOMER')
            ->assertJsonPath('data_body.otp_verified', false)->assertJsonStructure(['data_body' => ['token', 'user']]);
        $user = \App\Entities\User::where('email', $email)->firstOrFail();
        $this->assertTrue($user->hasRole('customer'));
        $this->assertDatabaseHas('user_profiles', ['user_id' => $user->id, 'full_name' => 'Test Pelanggan']);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'mobile_number' => $phone]);
        $this->assertDatabaseHas('user_customers', ['user_id' => $user->id]);
    }
}
