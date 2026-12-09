<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedLocale;
use Illuminate\Database\Seeder;
use App\Models\Methods\MethodsServices;
use App\Models\Methods\MethodsRessources;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class MethodsRessourcesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Retrieve the service with the code 'COMPO'
        $compoService = MethodsServices::where('code', 'COMPO')->first();

        // Check if the service exists
        if (!$compoService) {
            $this->command->error('The service with the code "COMPO" does not exist.');
            return;
        }

        // Resources to insert
        $resources = [
            ['ordre' => 1, 'code' => 'LASER_TRUMP', 'mask_time' => 2, 'capacity' => 100, 'section_id' => 1, 'color' => '#FF5733'],
            ['ordre' => 2, 'code' => 'CNC_MAZAK', 'mask_time' => 2, 'capacity' => 80, 'section_id' => 4, 'color' => '#33FF57'],
            ['ordre' => 3, 'code' => 'IMPRESSION_3D', 'mask_time' => 1, 'capacity' => 60, 'section_id' => 4, 'color' => '#3357FF'],
            ['ordre' => 4, 'code' => 'MIG_WELDING', 'mask_time' => 2, 'capacity' => 50, 'section_id' => 2, 'color' => '#FFC300'],
            ['ordre' => 5, 'code' => 'PRESS', 'mask_time' => 2, 'capacity' => 90, 'section_id' => 3, 'color' => '#C70039'],
            ['ordre' => 6, 'code' => 'PLASMA_CUT', 'mask_time' => 2, 'capacity' => 85, 'section_id' => 4, 'color' => '#900C3F'],
            ['ordre' => 7, 'code' => 'PAINT_BOOTH', 'mask_time' => 2, 'capacity' => 40, 'section_id' => 4, 'color' => '#581845'],
            ['ordre' => 8, 'code' => 'SAND_BLAST', 'mask_time' => 1, 'capacity' => 70, 'section_id' => 4, 'color' => '#DAF7A6'],
            ['ordre' => 9, 'code' => 'WATER_JET', 'mask_time' => 2, 'capacity' => 75, 'section_id' => 4, 'color' => '#FFC0CB'],
            ['ordre' => 10, 'code' => 'BENDING_MACHINE', 'mask_time' => 2, 'capacity' => 65, 'section_id' => 4, 'color' => '#808080'],
        ];

        // Insert the resources
        foreach ($resources as $resource) {
            [$label, $comment] = __('seeders.resources.' . $resource['code'], [], SeedLocale::locale());

            MethodsRessources::create(array_merge($resource, [
                'label' => $label,
                'comment' => $comment,
                'methods_services_id' => $compoService->id,
            ]));
        }

        $this->command->info('Ressources check');
    }

}
