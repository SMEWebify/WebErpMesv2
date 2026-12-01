<?php

namespace App\Services\Cad\Lxds;

use App\Services\Cad\Bvc\BvcGeometry;

/**
 * The drawing side of a CypCut project: material, blocks and shapes, resolved
 * into BvcGeometry contours flagged exterior or interior.
 */
class LxdsShapes
{
    /** @var array<int, int> shape handle → offset in Geometry2D/data.bin */
    private array $offsets = [];

    /** @var array<string, \SimpleXMLElement> block name → Block */
    private array $blocks = [];

    private ?LxdsGeometry $geometry;

    public function __construct(
        private readonly ?\SimpleXMLElement $technical,
        ?\SimpleXMLElement $blocks,
        ?\SimpleXMLElement $shapes,
        ?string $geometry,
    ) {
        foreach ($shapes?->children() ?? [] as $shape) {
            if (isset($shape['Handle'], $shape['GeoAddr'])) {
                $this->offsets[(int) $shape['Handle']] = (int) $shape['GeoAddr'];
            }
        }

        foreach ($blocks?->Block ?? [] as $block) {
            $this->blocks[(string) $block['Name']] = $block;
        }

        $this->geometry = $geometry !== null ? new LxdsGeometry($geometry) : null;
    }

    public function material(): ?string
    {
        $name = trim((string) ($this->technical['MaterialName'] ?? ''));

        return $name !== '' ? $name : null;
    }

    /**
     * Thickness of the first cutting channel that states one.
     */
    public function thickness(): ?float
    {
        foreach ($this->technical?->Channels->Channel ?? [] as $channel) {
            $thickness = (float) ($channel->MaterialParams['Thickness'] ?? 0);

            if ($thickness > 0) {
                return $thickness;
            }
        }

        return null;
    }

    /**
     * Contours of a part to nest, exterior first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function partContours(\SimpleXMLElement $nestPart): array
    {
        if ((string) $nestPart['ShapeCls'] === 'Insert') {
            return $this->blockContours((string) $nestPart->Insert->BlockName, $nestPart->Insert);
        }

        $contour = $this->contour((int) $nestPart->Shape['Handle']);

        // Without binary geometry, the XML still spells the polyline out.
        if ($contour === null && isset($nestPart->LwPolyline)) {
            $contour = LxdsGeometry::xmlPolyline($nestPart->LwPolyline);
        }

        return $contour !== null ? [['interior' => false] + $contour] : [];
    }

    /**
     * Contours of a block, scaled as the insert says. The block outline is the
     * exterior, every other shape a hole or an engraving inside it.
     *
     * @return array<int, array<string, mixed>>
     */
    public function blockContours(string $name, ?\SimpleXMLElement $insert = null): array
    {
        $block = $this->blocks[$name] ?? null;

        if ($block === null) {
            return [];
        }

        $outline = (int) $block['OutlineID'];
        $contours = [];

        foreach ($block->Shapes->Shape ?? [] as $shape) {
            $handle = (int) $shape['Handle'];
            $contour = $this->contour($handle);

            if ($contour !== null) {
                $contours[] = ['interior' => $handle !== $outline] + $contour;
            }
        }

        if ($outline === 0) {
            $contours = $this->largestAsExterior($contours);
        }

        // Exterior first: measuring and drawing read it as the part.
        usort($contours, fn (array $a, array $b) => $a['interior'] <=> $b['interior']);

        return $this->scale($contours, (float) ($insert?->XScale ?? 1) ?: 1.0, (float) ($insert?->YScale ?? 1) ?: 1.0);
    }

    /**
     * Contour of one shape, or null when the project holds no geometry for it.
     *
     * @return array<string, mixed>|null
     */
    public function contour(int $handle): ?array
    {
        if ($this->geometry === null || ! isset($this->offsets[$handle])) {
            return null;
        }

        // A shape this reader cannot decode leaves the part without a drawing:
        // its reference and quantity are still worth a line.
        try {
            return $this->geometry->contour($this->offsets[$handle]);
        } catch (\RuntimeException $e) {
            report($e);

            return null;
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $contours
     * @return array<int, array<string, mixed>>
     */
    private function largestAsExterior(array $contours): array
    {
        $largest = null;
        $largestArea = -1.0;

        foreach ($contours as $index => $contour) {
            $box = BvcGeometry::bbox($contour);
            $area = ($box[2] - $box[0]) * ($box[3] - $box[1]);

            if ($contour['closed'] && $area > $largestArea) {
                $largest = $index;
                $largestArea = $area;
            }
        }

        foreach ($contours as $index => $contour) {
            $contours[$index]['interior'] = $index !== $largest;
        }

        return $contours;
    }

    /**
     * A negative scale mirrors the part, which reverses every arc.
     *
     * @param  array<int, array<string, mixed>>  $contours
     * @return array<int, array<string, mixed>>
     */
    private function scale(array $contours, float $sx, float $sy): array
    {
        if ($sx === 1.0 && $sy === 1.0) {
            return $contours;
        }

        $flip = $sx * $sy < 0 ? -1 : 1;
        $move = fn (array $p): array => [$p[0] * $sx, $p[1] * $sy];

        return array_map(function (array $contour) use ($move, $flip) {
            $contour['start'] = $move($contour['start']);
            $contour['segments'] = array_map(
                fn (array $segment) => ['to' => $move($segment['to']), 'sweep' => $segment['sweep'] * $flip],
                $contour['segments'],
            );

            return $contour;
        }, $contours);
    }
}
