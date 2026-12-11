<?php

namespace Tests\Unit;

use App\Repositories\BranchRepository;
use App\UseCases\Branch;
use Illuminate\Support\Collection;
use Mockery;
use PHPUnit\Framework\TestCase;

class BranchCoverageTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_coverage_only_does_not_return_unrelated_branches(): void
    {
        $repo = Mockery::mock(BranchRepository::class);
        $repo->shouldReceive('getByCityID')->once()->with('1101')->andReturn(new Collection());
        $repo->shouldReceive('getByCityNameExact')->once()->with('Aceh Selatan')->andReturn(new Collection());
        $repo->shouldNotReceive('findWhere');

        $branches = (new Branch($repo))->getByCity([
            'city_id' => '1101', 'city' => 'Aceh Selatan', 'coverage_only' => true,
        ]);

        $this->assertCount(0, $branches);
    }

    public function test_default_call_retains_all_branch_fallback(): void
    {
        $repo = Mockery::mock(BranchRepository::class);
        $repo->shouldReceive('getByCityID')->once()->with('1101')->andReturn(new Collection());
        $repo->shouldReceive('findWhere')->once()->with(['is_active' => true])
            ->andReturn(new Collection([(object) ['id' => 'branch-a']]));

        $branches = (new Branch($repo))->getByCity(['city_id' => '1101']);

        $this->assertCount(1, $branches);
    }
}
