<?php

namespace Database\Seeders;

use App\Models\Times\WorkShiftPattern;
use Database\Seeders\Concerns\SeedLocale;
use Illuminate\Database\Seeder;

/**
 * Régimes horaires standards. Aucun n'est marqué par défaut : tant que l'atelier
 * n'en choisit pas un, les horaires historiques (8h-18h, lundi-vendredi) restent
 * en vigueur et rien ne change dans les calculs.
 */
class WorkShiftPatternSeeder extends Seeder
{
    /** Lundi à vendredi. */
    private const WORKING_WEEK = [1, 2, 3, 4, 5];

    public function run(): void
    {
        $patterns = [
            [
                'code' => 'JOURNEE',
                'color' => '#3c8dbc',
                'slots' => [['08:00:00', '18:00:00', 'day']],
            ],
            [
                'code' => '1X8',
                'color' => '#00a65a',
                'slots' => [['06:00:00', '14:00:00', 'morning']],
            ],
            [
                'code' => '2X8',
                'color' => '#f39c12',
                'slots' => [
                    ['06:00:00', '14:00:00', 'morning'],
                    ['14:00:00', '22:00:00', 'afternoon'],
                ],
            ],
            [
                'code' => '3X8',
                'color' => '#dd4b39',
                'slots' => [
                    ['06:00:00', '14:00:00', 'morning'],
                    ['14:00:00', '22:00:00', 'afternoon'],
                    ['22:00:00', '06:00:00', 'night'],
                ],
            ],
        ];

        foreach ($patterns as $definition) {
            [$label, $comment] = __('seeders.shift_patterns.' . $definition['code'], [], SeedLocale::locale());

            $pattern = WorkShiftPattern::firstOrCreate(
                ['code' => $definition['code']],
                [
                    'label' => $label,
                    'is_default' => false,
                    'color' => $definition['color'],
                    'comment' => $comment,
                ]
            );

            if ($pattern->slots()->exists()) {
                continue;
            }

            foreach (self::WORKING_WEEK as $weekday) {
                foreach ($definition['slots'] as [$start, $end, $slot]) {
                    $pattern->slots()->create([
                        'weekday' => $weekday,
                        'start_time' => $start,
                        'end_time' => $end,
                        'label' => SeedLocale::text('shift_slots.' . $slot),
                    ]);
                }
            }
        }

        $this->command?->info('Work shift patterns check');
    }
}
