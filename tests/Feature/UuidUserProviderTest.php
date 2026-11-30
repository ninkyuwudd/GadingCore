<?php

namespace Tests\Feature;

use App\Auth\UuidUserProvider;
use App\Entities\User;
use Tests\TestCase;

class UuidUserProviderTest extends TestCase
{
    public function test_numeric_legacy_id_is_rejected_before_postgresql_query(): void
    {
        config(['database.default' => 'pgsql']);
        $provider = new UuidUserProvider(app('hash'), User::class);

        $this->assertNull($provider->retrieveById('1'));
        $this->assertNull($provider->retrieveById(1));
    }
}
