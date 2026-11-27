<?php

namespace Database\Seeders;

use App\Entities\Branch;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class BranchSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $branches = [
            [
                'name' => 'Gading Murni 1',
                'description' => 'Jl. Raya Kuningan No. 1, Kuningan, Jakarta Selatan, DKI Jakarta 12950',
                'cities' => ["3171"]
            ],
            [
                'name' => 'Gading Murni 2',
                'description' => 'Jl. Raya Cikarang - Cibarusah No. 27, Cikarang Utara, Bekasi, Jawa Barat 17530',
                'cities' => ["3216"]
            ],
        ];

        foreach ($branches as $data) {
            $branch = Branch::create([
                'id' => Str::uuid(),
                'name' => $data['name'],
                'description' => $data['description'],
                'is_active' => true
            ]);
            $branch->cities()->attach($data['cities']);
        }
    }
}
