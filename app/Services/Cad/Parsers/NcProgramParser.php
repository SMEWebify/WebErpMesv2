<?php

namespace App\Services\Cad\Parsers;

use App\Services\Cad\BaseCadParser;
use App\Services\Cad\CadMultiPartParser;
use App\Services\Cad\Nc\NcProgram;
use App\Services\Files\FileRole;
use Illuminate\Http\UploadedFile;

/**
 * Sheet cutting program of a machine (.nc, .cnc, .lst): TRUMPF, Mazak,
 * Amada, flat ISO plasma. See NcProgram for the dialects.
 *
 * Every part gives a line, quantity = copies on the sheet × program runs,
 * with its contour redrawn as SVG for the nesting page and the thumbnail.
 * Unlike a BySoft job, the program is filed on every line it creates, in the
 * CAM role: it is what the machine cuts, the shop opens it from the line.
 * Dropped in the GED of a quote or an order, its sheet is drawn next to it
 * (NcNestPreviews).
 *
 * Amada and flat ISO programs name no part: the lines are numbered after the
 * program, and two mirrored parts (same area, same cut length) make one line.
 */
class NcProgramParser extends BaseCadParser implements CadMultiPartParser
{
    public static function extensions(): array
    {
        return ['nc', 'cnc', 'lst'];
    }

    public function gedRole(): ?string
    {
        return FileRole::CAM;
    }

    public function parse(UploadedFile $file): array
    {
        return $this->parseParts($file)[0];
    }

    public function parseParts(UploadedFile $file): array
    {
        $program = NcProgram::read($file->getRealPath(), $this->baseName($file));
        $job = $program->job;
        $nest = $program->nests[0];
        $parts = array_filter($program->parts, fn (array $part) => $part['quantity'] > 0);

        if ($parts === []) {
            throw new \RuntimeException('Aucune pièce dans ce programme');
        }

        $materialPart = $job['material'] !== null
            ? $job['material'] . ($job['thickness'] !== null ? ' ' . $this->number($job['thickness']) . 'mm' : '')
            : null;

        $lines = [];

        foreach ($parts as $part) {
            $dimensions = $part['width'] !== null && $part['height'] !== null
                ? $this->number($part['width']) . 'x' . $this->number($part['height']) . 'mm'
                : null;

            $line = $this->result([
                'code' => $part['reference'],
                'label' => $this->label([$part['reference'], $materialPart, $dimensions]),
                'material' => $job['material'],
                'thickness' => $job['thickness'],
                'x_size' => $part['width'],
                'y_size' => $part['height'],
                'weight' => $job['thickness'] !== null && $part['area'] > 0
                    ? round($part['area'] * $job['thickness'] * $this->density($job['material']), 3)
                    : null,
                'derived_svg' => NcProgram::partSvg($part),
                'extra' => $this->requirements([
                    $this->requirement('Longueur de coupe', $part['cut_length'] > 0 ? round($part['cut_length'], 1) : null, 'mm'),
                    $this->requirement('Surface', $part['area'] > 0 ? round($part['area'], 1) : null, 'mm²'),
                    $this->requirement('Contours intérieurs', $part['interior_count'] ?: null),
                    $this->requirement('Imbrication', $part['quantity'] . ' sur ' . $nest['name']
                        . ($nest['multiplicity'] > 1 ? ' × ' . $nest['multiplicity'] . ' tôles' : '')),
                    $this->requirement('Machine', $job['machine']),
                    $this->requirement('Source', 'Programme ' . $file->getClientOriginalName()),
                ]),
            ]);

            $line['qty'] = max(1, $part['quantity'] * $nest['multiplicity']);

            $lines[] = $line;
        }

        return $lines;
    }
}
