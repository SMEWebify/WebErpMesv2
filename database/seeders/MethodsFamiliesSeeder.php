<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedLocale;
use Illuminate\Database\Seeder;
use App\Models\Methods\MethodsFamilies;
use App\Models\Methods\MethodsServices;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class MethodsFamiliesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
            // Retrieve the service with the code 'COMPO'
            $compoService = MethodsServices::where('code', 'COMPO')->first();

            // Check that the service exists
            if (!$compoService) {
                $this->command->error('The service with the code "COMPO" does not exist.');
                return;
            }
    
            // The article families to insert
            $families = [
                ['code' => 'VIS'],
                ['code' => 'TOL'],
                ['code' => 'BAR'],
                ['code' => 'RAC'],
                ['code' => 'TUB'],
                ['code' => 'PRO'],
                ['code' => 'PLA'],
                ['code' => 'CAB'],
                ['code' => 'ROU'],
                ['code' => 'RES'],
            ];
    
            // Insert the article families with the service 'COMPO'
            foreach ($families as $family) {
                MethodsFamilies::create([
                    'code' => $family['code'],
                    'label' => SeedLocale::text('families.' . $family['code']),
                    'methods_services_id' => $compoService->id,
                ]);
            }
    
            $this->command->info('Fammillies check');
    }
}
