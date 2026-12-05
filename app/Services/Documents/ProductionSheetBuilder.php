<?php

namespace App\Services\Documents;

use App\Models\Planning\Task;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Models\File;
use App\Models\Products\Products;
use App\Services\Cad\DxfToSvg;
use App\Services\Files\FileRole;
use App\Services\Files\FileStorageService;
use App\Services\Production\ScanCode;
use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Données de la fiche suiveuse (ex-« instruction de fabrication ») d'une commande :
 * une page de garde, puis une fiche par ligne article.
 *
 * Tout est réduit en tableaux simples : la vue print/production-sheet ne lit
 * aucune relation, ce qui la rend testable sans base et évite les requêtes
 * paresseuses pendant le rendu DomPDF.
 */
class ProductionSheetBuilder
{
    private const RASTER = ['png', 'jpg', 'jpeg', 'gif'];

    /** @var array<int, ?string> data URI par id de fichier de la GED */
    private array $gedImages = [];

    public function __construct(private FileStorageService $files, private DxfToSvg $dxfToSvg)
    {
    }

    public function build(Orders $order): array
    {
        $lines = $order->OrderLines()
            ->articles()
            ->with([
                'Product:id,code,label,picture,svg_file,drawing_file',
                'Product.files',
                'files',
                'Unit:id,label',
                'OrderLineDetails',
                'TechnicalCut.service:id,code,label,color',
                'TechnicalCut.machineResource:methods_ressources.id,code,label',
                'TechnicalCut.weldingProcedure:id,code,revision,label',
                'BOM.Component:id,code,label',
            ])
            ->orderBy('ordre')
            ->get();

        $orderUrl = route('orders.show', ['id' => $order->id]);

        // Phase 9 : ajoute les tâches des sous-ensembles descendants (toutes
        // profondeurs) aux opérations et composants de chaque ligne. Sans ça,
        // la fiche suiveuse imprimait seulement les tâches directes et oubliait
        // tout le travail multi-niveau.
        $nestedTasksByLine = $this->nestedTasksForLines($lines);

        $batches = $this->consumedBatches(
            $lines->flatMap(fn (OrderLines $line) => $line->TechnicalCut
                ->concat($line->BOM)
                ->concat($nestedTasksByLine[$line->id] ?? collect()))
                ->pluck('id')
        );

        // Codes de scan N2P:… (option de la fiche société) : ils remplacent le
        // code-barres « n° de tâche ». Désactivée, la fiche est celle d'avant.
        $scanCodes = (bool) optional(app('Factory'))->production_sheet_scan_codes;

        $sheets = $lines->map(fn (OrderLines $line) => $this->sheet(
            $line,
            $batches,
            $scanCodes,
            $nestedTasksByLine[$line->id] ?? collect(),
        ))->values();

        return [
            'orderCode' => $order->code,
            'customerName' => (int) $order->type === 1
                ? (string) optional($order->companie)->label
                : __('general_content.internal_order_trans_key'),
            'customerReference' => $order->customer_reference,
            'generatedAt' => Carbon::now(),
            'orderQrSrc' => $this->qrCode($orderUrl),
            'sheets' => $sheets,
            'totalRequired' => (float) $sheets->sum('qty'),
            'totalDelivered' => (float) $sheets->sum('delivered_qty'),
            // Lus seulement par les vues client (print/custom/{client}/production-sheet).
            'orderLabel' => $order->label,
            'orderComment' => $order->comment,
            'orderDate' => $order->created_at,
            'quoteCode' => $order->Quote?->code,
            'followedBy' => $order->UserManagement?->name,
        ];
    }

    /**
     * Lots sortis du stock par les tâches de la fiche (sorties typ_move 2 portant
     * un lot), en une requête pour toute la commande, regroupés par tâche puis
     * par lot dans l'ordre de consommation. Mêmes règles que les « Lots
     * consommés » de l'écran tâche (TaskStatuController::consumedBatches).
     *
     * @param  Collection<int, int>  $taskIds
     * @return Collection<int, array<int, array{code: ?string, heat_number: ?string, supplier_batch_code: ?string, certificate_type: ?string, qty: float}>>
     */
    private function consumedBatches(Collection $taskIds): Collection
    {
        if ($taskIds->isEmpty()) {
            return collect();
        }

        return DB::table('stock_moves')
            ->join('batches', 'batches.id', '=', 'stock_moves.batch_id')
            ->whereIn('stock_moves.task_id', $taskIds->unique()->values())
            ->where('stock_moves.typ_move', 2)
            ->groupBy('stock_moves.task_id', 'batches.id', 'batches.code', 'batches.heat_number', 'batches.supplier_batch_code', 'batches.certificate_type')
            ->orderBy('stock_moves.task_id')
            ->orderByRaw('MIN(stock_moves.id)')
            ->selectRaw('stock_moves.task_id, batches.code, batches.heat_number, batches.supplier_batch_code, batches.certificate_type, SUM(stock_moves.qty) AS qty')
            ->get()
            ->groupBy('task_id')
            ->map(fn (Collection $rows) => $rows->map(fn ($row) => [
                'code' => $row->code,
                'heat_number' => $row->heat_number,
                'supplier_batch_code' => $row->supplier_batch_code,
                'certificate_type' => $row->certificate_type,
                'qty' => (float) $row->qty,
            ])->values()->all());
    }

    /**
     * Tâches rangées sous un sous-ensemble descendant de chaque ligne, chargées
     * en lot pour éviter N+1. Clé par id de ligne racine.
     *
     * @param  Collection<int, OrderLines>  $lines
     * @return array<int, Collection<int, Task>>
     */
    private function nestedTasksForLines(Collection $lines): array
    {
        $lineIds = $lines->pluck('id')->map(fn ($x) => (int) $x)->all();
        if (empty($lineIds)) {
            return [];
        }

        $descendantIds = app(\App\Services\Planning\SubAssemblyTree::class)
            ->descendantIds('order_lines_id', $lineIds);
        if (empty($descendantIds)) {
            return [];
        }

        // Map sub_assembly_id → ligne racine (remontée de la chaîne).
        $saById = \App\Models\Planning\SubAssembly::whereIn('id', $descendantIds)
            ->get(['id', 'sub_assembly_id', 'order_lines_id'])
            ->keyBy('id');
        $rootLineBySaId = [];
        foreach ($saById as $sa) {
            $current = $sa;
            $depth = 0;
            while ($current !== null && $depth++ < 50) {
                if ($current->order_lines_id) {
                    $rootLineBySaId[$sa->id] = (int) $current->order_lines_id;
                    break;
                }
                $current = $saById->get($current->sub_assembly_id);
            }
        }

        $nested = Task::with([
            'service:id,code,label,color',
            'machineResource:methods_ressources.id,code,label',
            'weldingProcedure:id,code,revision,label',
            'Component:id,code,label',
        ])->whereIn('sub_assembly_id', $descendantIds)->get();

        $byLine = [];
        foreach ($nested as $task) {
            $lineId = $rootLineBySaId[(int) $task->sub_assembly_id] ?? null;
            if ($lineId === null) {
                continue;
            }
            $byLine[$lineId] ??= collect();
            $byLine[$lineId]->push($task);
        }
        return $byLine;
    }

    private function sheet(OrderLines $line, Collection $batches, bool $scanCodes = false, Collection $nestedTasks = null): array
    {
        $details = $line->OrderLineDetails;
        $nestedTasks = $nestedTasks ?? collect();
        // Tâches productives (type 1 et 7) de la ligne + descendants, triées par ordre global.
        $operations = $line->TechnicalCut
            ->concat($nestedTasks->filter(fn (Task $t) => in_array((int) $t->type, [1, 7], true)))
            ->sortBy('ordre')
            ->values();
        // Composants matière (type 2-6, 8) : même concaténation.
        $components = $line->BOM
            ->concat($nestedTasks->filter(fn (Task $t) => in_array((int) $t->type, [2, 3, 4, 5, 6, 8], true)))
            ->sortBy('ordre')
            ->values();

        return [
            'ordre' => $line->ordre,
            'code' => $line->code,
            'label' => $line->label,
            'product_code' => $line->Product?->code,
            'revision' => $line->ind,
            'equipment_tags' => $line->equipment_tag,
            'qty' => (float) $line->qty,
            'delivered_qty' => (float) $line->delivered_qty,
            'unit' => $line->Unit?->label,
            'due_date' => $line->delivery_date,
            'internal_delay' => $line->internal_delay,
            'material' => $details?->material,
            'thickness' => $details?->thickness,
            'x_size' => $details?->x_size,
            'y_size' => $details?->y_size,
            'z_size' => $details?->z_size,
            'weight' => $details?->weight,
            'bend_count' => $details?->bend_count,
            'finishing' => $details?->finishing,
            'cad_file' => $details?->cad_file,
            'notes' => $details?->internal_comment,
            'image_src' => $imageSrc = $this->gedImage($line->files) ?? $this->gedImage($line->Product?->files)
                ?? $this->image($details?->picture, $line->Product),
            // Miniature du plan (PDF compris, files.thumbnail_path) quand aucune image
            // n'a été trouvée. Lue seulement par les vues client.
            'plan_thumbnail_src' => $imageSrc === null ? app(PlanThumbnail::class)->forLine($line) : null,
            'planned_start' => $operations->pluck('start_date')->filter()->sort()->first(),
            'planned_end' => $operations->pluck('end_date')->filter()->sort()->last(),
            'operations' => $operations->map(fn (Task $task) => [
                'ordre' => $task->ordre,
                'label' => $task->label,
                'service' => $task->service?->code ?: $task->service?->label,
                'service_code' => $task->service?->code,
                'service_label' => $task->service?->label,
                'service_color' => $task->service?->color,
                'workcenter' => $task->machineResource->first()?->label ?: $task->service?->label,
                // Stockage en heures (TimeDisplay) : la fiche affiche en h/min.
                'planned_time_min' => (float) $task->TotalTime() * 60,
                'barcode_src' => $scanCodes ? null : $this->taskBarcode($task),
                'batches' => $batches->get($task->id, []),
                // Soudage : DMOS de l'opération, imprimé en sous-ligne s'il est renseigné
                'welding' => $task->weldingProcedure
                    ? trim($task->weldingProcedure->reference() . ' ' . $task->weldingProcedure->label)
                    : null,
            ] + ($scanCodes ? $this->scanCode($task) : []))->values()->all(),
            'components' => $components->map(fn (Task $task) => [
                'ordre' => $task->ordre,
                'label' => $task->label,
                'component' => trim(($task->Component?->code ?? '') . ' ' . ($task->Component?->label ?? '')),
                'qty' => $task->qty,
                'batches' => $batches->get($task->id, []),
            ])->values()->all(),
        ];
    }

    /**
     * Code-barres de l'opération, au format réglé dans la fiche société : c'est
     * l'identifiant de la tâche que la douchette saisit dans l'écran de pointage.
     * Un échec de génération ne doit pas bloquer l'impression.
     */
    private function taskBarcode(Task $task): ?string
    {
        try {
            $png = \DNS1D::getBarcodePNG((string) $task->id, app('Factory')->task_barre_code ?: 'C128', 1, 30);
        } catch (\Throwable) {
            return null;
        }

        return $png ? 'data:image/png;base64,' . $png : null;
    }

    /**
     * Code de scan de l'opération (docs/pointage-scan.md) : QR dans la ligne, Code128
     * pleine largeur dessous. Code128 imposé quel que soit task_barre_code (l'EAN ne
     * code ni « : » ni « * »). Sans code possible (séparateur dans le code opération),
     * scan_unavailable signale l'opération sur la fiche.
     *
     * @return array{scan_code: ?string, scan_qr_src: ?string, scan_barcode_src: ?string, scan_unavailable: bool}
     */
    private function scanCode(Task $task): array
    {
        $code = ScanCode::forTask($task);
        if ($code === null) {
            return ['scan_code' => null, 'scan_qr_src' => null, 'scan_barcode_src' => null, 'scan_unavailable' => true];
        }

        try {
            $png = \DNS1D::getBarcodePNG($code, 'C128', 2, 40);
        } catch (\Throwable) {
            $png = null;
        }

        return [
            'scan_code' => $code,
            'scan_qr_src' => $this->qrCode($code),
            'scan_barcode_src' => $png ? 'data:image/png;base64,' . $png : null,
            'scan_unavailable' => false,
        ];
    }

    private function qrCode(string $payload): ?string
    {
        try {
            $png = \DNS2D::getBarcodePNG($payload, 'QRCODE', 3, 3);
        } catch (\Throwable) {
            return null;
        }

        return $png ? 'data:image/png;base64,' . $png : null;
    }

    /**
     * Aperçu de la pièce rangé dans la GED : une photo d'abord, sinon le dessin
     * vectoriel (SVG), sinon le plan DXF converti en SVG. À rang égal, le
     * fichier marqué principal l'emporte.
     */
    private function gedImage(?Collection $files): ?string
    {
        $rank = static function (File $file): ?int {
            $extension = strtolower((string) $file->extension);

            return match (true) {
                in_array($extension, self::RASTER, true) => $file->pivot?->role === FileRole::PHOTO ? 0 : 1,
                $extension === 'svg' => 2,
                $extension === 'dxf' => 3,
                default => null,
            };
        };

        $candidates = ($files ?? collect())
            ->filter(fn (File $file) => $rank($file) !== null)
            ->sortBy(fn (File $file) => [$rank($file), $file->pivot?->is_primary ? 0 : 1]);

        foreach ($candidates as $file) {
            // Un même article revient sur beaucoup de lignes : fichier lu et
            // converti une fois, chaîne partagée par toutes ses fiches.
            if (! array_key_exists($file->id, $this->gedImages)) {
                $located = $this->files->locate($file);
                $this->gedImages[$file->id] = $located
                    ? $this->dataUri((string) Storage::disk($located[0])->get($located[1]), $file->extension)
                    : null;
            }

            if ($this->gedImages[$file->id] !== null) {
                return $this->gedImages[$file->id];
            }
        }

        return null;
    }

    /**
     * Photo réduite à pdf.production_sheet.image_max_px de côté : elle s'affiche
     * en 150 × 120 px, mais DomPDF décode l'original (une photo de 12 Mpx occupe
     * ~50 Mo en mémoire). Une image déjà petite, ou illisible par GD, est gardée.
     *
     * @return array{0: string, 1: string} contenu et extension
     */
    private function shrinkRaster(string $contents, string $extension): array
    {
        $max = (int) config('pdf.production_sheet.image_max_px', 600);
        $size = @getimagesizefromstring($contents);

        if ($max <= 0 || ! $size || max($size[0], $size[1]) <= $max || ! function_exists('imagecreatefromstring')) {
            return [$contents, $extension];
        }

        $image = @imagecreatefromstring($contents);
        if ($image === false) {
            return [$contents, $extension];
        }

        $ratio = $max / max($size[0], $size[1]);
        $scaled = imagescale($image, max(1, (int) round($size[0] * $ratio)), max(1, (int) round($size[1] * $ratio)));
        imagedestroy($image);

        if ($scaled === false) {
            return [$contents, $extension];
        }

        // JPEG reste JPEG ; PNG / GIF passent en PNG (transparence gardée).
        $jpeg = in_array($extension, ['jpg', 'jpeg'], true);
        if (! $jpeg) {
            imagesavealpha($scaled, true);
        }

        ob_start();
        $jpeg ? imagejpeg($scaled, null, 85) : imagepng($scaled, null, 9);
        $out = (string) ob_get_clean();
        imagedestroy($scaled);

        return $out !== '' ? [$out, $jpeg ? 'jpg' : 'png'] : [$contents, $extension];
    }

    /**
     * Anciennes colonnes : image de la ligne, sinon de l'article, puis son SVG
     * et son plan. Les fichiers publics ont pu être déplacés dans le stockage
     * privé (wem:files:import).
     */
    private function image(?string $linePicture, ?Products $product): ?string
    {
        $candidates = array_filter([
            $linePicture ? public_path('images/order-lines/' . basename($linePicture)) : null,
            $product?->picture ? public_path('images/products/' . basename($product->picture)) : null,
        ]);

        foreach ($candidates as $path) {
            if (is_file($path) && ($uri = $this->dataUri((string) @file_get_contents($path), pathinfo($path, PATHINFO_EXTENSION)))) {
                return $uri;
            }
        }

        foreach ([$product?->picture, $product?->svg_file, $product?->drawing_file] as $name) {
            $located = $this->files->locateLegacy($name);

            if ($located && ($uri = $this->dataUri((string) Storage::disk($located[0])->get($located[1]), pathinfo($located[1], PATHINFO_EXTENSION)))) {
                return $uri;
            }
        }

        return null;
    }

    /**
     * php-svg-lib (moteur SVG de DomPDF) dessine toujours en unités du viewBox,
     * sans appliquer le changement d'échelle vers width / height : un export
     * CAO en width="100%" ou en mm débordait du cadre. On aligne donc width /
     * height sur le viewBox (origine ramenée à 0 0) ; la réduction au cadre
     * « Pièce » est laissée au max-width / max-height CSS de l'image.
     */
    private function fitSvg(string $svg): string
    {
        if (! preg_match('/<svg\b[^>]*>/i', $svg, $match)) {
            return $svg;
        }

        $tag = $match[0];
        $width = $height = null;
        $offset = null;

        if (preg_match('/viewBox\s*=\s*["\']\s*([-\d.e]+)[\s,]+([-\d.e]+)[\s,]+([\d.e]+)[\s,]+([\d.e]+)\s*["\']/i', $tag, $box)) {
            [$width, $height] = [(float) $box[3], (float) $box[4]];

            // php-svg-lib ignore l'origine du viewBox : un export CAO en
            // « -4.9 -79.9 … » sortait du cadre. On ramène l'origine à 0 0 en
            // décalant le dessin d'autant.
            if ((float) $box[1] != 0.0 || (float) $box[2] != 0.0) {
                $offset = [-(float) $box[1], -(float) $box[2]];
                $tag = str_replace($box[0], 'viewBox="0 0 ' . $box[3] . ' ' . $box[4] . '"', $tag);
            }
        } elseif (preg_match('/\swidth\s*=\s*["\']\s*([\d.]+)(?![\d.]*\s*%)/i', $tag, $w)
            && preg_match('/\sheight\s*=\s*["\']\s*([\d.]+)(?![\d.]*\s*%)/i', $tag, $h)) {
            [$width, $height] = [(float) $w[1], (float) $h[1]];
            // Sans viewBox, la taille fixe tronquerait le dessin au lieu de le réduire.
            $tag = preg_replace('/^<svg\b/i', '<svg viewBox="0 0 ' . $width . ' ' . $height . '"', $tag, 1);
        }

        if (! $width || ! $height) {
            return $svg;
        }

        $size = sprintf(' width="%s" height="%s"', $width, $height);

        $fitted = preg_replace('/\s(width|height)\s*=\s*("[^"]*"|\'[^\']*\')/i', '', $tag);
        $fitted = preg_replace('/^<svg\b/i', '<svg' . $size, $fitted, 1);

        if ($offset !== null) {
            $closing = strripos($svg, '</svg>');

            if ($closing === false) {
                return $svg;
            }

            $svg = substr($svg, 0, $closing) . '</g>' . substr($svg, $closing);
            $fitted .= sprintf('<g transform="translate(%s %s)">', $offset[0], $offset[1]);
        }

        return str_replace($match[0], $fitted, $svg);
    }

    private function dataUri(string $contents, ?string $extension): ?string
    {
        if ($contents === '') {
            return null;
        }

        $extension = strtolower((string) $extension);

        if ($extension === 'dxf') {
            try {
                $contents = (string) $this->dxfToSvg->render($contents);
            } catch (\Throwable) {
                return null;
            }

            $extension = 'svg';
        }

        if ($extension === 'svg') {
            $contents = $this->fitSvg($contents);
        }

        if (in_array($extension, self::RASTER, true)) {
            [$contents, $extension] = $this->shrinkRaster($contents, $extension);
        }

        $mime = match ($extension) {
            'png' => 'image/png',
            'gif' => 'image/gif',
            'jpg', 'jpeg' => 'image/jpeg',
            'svg' => 'image/svg+xml',
            default => null, // webp, bmp… : DomPDF ne les affiche pas
        };

        return $mime && $contents !== '' ? 'data:' . $mime . ';base64,' . base64_encode($contents) : null;
    }
}
