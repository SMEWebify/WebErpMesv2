<?php

namespace App\Services\Cad\Lxds;

use App\Models\File;
use App\Models\Workflow\Orders;
use App\Models\Workflow\Quotes;
use App\Services\Cad\Bvc\BvcGeometry;
use App\Services\Cad\Bvc\BvcSvg;
use App\Services\Files\FileRole;
use App\Services\Files\FileStorageService;
use Illuminate\Database\Eloquent\Model;

/**
 * Draws the nests of a CypCut project dropped in the GED of a quote or an
 * order, as BvcNestPreviews does for a BySoft job.
 *
 * The .lxds itself is download only. Each of its nests becomes an SVG filed
 * next to it — the sheet and the parts where they are cut — with the figures
 * of the nest in the comment.
 *
 * Only on a quote or an order: on a line, an SVG in the vector role would be
 * taken as the drawing of the part (thumbnail, nesting page).
 */
class LxdsNestPreviews
{
    public function __construct(private FileStorageService $files) {}

    public function supports(File $file, Model $entity): bool
    {
        return $file->extension === 'lxds'
            && ($entity instanceof Quotes || $entity instanceof Orders);
    }

    /**
     * File one SVG per nest on the entity.
     *
     * @return array<int, File>
     *
     * @throws \RuntimeException when the project is not readable
     */
    public function attach(string $path, File $source, Model $entity): array
    {
        $project = LxdsProject::read($path, pathinfo($source->original_file_name, PATHINFO_FILENAME));
        $created = [];

        foreach ($project->nests as $nest) {
            $svg = self::svg($nest, $project->parts);

            if ($svg === null) {
                continue;
            }

            $file = $this->files->storeContents($svg, $nest['name'] . '.svg', 'image/svg+xml', [
                'comment' => $this->comment($project, $nest, $source),
                'hashtags' => ['imbrication', 'cypcut'],
            ]);

            $this->files->attach($file, $entity, FileRole::VECTOR);

            $created[] = $file;
        }

        return $created;
    }

    /**
     * The nest as BvcSvg draws a BySoft one. A placed part being a block
     * already in sheet coordinates, each copy is a part of its own, moved only
     * so that the sheet starts at the origin.
     *
     * @param  array<string, mixed>  $nest  nest of LxdsProject::$nests
     * @param  array<int, array<string, mixed>>  $parts  LxdsProject::$parts
     */
    public static function svg(array $nest, array $parts): ?string
    {
        $copies = [];
        $placements = [];

        foreach ($nest['placed'] as $index => $placed) {
            if ($placed['contours'] === []) {
                continue;
            }

            $copies[$index] = [
                'reference' => $parts[$placed['part']]['reference'] ?? '',
                'contours' => $placed['contours'],
            ] + BvcGeometry::measure($placed['contours']);

            $placements[] = ['part_id' => $index, 'x' => -$nest['sheet']['x'], 'y' => -$nest['sheet']['y'], 'rotation' => 0.0];
        }

        return BvcSvg::nest([
            'sheet' => ['width' => $nest['sheet']['width'], 'height' => $nest['sheet']['height']],
            'residual_sheets' => [],
            'placements' => $placements,
            'residual_cuts' => [],
        ], $copies);
    }

    /**
     * "Cold rolled steel 2mm — tôle 1200x2400 — 7 pièces — utilisation 4.06 %".
     *
     * @param  array<string, mixed>  $nest
     */
    private function comment(LxdsProject $project, array $nest, File $source): string
    {
        $count = count($nest['placed']);
        $material = $nest['material'] ?? $project->project['material'];
        $thickness = $project->project['thickness'];

        $parts = array_filter([
            trim(($material ?? '') . ' ' . ($thickness !== null ? $this->number($thickness) . 'mm' : '')),
            'tôle ' . $this->number($nest['sheet']['width']) . 'x' . $this->number($nest['sheet']['height']),
            $nest['multiplicity'] > 1 ? '× ' . $nest['multiplicity'] . ' tôles' : null,
            $count . ' pièce' . ($count > 1 ? 's' : ''),
            $nest['utilization'] !== null ? 'utilisation ' . $this->number($nest['utilization']) . ' %' : null,
        ]);

        return implode(' — ', $parts) . ' (depuis ' . $source->original_file_name . ')';
    }

    private function number(float $value, int $decimals = 2): string
    {
        return rtrim(rtrim(number_format($value, $decimals, '.', ''), '0'), '.');
    }
}
