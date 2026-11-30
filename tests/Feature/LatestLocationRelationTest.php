<?php

namespace Tests\Feature;

use App\Entities\Service;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LatestLocationRelationTest extends TestCase
{
    public function test_latest_location_works_for_multiple_services_and_timestamp_ties(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('services', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->integer('status');
        });
        Schema::create('location_tracking_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('service_id');
            $table->timestamp('recorded_at')->nullable();
            $table->integer('service_status');
        });
        DB::table('services')->insert([['id' => 'a', 'status' => 100], ['id' => 'b', 'status' => 100]]);
        DB::table('location_tracking_logs')->insert([
            ['id' => '1', 'service_id' => 'a', 'recorded_at' => '2026-01-01 09:00:00', 'service_status' => 100],
            ['id' => '2', 'service_id' => 'a', 'recorded_at' => '2026-01-01 10:00:00', 'service_status' => 100],
            ['id' => '3', 'service_id' => 'a', 'recorded_at' => '2026-01-01 10:00:00', 'service_status' => 100],
            ['id' => '4', 'service_id' => 'b', 'recorded_at' => '2026-01-01 08:00:00', 'service_status' => 100],
        ]);

        $services = Service::with('latestGeoLocationLog')->orderBy('id')->get();
        $this->assertSame('3', $services[0]->latestGeoLocationLog->id);
        $this->assertSame('4', $services[1]->latestGeoLocationLog->id);
        $this->assertSame(1, Service::whereHas('latestGeoLocationLog', fn ($query) => $query->where('location_tracking_logs.id', '3'))->count());
        $this->assertSame(0, Service::whereHas('latestGeoLocationLog', fn ($query) => $query->where('location_tracking_logs.id', '2'))->count());
    }
}
