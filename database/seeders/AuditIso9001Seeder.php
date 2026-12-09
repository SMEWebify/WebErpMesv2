<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedLocale;
use Illuminate\Database\Seeder;
use App\Models\Audit\AuditChecklist;
use App\Models\Audit\AuditChecklistItem;

class AuditIso9001Seeder extends Seeder
{
    public function run(): void
    {
        // Contenu dans la langue du seed : database/seeders/data/audit-iso9001.{langue}.php
        $data = SeedLocale::data('audit-iso9001');
        $checklists = $data['checklists'];
        $defaultProcesses = $data['processes'];

        foreach ($checklists as $checklistData) {
            $items = $checklistData['items'];
            unset($checklistData['items']);
            $checklistData['is_default'] = true;

            $checklist = AuditChecklist::firstOrCreate(
                ['title' => $checklistData['title'], 'iso_clause' => $checklistData['iso_clause']],
                $checklistData
            );

            foreach ($items as $index => $item) {
                AuditChecklistItem::firstOrCreate(
                    [
                        'audit_checklist_id' => $checklist->id,
                        'question'           => $item['question'],
                    ],
                    [
                        'iso_clause'  => $item['iso_clause'],
                        'order_index' => $index,
                    ]
                );
            }
        }

        foreach ($defaultProcesses as $processData) {
            \App\Models\Audit\AuditProcess::firstOrCreate(
                ['name' => $processData['name']],
                $processData
            );
        }
    }
}
