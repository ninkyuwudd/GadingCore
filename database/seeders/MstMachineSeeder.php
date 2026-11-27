<?php

namespace Database\Seeders;

use App\Entities\MstMachine;
use App\Entities\MachineCategory;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class MstMachineSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Read the JSON file
        $json = file_get_contents(database_path('source/mst_machines.json'));
        $data = json_decode($json, true);

        $category = MachineCategory::firstOrCreate(
            ['name' => 'Printer'],
            ['id' => Str::uuid(), 'is_active' => true]
        );

        // Insert data into the database
        foreach ($data as $d) {

            $image_names = explode('-', $d['image']);

            // $photo_image = $image_base_path . $d['image'];
            $photo_image = $d['image'];

            MstMachine::create([
                'id' => Str::uuid(),
                'barcode_code' => $image_names[0],
                'name' => $d['title'],
                'code' => $image_names[0],
                'machine_category_id' => $category->id,
                'photo_img' => $photo_image,
                'barcode_img' => null,
            ]);
        }
    }
}
