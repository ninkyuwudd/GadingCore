<?php

namespace Tests\Feature;

use App\Repositories\ServiceRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DemoBookingNumberTest extends TestCase
{
    public function test_demo_booking_codes_do_not_change_normal_sequence(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('services', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('booking_code');
            $table->timestamps();
        });
        DB::table('services')->insert([
            ['id' => 'real', 'booking_code' => '25120011', 'created_at' => '2025-12-01 12:00:00'],
            ['id' => 'demo', 'booking_code' => 'DEMO0001', 'created_at' => '2026-01-01 12:00:00'],
        ]);
        $this->assertSame(date('ym') . '0012', app(ServiceRepository::class)->generateBookingCode());
    }
}
