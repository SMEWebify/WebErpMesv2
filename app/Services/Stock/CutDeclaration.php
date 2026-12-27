<?php

namespace App\Services\Stock;

use App\Models\File;
use App\Models\Planning\Task;
use App\Models\Planning\TaskActivities;
use App\Models\Products\Nest;
use App\Models\Products\Products;
use App\Models\Products\StockLocationProducts;
use App\Models\User;
use App\Models\Workflow\Orders;
use App\Services\Cad\Bvc\BvcJob;
use App\Services\Cad\CadArchiveFormat;
use App\Services\Cad\Bvc\BvcSvg;
use App\Services\Cad\Lxds\LxdsNestPreviews;
use App\Services\Cad\Lxds\LxdsProject;
use App\Services\Cad\Nc\NcProgram;
use App\Services\Files\FileRole;
use App\Services\Files\FileStorageService;
use App\Services\Products\MaterialKey;
use App\Services\TaskService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Écran « Déclarer une découpe » (bureau et atelier) : une imbrication réellement
 * découpée, lue dans le programme de la FAO (.bvc BySoft, .lxds CypCut), dans le
 * programme machine (.lst TRUMPF, .nc / .cnc Mazak, Amada, ISO plasma) ou saisie,
 * avec la pièce de stock la plus cohérente proposée. L'écriture passe par
 * NestRecorder::recordManual() ; ce service ne fait que préparer et contrôler.
 *
 * Rien n'est écrit avant la validation : lire un programme, rapprocher les pièces
 * et proposer une tôle sont des lectures.
 */
class CutDeclaration
{
    /**
     * Un .bvc et un .lxds sont des archives ZIP : un programme renommé en .zip
     * (envoi par e-mail, export) est reconnu par son contenu (CadArchiveFormat).
     * Un programme machine (NcProgram) aussi : un .nc peut être un programme
     * d'usinage, refusé à la lecture.
     */
    public const PROGRAM_EXTENSIONS = ['bvc', 'lxds', 'zip', 'nc', 'cnc', 'lst'];

    /** Commandes dont les programmes sont proposés : en cours (1-3). */
    private const OPEN_ORDER_STATUSES = [1, 2, 3];

    /** Tolérance de format (mm), comme l'import des FAO tierces. */
    private const SIZE_TOLERANCE = 0.5;

    private const EPSILON = 0.0001;

    public function __construct(
        private readonly NestRecorder $recorder,
        private readonly SheetRemnants $remnants,
        private readonly FileStorageService $files,
        private readonly TaskService $taskService,
    ) {
    }

    /**
     * Programmes .bvc / .lxds de la GED des commandes en cours (commande ou ligne),
     * les plus récents d'abord. Trois requêtes.
     *
     * @return array<int, array<string, mixed>>
     */
    public function programs(int $limit = 50): array
    {
        $files = File::query()
            ->whereIn(DB::raw('LOWER(extension)'), self::PROGRAM_EXTENSIONS)
            ->whereNull('superseded_at')
            ->where(fn ($q) => $q
                ->whereHas('orders', fn ($o) => $o->whereIn('statu', self::OPEN_ORDER_STATUSES))
                ->orWhereHas('orderLines.order', fn ($o) => $o->whereIn('statu', self::OPEN_ORDER_STATUSES)))
            ->with(['orders:id,code,label', 'orderLines:id,orders_id', 'orderLines.order:id,code,label'])
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        return $files->map(function (File $file) {
            $order = $file->orders->first() ?? $file->orderLines->first()?->order;

            return [
                'file_id'    => $file->id,
                'name'       => $file->original_file_name ?: $file->name,
                'extension'  => mb_strtolower((string) $file->extension),
                'order_id'   => $order?->id,
                'order_code' => $order?->code,
                'order_label' => $order?->label,
                'created_at' => $file->created_at?->format('d/m/Y H:i'),
            ];
        })->all();
    }

    /** Commande de rattachement d'un programme de la GED (la première trouvée). */
    public function orderOf(File $file): ?Orders
    {
        return $file->orders()->first() ?? $file->orderLines()->with('order')->first()?->order;
    }

    /**
     * Imbrications d'un fichier de la GED.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws \DomainException format non pris en charge, fichier introuvable ou illisible
     */
    public function readFile(File $file): array
    {
        $location = $this->files->locate($file);
        if ($location === null) {
            throw new \DomainException(__('cut_declaration.file_missing'));
        }

        [$disk, $path] = $location;
        $tmp = tempnam(sys_get_temp_dir(), 'cut');
        try {
            file_put_contents($tmp, Storage::disk($disk)->get($path));

            return $this->readPath($tmp, (string) $file->extension, pathinfo((string) ($file->original_file_name ?: $file->name), PATHINFO_FILENAME));
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * Imbrications d'un programme sur disque, ramenées à une forme commune.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws \DomainException
     */
    public function readPath(string $path, string $extension, string $name): array
    {
        $extension = mb_strtolower($extension);
        if ($extension === 'zip') {
            $extension = CadArchiveFormat::detect($path) ?? 'zip';
        }

        try {
            return match ($extension) {
                'bvc'  => $this->fromBvc(BvcJob::read($path)),
                'lxds' => $this->fromLxds(LxdsProject::read($path, $name)),
                'nc', 'cnc', 'lst' => $this->fromNc(NcProgram::read($path, $name)),
                default => throw new \DomainException(__('cut_declaration.unsupported')),
            };
        } catch (\RuntimeException $e) {
            throw new \DomainException(__('cut_declaration.unreadable', ['error' => $e->getMessage()]));
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function fromBvc(BvcJob $job): array
    {
        $out = [];
        foreach ($job->nests as $nest) {
            $parts = [];
            foreach ($job->parts as $part) {
                foreach ($part['nests'] as $n) {
                    if ($n['nest'] === $nest['name'] && $n['quantity'] > 0) {
                        $parts[] = ['reference' => $part['reference'], 'qty' => (float) $n['quantity']];
                    }
                }
            }
            $waste = (float) ($nest['waste'] ?? 0);

            $out[] = [
                'key'           => $nest['name'],
                'name'          => $nest['name'],
                'material'      => $job->job['material'] ?? null,
                'thickness'     => $job->job['thickness'] ?? null,
                'sheet_x'       => $nest['sheet']['width'] ?? null,
                'sheet_y'       => $nest['sheet']['height'] ?? null,
                'sheet_qty'     => (float) $nest['multiplicity'],
                'usage_percent' => $waste > 0 && $waste < 1 ? round((1 - $waste) * 100, 1) : null,
                'parts'         => $parts,
                'svg'           => self::drawing(fn () => BvcSvg::nest($nest, $job->parts)),
                // Une chute prévue par tôle découpée.
                'remnants'      => array_map(fn ($r) => [
                    'x_size' => (float) $r['width'],
                    'y_size' => (float) $r['height'],
                    'qty'    => (int) $nest['multiplicity'],
                ], $nest['residual_sheets'] ?? []),
            ];
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    private function fromLxds(LxdsProject $project): array
    {
        $out = [];
        foreach ($project->nests as $nest) {
            $parts = [];
            foreach ($project->parts as $part) {
                foreach ($part['nests'] as $n) {
                    if ($n['nest'] === $nest['name'] && $n['quantity'] > 0) {
                        $parts[] = ['reference' => $part['reference'], 'qty' => (float) $n['quantity']];
                    }
                }
            }

            $out[] = [
                'key'           => $nest['name'],
                'name'          => $nest['name'],
                'material'      => $nest['material'] ?? $project->project['material'] ?? null,
                'thickness'     => $project->project['thickness'] ?? null,
                'sheet_x'       => $nest['sheet']['width'] ?? null,
                'sheet_y'       => $nest['sheet']['height'] ?? null,
                'sheet_qty'     => (float) $nest['multiplicity'],
                'usage_percent' => isset($nest['utilization']) ? round((float) $nest['utilization'], 1) : null,
                'parts'         => $parts,
                'svg'           => self::drawing(fn () => LxdsNestPreviews::svg($nest, $project->parts)),
                // CypCut ne décrit pas les chutes : saisies par l'opérateur.
                'remnants'      => [],
            ];
        }

        return $out;
    }

    /**
     * Un programme machine = une imbrication. Tôle estimée (ISO plasma sans
     * en-tête) : format laissé vide, l'opérateur choisit la pièce de stock.
     *
     * @return array<int, array<string, mixed>>
     */
    private function fromNc(NcProgram $program): array
    {
        $nest = $program->nests[0];
        $parts = [];
        foreach ($program->parts as $part) {
            if ($part['quantity'] > 0) {
                $parts[] = ['reference' => $part['reference'], 'qty' => (float) ($part['quantity'] * $nest['multiplicity'])];
            }
        }
        $sheet = $nest['sheet_estimated'] ? null : $nest['sheet'];
        $waste = (float) $nest['waste'];

        return [[
            'key'           => $nest['name'],
            'name'          => $nest['name'],
            'material'      => $program->job['material'] ?? null,
            'thickness'     => $program->job['thickness'] ?? null,
            'sheet_x'       => $sheet['width'] ?? null,
            'sheet_y'       => $sheet['height'] ?? null,
            'sheet_qty'     => (float) $nest['multiplicity'],
            'usage_percent' => $waste > 0 && $waste < 1 ? round((1 - $waste) * 100, 1) : null,
            'parts'         => $parts,
            'svg'           => self::drawing(fn () => $program->nestSvg()),
            // Les programmes machine ne décrivent pas les chutes : saisies par l'opérateur.
            'remnants'      => [],
        ]];
    }

    /** Dessin d'une imbrication ; une géométrie illisible n'empêche pas la déclaration. */
    private static function drawing(callable $draw): ?string
    {
        try {
            return $draw();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Dessin d'une imbrication lue, gardé côté serveur entre la lecture du programme
     * et la validation : le navigateur ne renvoie jamais le SVG.
     */
    public static function drawingCacheKey(int $userId, string $sourceKey, string $nestKey): string
    {
        return 'cut-declaration:svg:' . $userId . ':' . sha1($sourceKey . '|' . $nestKey);
    }

    /**
     * Range le dessin dans la GED de l'imbrication (rôle vectoriel, principal) pour
     * la fiche imbrication. Un échec d'écriture ne remet pas la découpe en cause.
     */
    public function attachDrawing(Nest $nest, string $svg): void
    {
        try {
            $file = $this->files->storeContents($svg, $nest->name . '.svg', 'image/svg+xml', [
                'hashtags' => ['imbrication'],
            ]);
            $this->files->attach($file, $nest, FileRole::VECTOR, isPrimary: true);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Articles tôle / barre, avec leur stock (tôles entières, chutes) et `matches`
     * quand ils ont la matière et l'épaisseur du programme ; ceux-là d'abord, le
     * tableau de l'écran filtre le reste. Deux requêtes.
     *
     * @return array<int, array<string, mixed>>
     */
    public function sheetProducts(?string $material = null, ?float $thickness = null): array
    {
        $rows = Products::query()
            ->join('methods_families', 'methods_families.id', '=', 'products.methods_families_id')
            ->whereIn('methods_families.nest_type', ['sheet', 'bar'])
            ->orderBy('products.code')
            ->limit(1000)
            ->get(['products.id', 'products.code', 'products.label', 'products.material', 'products.thickness',
                'products.x_size', 'products.y_size', 'methods_families.nest_type']);

        $stock = $this->remnants->stockByProduct($rows->pluck('id')->map(fn ($id) => (int) $id)->all());
        $material = MaterialKey::of($material);

        return $rows
            ->map(function ($p) use ($stock, $material, $thickness) {
                $matches = ($material !== '' || $thickness)
                    && ($material === '' || MaterialKey::of($p->material) === $material)
                    && (! $thickness || abs((float) $p->thickness - $thickness) < 0.01);

                return $this->productRow($p) + [
                    'matches'     => $matches,
                    'stock_full'  => (float) ($stock[$p->id]['full'] ?? 0),
                    'stock_remnant' => (float) ($stock[$p->id]['remnant'] ?? 0),
                ];
            })
            ->sortBy(fn ($row) => $row['matches'] ? 0 : 1)
            ->values()
            ->all();
    }

    private function productRow($p): array
    {
        return [
            'id'        => (int) $p->id,
            'code'      => $p->code,
            'label'     => $p->label,
            'material'  => $p->material,
            'thickness' => $p->thickness !== null ? (float) $p->thickness : null,
            'x_size'    => $p->x_size > 0 ? (float) $p->x_size : null,
            'y_size'    => $p->y_size > 0 ? (float) $p->y_size : null,
            'is_bar'    => $p->nest_type === 'bar',
        ];
    }

    /**
     * Tout ce qu'il faut pour valider : pièces en stock de l'article, pièce
     * proposée, pièces du programme rattachées aux tâches.
     *
     * @param  array<string, mixed>|null  $nest  forme de readPath(), null = saisie
     * @return array<string, mixed>
     */
    public function prepare(Products $product, ?array $nest, ?int $orderId = null, ?int $taskId = null): array
    {
        $product->loadMissing('family');
        $sheetQty = max((float) ($nest['sheet_qty'] ?? 1), self::EPSILON);

        $lines = StockLocationProducts::with('StockLocation')
            ->where('products_id', $product->id)
            ->orderBy('id')
            ->get();
        $stock = $lines->map(fn (StockLocationProducts $slp) => [
            'id'       => $slp->id,
            'code'     => $slp->code,
            'location' => $slp->StockLocation?->label,
            'pieces'   => array_map(fn ($p) => [
                'key'         => $p['key'],
                'qty'         => (float) $p['qty'],
                'x_size'      => $p['x_size'] !== null ? (float) $p['x_size'] : null,
                'y_size'      => $p['y_size'] !== null ? (float) $p['y_size'] : null,
                'is_remnant'  => (bool) $p['is_remnant'],
                'format'      => $p['format'],
                'batch_code'  => $p['batch_code'] ?? null,
                'heat_number' => $p['heat_number'] ?? null,
                'tracability' => $p['tracability'] ?? null,
                'first_id'    => (int) $p['first_id'],
            ], $this->remnants->pieces($slp)),
        ])->values()->all();

        $candidates = $this->recorder->candidateTasks($product);

        return [
            'product'    => $this->productRow((object) [
                'id' => $product->id, 'code' => $product->code, 'label' => $product->label,
                'material' => $product->material, 'thickness' => $product->thickness,
                'x_size' => $product->x_size, 'y_size' => $product->y_size,
                'nest_type' => $product->family?->nest_type,
            ]),
            'stock'      => $stock,
            'proposal'   => $this->propose($stock, $product, $nest['sheet_x'] ?? null, $nest['sheet_y'] ?? null, $sheetQty),
            'tasks'      => $candidates->map(fn (Task $t) => $this->taskRow($t))->values()->all(),
            'parts'      => $this->matchParts($nest['parts'] ?? [], $candidates, $orderId, $taskId),
        ];
    }

    private function taskRow(Task $task): array
    {
        $line = $task->OrderLines;

        return [
            'id'          => $task->id,
            'label'       => $task->label,
            'order_code'  => $line?->order?->code,
            'line_code'   => $line?->code,
            'line_label'  => $line?->label,
            'line_qty'    => $line?->qty !== null ? (float) $line->qty : null,
            'status'      => $task->status?->title,
        ];
    }

    /**
     * Pièce de stock proposée pour sortir `$qty` tôles du format du programme.
     *
     *  - format du programme = format de l'article (ou inconnu) : tôle entière, la
     *    plus ancienne d'abord ;
     *  - format plus petit : la pièce qui l'accueille avec le moins de perte (chute
     *    d'abord, rotation admise) ;
     *  - rien qui convienne : null, avec la raison.
     *
     * @param  array<int, array<string, mixed>>  $stock
     * @return array{stock_line_id: int|null, piece: string|null, reason: string}
     */
    public function propose(array $stock, Products $product, $sheetX, $sheetY, float $qty): array
    {
        $px = $product->x_size > 0 ? (float) $product->x_size : null;
        $py = $product->y_size > 0 ? (float) $product->y_size : null;
        $sx = $sheetX > 0 ? (float) $sheetX : null;
        $sy = $sheetY > 0 ? (float) $sheetY : null;

        $all = [];
        foreach ($stock as $line) {
            foreach ($line['pieces'] as $piece) {
                $all[] = $piece + ['stock_line_id' => $line['id']];
            }
        }
        $enough = array_values(array_filter($all, fn ($p) => $p['qty'] + self::EPSILON >= $qty));

        if ($all === []) {
            return ['stock_line_id' => null, 'piece' => null, 'reason' => 'no_stock'];
        }

        $standard = $sx === null || $px === null || self::sameSize($sx, $sy, $px, $py);

        if ($standard) {
            $full = array_values(array_filter($enough, fn ($p) => ! $p['is_remnant']
                && ($sx === null || self::sameSize($p['x_size'] ?? $px, $p['y_size'] ?? $py, $sx, $sy))));
            usort($full, fn ($a, $b) => $a['first_id'] <=> $b['first_id']);
            if ($full !== []) {
                return ['stock_line_id' => $full[0]['stock_line_id'], 'piece' => $full[0]['key'], 'reason' => 'full_sheet'];
            }
        }

        if ($sx !== null) {
            // Pièce qui accueille le format du programme, la plus petite d'abord (moins de perte).
            $fit = array_values(array_filter($enough, fn ($p) => self::fits($p['x_size'] ?? $px, $p['y_size'] ?? $py, $sx, $sy)));
            usort($fit, fn ($a, $b) => [$b['is_remnant'], self::area($a, $px, $py), $a['first_id']]
                <=> [$a['is_remnant'], self::area($b, $px, $py), $b['first_id']]);
            if ($fit !== []) {
                return [
                    'stock_line_id' => $fit[0]['stock_line_id'],
                    'piece'         => $fit[0]['key'],
                    'reason'        => $fit[0]['is_remnant'] ? 'remnant_best_fit' : 'full_sheet',
                ];
            }
        }

        return ['stock_line_id' => null, 'piece' => null, 'reason' => $enough === [] ? 'not_enough' : 'none_fits'];
    }

    /**
     * Pièces du programme rattachées aux tâches : référence = code de la ligne de
     * commande (sinon code contenu dans la référence), la commande du programme d'abord. Une pièce sans tâche reste à
     * choisir (ou ignorée). Depuis l'écran tâche sans programme : la tâche seule.
     *
     * @param  array<int, array{reference: string, qty: float}>  $parts
     * @return array<int, array<string, mixed>>
     */
    private function matchParts(array $parts, Collection $candidates, ?int $orderId, ?int $taskId): array
    {
        if ($parts === []) {
            return $taskId !== null && $candidates->contains('id', $taskId)
                ? [['reference' => $candidates->firstWhere('id', $taskId)->OrderLines?->code, 'qty' => null, 'task_id' => $taskId]]
                : [];
        }

        $byCode = $candidates->groupBy(fn (Task $t) => mb_strtolower(trim((string) $t->OrderLines?->code)));
        $used = [];

        return array_map(function ($part) use ($byCode, $orderId, $taskId, &$used) {
            $reference = mb_strtolower(trim((string) $part['reference']));
            $within = isset($byCode[$reference]) ? null : self::codeWithin($reference, $byCode->keys()->all());
            $tasks = ($byCode[$within ?? $reference] ?? collect())
                ->sortBy(fn (Task $t) => [
                    $taskId !== null && $t->id === $taskId ? 0 : 1,
                    $orderId !== null && (int) $t->OrderLines?->orders_id === $orderId ? 0 : 1,
                    in_array($t->id, $used, true) ? 1 : 0,
                    $t->id,
                ]);
            $task = $tasks->first();
            if ($task) {
                $used[] = $task->id;
            }

            return [
                'reference' => $part['reference'],
                'qty'       => (float) $part['qty'],
                'task_id'   => $task?->id,
            ];
        }, $parts);
    }

    /**
     * Code de ligne de commande contenu dans le nom d'une pièce, en mot entier
     * (« S235 - 4mm - BANQUETTE NUT-BQ-01 (x2) » → « nut-bq-01 ») : un rapport
     * imprimé préfixe souvent la matière. Le plus long l'emporte ; un code de
     * moins de 3 caractères n'est jamais cherché ainsi.
     *
     * @param  array<int, string>  $codes  codes en minuscules
     */
    private static function codeWithin(string $reference, array $codes): ?string
    {
        usort($codes, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach ($codes as $code) {
            if (mb_strlen($code) >= 3
                && preg_match('/(?<![\p{L}\p{N}])' . preg_quote($code, '/') . '(?![\p{L}\p{N}])/u', $reference)) {
                return $code;
            }
        }

        return null;
    }

    /**
     * Clé anti-doublon d'une imbrication de programme : un fichier de la GED ou
     * l'empreinte d'un fichier déposé, et le nom de l'imbrication.
     */
    public static function externalId(string $sourceKey, string $nestKey): string
    {
        return mb_substr('cut:' . $sourceKey . ':' . $nestKey, 0, 255);
    }

    public function alreadyDeclared(string $externalId): ?Nest
    {
        return Nest::where('source', Nest::SOURCE_MANUAL)->where('external_id', $externalId)->first();
    }

    /**
     * Valide la découpe : sortie de la pièce choisie, pièces sur les tâches, chutes,
     * et si demandé les pièces bonnes sur les tâches.
     *
     * @param  array<int, array{task_id: int|null, qty: float, part_ref?: string|null}>  $parts  sans tâche admis
     * @param  array<int, array{x_size: float, y_size: float, qty: int}>  $remnants  normalisées
     *
     * @throws \DomainException
     */
    public function record(StockLocationProducts $slp, string $pieceKey, float $sheetQty, array $parts, array $remnants, array $meta, bool $declareGood, User $user): Nest
    {
        if (! empty($meta['external_id']) && ($done = $this->alreadyDeclared($meta['external_id']))) {
            throw new \DomainException(__('cut_declaration.already_declared', ['name' => $done->name, 'date' => $done->cut_at?->format('d/m/Y H:i')]));
        }

        try {
            return $this->write($slp, $pieceKey, $sheetQty, $parts, $remnants, $meta, $declareGood, $user);
        } catch (UniqueConstraintViolationException) {
            // Deux validations simultanées de la même imbrication : la seconde est refusée.
            throw new \DomainException(__('cut_declaration.already_declared_now'));
        }
    }

    private function write(StockLocationProducts $slp, string $pieceKey, float $sheetQty, array $parts, array $remnants, array $meta, bool $declareGood, User $user): Nest
    {
        return DB::transaction(function () use ($slp, $pieceKey, $sheetQty, $parts, $remnants, $meta, $declareGood, $user) {
            $nest = $this->recorder->recordManual($slp, $pieceKey, $sheetQty, $parts, $remnants, $meta, $user, requireTask: false);

            if ($declareGood) {
                foreach ($nest->parts as $part) {
                    if ($part->task_id && $part->qty > 0) {
                        $this->taskService->recordTaskActivity($part->task_id, TaskActivities::TYPE_DECLARE_GOOD, $part->qty, 0, __('cut_declaration.activity_comment', ['name' => $nest->name]), $user->id);
                    }
                }
            }

            return $nest;
        });
    }

    /** Même format, rotation admise ; format inconnu d'un côté = accepté. */
    private static function sameSize(?float $ax, ?float $ay, ?float $bx, ?float $by): bool
    {
        if (! ($ax > 0 && $ay > 0 && $bx > 0 && $by > 0)) {
            return true;
        }

        return (abs($ax - $bx) < self::SIZE_TOLERANCE && abs($ay - $by) < self::SIZE_TOLERANCE)
            || (abs($ax - $by) < self::SIZE_TOLERANCE && abs($ay - $bx) < self::SIZE_TOLERANCE);
    }

    /** La pièce (ax × ay) contient le format (bx × by), rotation admise. */
    private static function fits(?float $ax, ?float $ay, float $bx, float $by): bool
    {
        if (! ($ax > 0 && $ay > 0)) {
            return false;
        }
        $t = self::SIZE_TOLERANCE;

        return ($ax + $t >= $bx && $ay + $t >= $by) || ($ax + $t >= $by && $ay + $t >= $bx);
    }

    private static function area(array $piece, ?float $px, ?float $py): float
    {
        return (float) (($piece['x_size'] ?? $px) ?? 0) * (float) (($piece['y_size'] ?? $py) ?? 0);
    }
}
