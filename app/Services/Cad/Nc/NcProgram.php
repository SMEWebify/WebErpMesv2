<?php

namespace App\Services\Cad\Nc;

use App\Services\Cad\Bvc\BvcGeometry;
use App\Services\Cad\Bvc\BvcSvg;

/**
 * Cutting program of a sheet (laser, plasma) read into parts and one nest,
 * in the shape of BvcJob: the line import, the drawings of the GED and the
 * cut declaration read both the same way.
 *
 * One program is one nest. The dialect is recognised by the content, the
 * extension (.nc, .cnc, .lst) saying nothing of the machine:
 *
 *   trumpf    TRUMPF .lst (TruTops, RADAN): tables of the sheet, of the parts
 *             (name, size, area, cut length) and of their positions, then one
 *             subprogram per copy (SPn_…), incremental, called by the main
 *             program after a comment ";(PART NUMBER: …)". Laser switched by
 *             TC_LASER_ON / TC_LASER_OFF.
 *   mazak     Mazatrol / EIA: main program O0001 with the sheet in comments,
 *             one subprogram O01nn per part "(Partname: …)", placed by G52
 *             and called by M98P. Beam G601 / G602 on, G605 off.
 *   amada     Amada FOL / LC: header "(WK/ thickness T width X height)",
 *             each copy stored between Un and Vn, cut by Wn at the origin set
 *             by G98 X Y. Beam M103 / M104. No part name.
 *   iso       flat ISO plasma (Hypertherm…): incremental moves, M07 / M08,
 *             no header, no part name nor sheet.
 *
 * A part without a name (Amada, flat ISO) is recognised from copy to copy by
 * its area and its cut length, which a rotation leaves unchanged. A flat
 * program does not say which contour belongs to which part: the holes are
 * given to the smallest contour that surrounds them.
 */
class NcProgram
{
    /** Below this area (mm²) a cut is a separation or skeleton cut, not a part. */
    private const MIN_PART_AREA = 1.0;

    /** Subprograms calling subprograms: deeper is a loop. */
    private const MAX_DEPTH = 4;

    public const DIALECTS = ['trumpf', 'mazak', 'amada', 'iso'];

    /**
     * @param  array<string, mixed>  $job
     * @param  array<int, array<string, mixed>>  $parts  keyed by part id
     * @param  array<int, array<string, mixed>>  $nests  always one
     */
    private function __construct(
        public readonly array $job,
        public readonly array $parts,
        public readonly array $nests,
    ) {}

    /**
     * @throws \RuntimeException when the file is not a cutting program read here
     */
    public static function read(string $path, string $name): self
    {
        $content = @file_get_contents($path);

        if ($content === false || $content === '') {
            throw new \RuntimeException('Programme vide ou illisible');
        }

        // Programs are plain ASCII; a stray accent in a comment is all that
        // can be met, and it must not stop the reading.
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $dialect = self::dialect($content)
            ?? throw new \RuntimeException('Programme non reconnu comme une découpe de tôle (TRUMPF .lst, Mazak, Amada ou ISO plasma)');

        $reader = new self([], [], []);

        return match ($dialect) {
            'trumpf' => $reader->trumpf($lines, $name),
            'mazak' => $reader->mazak($lines, $name),
            'amada' => $reader->amada($lines, $name),
            'iso' => $reader->iso($lines, $name),
        };
    }

    public static function dialect(string $content): ?string
    {
        if (str_contains($content, 'START_TEXT') && preg_match('/^BEGIN_PROGRAMM\b/m', $content)) {
            return 'trumpf';
        }

        if (preg_match('/\(\s*Partname\s*:/i', $content) || (preg_match('/^O\d+\s*$/m', $content) && preg_match('/G52\s*X/i', $content) && preg_match('/M98\s*P\d+/i', $content))) {
            return 'mazak';
        }

        if (preg_match('/\((MC|WK|PR|MA)\//', $content) || (preg_match('/^U\d+\s*$/m', $content) && preg_match('/^W\d+\s*$/m', $content))) {
            return 'amada';
        }

        // Plasma beam codes, and none of a milling program (spindle, tool
        // change, coolant off, depth).
        if (preg_match('/M0?7\b/', $content) && preg_match('/M0?8\b/', $content)
            && ! preg_match('/\b(M0?3|M0?6|M0?9)\b|^[^(;]*\bZ-?\d/m', $content)) {
            return 'iso';
        }

        return null;
    }

    /**
     * Drawing of the sheet: parts where they are cut, separation cuts.
     */
    public function nestSvg(): ?string
    {
        $nest = $this->nests[0] ?? null;

        if ($nest === null || $nest['sheet'] === null) {
            return null;
        }

        // Each copy keeps its own contours on the sheet: one drawing entry
        // per copy, placed at the origin.
        $drawn = [];
        $placements = [];

        foreach ($nest['placements'] as $index => $placement) {
            $drawn[$index] = [
                'reference' => $this->parts[$placement['part_id']]['reference'] ?? '',
                'contours' => $placement['contours'],
                'bbox' => $placement['bbox'],
            ];
            $placements[] = ['part_id' => $index, 'x' => 0.0, 'y' => 0.0, 'rotation' => 0.0];
        }

        return BvcSvg::nest([
            'sheet' => $nest['sheet'],
            'residual_sheets' => [],
            'placements' => $placements,
            'residual_cuts' => array_map(
                fn (array $contour) => ['contours' => [$contour], 'x' => 0.0, 'y' => 0.0, 'rotation' => 0.0],
                $nest['residual_cuts'],
            ),
        ], $drawn);
    }

    /**
     * Contour of one part, as the nesting page and the thumbnail read it.
     *
     * @param  array<string, mixed>  $part
     */
    public static function partSvg(array $part): ?string
    {
        return empty($part['contours']) ? null : BvcSvg::part($part);
    }

    // ---------------------------------------------------------------------
    // TRUMPF .lst
    // ---------------------------------------------------------------------

    /**
     * @param  array<int, string>  $lines
     */
    private function trumpf(array $lines, string $name): self
    {
        $sections = self::lstSections($lines);

        $setup = $sections['EINRICHTEPLAN_INFO'][0] ?? [];
        $sheet = $sections['SHEET_TECH'][0] ?? [];
        $programs = [];
        $main = null;

        foreach ($sections['PROGRAMM'] ?? [] as $program) {
            $id = (string) ($program['Program number'] ?? '');
            $id = strtoupper($id);
            $programs[$id] = $program['_text'] ?? [];

            if (($program['Program type'] ?? '') === 'HP' || $main === null && ($program['Program type'] ?? '') !== 'UP') {
                $main = $id;
            }
        }

        if ($main === null) {
            throw new \RuntimeException('Programme TRUMPF sans programme principal');
        }

        // Parts of the table, by lowercase name: the comments of the program
        // write them in capitals.
        $table = [];

        foreach ($sections['PARTS_IN_PROGRAM'] ?? [] as $part) {
            $partName = trim((string) ($part['Part ID number'] ?? ''));

            if ($partName !== '' && ! str_starts_with($partName, '@')) {
                $table[mb_strtolower($partName)] = $part + ['_name' => $partName];
            }
        }

        $positions = [];

        foreach ($sections['PARTS_IN_PROGRAM_POS'] ?? [] as $position) {
            $key = mb_strtolower(trim((string) ($position['Part ID number'] ?? '')));

            if (isset($table[$key])) {
                $positions[$key] = ($positions[$key] ?? 0) + 1;
            }
        }

        // The laser is switched by TC_LASER_ON / TC_LASER_OFF calls, read
        // below: it starts off like with any beam code.
        $interpreter = new NcInterpreter();
        $interpreter->beam(false);
        $placements = [];
        $current = null;

        $run = function (array $text, int $depth) use (&$run, &$current, &$placements, $interpreter, $programs, $table) {
            foreach ($text as $raw) {
                $line = trim($raw);

                if (preg_match('/PART NUMBER:\s*(.+?)\s*,\s*CONSECUTIVE/i', $line, $match)) {
                    $current = $match[1];
                }

                $block = self::clean($line, ';');

                if ($block === '') {
                    continue;
                }

                if (preg_match('/^TC_LASER_ON\b/i', $block)) {
                    $interpreter->beam(true);
                } elseif (preg_match('/^TC_LASER_OFF\b/i', $block)) {
                    $interpreter->beam(false);
                } elseif (isset($programs[$block]) && $depth < self::MAX_DEPTH) {
                    $known = $current !== null ? ($table[mb_strtolower($current)]['_name'] ?? null) : null;
                    $tag = null;

                    if ($known !== null) {
                        $tag = count($placements);
                        $placements[$tag] = ['name' => $known, 'runs' => []];
                    }

                    $interpreter->tag($tag);
                    $run($programs[$block], $depth + 1);
                    $interpreter->tag(null);
                    $current = null;
                } elseif (! preg_match('/^[A-Z_][A-Z0-9_]*\s*\(|^MSG\b|^[A-Z][A-Z0-9]*_[A-Z0-9_]*$/i', $block)) {
                    $interpreter->block($block);
                }
            }
        };

        $run($programs[$main], 0);

        $thickness = self::float($sheet['Sheet dimension Z'] ?? null);
        $material = trim((string) ($sheet['Material Identification'] ?? $setup['Material-ID'] ?? '')) ?: null;

        // RADAN numbers the material of each thickness: "ACIER-1".
        if ($material !== null) {
            $material = self::withoutThickness($material, $thickness);
        }

        $job = [
            'dialect' => 'trumpf',
            'name' => trim((string) ($setup['Job name'] ?? '')) ?: (trim((string) ($setup['Program number (without P!)'] ?? '')) ?: $name),
            'machine' => trim('TRUMPF ' . trim((string) preg_replace('/^TRUMPF\s*/i', '', (string) ($setup['Machine'] ?? '')))),
            'material' => $material,
            'thickness' => $thickness,
            'cutting_time' => ($minutes = self::float($setup['Machine time'] ?? null)) !== null ? $minutes * 60 : 0.0,
        ];

        $width = self::float($sheet['Sheet dimension X'] ?? null);
        $height = self::float($sheet['Sheet dimension Y'] ?? null);

        $program = $this->assemble(
            $job,
            $placements,
            $interpreter->runs(),
            $width && $height ? ['width' => $width, 'height' => $height] : null,
            max(1, (int) ($setup['Number of program runs'] ?? 1)),
            groupLoose: false,
        );

        return $program->withTable($table, $positions);
    }

    /**
     * Quantities of the table take over the counted ones: the positions are
     * what the CAM placed. A part of the table the program does not draw is
     * still listed.
     *
     * @param  array<string, array<string, mixed>>  $table
     * @param  array<string, int>  $positions
     */
    private function withTable(array $table, array $positions): self
    {
        $parts = $this->parts;
        $byName = [];

        foreach ($parts as $id => $part) {
            $byName[mb_strtolower($part['reference'])] = $id;
        }

        foreach ($table as $key => $row) {
            $id = $byName[$key] ?? null;

            if ($id === null) {
                $id = $parts === [] ? 1 : max(array_keys($parts)) + 1;
                $parts[$id] = self::emptyPart($id, $row['_name']);
            }

            $parts[$id]['quantity'] = $positions[$key] ?? $parts[$id]['quantity'];

            // The table sizes the part at the angle of its file and its
            // "Surface area" is that box: kept only for a part the program
            // does not draw.
            if ($parts[$id]['contours'] === null) {
                $parts[$id]['width'] = self::float($row['Dimension X'] ?? null);
                $parts[$id]['height'] = self::float($row['Dimension Y'] ?? null);
                $parts[$id]['area'] = self::float($row['Surface area'] ?? null) ?? 0.0;
                $parts[$id]['cut_length'] = self::float($row['Cutting Length'] ?? null) ?? 0.0;
            }
        }

        return $this->withParts($parts);
    }

    /**
     * Records of the sections of a .lst: one array per DA line, keyed by the
     * column titles of its MM lines, the text of a program under "_text".
     *
     * @param  array<int, string>  $lines
     * @return array<string, array<int, array<string, mixed>>>
     */
    private static function lstSections(array $lines): array
    {
        $sections = [];
        $section = null;
        $columns = [];
        $record = null;
        $count = count($lines);

        $close = function () use (&$record, &$sections, &$section, &$columns) {
            if ($record === null || $section === null) {
                return;
            }

            $values = str_getcsv(substr($record['data'], 3), ',', "'", '');
            $row = [];

            foreach ($columns as $index => $title) {
                $row[$title] = isset($values[$index]) ? trim((string) $values[$index]) : null;
            }

            if ($record['text'] !== null) {
                $row['_text'] = $record['text'];
            }

            $sections[$section][] = $row;
            $record = null;
        };

        for ($i = 0; $i < $count; $i++) {
            $line = rtrim($lines[$i]);

            if (preg_match('/^BEGIN_(\w+)/', $line, $match)) {
                $close();
                $section = $match[1];
                $columns = [];

                continue;
            }

            if (preg_match('/^ENDE_\w+/', $line)) {
                $close();
                $section = null;

                continue;
            }

            if ($section === null) {
                continue;
            }

            if (str_starts_with($line, 'MM,')) {
                preg_match("/'([^']*)'/", $line, $title);
                $columns[] = trim($title[1] ?? '');
            } elseif (str_starts_with($line, 'DA,')) {
                $close();
                $record = ['data' => $line, 'text' => null];
            } elseif (str_starts_with($line, '*') && $record !== null) {
                $record['data'] .= ltrim(substr($line, 1));
            } elseif ($line === 'START_TEXT' && $record !== null) {
                $text = [];

                for ($i++; $i < $count && rtrim($lines[$i]) !== 'STOP_TEXT'; $i++) {
                    $text[] = $lines[$i];
                }

                $record['text'] = $text;
            }
        }

        $close();

        return $sections;
    }

    // ---------------------------------------------------------------------
    // Mazak
    // ---------------------------------------------------------------------

    /**
     * @param  array<int, string>  $lines
     */
    private function mazak(array $lines, string $name): self
    {
        $programs = [];
        $titles = [];
        $current = null;
        $comments = [];

        foreach ($lines as $line) {
            $line = trim($line);

            if (preg_match('/^O(\d+)\s*(\(.*)?$/i', $line, $match)) {
                $current = (int) $match[1];
                $programs[$current] = [];

                continue;
            }

            if ($current === null) {
                continue;
            }

            $programs[$current][] = $line;

            if (preg_match('/\(\s*Partname\s*:\s*(.+?)\s*\)/i', $line, $match)) {
                $titles[$current] = $match[1];
            }
        }

        if ($programs === []) {
            throw new \RuntimeException('Programme Mazak sans programme principal (O…)');
        }

        $main = array_key_first($programs);

        foreach ($programs[$main] as $line) {
            if (preg_match('/^\((.*)\)$/', $line, $match)) {
                $comments[] = trim($match[1]);
            }
        }

        $header = self::colonComments($comments);
        $interpreter = new NcInterpreter(['G601', 'G602'], ['G605']);
        $placements = [];

        $run = function (int $number, int $depth) use (&$run, &$placements, $interpreter, $programs, $titles) {
            foreach ($programs[$number] as $raw) {
                $block = self::clean($raw);

                if ($block === '' || str_contains($block, '#') || str_contains($block, 'GOTO') || str_starts_with($block, '//')) {
                    continue;
                }

                if (preg_match('/M98\s*P(\d+)/', $block, $call)) {
                    $sub = (int) $call[1];

                    if (isset($programs[$sub]) && $depth < self::MAX_DEPTH && $sub !== $number) {
                        // A part calls the machine macros (M98P58), not other parts.
                        if ($depth === 0) {
                            $tag = count($placements);
                            $placements[$tag] = ['name' => $titles[$sub] ?? null, 'runs' => []];
                            $interpreter->tag($tag);
                            $run($sub, $depth + 1);
                            $interpreter->tag(null);
                        } else {
                            $run($sub, $depth + 1);
                        }
                    }

                    continue;
                }

                $words = NcInterpreter::words($block);

                if (in_array(52.0, $words['G'], true)) {
                    $interpreter->origin($words['values']['X'] ?? 0.0, $words['values']['Y'] ?? 0.0);

                    continue;
                }

                $interpreter->block($block);
            }
        };

        $run($main, 0);

        $size = isset($header['sheet size']) && preg_match('/([\d.]+)\s*[xX*]\s*([\d.]+)/', $header['sheet size'], $match)
            ? ['width' => (float) $match[1], 'height' => (float) $match[2]]
            : null;

        $job = [
            'dialect' => 'mazak',
            'name' => self::firstPlainComment($comments) ?? $name,
            'machine' => 'Mazak',
            'material' => $header['material'] ?? null,
            'thickness' => self::float($header['thickness'] ?? null),
            'cutting_time' => 0.0,
        ];

        return $this->assemble($job, $placements, $interpreter->runs(), $size, max(1, (int) ($header['quantity'] ?? 1)), groupLoose: false);
    }

    // ---------------------------------------------------------------------
    // Amada
    // ---------------------------------------------------------------------

    /**
     * @param  array<int, string>  $lines
     */
    private function amada(array $lines, string $name): self
    {
        $header = [];

        foreach ($lines as $line) {
            if (preg_match('/^\s*\((MC|WK|PR|MA)\/\s*(.*?)\s*\)\s*$/', $line, $match)) {
                $header[$match[1]] ??= $match[2];
            }
        }

        $interpreter = new NcInterpreter(['M103'], ['M104']);
        $macros = [];
        $recording = null;
        $placements = [];

        $block = function (string $block) use ($interpreter) {
            $words = NcInterpreter::words($block);

            if (in_array(98.0, $words['G'], true)) {
                $interpreter->origin($words['values']['X'] ?? 0.0, $words['values']['Y'] ?? 0.0);

                return;
            }

            $interpreter->block($block);
        };

        foreach ($lines as $raw) {
            $line = self::clean($raw);

            if ($line === '' || str_starts_with($line, 'GOTO')) {
                continue;
            }

            if ($recording !== null) {
                if (preg_match('/^V(\d+)$/', $line, $match) && (int) $match[1] === $recording) {
                    $recording = null;
                } else {
                    $macros[$recording][] = $line;
                }

                continue;
            }

            if (preg_match('/^U(\d+)$/', $line, $match)) {
                $recording = (int) $match[1];
                $macros[$recording] = [];

                continue;
            }

            if (preg_match('/^W(\d+)$/', $line, $match)) {
                $tag = count($placements);
                $placements[$tag] = ['name' => null, 'runs' => []];
                $interpreter->tag($tag);

                foreach ($macros[(int) $match[1]] ?? [] as $stored) {
                    $block($stored);
                }

                $interpreter->tag(null);

                continue;
            }

            $block($line);
        }

        // "1.00T 3000.00X 1500.00": thickness, then the sheet.
        $thickness = null;
        $sheet = null;

        if (preg_match('/([\d.]+)\s*T\s*([\d.]+)\s*X\s*([\d.]+)/i', $header['WK'] ?? '', $match)) {
            $thickness = (float) $match[1];
            $sheet = ['width' => (float) $match[2], 'height' => (float) $match[3]];
        }

        // "ACIER1.00": the material, with the thickness glued to it.
        $material = isset($header['MA']) ? self::withoutThickness($header['MA'], $thickness) : null;

        $job = [
            'dialect' => 'amada',
            'name' => ($header['PR'] ?? '') !== '' ? $header['PR'] : $name,
            'machine' => ($header['MC'] ?? '') !== '' ? 'Amada ' . $header['MC'] : 'Amada',
            'material' => $material,
            'thickness' => $thickness,
            'cutting_time' => 0.0,
        ];

        return $this->assemble($job, $placements, $interpreter->runs(), $sheet, 1, groupLoose: false);
    }

    // ---------------------------------------------------------------------
    // Flat ISO (plasma)
    // ---------------------------------------------------------------------

    /**
     * @param  array<int, string>  $lines
     */
    private function iso(array $lines, string $name): self
    {
        $interpreter = new NcInterpreter(['M7'], ['M8']);

        foreach ($lines as $raw) {
            $block = self::clean($raw);

            if ($block !== '' && ! str_contains($block, '#')) {
                $interpreter->block($block);
            }
        }

        $job = [
            'dialect' => 'iso',
            'name' => $name,
            'machine' => 'ISO plasma',
            'material' => null,
            'thickness' => null,
            'cutting_time' => 0.0,
        ];

        return $this->assemble($job, [], $interpreter->runs(), null, 1, groupLoose: true);
    }

    // ---------------------------------------------------------------------
    // Parts and nest
    // ---------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $job
     * @param  array<int, array{name: ?string, runs: array<int, mixed>}>  $placements  keyed by tag
     * @param  array<int, array<string, mixed>>  $runs
     * @param  array{width: float, height: float}|null  $sheet
     */
    private function assemble(array $job, array $placements, array $runs, ?array $sheet, int $multiplicity, bool $groupLoose): self
    {
        $loose = [];

        foreach ($runs as $run) {
            $tag = $run['tag'];
            unset($run['tag']);

            if ($tag !== null && isset($placements[$tag])) {
                $placements[$tag]['runs'][] = $run;
            } else {
                $loose[] = $run;
            }
        }

        $residualCuts = [];

        if ($groupLoose) {
            [$grouped, $residualCuts] = self::byContainment($loose);
            $placements = array_merge(array_values($placements), $grouped);
        } else {
            $residualCuts = $loose;
        }

        $parts = [];
        $copies = [];
        $sequence = 0;

        foreach ($placements as $placement) {
            $contours = self::shape($placement['runs']);

            if ($contours === null) {
                array_push($residualCuts, ...$placement['runs']);

                continue;
            }

            $measure = BvcGeometry::measure($contours);
            $id = self::matchPart($parts, $placement['name'], $measure);

            if ($id === null) {
                $id = count($parts) + 1;

                if ($placement['name'] === null) {
                    $sequence++;
                }

                $parts[$id] = self::emptyPart($id, $placement['name'] ?? sprintf('%s-%02d', $job['name'], $sequence));
                $parts[$id]['named'] = $placement['name'] !== null;
            }

            $parts[$id]['quantity']++;

            // The copy with the smallest box is the one standing straight:
            // its size is the size of the part.
            $box = ($measure['width'] ?? 0) * ($measure['height'] ?? 0);

            if ($parts[$id]['contours'] === null || $box < ($parts[$id]['width'] ?? 0) * ($parts[$id]['height'] ?? 0) - 1e-6) {
                $parts[$id] = ['contours' => $contours] + $measure + $parts[$id];
            }

            $copies[] = ['part_id' => $id, 'contours' => $contours, 'bbox' => $measure['bbox'], 'area' => $measure['area']];
        }

        $estimated = false;

        if ($sheet === null) {
            $sheet = self::estimateSheet($copies, $residualCuts);
            $estimated = $sheet !== null;
        }

        $nestName = $job['name'];
        $usedArea = array_sum(array_column($copies, 'area'));

        foreach ($parts as $id => $part) {
            unset($parts[$id]['named']);
            $parts[$id]['nests'] = [['nest' => $nestName, 'quantity' => $part['quantity'] * $multiplicity]];
        }

        $nest = [
            'name' => $nestName,
            'multiplicity' => $multiplicity,
            'sheet' => $sheet,
            'sheet_estimated' => $estimated,
            'cutting_time' => (float) ($job['cutting_time'] ?? 0),
            'waste' => $sheet !== null && ! $estimated && $usedArea > 0
                ? max(0.0, 1 - $usedArea / ($sheet['width'] * $sheet['height']))
                : 0.0,
            'residual_sheets' => [],
            'placements' => $copies,
            'residual_cuts' => $residualCuts,
        ];

        return new self($job + ['gas' => null], $parts, [$nest]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $parts
     */
    private function withParts(array $parts): self
    {
        $nests = $this->nests;

        foreach ($parts as $id => $part) {
            $parts[$id]['nests'] = [['nest' => $nests[0]['name'], 'quantity' => $part['quantity'] * $nests[0]['multiplicity']]];
        }

        return new self($this->job, $parts, $nests);
    }

    /**
     * Contours of one copy: the widest cut is the outline, the others its
     * holes. Null when nothing encloses an area (separation cut).
     *
     * @param  array<int, array<string, mixed>>  $runs
     * @return array<int, array<string, mixed>>|null
     */
    private static function shape(array $runs): ?array
    {
        $areas = array_map(fn (array $run) => BvcGeometry::measure([$run])['area'], $runs);

        if ($areas === [] || max($areas) < self::MIN_PART_AREA) {
            return null;
        }

        $outline = array_search(max($areas), $areas, true);
        $contours = [];

        foreach ($runs as $index => $run) {
            // A lead-in starts a few millimetres off the contour: the cut ends
            // where the contour closes, close to where it pierced.
            $last = end($run['segments'])['to'];
            $run['closed'] = hypot($last[0] - $run['start'][0], $last[1] - $run['start'][1]) <= 5.0;
            $run['interior'] = $index !== $outline;
            $contours[] = $run;
        }

        return $contours;
    }

    /**
     * Id of the part a copy belongs to: same name, or for an unnamed part,
     * same area and cut length.
     *
     * @param  array<int, array<string, mixed>>  $parts
     * @param  array<string, mixed>  $measure
     */
    private static function matchPart(array $parts, ?string $name, array $measure): ?int
    {
        foreach ($parts as $id => $part) {
            if ($name !== null) {
                if ($part['named'] && mb_strtolower($part['reference']) === mb_strtolower($name)) {
                    return $id;
                }

                continue;
            }

            if (! $part['named']
                && $part['contour_count'] === $measure['contour_count']
                && abs($part['area'] - $measure['area']) <= max(2.0, $measure['area'] * 0.005)
                && abs($part['cut_length'] - $measure['cut_length']) <= max(1.0, $measure['cut_length'] * 0.005)) {
                return $id;
            }
        }

        return null;
    }

    /**
     * Copies of a flat program: every cut that encloses an area and lies in
     * no other one starts a part; the others go to the smallest one around
     * them.
     *
     * @param  array<int, array<string, mixed>>  $runs
     * @return array{0: array<int, array{name: null, runs: array<int, mixed>}>, 1: array<int, mixed>}
     */
    private static function byContainment(array $runs): array
    {
        $residual = [];
        $closed = [];

        foreach ($runs as $run) {
            $measure = BvcGeometry::measure([$run]);

            if ($measure['area'] < self::MIN_PART_AREA) {
                $residual[] = $run;
            } else {
                $box = $measure['bbox'];
                $closed[] = ['run' => $run, 'bbox' => $box, 'size' => ($box[2] - $box[0]) * ($box[3] - $box[1])];
            }
        }

        usort($closed, fn (array $a, array $b) => $b['size'] <=> $a['size']);

        $outlines = [];

        foreach ($closed as $candidate) {
            $host = null;
            // A point of the contour itself: the piercing point of a hole may
            // sit in the lead-in of another one.
            $point = $candidate['run']['segments'][0]['to'];

            foreach ($outlines as $index => $outline) {
                if (self::inside($candidate['bbox'], $outline['bbox'])
                    && self::pointInPolygon($point, $outline['polygon'])
                    && ($host === null || $outline['size'] < $outlines[$host]['size'])) {
                    $host = $index;
                }
            }

            if ($host === null) {
                $outlines[] = [
                    'bbox' => $candidate['bbox'],
                    'size' => $candidate['size'],
                    'polygon' => self::polygon($candidate['run']),
                    'runs' => [$candidate['run']],
                ];
            } else {
                $outlines[$host]['runs'][] = $candidate['run'];
            }
        }

        // Back to the cutting order, so that parts are numbered as cut.
        usort($outlines, function (array $a, array $b) {
            return self::firstPoint($a['runs']) <=> self::firstPoint($b['runs']);
        });

        return [array_map(fn (array $outline) => ['name' => null, 'runs' => $outline['runs']], $outlines), $residual];
    }

    /**
     * Order of a group in the program: the position of its first cut, kept
     * by the interpreter in the order of the runs.
     *
     * @param  array<int, array<string, mixed>>  $runs
     */
    private static function firstPoint(array $runs): int
    {
        return min(array_map(fn (array $run) => $run['order'] ?? PHP_INT_MAX, $runs));
    }

    /**
     * Vertices of a contour, arcs cut in steps of 10° at most.
     *
     * @param  array<string, mixed>  $contour
     * @return array<int, array{0: float, 1: float}>
     */
    private static function polygon(array $contour): array
    {
        $points = [$contour['start']];
        $from = $contour['start'];

        foreach ($contour['segments'] as $segment) {
            $arc = BvcGeometry::arc($from, $segment['to'], $segment['sweep']);

            if ($arc !== null) {
                $start = atan2($from[1] - $arc['center'][1], $from[0] - $arc['center'][0]);
                $steps = max(1, (int) ceil(abs($segment['sweep']) / 10));

                for ($step = 1; $step < $steps; $step++) {
                    $angle = $start + deg2rad($segment['sweep']) * $step / $steps;
                    $points[] = [$arc['center'][0] + $arc['radius'] * cos($angle), $arc['center'][1] + $arc['radius'] * sin($angle)];
                }
            }

            $points[] = $segment['to'];
            $from = $segment['to'];
        }

        return $points;
    }

    /**
     * Even-odd ray casting.
     *
     * @param  array{0: float, 1: float}  $point
     * @param  array<int, array{0: float, 1: float}>  $polygon
     */
    private static function pointInPolygon(array $point, array $polygon): bool
    {
        $inside = false;
        $count = count($polygon);

        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            [$xi, $yi] = $polygon[$i];
            [$xj, $yj] = $polygon[$j];

            if (($yi > $point[1]) !== ($yj > $point[1])
                && $point[0] < ($xj - $xi) * ($point[1] - $yi) / ($yj - $yi) + $xi) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    /**
     * @param  array<int, float>  $inner
     * @param  array<int, float>  $outer
     */
    private static function inside(array $inner, array $outer): bool
    {
        $tolerance = 0.5;

        return $inner[0] >= $outer[0] - $tolerance && $inner[1] >= $outer[1] - $tolerance
            && $inner[2] <= $outer[2] + $tolerance && $inner[3] <= $outer[3] + $tolerance;
    }

    /**
     * Sheet of a program that gives none: the box from the origin to the
     * furthest cut, rounded up to 10 mm. Shown as an estimate, never matched
     * against the stock.
     *
     * @param  array<int, array<string, mixed>>  $copies
     * @param  array<int, array<string, mixed>>  $residual
     * @return array{width: float, height: float}|null
     */
    private static function estimateSheet(array $copies, array $residual): ?array
    {
        $box = null;

        foreach ($copies as $copy) {
            $box = BvcGeometry::union($box, $copy['bbox']);
        }

        foreach ($residual as $run) {
            $box = BvcGeometry::union($box, BvcGeometry::bbox($run));
        }

        if ($box === null || $box[2] <= 0 || $box[3] <= 0) {
            return null;
        }

        return ['width' => ceil($box[2] / 10) * 10, 'height' => ceil($box[3] / 10) * 10];
    }

    /**
     * @return array<string, mixed>
     */
    private static function emptyPart(int $id, string $reference): array
    {
        return [
            'id' => $id,
            'name' => $reference,
            'reference' => $reference,
            'quantity' => 0,
            'contours' => null,
            'bbox' => null,
            'width' => null,
            'height' => null,
            'area' => 0.0,
            'cut_length' => 0.0,
            'contour_count' => 0,
            'interior_count' => 0,
            'nests' => [],
            'named' => true,
        ];
    }

    // ---------------------------------------------------------------------
    // Text helpers
    // ---------------------------------------------------------------------

    /**
     * Block without its number, its comments and the surrounding blanks.
     */
    private static function clean(string $line, string $commentMark = ''): string
    {
        $line = trim($line);

        if ($commentMark !== '' && ($position = strpos($line, $commentMark)) !== false) {
            $line = substr($line, 0, $position);
        }

        $line = (string) preg_replace('/\([^)]*\)/', '', $line);
        $line = (string) preg_replace('/^N\d+\s*/i', '', trim($line));

        return strtoupper(trim($line));
    }

    /**
     * Material name without the thickness written after it: "ACIER1.00" or
     * "ACIER-1" at 1 mm → "ACIER", "S2352.00" at 2 mm → "S235". Only the
     * shortest ending equal to the thickness goes, a grade keeps its digits.
     */
    private static function withoutThickness(string $material, ?float $thickness): ?string
    {
        $material = trim($material);

        if ($thickness !== null) {
            for ($length = 1; $length < mb_strlen($material); $length++) {
                $ending = mb_substr($material, -$length);

                if (! preg_match('/^\d+(?:[.,]\d+)?$/', $ending)) {
                    continue;
                }

                if (abs((float) str_replace(',', '.', $ending) - $thickness) < 1e-6) {
                    $material = rtrim(mb_substr($material, 0, -$length), " -_");

                    break;
                }
            }
        }

        return $material !== '' ? $material : null;
    }

    /**
     * "(Material : ACIER)" → ["material" => "ACIER"].
     *
     * @param  array<int, string>  $comments
     * @return array<string, string>
     */
    private static function colonComments(array $comments): array
    {
        $values = [];

        foreach ($comments as $comment) {
            if (preg_match('/^([^:]+?)\s*:\s*(.+)$/', $comment, $match)) {
                $values[mb_strtolower(trim($match[1]))] ??= trim($match[2]);
            }
        }

        return $values;
    }

    /**
     * @param  array<int, string>  $comments
     */
    private static function firstPlainComment(array $comments): ?string
    {
        foreach ($comments as $comment) {
            if ($comment !== '' && ! str_contains($comment, ':')) {
                return $comment;
            }
        }

        return null;
    }

    private static function float(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = str_replace(',', '.', trim((string) $value));

        return is_numeric($value) ? (float) $value : null;
    }
}
