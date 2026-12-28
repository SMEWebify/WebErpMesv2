<?php

namespace App\Services\Workflow;

use App\Models\File;
use Illuminate\Database\Eloquent\Model;

/**
 * Détail déplié sous une ligne de devis ou de commande (écran des lignes) :
 * notes interne et client, matière du détail de ligne, fichiers de la GED de la
 * ligne (dernières versions). Lecture seule, chargé au premier dépliage avec la
 * gamme (`tasksForLineJson`).
 */
class LineExpandedDetail
{
    /**
     * @param  Model       $line    QuoteLines ou OrderLines (relation `files`)
     * @param  Model|null  $detail  QuoteLineDetails ou OrderLineDetails
     */
    public static function build(Model $line, ?Model $detail): array
    {
        $files = $line->files()
            ->whereNull('files.superseded_at')
            ->orderByDesc('fileables.is_primary')
            ->orderBy('files.id')
            ->get(['files.id', 'files.kind', 'files.extension', 'files.original_file_name', 'files.name']);

        return [
            'detail' => [
                'internal_comment' => self::text($detail?->internal_comment),
                'external_comment' => self::text($detail?->external_comment),
                'material'         => self::text($detail?->material),
                'thickness'        => $detail?->thickness ? (float) $detail->thickness : null,
                'finishing'        => self::text($detail?->finishing),
            ],
            'files' => $files->map(fn (File $file) => [
                'id'        => $file->id,
                'name'      => $file->original_file_name ?: $file->name,
                'extension' => strtoupper((string) $file->extension),
                'kind'      => $file->kind,
                'role'      => $file->pivot->role ?? null,
                'view_url'  => $file->view_url,
            ])->values(),
        ];
    }

    private static function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
