<?php
namespace Database\Seeders;

use App\Entities\City;
use Illuminate\Database\Seeder;

class CitySeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        // Read the JSON file
        $json = file_get_contents(database_path('source/cities.json'));
        $data = json_decode($json, true);

        // Insert data into the database
        foreach ($data as $cityData) {
            City::create([
                'id' => $cityData['id'],
                'province_id' => $cityData['province_id'],
                'name' => $cityData['name'],
                'alt_name' => $cityData['alt_name'],
                'latitude' => $cityData['latitude'],
                'longitude' => $cityData['longitude'],
            ]);
        }
    }
}
