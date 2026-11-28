<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RegionApiTest extends TestCase
{
    public function test_region_lists_are_filtered_paginated_and_mapped_for_existing_clients(): void
    {
        Cache::flush();
        Http::fake([
            '*/provinces.json' => Http::response(['data' => [
                ['id' => '35', 'name' => 'Jawa Timur'],
                ['id' => '32', 'name' => 'Jawa Barat'],
            ]]),
            '*/regencies/35.json' => Http::response(['data' => [
                ['id' => '35.05', 'name' => 'Kabupaten Blitar'],
            ]]),
            '*/districts/35.05.json' => Http::response(['data' => [
                ['id' => '35.05.01', 'name' => 'Wonotirto'],
            ]]),
            '*/villages/35.05.01.json' => Http::response(['data' => [
                ['id' => '35.05.01.2001', 'name' => 'Contoh', 'postal_code' => '66173'],
            ]]),
        ]);
        $this->getJson('/api/v1/region/province?name=Timur&limit=1')
            ->assertOk()->assertJsonPath('data_body.provinces_paginated.meta.total', 1)
            ->assertJsonPath('data_body.provinces_paginated.data.0.code', '35');
        $this->getJson('/api/v1/region/regency?provinceCode=35')
            ->assertOk()->assertJsonPath('data_body.regencies_paginated.data.0.code', '3505')
            ->assertJsonPath('data_body.regencies_paginated.data.0.type', 'Kabupaten');
        $this->getJson('/api/v1/region/district?regencyCode=3505')
            ->assertOk()->assertJsonPath('data_body.districts_paginated.data.0.code', '350501');
        $this->getJson('/api/v1/region/village?districtCode=350501')
            ->assertOk()->assertJsonPath('data_body.villages_paginated.data.0.code', '3505012001')
            ->assertJsonPath('data_body.villages_paginated.data.0.postalCode', '66173');
    }

    public function test_missing_invalid_or_unavailable_upstream_does_not_return_fake_data(): void
    {
        Cache::flush();
        Http::fake(['*' => Http::response([], 503)]);
        $this->getJson('/api/v1/region/district?regencyCode=bad')->assertStatus(422);
        $this->getJson('/api/v1/region/province')->assertStatus(503);
    }
}
