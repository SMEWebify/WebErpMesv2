<?php

namespace App\Services\Cad;

use App\Services\Files\FileRole;
use App\Services\Files\FileStorageService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;

/**
 * Entry point of the drag-and-drop import: reads a CAD file into line fields
 * and files the source document on the line.
 *
 * Quote lines and order lines run the exact same flow, only the models differ,
 * which is why the loop itself stays in the controllers.
 */
class CadImportService
{
    /**
     * Upload already stored, by upload: a program giving several lines is
     * filed once and attached to each of them.
     *
     * @var \WeakMap<UploadedFile, \App\Models\File>
     */
    private \WeakMap $stored;

    public function __construct(private FileStorageService $files)
    {
        $this->stored = new \WeakMap();
    }

    /**
     * Whether the feature is switched on for this instance.
     */
    public function isEnabled(): bool
    {
        return (bool) config('cad.line_import');
    }

    /**
     * Read an upload into the fields of the lines it creates.
     *
     * One entry per line: a single one for a part file, one per part for a
     * nest. Each entry is the parser output plus the GED role the source file
     * has to be stored under (null when it is not worth keeping), the quantity
     * of the line and the file name recorded on it.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws \RuntimeException on an unsupported or unreadable file
     */
    public function parse(UploadedFile $file): array
    {
        $extension = mb_strtolower($file->getClientOriginalExtension());

        // A .bvc or an .lxds renamed to .zip is read for what it contains.
        if ($extension === 'zip') {
            $extension = CadArchiveFormat::detect($file->getRealPath())
                ?? throw new \RuntimeException('Archive .zip non reconnue : seul un job BySoft (.bvc) ou un projet CypCut (.lxds) renommé en .zip est lu');
        }

        $parser = CadParserFactory::for($extension);

        if ($parser === null) {
            throw new \RuntimeException('Format non pris en charge (' . CadParserFactory::accept() . ')');
        }

        $parts = $parser instanceof CadMultiPartParser
            ? $parser->parseParts($file)
            : [$parser->parse($file)];

        return array_map(fn (array $data) => [
            'qty' => $data['qty'] ?? 1,
            'cad_file' => $data['cad_file'] ?? $file->getClientOriginalName(),
            'ged_role' => $parser->gedRole(),
        ] + $data, $parts);
    }

    /**
     * File the source document on the line, plus the contour the parser had to
     * redraw when the format is readable by nothing else.
     *
     * @param  array<string, mixed>  $data  output of parse()
     */
    public function attachToGed(UploadedFile $file, Model $line, array $data): void
    {
        if (($data['ged_role'] ?? null) !== null) {
            $stored = $this->stored[$file] ??= $this->files->store($file, ['hashtags' => ['import-cao']]);

            $this->files->attach($stored, $line, $data['ged_role'], isPrimary: true);
        }

        if (($data['derived_svg'] ?? null) !== null) {
            $this->attachDerivedSvg($data['derived_svg'], $file, $line);
        }
    }

    /**
     * Store a generated SVG as a document of its own.
     *
     * The nesting page only looks at cad2d and vector files, so this is what
     * makes a format it cannot read imbricable all the same.
     */
    private function attachDerivedSvg(string $svg, UploadedFile $source, Model $line): void
    {
        $path = tempnam(sys_get_temp_dir(), 'cadsvg');

        if ($path === false) {
            return;
        }

        try {
            file_put_contents($path, $svg);

            $name = pathinfo($source->getClientOriginalName(), PATHINFO_FILENAME) . '.svg';
            $upload = new UploadedFile($path, $name, 'image/svg+xml', null, true);

            $stored = $this->files->store($upload, [
                'hashtags' => ['import-cao', 'imbrication'],
                'comment' => 'Contour généré depuis ' . $source->getClientOriginalName(),
            ]);

            $this->files->attach($stored, $line, FileRole::VECTOR, isPrimary: true);
        } finally {
            // store() copies the upload through a stream rather than moving it.
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
