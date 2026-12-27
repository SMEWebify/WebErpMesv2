<?php

namespace App\Services\Cad\Nc;

use App\Models\File;
use App\Models\Workflow\Orders;
use App\Models\Workflow\Quotes;
use App\Services\Files\FileRole;
use App\Services\Files\FileStorageService;
use Illuminate\Database\Eloquent\Model;

/**
 * Draws the sheet of a cutting program dropped in the GED of a quote or an
 * order, like BvcNestPreviews for a BySoft job.
 *
 * A .nc may as well be a milling program: one that is not a sheet cutting
 * program is kept as it is, without drawing, and still opens in the G-code
 * viewer of the GED.
 */
class NcNestPreviews
{
    public function __construct(private FileStorageService $files) {}

    public function supports(File $file, Model $entity): bool
    {
        return in_array(mb_strtolower((string) $file->extension), ['nc', 'cnc', 'lst'], true)
            && ($entity instanceof Quotes || $entity instanceof Orders);
    }

    /**
     * @return array<int, File>
     */
    public function attach(string $path, File $source, Model $entity): array
    {
        try {
            $program = NcProgram::read($path, pathinfo((string) $source->original_file_name, PATHINFO_FILENAME));
        } catch (\RuntimeException) {
            return [];
        }

        $svg = $program->nestSvg();

        if ($svg === null) {
            return [];
        }

        $file = $this->files->storeContents($svg, pathinfo((string) $source->original_file_name, PATHINFO_FILENAME) . '.svg', 'image/svg+xml', [
            'comment' => $this->comment($program, $source),
            'hashtags' => ['imbrication', 'programme'],
        ]);

        $this->files->attach($file, $entity, FileRole::VECTOR);

        return [$file];
    }

    /**
     * "TRUMPF L76 — ACIER 1mm — tôle 3000x1500 — 70 pièces — chute 63.8 % — coupe 9 min".
     */
    private function comment(NcProgram $program, File $source): string
    {
        $job = $program->job;
        $nest = $program->nests[0];
        $count = count($nest['placements']);

        $parts = array_filter([
            $job['machine'],
            trim(($job['material'] ?? '') . ' ' . ($job['thickness'] !== null ? $this->number($job['thickness']) . 'mm' : '')),
            $nest['sheet'] !== null
                ? ($nest['sheet_estimated'] ? 'tôle estimée ' : 'tôle ') . $this->number($nest['sheet']['width']) . 'x' . $this->number($nest['sheet']['height'])
                : null,
            $nest['multiplicity'] > 1 ? '× ' . $nest['multiplicity'] . ' tôles' : null,
            $count . ' pièce' . ($count > 1 ? 's' : ''),
            $nest['waste'] > 0 ? 'chute ' . $this->number($nest['waste'] * 100, 1) . ' %' : null,
            $nest['cutting_time'] > 0 ? 'temps machine ' . max(1, (int) round($nest['cutting_time'] / 60)) . ' min' : null,
        ]);

        return implode(' — ', $parts) . ' (depuis ' . $source->original_file_name . ')';
    }

    private function number(float $value, int $decimals = 2): string
    {
        return rtrim(rtrim(number_format($value, $decimals, '.', ''), '0'), '.');
    }
}
