<?php

namespace App\Services\Cad\Lxds;

/**
 * Reads the shapes of a CypCut project out of Geometry2D/data.bin.
 *
 * The file is not documented by CypCut; what follows was read on real files.
 * Shapes2D/content.xml gives, per shape handle, its class and the offset of
 * its record (GeoAddr). A record:
 *
 *   outer  D1D1D1D1, u32 0, u64 length, "S" u16 + u16 name length + name
 *          ("TGksCircle"…), padded to 4 bytes
 *   inner  C1C1C1C1, u32 1, u64 length, "S" u16 + u16 name length + name
 *          ("Circle", "Line", "Arc", "LwPolyline"), padded to 4 bytes
 *   body   little-endian doubles, a 2D point being preceded by the marker
 *          0x00020010:
 *            Circle      u32 0, point centre, radius
 *            Line        point start, point end
 *            Arc         point centre, radius, u32 0, start angle, swept angle
 *                        (radians, counter-clockwise when positive)
 *            LwPolyline  u32 0, u32 0, u32 flags (bit 1 = closed), u32 count,
 *                        then count × (u32 index from 1, x, y, bulge, u32 0)
 *
 * The bulge is the DXF one: tangent of a quarter of the swept angle, positive
 * counter-clockwise.
 *
 * Shapes are returned as BvcGeometry contours (start point, segments with a
 * swept angle in degrees), so the BySoft measuring and drawing code applies.
 */
class LxdsGeometry
{
    private const OUTER = "\xD1\xD1\xD1\xD1";

    private const INNER = "\xC1\xC1\xC1\xC1";

    private const POINT = "\x10\x00\x02\x00";

    /** One vertex of a polyline: index, x, y, bulge, padding. */
    private const VERTEX_SIZE = 32;

    public function __construct(private readonly string $data) {}

    /**
     * Contour of the shape stored at $offset, or null for a class that draws
     * no contour.
     *
     * @return array{start: array{0: float, 1: float},
     *               segments: array<int, array{to: array{0: float, 1: float}, sweep: float}>,
     *               closed: bool}|null
     *
     * @throws \RuntimeException when the record is not where the index says
     */
    public function contour(int $offset): ?array
    {
        if (substr($this->data, $offset, 4) !== self::OUTER) {
            throw new \RuntimeException('Fichier CypCut : géométrie illisible');
        }

        $length = $this->u32($offset + 8);
        $record = substr($this->data, $offset, $length);
        $inner = strpos($record, self::INNER);

        if ($inner === false) {
            throw new \RuntimeException('Fichier CypCut : géométrie illisible');
        }

        $nameLength = $this->u16In($record, $inner + 18);
        $class = substr($record, $inner + 20, $nameLength);
        $body = $inner + 20 + $nameLength;
        $body += (4 - $body % 4) % 4;

        return match ($class) {
            'LwPolyline' => $this->polyline($record, $body),
            'Circle' => $this->circle($record, $body),
            'Line' => $this->line($record, $body),
            'Arc' => $this->arc($record, $body),
            default => null,
        };
    }

    /**
     * Contour of a polyline written out in the XML (NestPart, NestPlate), used
     * when the project has no binary geometry.
     *
     * @return array<string, mixed>|null
     */
    public static function xmlPolyline(\SimpleXMLElement $polyline): ?array
    {
        $vertices = [];

        foreach ($polyline->Point ?? [] as $point) {
            $vertices[] = [(float) $point['X'], (float) $point['Y'], (float) $point['Bulge']];
        }

        return self::fromVertices($vertices, ((int) $polyline['PolyFlag'] & 1) === 1);
    }

    /**
     * @param  array<int, array{0: float, 1: float, 2: float}>  $vertices  x, y, bulge
     * @return array<string, mixed>|null
     */
    private static function fromVertices(array $vertices, bool $closed): ?array
    {
        if (count($vertices) < 2) {
            return null;
        }

        $segments = [];
        $count = count($vertices);
        $last = $closed ? $count : $count - 1;

        for ($i = 0; $i < $last; $i++) {
            $to = $vertices[($i + 1) % $count];
            $segments[] = [
                'to' => [$to[0], $to[1]],
                'sweep' => rad2deg(4 * atan($vertices[$i][2])),
            ];
        }

        return [
            'start' => [$vertices[0][0], $vertices[0][1]],
            'segments' => $segments,
            'closed' => $closed,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function polyline(string $record, int $at): ?array
    {
        $flags = $this->u32In($record, $at + 8);
        $count = $this->u32In($record, $at + 12);
        $at += 16;

        if ($at + $count * self::VERTEX_SIZE > strlen($record)) {
            throw new \RuntimeException('Fichier CypCut : polyligne tronquée');
        }

        $vertices = [];

        for ($i = 0; $i < $count; $i++) {
            if ($this->u32In($record, $at) !== $i + 1) {
                throw new \RuntimeException('Fichier CypCut : polyligne illisible');
            }

            $vertices[] = [
                $this->clean($this->double($record, $at + 4)),
                $this->clean($this->double($record, $at + 12)),
                $this->clean($this->double($record, $at + 20)),
            ];

            $at += self::VERTEX_SIZE;
        }

        return self::fromVertices($vertices, ($flags & 1) === 1);
    }

    /**
     * Two half turns, as BySoft draws a hole.
     *
     * @return array<string, mixed>
     */
    private function circle(string $record, int $at): array
    {
        [$cx, $cy, $at] = $this->point($record, $at);
        $radius = abs($this->clean($this->double($record, $at)));

        return [
            'start' => [$cx + $radius, $cy],
            'segments' => [
                ['to' => [$cx - $radius, $cy], 'sweep' => 180.0],
                ['to' => [$cx + $radius, $cy], 'sweep' => 180.0],
            ],
            'closed' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function line(string $record, int $at): array
    {
        [$x1, $y1, $at] = $this->point($record, $at);
        [$x2, $y2] = $this->point($record, $at);

        return [
            'start' => [$x1, $y1],
            'segments' => [['to' => [$x2, $y2], 'sweep' => 0.0]],
            'closed' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function arc(string $record, int $at): array
    {
        [$cx, $cy, $at] = $this->point($record, $at);
        $radius = abs($this->clean($this->double($record, $at)));
        $start = $this->double($record, $at + 12);
        $sweep = $this->double($record, $at + 20);

        if (abs($sweep) >= 2 * M_PI - 1e-9) {
            return $this->circleAt($cx, $cy, $radius);
        }

        $at = fn (float $angle) => [$cx + $radius * cos($angle), $cy + $radius * sin($angle)];

        return [
            'start' => $at($start),
            'segments' => [['to' => $at($start + $sweep), 'sweep' => rad2deg($sweep)]],
            'closed' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function circleAt(float $cx, float $cy, float $radius): array
    {
        return [
            'start' => [$cx + $radius, $cy],
            'segments' => [
                ['to' => [$cx - $radius, $cy], 'sweep' => 180.0],
                ['to' => [$cx + $radius, $cy], 'sweep' => 180.0],
            ],
            'closed' => true,
        ];
    }

    /**
     * Next point after $at: x, y and the offset following it.
     *
     * @return array{0: float, 1: float, 2: int}
     */
    private function point(string $record, int $at): array
    {
        $marker = strpos($record, self::POINT, $at);

        if ($marker === false || $marker + 20 > strlen($record)) {
            throw new \RuntimeException('Fichier CypCut : géométrie illisible');
        }

        return [
            $this->clean($this->double($record, $marker + 4)),
            $this->clean($this->double($record, $marker + 12)),
            $marker + 20,
        ];
    }

    /**
     * CypCut leaves noise in the last bits of its doubles (416.00000000000006):
     * a micrometre is far below anything a laser cuts.
     */
    private function clean(float $value): float
    {
        if (! is_finite($value)) {
            throw new \RuntimeException('Fichier CypCut : géométrie illisible');
        }

        $rounded = round($value, 6);

        return $rounded == 0.0 ? 0.0 : $rounded;
    }

    private function double(string $record, int $at): float
    {
        return unpack('e', substr($record, $at, 8))[1];
    }

    private function u32(int $at): int
    {
        return $this->u32In($this->data, $at);
    }

    private function u32In(string $bytes, int $at): int
    {
        return unpack('V', substr($bytes, $at, 4))[1];
    }

    private function u16In(string $bytes, int $at): int
    {
        return unpack('v', substr($bytes, $at, 2))[1];
    }
}
