<?php

namespace App\Services\Cad\Nc;

/**
 * Follows the tool of an ISO cutting program and keeps what the beam cuts.
 *
 * Only the plane is followed: absolute / incremental (G90 / G91), millimetres
 * or inches (G21 / G71, G20 / G70), lines and arcs (G00-G03, centre I J
 * relative to the start, or radius R) and a local origin set by the dialect
 * (Amada G98, Mazak G52). Everything else of the block is ignored.
 *
 * A cut ("run") is the path followed between the beam switched on and off, a
 * rapid move or a change of placement. A dialect that has no beam code takes
 * every feed move as a cut. The lead-in is part of the run: it does not change
 * from one copy of a part to the next, so it leaves the comparison of copies
 * (NcProgram) intact.
 *
 * Runs are written in the contour shape of BvcJob — a start point and
 * segments, each a target plus the swept angle in degrees — so that the
 * geometry and the drawings of the BySoft import serve here unchanged.
 */
class NcInterpreter
{
    /** G codes whose X / Y are not a move: origin, position preset, sheet data. */
    private const NOT_A_MOVE = [4, 10, 28, 52, 53, 92, 98, 121];

    private const EPSILON = 1e-6;

    /** @var array{0: float, 1: float} */
    private array $position = [0.0, 0.0];

    /** @var array{0: float, 1: float} */
    private array $origin = [0.0, 0.0];

    private bool $absolute = true;

    private float $scale = 1.0;

    private int $motion = 0;

    /** Null until the program switches the beam for the first time. */
    private ?bool $beam = null;

    private ?int $tag = null;

    /** @var array<string, mixed>|null */
    private ?array $run = null;

    /** @var array<int, array<string, mixed>> */
    private array $runs = [];

    /**
     * @param  array<int, string>  $beamOn  codes switching the beam on, as "M103" or "G601"
     * @param  array<int, string>  $beamOff codes switching it off
     */
    public function __construct(
        private readonly array $beamOn = [],
        private readonly array $beamOff = [],
    ) {
        // A dialect that switches its beam starts with it off: a move before
        // the first switch is the head going to its place.
        $this->beam = $beamOn !== [] ? false : null;
    }

    /** Runs cut from now on belong to this placement (null = none). */
    public function tag(?int $tag): void
    {
        $this->flush();
        $this->tag = $tag;
    }

    public function origin(float $x, float $y): void
    {
        $this->origin = [$x * $this->scale, $y * $this->scale];
    }

    public function beam(bool $on): void
    {
        if (! $on) {
            $this->flush();
        }

        $this->beam = $on;
    }

    /**
     * Words of a block: every G and M code, then the last value of each other
     * address. Comments and the block number are left out beforehand.
     *
     * @return array{G: array<int, float>, M: array<int, float>, values: array<string, float>}
     */
    public static function words(string $block): array
    {
        $words = ['G' => [], 'M' => [], 'values' => []];

        preg_match_all('/([A-Z])\s*([-+]?(?:\d+\.?\d*|\.\d+))/', strtoupper($block), $matches, PREG_SET_ORDER);

        foreach ($matches as [, $letter, $value]) {
            if ($letter === 'G' || $letter === 'M') {
                $words[$letter][] = (float) $value;
            } else {
                $words['values'][$letter] = (float) $value;
            }
        }

        return $words;
    }

    /**
     * Run one block of the program.
     */
    public function block(string $block): void
    {
        $words = self::words($block);
        $codes = array_merge(
            array_map(fn (float $g) => 'G' . self::code($g), $words['G']),
            array_map(fn (float $m) => 'M' . self::code($m), $words['M']),
        );

        foreach ($words['G'] as $g) {
            match ((int) round($g)) {
                0, 1, 2, 3 => $this->motion = (int) round($g),
                90 => $this->absolute = true,
                91 => $this->absolute = false,
                20, 70 => $this->scale = 25.4,
                21, 71 => $this->scale = 1.0,
                default => null,
            };
        }

        foreach ($codes as $code) {
            if (in_array($code, $this->beamOff, true)) {
                $this->beam(false);
            } elseif (in_array($code, $this->beamOn, true)) {
                $this->beam(true);
            }
        }

        foreach ($words['G'] as $g) {
            if (in_array((int) round($g), self::NOT_A_MOVE, true)) {
                return;
            }
        }

        $this->move($words['values']);
    }

    /**
     * Every cut of the program, the one still open included.
     *
     * @return array<int, array{tag: ?int, interior: bool, start: array{0: float, 1: float},
     *                          segments: array<int, array{to: array{0: float, 1: float}, sweep: float}>,
     *                          closed: bool}>
     */
    public function runs(): array
    {
        $this->flush();

        return $this->runs;
    }

    /**
     * @param  array<string, float>  $values
     */
    private function move(array $values): void
    {
        $hasTarget = isset($values['X']) || isset($values['Y']);
        $isArc = $this->motion === 2 || $this->motion === 3;
        $hasArc = $isArc && (isset($values['I']) || isset($values['J']) || isset($values['R']));

        // An arc with a centre and no end point is a full circle.
        if (! $hasTarget && ! $hasArc) {
            return;
        }

        $from = $this->position;
        $to = $this->target($values);

        if ($this->motion === 0) {
            $this->flush();
            $this->position = $to;

            return;
        }

        if ($this->beam === false) {
            $this->flush();
            $this->position = $to;

            return;
        }

        $this->run ??= ['tag' => $this->tag, 'interior' => false, 'start' => $from, 'segments' => [], 'closed' => false];

        if ($isArc) {
            foreach ($this->arc($from, $to, $values) as $segment) {
                $this->run['segments'][] = $segment;
            }
        } elseif (hypot($to[0] - $from[0], $to[1] - $from[1]) > self::EPSILON) {
            $this->run['segments'][] = ['to' => $to, 'sweep' => 0.0];
        }

        $this->position = $to;
    }

    /**
     * @param  array<string, float>  $values
     * @return array{0: float, 1: float}
     */
    private function target(array $values): array
    {
        $target = $this->position;

        foreach (['X' => 0, 'Y' => 1] as $axis => $index) {
            if (! isset($values[$axis])) {
                continue;
            }

            $value = $values[$axis] * $this->scale;
            $target[$index] = $this->absolute ? $this->origin[$index] + $value : $target[$index] + $value;
        }

        return $target;
    }

    /**
     * Arc as segments of the contour shape: a full turn is cut in two halves,
     * a contour holding no centre being unable to tell a full circle from a
     * point.
     *
     * @param  array{0: float, 1: float}  $from
     * @param  array{0: float, 1: float}  $to
     * @param  array<string, float>  $values
     * @return array<int, array{to: array{0: float, 1: float}, sweep: float}>
     */
    private function arc(array $from, array $to, array $values): array
    {
        $clockwise = $this->motion === 2;
        $center = isset($values['I']) || isset($values['J'])
            ? [$from[0] + ($values['I'] ?? 0.0) * $this->scale, $from[1] + ($values['J'] ?? 0.0) * $this->scale]
            : $this->centerFromRadius($from, $to, ($values['R'] ?? 0.0) * $this->scale, $clockwise);

        if ($center === null) {
            return [['to' => $to, 'sweep' => 0.0]];
        }

        $start = atan2($from[1] - $center[1], $from[0] - $center[0]);
        $end = atan2($to[1] - $center[1], $to[0] - $center[0]);

        if (hypot($to[0] - $from[0], $to[1] - $from[1]) < 1e-4) {
            $sweep = 2 * M_PI;
        } else {
            $sweep = $clockwise ? $start - $end : $end - $start;
            $sweep = fmod($sweep + 4 * M_PI, 2 * M_PI);

            if ($sweep < self::EPSILON) {
                $sweep = 2 * M_PI;
            }
        }

        $signed = $clockwise ? -$sweep : $sweep;

        if ($sweep < M_PI * 1.99) {
            return [['to' => $to, 'sweep' => rad2deg($signed)]];
        }

        $radius = hypot($from[0] - $center[0], $from[1] - $center[1]);
        $middle = $start + $signed / 2;
        $half = [$center[0] + $radius * cos($middle), $center[1] + $radius * sin($middle)];

        return [
            ['to' => $half, 'sweep' => rad2deg($signed / 2)],
            ['to' => $to, 'sweep' => rad2deg($signed / 2)],
        ];
    }

    /**
     * Centre of an arc given by its radius: a negative radius asks for the
     * arc of more than half a turn.
     *
     * @param  array{0: float, 1: float}  $from
     * @param  array{0: float, 1: float}  $to
     * @return array{0: float, 1: float}|null
     */
    private function centerFromRadius(array $from, array $to, float $radius, bool $clockwise): ?array
    {
        $chord = hypot($to[0] - $from[0], $to[1] - $from[1]);

        if (abs($radius) < self::EPSILON || $chord < self::EPSILON || $chord > 2 * abs($radius) + 1e-3) {
            return null;
        }

        $apothem = sqrt(max(0.0, $radius ** 2 - ($chord / 2) ** 2));
        $normal = [-($to[1] - $from[1]) / $chord, ($to[0] - $from[0]) / $chord];
        $side = ($clockwise ? -1.0 : 1.0) * ($radius > 0 ? 1.0 : -1.0);

        return [
            ($from[0] + $to[0]) / 2 + $side * $apothem * $normal[0],
            ($from[1] + $to[1]) / 2 + $side * $apothem * $normal[1],
        ];
    }

    private function flush(): void
    {
        if ($this->run !== null && $this->run['segments'] !== []) {
            // Closed back to the piercing point: the area of a contour does
            // not depend on where it lies, and a straight separation cut
            // encloses nothing.
            $last = end($this->run['segments'])['to'];
            $count = count($this->run['segments']);

            // The lead-in ends where the contour closes: what comes before
            // that point is the approach from the piercing point, not the
            // part, and would widen it.
            // A micro-joint stops the contour a few tenths short of that
            // point: allowed for a lead-in of one or two segments only.
            $cut = null;

            for ($index = 0; $index < $count - 2 && $cut === null; $index++) {
                $point = $this->run['segments'][$index]['to'];

                if (hypot($point[0] - $last[0], $point[1] - $last[1]) < 0.01) {
                    $cut = $index;
                }
            }

            for ($index = 0; $index < min(2, $count - 2) && $cut === null; $index++) {
                $point = $this->run['segments'][$index]['to'];

                if (hypot($point[0] - $last[0], $point[1] - $last[1]) <= 2.0) {
                    $cut = $index;
                }
            }

            if ($cut !== null) {
                $this->run['start'] = $this->run['segments'][$cut]['to'];
                $this->run['segments'] = array_slice($this->run['segments'], $cut + 1);
            }

            if (hypot($last[0] - $this->run['start'][0], $last[1] - $this->run['start'][1]) > self::EPSILON) {
                $this->run['segments'][] = ['to' => $this->run['start'], 'sweep' => 0.0, 'closing' => true];
            }

            $this->runs[] = $this->run + ['order' => count($this->runs)];
        }

        $this->run = null;
    }

    private static function code(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }
}
