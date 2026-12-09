<?php

namespace Database\Seeders;

use App\Models\Methods\MethodsUnits;
use Database\Seeders\Concerns\SeedLocale;
use Illuminate\Database\Seeder;

class MethodsUnitTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $units = array(
                array(
                    'code' => 'KG',
                    'type' => '1',
                ),
                array(
                    'code' => 'MM',
                    'type' => '2',
                ),
                array(
                    'code' => 'UNIT',
                    'type' => '5',
                ),
        );

        foreach ($units as $unit) {
            MethodsUnits::create([
                'code' => $unit['code'],
                'label' => SeedLocale::text('units.' . $unit['code']),
                'type' => $unit['type'],
            ]);
        }
    }
}
