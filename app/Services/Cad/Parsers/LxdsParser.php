<?php

namespace App\Services\Cad\Parsers;

use App\Services\Cad\BaseCadParser;
use App\Services\Cad\Bvc\BvcSvg;
use App\Services\Cad\CadMultiPartParser;
use App\Services\Cad\Lxds\LxdsProject;
use Illuminate\Http\UploadedFile;

/**
 * CypCut .lxds — a nesting project: the parts to cut, the sheet and the nests.
 * See LxdsProject for the format.
 *
 * Every part gives a line, with the quantity asked in the project and its
 * contour redrawn as SVG, as for a BySoft job: the .lxds holds no drawing a
 * viewer could open, and that SVG is what the nesting page and the line
 * thumbnail read.
 *
 * The .lxds itself stays out of the lines. Dropped in the GED of a quote or an
 * order, it gets its nests drawn instead (LxdsNestPreviews).
 */
class LxdsParser extends BaseCadParser implements CadMultiPartParser
{
    public static function extensions(): array
    {
        return ['lxds'];
    }

    /**
     * A project is never a single line: the first part stands for the file
     * wherever only one line is expected.
     */
    public function parse(UploadedFile $file): array
    {
        return $this->parseParts($file)[0];
    }

    public function parseParts(UploadedFile $file): array
    {
        $project = LxdsProject::read($file->getRealPath(), $this->baseName($file));
        $meta = $project->project;

        if ($project->parts === []) {
            throw new \RuntimeException('Aucune pièce dans ce projet CypCut');
        }

        $materialPart = $meta['material'] !== null
            ? $meta['material'] . ($meta['thickness'] !== null ? ' ' . $this->number($meta['thickness']) . 'mm' : '')
            : null;

        $lines = [];

        foreach ($project->parts as $part) {
            // A part this reader could not draw still gives its line, without size.
            $measured = isset($part['bbox']);
            $dimensions = $measured ? $this->number($part['width']) . 'x' . $this->number($part['height']) . 'mm' : null;

            $line = $this->result([
                'code' => $part['reference'],
                'label' => $this->label([$part['reference'], $materialPart, $dimensions]),
                'material' => $meta['material'],
                'thickness' => $meta['thickness'],
                'x_size' => $measured ? $part['width'] : null,
                'y_size' => $measured ? $part['height'] : null,
                'weight' => $measured && $meta['thickness'] !== null
                    ? round($part['area'] * $meta['thickness'] * $this->density($meta['material']), 3)
                    : null,
                'derived_svg' => $measured ? BvcSvg::part($part) : null,
                'extra' => $this->requirements([
                    $this->requirement('Longueur de coupe', $measured ? $part['cut_length'] : null, 'mm'),
                    $this->requirement('Surface', $measured ? $part['area'] : null, 'mm²'),
                    $this->requirement('Nombre de contours', $measured ? $part['contour_count'] : null),
                    $this->requirement('Contours intérieurs', $measured ? ($part['interior_count'] ?: null) : null),
                    $this->requirement('Imbrication', $this->nests($part['nests'], $meta['name'])),
                    $this->requirement('Source', 'CypCut .lxds ' . $meta['name']),
                ]),
            ]);

            $line['qty'] = max(1, $part['quantity']);

            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * "1 sur 01, 2 sur 02": how many copies each nest cuts, the nests being
     * named after the project with a sequence number.
     *
     * @param  array<int, array{nest: string, quantity: int}>  $nests
     */
    private function nests(array $nests, string $project): ?string
    {
        if ($nests === []) {
            return null;
        }

        return implode(', ', array_map(function (array $nest) use ($project) {
            $name = str_starts_with($nest['nest'], $project . '-')
                ? substr($nest['nest'], strlen($project) + 1)
                : $nest['nest'];

            return $nest['quantity'] . ' sur ' . $name;
        }, $nests));
    }
}
