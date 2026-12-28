<?php

namespace App\Services\Files;

use App\Models\File;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Fichier de la GED qui sert de vignette à une ligne de devis / commande quand
 * le détail de ligne n'a pas d'image (`picture`, posée par RadQuote, Nest4Quote
 * ou un .sym).
 *
 * Le serveur ne dessine rien : il désigne le fichier, le navigateur en rend la
 * miniature (files.thumbnail_path) et la dépose pour les affichages suivants.
 *
 * Fichier cherché sur la ligne, puis sur son article. Seuls les rôles de
 * géométrie comptent : la page d'un cahier des charges joint en « autre » ne
 * doit pas passer pour la pièce.
 */
class LineThumbnailFile
{
    private const ROLES = [FileRole::PLAN, FileRole::VECTOR, FileRole::MODEL_3D, FileRole::PHOTO];

    /** Types que le navigateur sait dessiner, du plus lisible en petit au plus lourd. */
    private const KINDS = [
        FileKindResolver::KIND_VECTOR,
        FileKindResolver::KIND_CAD2D,
        FileKindResolver::KIND_IMAGE,
        FileKindResolver::KIND_DOC,
        FileKindResolver::KIND_BREP,
    ];

    /** Colonnes lues, pour un chargement groupé (`files` => fn ($q) => $q->select(...)). */
    public const COLUMNS = ['files.id', 'files.kind', 'files.extension', 'files.original_file_name', 'files.name', 'files.size', 'files.thumbnail_path', 'files.superseded_at'];

    /** Ordre d'affichage des types de fichier (pastilles après la désignation). */
    private const TYPE_ORDER = ['doc', 'cad2d', 'vector', 'brep', 'mesh', 'nc', 'image', 'sheet', 'mail', 'archive', 'other'];

    /**
     * Types de fichier disponibles dans la GED de la ligne et de son article
     * (dernières versions seulement) : une entrée par extension, avec le nombre
     * de fichiers et leurs noms (infobulle). Lit les fichiers déjà chargés.
     *
     * @return list<array{extension: string, kind: ?string, count: int, names: list<string>, sources: list<string>}>
     */
    public static function types(Model $line): array
    {
        $types = [];
        foreach (['line' => $line, 'product' => $line->Product ?? null] as $source => $owner) {
            if (! $owner) {
                continue;
            }
            foreach ($owner->files ?? collect() as $file) {
                if ($file->superseded_at !== null || blank($file->extension)) {
                    continue;
                }
                $ext = strtolower($file->extension);
                $types[$ext] ??= ['extension' => $ext, 'kind' => $file->kind, 'count' => 0, 'names' => [], 'sources' => [], 'ids' => []];
                if (! in_array($source, $types[$ext]['sources'], true)) {
                    $types[$ext]['sources'][] = $source;
                }
                if (isset($types[$ext]['ids'][$file->id])) {
                    continue; // même fichier rattaché à la ligne et à l'article : compté une fois
                }
                $types[$ext]['ids'][$file->id] = true;
                $types[$ext]['count']++;
                $types[$ext]['names'][] = $file->original_file_name ?: $file->name;
            }
        }

        $order = array_flip(self::TYPE_ORDER);
        usort($types, fn ($a, $b) => [$order[$a['kind']] ?? 99, $a['extension']] <=> [$order[$b['kind']] ?? 99, $b['extension']]);

        return array_map(function ($t) {
            unset($t['ids']);
            $t['names'] = array_slice($t['names'], 0, 10);

            return $t;
        }, $types);
    }

    /**
     * Résumé du fichier retenu pour la ligne, ou null.
     */
    public static function forLine(Model $line): ?array
    {
        foreach ([$line, $line->Product ?? null] as $owner) {
            if ($owner && ($file = self::pick($owner->files ?? collect()))) {
                return self::summary($file);
            }
        }

        return null;
    }

    /**
     * Une miniature déjà rendue l'emporte (l'image ne change pas d'un affichage
     * à l'autre), puis le type le plus lisible, puis le fichier principal.
     */
    public static function pick(Collection $files): ?File
    {
        return $files
            // Une ancienne version garde sa miniature : elle ne doit pas l'emporter sur la dernière.
            ->filter(fn (File $file) => $file->superseded_at === null
                && in_array($file->pivot->role ?? null, self::ROLES, true)
                && in_array($file->kind, self::KINDS, true))
            ->sortBy(fn (File $file) => [
                filled($file->thumbnail_path) ? 0 : 1,
                array_search($file->kind, self::KINDS, true),
                $file->pivot->is_primary ? 0 : 1,
                $file->id,
            ])
            ->first();
    }

    public static function summary(File $file): array
    {
        return [
            'id'                  => $file->id,
            'kind'                => $file->kind,
            'extension'           => $file->extension,
            'name'                => $file->original_file_name ?: $file->name,
            // Un STEP trop lourd n'est pas dessiné à l'affichage d'une liste.
            'size'                => (int) $file->size,
            'view_url'            => $file->view_url,
            'thumbnail_url'       => $file->thumbnail_url,
            'thumbnail_store_url' => route('files.json.thumbnail', ['file' => $file->id]),
        ];
    }
}
