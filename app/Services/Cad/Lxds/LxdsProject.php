<?php

namespace App\Services\Cad\Lxds;

use App\Services\Cad\Bvc\BvcGeometry;

/**
 * CypCut nesting project (.lxds), read into parts and nests.
 *
 * The .lxds is a ZIP archive of XML indexes and two binary blobs:
 *   info.xml                 application (AppName="CypCut") and version
 *   Technical/content.xml    MaterialName, and Thickness of the cutting channel
 *   Nest2D/Parts             NestPart Name, Amount: one part to cut. Its shape
 *                            is either a LwPolyline (single contour, also
 *                            written out in the XML) or an Insert of a block
 *   Nest2D/Plates            NestPlate: the sheet format
 *   Nest2D/Results/{n}       NestResult PlateAmount (identical sheets cut),
 *                            Utilization (%), and its shapes: the plate
 *                            polyline, then one Insert per placed part whose
 *                            NestPart attribute points to the part
 *   Blocks/content.xml       Block Name, OutlineID (the exterior contour) and
 *                            its shape handles
 *   Shapes2D/content.xml     shape handle → class and GeoAddr
 *   Geometry2D/data.bin      the shapes themselves, see LxdsGeometry
 *
 * A placed part is a block of its own, already in sheet coordinates: no
 * insertion point nor rotation has been seen on the inserts, only scales.
 */
class LxdsProject
{
    /** Placeholder CypCut leaves when no material was chosen on the result. */
    private const NO_MATERIAL = 'Material Name';

    /**
     * @param  array<string, mixed>  $project
     * @param  array<int, array<string, mixed>>  $parts  keyed by NestPart handle
     * @param  array<int, array<string, mixed>>  $nests
     */
    private function __construct(
        public readonly array $project,
        public readonly array $parts,
        public readonly array $nests,
    ) {}

    /**
     * @param  string  $name  name of the project, the archive holding none
     *
     * @throws \RuntimeException when the file is not a readable CypCut project
     */
    public static function read(string $path, string $name): self
    {
        $zip = new \ZipArchive();

        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new \RuntimeException('Fichier CypCut illisible (archive attendue)');
        }

        try {
            $partsXml = $zip->getFromName('Nest2D/Parts/content.xml');

            if ($partsXml === false) {
                throw new \RuntimeException('Fichier CypCut sans pièces à imbriquer (Nest2D)');
            }

            $results = [];
            $resultIndex = $zip->getFromName('Nest2D/Results/content.xml');

            foreach ($resultIndex !== false ? self::xml($resultIndex)->NestResult : [] as $summary) {
                $content = $zip->getFromName('Nest2D/Results/' . (int) $summary['Index'] . '/content.xml');

                if ($content !== false) {
                    $results[] = ['summary' => $summary, 'result' => self::xml($content)];
                }
            }

            $project = new LxdsShapes(
                technical: self::optional($zip, 'Technical/content.xml'),
                blocks: self::optional($zip, 'Blocks/content.xml'),
                shapes: self::optional($zip, 'Shapes2D/content.xml'),
                geometry: $zip->getFromName('Geometry2D/data.bin') ?: null,
            );

            return self::assemble($name, self::xml($partsXml), self::optional($zip, 'Nest2D/Plates/content.xml'), $results, $project);
        } finally {
            $zip->close();
        }
    }

    /**
     * @param  array<int, array{summary: \SimpleXMLElement, result: \SimpleXMLElement}>  $results
     */
    private static function assemble(string $name, \SimpleXMLElement $partsXml, ?\SimpleXMLElement $platesXml, array $results, LxdsShapes $shapes): self
    {
        $project = [
            'name' => $name,
            'material' => $shapes->material(),
            'thickness' => $shapes->thickness(),
        ];

        $parts = [];

        foreach ($partsXml->NestPart ?? [] as $nestPart) {
            $contours = $shapes->partContours($nestPart);

            $part = [
                'handle' => (int) $nestPart['Handle'],
                'reference' => trim((string) $nestPart['Name']) ?: 'Pièce ' . (count($parts) + 1),
                'quantity' => (int) $nestPart['Amount'],
                'contours' => $contours ?: null,
                'nests' => [],
            ];

            if ($part['contours'] !== null) {
                $part += BvcGeometry::measure($part['contours']);
            }

            $parts[$part['handle']] = $part;
        }

        $plates = [];

        foreach ($platesXml?->NestPlate ?? [] as $plate) {
            $plates[(int) $plate['Handle']] = trim((string) $plate['Name']);
        }

        $nests = [];

        foreach ($results as $index => ['summary' => $summary, 'result' => $result]) {
            $nestName = $name . '-' . str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
            $multiplicity = max(1, (int) $result['PlateAmount']);
            $sheet = null;
            $plate = null;
            $placed = [];

            foreach ($result->Shapes->Shape ?? [] as $shape) {
                if (isset($shape['NestPlate']) && (string) $shape['Class'] === 'LwPolyline') {
                    $outline = $shapes->contour((int) $shape['Handle']);
                    $sheet = $outline !== null ? BvcGeometry::bbox($outline) : null;
                    $plate = $plates[(int) $shape['NestPlate']] ?? null;

                    continue;
                }

                $partHandle = (int) $shape['NestPart'];

                if ($partHandle === 0 || (string) $shape['Class'] !== 'Insert') {
                    continue;
                }

                $placed[] = [
                    'part' => $partHandle,
                    'contours' => $shapes->blockContours((string) $shape->BlockName, $shape),
                ];
            }

            // The plate polyline gives where the sheet lies; its summary only its size.
            $sheet ??= [0.0, 0.0, (float) $summary['SizeX'], (float) $summary['SizeY']];

            $counts = array_count_values(array_column($placed, 'part'));

            foreach ($counts as $partHandle => $count) {
                if (isset($parts[$partHandle])) {
                    $parts[$partHandle]['nests'][] = ['nest' => $nestName, 'quantity' => $count * $multiplicity];
                }
            }

            $material = trim((string) $result['MaterialName']);

            $nests[] = [
                'name' => $nestName,
                'multiplicity' => $multiplicity,
                'sheet' => [
                    'x' => $sheet[0],
                    'y' => $sheet[1],
                    'width' => $sheet[2] - $sheet[0],
                    'height' => $sheet[3] - $sheet[1],
                ],
                'plate' => $plate,
                'material' => $material !== '' && $material !== self::NO_MATERIAL ? $material : null,
                'utilization' => isset($result['Utilization']) ? (float) $result['Utilization'] : null,
                'placed' => $placed,
            ];
        }

        return new self($project, $parts, $nests);
    }

    private static function optional(\ZipArchive $zip, string $name): ?\SimpleXMLElement
    {
        $content = $zip->getFromName($name);

        return $content === false ? null : self::xml($content);
    }

    /**
     * @throws \RuntimeException on malformed XML
     */
    private static function xml(string $content): \SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_string($content, \SimpleXMLElement::class, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if ($xml === false) {
            throw new \RuntimeException('Fichier CypCut corrompu (XML illisible)');
        }

        return $xml;
    }
}
