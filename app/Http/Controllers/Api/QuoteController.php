<?php

namespace App\Http\Controllers\Api;

use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\DocumentCodeGenerator;
use App\Models\Workflow\Quotes;
use App\Models\Accounting\AccountingPaymentConditions;
use App\Models\Accounting\AccountingPaymentMethod;
use App\Models\Accounting\AccountingDelivery;
use App\Models\Accounting\AccountingVat;
use App\Models\Methods\MethodsUnits;
use App\Models\Methods\MethodsServices;
use App\Models\Products\Products;
use App\Models\Workflow\QuoteLines;
use App\Models\Workflow\QuoteLineDetails;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\SubAssemblyDetail;
use App\Models\Planning\Task;
use App\Models\Planning\TaskDependency;
use App\Services\Planning\SubAssemblyTree;
use App\Enums\TaskDependencyLagUnit;
use App\Enums\TaskDependencyType;
use App\Services\Planning\DependencyGraph;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use App\Http\Controllers\Controller;
use App\Http\Resources\QuoteResource;
use App\Http\Requests\Api\UpsertQuoteRequest;
use App\Services\Files\SvgSanitizer;
use App\Services\Quotes\QuoteComponentResolver;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\Companies\CompanyDocumentDefault;

class QuoteController extends Controller
{
    use Concerns\ListsForApi;

    private const MAX_PICTURE_BYTES = 10 * 1024 * 1024;

    /** Statuts d'un devis qu'on ne modifie plus par l'API : 3 gagné, 4 perdu, 5 fermé, 6 obsolète. */
    private const LOCKED_STATUSES = [3, 4, 5, 6];

    /** Lignes de nomenclature restées sans article : renvoyées à l'appelant, jamais bloquantes. */
    private array $componentWarnings = [];

    /**
     * Devis (hors trames), paginés par curseur, avec leurs lignes. Filtres : code,
     * companies_id, statu, system + external_id (référence chez le logiciel appelant),
     * updated_since.
     */
    public function index(\Illuminate\Http\Request $request)
    {
        $query = Quotes::with([
            'companie.Contacts', 'companie.Addresses', 'contact', 'adresse',
            'payment_condition', 'payment_method', 'delevery_method', 'QuoteLines',
        ]);

        return QuoteResource::collection($this->listForApi($query, $request, [
            'code'         => 'code',
            'companies_id' => 'companies_id',
            'statu'        => 'statu',
            'system'       => 'external_system',
            'external_id'  => 'external_id',
        ]));
    }

    public function show(Quotes $quote)
    {
        $this->loadQuoteForResponse($quote);

        return new QuoteResource($quote);
    }

    /**
     * Charge l'arborescence lue par la réponse API : lignes + détails + tâches +
     * sous-ensembles sur toute la profondeur (SubAssemblyTree::MAX_DEPTH).
     * Eager-load niveau par niveau — N+1 borné à MAX_DEPTH requêtes quelle que
     * soit la largeur. Les tâches / détails de chaque SA ne sont PAS chargés :
     * l'appelant (Nest4Quote) a déjà envoyé tout ça et n'a besoin que des ids
     * pour déposer ses fichiers via /api/files/json/store.
     */
    private function loadQuoteForResponse(Quotes $quote): void
    {
        $saChain = str_repeat('.SubAssembly', SubAssemblyTree::MAX_DEPTH);

        $quote->load([
            'companie', 'contact', 'adresse',
            'QuoteLines.QuoteLineDetails',
            'QuoteLines.Task.predecessorLinks.predecessor',
            'QuoteLines' . $saChain,
        ]);
    }

    public function store(UpsertQuoteRequest $request, DocumentCodeGenerator $codeGenerator)
    {
        $logger = Log::channel('quote_import');

        $logger->info('STORE — payload reçu', [
            'user_id'    => Auth::id(),
            'ip'         => $request->ip(),
            'payload'    => $this->loggablePayload($request),
        ]);

        // Même référence chez le logiciel appelant : c'est un nouvel envoi du même devis.
        if ($existing = $this->quoteForExternalRef($request)) {
            return $this->update($request, $existing);
        }

        try {
            $result = DB::transaction(function () use ($request, $codeGenerator) {
                $data = $request->only([
                    'code', 'label', 'customer_reference',
                    'companies_id', 'companies_contacts_id', 'companies_addresses_id',
                    'validity_date', 'statu', 'opportunities_id',
                    'accounting_payment_conditions_id', 'accounting_payment_methods_id',
                    'accounting_deliveries_id', 'comment', 'internal_comment',
                ]);

                if (empty($data['code'])) {
                    $data['code'] = $codeGenerator->generateDocumentCode('quote');
                }

                // Colonnes NOT NULL en base mais facultatives dans l'API : sans repli,
                // MySQL non strict insère 0 et la clé étrangère casse (500).
                $data['companies_addresses_id'] ??= $this->resolveCompanyDefault(
                    CompaniesAddresses::class, 'companies_addresses_id', (int) $data['companies_id']
                );
                $data['companies_contacts_id'] ??= $this->resolveCompanyDefault(
                    CompaniesContacts::class, 'companies_contacts_id', (int) $data['companies_id']
                );

                // Conditions et mode de règlement du client, sinon ceux de l'instance.
                $paymentDefaults = \App\Models\Companies\Companies::find($data['companies_id'])?->paymentDefaults();

                if (empty($data['accounting_payment_conditions_id'])) {
                    $data['accounting_payment_conditions_id'] = $paymentDefaults['conditions']
                        ?? AccountingPaymentConditions::where('default', 1)->value('id');
                }

                if (empty($data['accounting_payment_methods_id'])) {
                    $data['accounting_payment_methods_id'] = $paymentDefaults['methods']
                        ?? AccountingPaymentMethod::where('default', 1)->value('id');
                }

                if (empty($data['accounting_deliveries_id'])) {
                    $data['accounting_deliveries_id'] = AccountingDelivery::where('default', 1)->value('id');
                }

                $data['uuid']    = (string) Str::uuid();
                $data['user_id'] = Auth::id();

                $quote = new Quotes($data);
                if ($request->filled('external_id')) {
                    $quote->forceFill([
                        'external_system' => $request->input('system'),
                        'external_id'     => $request->input('external_id'),
                    ]);
                }
                $quote->save();

                $lines = $this->linesToSync($request);
                if ($lines !== null) {
                    $this->syncLines($quote, $lines);
                }
                $lines ??= [];

                $this->loadQuoteForResponse($quote);

                return [$quote, count($lines)];
            });

            [$quote, $lineCount] = $result;

            $logger->info('STORE — devis créé', [
                'quote_id'   => $quote->id,
                'uuid'       => $quote->uuid,
                'code'       => $quote->code,
                'lines'      => $lineCount,
                'tasks'      => $quote->QuoteLines->sum(fn ($l) => $l->Task->count()),
            ]);

            return $this->quoteResponse($quote);

        } catch (UniqueConstraintViolationException $e) {
            // Deux envois simultanés de la même référence : le second met à jour le premier.
            if ($existing = $this->quoteForExternalRef($request)) {
                return $this->update($request, $existing);
            }
            throw $e;
        } catch (\Throwable $e) {
            $logger->error('STORE — échec', [
                'user_id' => Auth::id(),
                'error'   => $e->getMessage(),
                'payload' => $this->loggablePayload($request),
            ]);
            throw $e;
        }
    }

    /**
     * Adresse ou contact d'un devis non fourni par l'appelant : défaut « devis » de la
     * société, sinon son élément par défaut, sinon le premier. Aucun → 422.
     */
    private function resolveCompanyDefault(string $model, string $field, int $companyId): int
    {
        $id = CompanyDocumentDefault::where('companies_id', $companyId)
            ->where('document_type', 'quote')
            ->value($field);

        $id = $id && $model::whereKey($id)->where('companies_id', $companyId)->exists()
            ? $id
            : ($model::getDefault(['companies_id' => $companyId])?->id
                ?? $model::where('companies_id', $companyId)->orderBy('id')->value('id'));

        if (!$id) {
            throw ValidationException::withMessages([
                $field => $field === 'companies_addresses_id'
                    ? "La société #{$companyId} n'a aucune adresse : renseignez companies_addresses_id ou créez une adresse."
                    : "La société #{$companyId} n'a aucun contact : renseignez companies_contacts_id ou créez un contact.",
            ]);
        }

        return (int) $id;
    }

    public function update(UpsertQuoteRequest $request, Quotes $quote)
    {
        if ($refusal = $this->lockRefusal($quote) ?? $this->externalRefRefusal($request, $quote)) {
            return $refusal;
        }

        $logger = Log::channel('quote_import');

        $logger->info('UPDATE — payload reçu', [
            'quote_id' => $quote->id,
            'uuid'     => $quote->uuid,
            'code'     => $quote->code,
            'user_id'  => Auth::id(),
            'ip'       => $request->ip(),
            'payload'  => $this->loggablePayload($request),
        ]);

        try {
            $result = DB::transaction(function () use ($request, $quote) {
                $quote->update($request->only([
                    'code', 'label', 'customer_reference',
                    'companies_id', 'companies_contacts_id', 'companies_addresses_id',
                    'validity_date', 'statu', 'opportunities_id',
                    'accounting_payment_conditions_id', 'accounting_payment_methods_id',
                    'accounting_deliveries_id', 'comment', 'internal_comment',
                ]));

                if ($request->filled('external_id') && $quote->external_id === null) {
                    $quote->forceFill([
                        'external_system' => $request->input('system'),
                        'external_id'     => $request->input('external_id'),
                    ])->save();
                }

                $lines = $this->linesToSync($request);
                if ($lines !== null) {
                    $this->syncLines($quote, $lines);
                }
                $lines ??= [];

                $this->loadQuoteForResponse($quote);

                return [$quote, count($lines)];
            });

            [$quote, $lineCount] = $result;

            $logger->info('UPDATE — devis mis à jour', [
                'quote_id' => $quote->id,
                'uuid'     => $quote->uuid,
                'code'     => $quote->code,
                'lines'    => $lineCount,
                'tasks'    => $quote->QuoteLines->sum(fn ($l) => $l->Task->count()),
            ]);

            return $this->quoteResponse($quote);

        } catch (\Throwable $e) {
            $logger->error('UPDATE — échec', [
                'quote_id' => $quote->id,
                'user_id'  => Auth::id(),
                'error'    => $e->getMessage(),
                'payload'  => $this->loggablePayload($request),
            ]);
            throw $e;
        }
    }

    /** Devis déjà reçu sous la même référence du logiciel appelant (trames comprises). */
    private function quoteForExternalRef(\Illuminate\Http\Request $request): ?Quotes
    {
        if (! $request->filled('external_id')) {
            return null;
        }

        return Quotes::withTemplates()
            ->where('external_system', $request->input('system'))
            ->where('external_id', $request->input('external_id'))
            ->first();
    }

    /**
     * Devis qui ne se modifie plus par l'API : trame, gagné, perdu, fermé, obsolète
     * (contractuel ou clos ; le reprendre dans l'ERP). Ouvert ou envoyé : modifiable,
     * un logiciel de chiffrage renvoie le devis complet à chaque envoi.
     */
    private function lockRefusal(Quotes $quote): ?JsonResponse
    {
        if ($quote->is_template) {
            return response()->json(['message' => __('api_quotes.template')], 409);
        }

        $status = (int) $quote->statu;
        if (in_array($status, self::LOCKED_STATUSES, true)) {
            return response()->json([
                'message' => __('api_quotes.locked', ['code' => $quote->code, 'status' => __("api_quotes.statuses.$status")]),
                'statu'   => $status,
            ], 409);
        }

        return null;
    }

    /** La référence d'un devis ne se change pas, et ne peut pas désigner deux devis. */
    private function externalRefRefusal(\Illuminate\Http\Request $request, Quotes $quote): ?JsonResponse
    {
        if (! $request->filled('external_id')) {
            return null;
        }

        $system = $request->input('system');
        $externalId = $request->input('external_id');

        if ($quote->external_id !== null && ($quote->external_system !== $system || $quote->external_id !== $externalId)) {
            return response()->json(['message' => __('api_quotes.external_conflict', [
                'system' => $quote->external_system, 'external_id' => $quote->external_id,
            ])], 409);
        }

        $other = Quotes::withTemplates()
            ->where('external_system', $system)
            ->where('external_id', $externalId)
            ->whereKeyNot($quote->id)
            ->first();
        if ($other) {
            return response()->json(['message' => __('api_quotes.external_taken', [
                'system' => $system, 'external_id' => $externalId, 'code' => $other->code,
            ])], 409);
        }

        return null;
    }

    /**
     * Lignes à synchroniser : null quand l'appel n'en parle pas (lignes inchangées).
     * Une liste vide n'arrive ici qu'avec replace_lines (validé par la requête).
     */
    private function linesToSync(\Illuminate\Http\Request $request): ?array
    {
        $lines = $request->input('lines');
        if (! is_array($lines) || ($lines === [] && ! $request->boolean('replace_lines'))) {
            return null;
        }

        return $lines;
    }

    /**
     * Payload pour les logs : sans mot de passe et sans images base64 (remplacées par leur taille).
     * Masque aussi les vignettes des sous-ensembles, à toute profondeur.
     */
    private function loggablePayload(\Illuminate\Http\Request $request): array
    {
        $payload = $request->except(['password']);

        foreach ($payload['lines'] ?? [] as $i => $line) {
            if (! is_array($line)) {
                continue;
            }
            if (!empty($line['detail']['picture_base64']) && is_string($line['detail']['picture_base64'])) {
                $payload['lines'][$i]['detail']['picture_base64'] = '[' . strlen($line['detail']['picture_base64']) . ' caractères]';
            }
            if (!empty($line['sub_assemblies']) && is_array($line['sub_assemblies'])) {
                $payload['lines'][$i]['sub_assemblies'] = $this->maskSubAssemblyPictures($line['sub_assemblies']);
            }
        }

        return $payload;
    }

    /**
     * Récursif : remplace `picture_base64` par sa taille dans tout l'arbre des
     * sous-ensembles. Sans ça, un gros arbre avec une vignette par SA ferait
     * exploser `quote_import.log` (une image = ~200 Ko base64).
     */
    private function maskSubAssemblyPictures(array $subAssemblies): array
    {
        foreach ($subAssemblies as $k => $sa) {
            if (! is_array($sa)) {
                continue;
            }
            if (!empty($sa['detail']['picture_base64']) && is_string($sa['detail']['picture_base64'])) {
                $subAssemblies[$k]['detail']['picture_base64'] = '[' . strlen($sa['detail']['picture_base64']) . ' caractères]';
            }
            if (!empty($sa['sub_assemblies']) && is_array($sa['sub_assemblies'])) {
                $subAssemblies[$k]['sub_assemblies'] = $this->maskSubAssemblyPictures($sa['sub_assemblies']);
            }
        }

        return $subAssemblies;
    }

    /** Réponse du devis ; `warnings` (à côté de `data`) seulement s'il y en a. */
    private function quoteResponse(Quotes $quote): QuoteResource
    {
        $resource = new QuoteResource($quote);

        return $this->componentWarnings === []
            ? $resource
            : $resource->additional(['warnings' => array_values(array_unique($this->componentWarnings))]);
    }

    private function syncLines(Quotes $quote, array $lines): void
    {
        $submittedLineIds = [];
        $defaultUnitId = MethodsUnits::getDefault()?->id;
        $defaultVatId  = AccountingVat::getDefault()?->id;

        foreach ($lines as $lineData) {
            $lineId = $lineData['id'] ?? null;

            $linePayload = collect($lineData)->only([
                'ordre', 'code', 'ind', 'product_id', 'label', 'qty',
                'methods_units_id', 'selling_price', 'discount',
                'accounting_vats_id', 'delivery_date', 'statu', 'use_calculated_price',
            ])->all();

            // Article désigné par son code (catalogue de l'appelant) : jamais bloquant.
            if (empty($linePayload['product_id']) && ! empty($lineData['product_code'])) {
                $productId = Products::where('code', $lineData['product_code'])->value('id');
                if ($productId) {
                    $linePayload['product_id'] = $productId;
                } else {
                    $this->componentWarnings[] = __('api_quotes.product_code_unknown', [
                        'code'  => $lineData['product_code'],
                        'label' => $lineData['label'] ?? '',
                    ]);
                }
            }

            $linePayload['quotes_id']        = $quote->id;
            $linePayload['methods_units_id'] = $linePayload['methods_units_id'] ?? $defaultUnitId;
            $linePayload['accounting_vats_id'] = $linePayload['accounting_vats_id'] ?? $defaultVatId;

            if ($lineId) {
                $line = QuoteLines::where('quotes_id', $quote->id)->findOrFail($lineId);
                $line->update($linePayload);
            } else {
                $line = QuoteLines::create($linePayload);
            }

            $submittedLineIds[] = $line->id;

            if (\array_key_exists('detail', $lineData) && $lineData['detail'] !== null) {
                $detailPayload = collect($lineData['detail'])->only([
                    'x_size', 'y_size', 'z_size', 'x_oversize', 'y_oversize', 'z_oversize',
                    'diameter', 'diameter_oversize', 'material', 'thickness', 'finishing',
                    'weight', 'bend_count', 'material_loss_rate',
                    'internal_comment', 'external_comment', 'custom_requirements',
                    'cad_file', 'cam_file', 'cad_file_path', 'cam_file_path',
                ])->all();

                if (!empty($lineData['detail']['picture_base64'])) {
                    $filename = $this->savePictureFromBase64($lineData['detail']['picture_base64']);
                    if ($filename) {
                        $detailPayload['picture'] = $filename;
                    }
                }

                QuoteLineDetails::updateOrCreate(
                    ['quote_lines_id' => $line->id],
                    $detailPayload
                );
            }

            if (\array_key_exists('tasks', $lineData)) {
                $this->syncTasks($line, $lineData['tasks'] ?? []);
            }

            if (\array_key_exists('sub_assemblies', $lineData)) {
                $this->syncSubAssemblies($line, $lineData['sub_assemblies'] ?? []);
            }
        }

        // Soft-delete lines not present in the submitted payload. Les sections,
        // sous-totaux et textes sont saisis dans l'écran devis : un client d'API
        // qui ne les connaît pas ne doit pas les effacer en renvoyant ses articles.
        $quote->QuoteLines()
            ->articles()
            ->when(!empty($submittedLineIds), fn ($q) => $q->whereNotIn('id', $submittedLineIds))
            ->each(fn (QuoteLines $line) => $line->delete());
    }

    /**
     * Enregistre la vignette d'une ligne dans public/images/quote-lines.
     * Une image non reconnue ne donne pas de vignette (null) plutôt qu'un
     * fichier que le navigateur ne saurait pas afficher.
     */
    private function savePictureFromBase64(string $raw): ?string
    {
        $logger = Log::channel('quote_import');

        // Même plafond que l'upload manuel (StoreImage : max 10 240 Ko) ; base64 = +33 %
        if (strlen($raw) > self::MAX_PICTURE_BYTES * 4 / 3 + 1024) {
            $logger->warning('Vignette ignorée : trop volumineuse', ['base64_length' => strlen($raw)]);
            return null;
        }

        // Retire le préfixe data URI si présent (data:image/png;base64,...)
        $base64 = preg_replace('/^data:[^;]+;base64,/', '', $raw);
        $binary = base64_decode(preg_replace('/\s+/', '', $base64), true);

        if ($binary === false || strlen($binary) < 10) {
            $logger->warning('Vignette ignorée : base64 invalide');
            return null;
        }

        $dir = public_path('images/quote-lines');
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        // SVG (aperçu généré depuis RADAN) : nettoyé puis enregistré tel quel
        if (SvgSanitizer::looksLikeSvg($binary)) {
            $svg = app(SvgSanitizer::class)->sanitize($binary);
            if ($svg === null) {
                $logger->warning('Vignette ignorée : SVG invalide ou refusé par SvgSanitizer', ['bytes' => strlen($binary)]);
                return null;
            }
            $filename = time() . '_' . uniqid() . '.svg';
            file_put_contents($dir . '/' . $filename, $svg);
            return $filename;
        }

        if (function_exists('imagecreatefromstring')) {
            $image = @imagecreatefromstring($binary);
            if ($image !== false) {
                $filename = time() . '_' . uniqid() . '.png';
                imagepng($image, $dir . '/' . $filename);
                imagedestroy($image);
                return $filename;
            }
        }

        // Fallback : image que GD ne lit pas (webp sans support compilé...), sauvegarde brute
        $ext = $this->detectImageExtension($binary);
        if ($ext === null) {
            $logger->warning('Vignette ignorée : format non reconnu', [
                'bytes' => strlen($binary),
                'head'  => bin2hex(substr($binary, 0, 8)),
            ]);
            return null;
        }

        $filename = time() . '_' . uniqid() . '.' . $ext;
        file_put_contents($dir . '/' . $filename, $binary);
        return $filename;
    }

    private function detectImageExtension(string $binary): ?string
    {
        if (str_starts_with($binary, 'RIFF') && substr($binary, 8, 4) === 'WEBP') {
            return 'webp';
        }

        $signatures = [
            'png'  => "\x89PNG",
            'jpg'  => "\xFF\xD8\xFF",
            'gif'  => 'GIF8',
            'bmp'  => 'BM',
        ];

        foreach ($signatures as $ext => $sig) {
            if (str_starts_with($binary, $sig)) {
                return $ext;
            }
        }

        return null;
    }

    private function resolveServicesMap(array $tasks): array
    {
        // Collecte operation_code en priorité, sinon code
        $codes = collect($tasks)
            ->map(fn ($t) => $t['operation_code'] ?? $t['code'] ?? null)
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($codes)) {
            return [];
        }

        // Retourne id ET type par code pour peupler les deux champs sur la tâche
        return MethodsServices::whereIn('code', $codes)
            ->get(['code', 'id', 'type'])
            ->keyBy('code')
            ->map(fn ($s) => ['id' => $s->id, 'type' => $s->type])
            ->all();
    }

    /**
     * $parent peut être une QuoteLines (racine) ou une SubAssembly (nœud enfant,
     * import multi-niveau). Dans les deux cas on écrit la clé parente qui va bien :
     * convention héritée — un sous-ensemble porte sub_assembly_id uniquement, pas de
     * propagation de quote_lines_id.
     */
    private function syncTasks(QuoteLines|SubAssembly $parent, array $tasks): void
    {
        $submittedTaskIds = [];
        $submitted        = [];
        $logger           = Log::channel('quote_import');
        $servicesMap      = $this->resolveServicesMap($tasks);
        $nextOrdre        = 1;
        $parentKey        = $parent instanceof QuoteLines ? 'quote_lines_id' : 'sub_assembly_id';

        foreach ($tasks as $taskData) {
            $taskId = $taskData['id'] ?? null;

            $taskPayload = collect($taskData)->only([
                'code', 'label', 'ordre', 'type', 'qty', 'qty_init', 'qty_aviable',
                'methods_services_id', 'methods_units_id', 'methods_tools_id', 'products_id', 'component_id',
                'seting_time', 'unit_time', 'remaining_time', 'unit_cost', 'unit_price',
                'status_id', 'priority', 'delay', 'due_date',
                'material', 'thickness', 'weight',
                'x_size', 'y_size', 'z_size', 'x_oversize', 'y_oversize', 'z_oversize',
                'diameter', 'diameter_oversize', 'to_schedule', 'not_recalculate', 'planned_qty',
            ])->all();

            // Fraction d'article (Nest4Quote : 0.0019122254409999998 de tôle) : bruit
            // de virgule flottante retiré, précision de la colonne (decimal 14,6).
            if (isset($taskPayload['qty']) && is_numeric($taskPayload['qty'])) {
                $taskPayload['qty'] = round((float) $taskPayload['qty'], 6);
            }

            // 1. Résolution du service : operation_code prioritaire, sinon code
            if (empty($taskPayload['methods_services_id'])) {
                $lookupCode = $taskData['operation_code'] ?? $taskData['code'] ?? null;
                if ($lookupCode) {
                    if (isset($servicesMap[$lookupCode])) {
                        $taskPayload['methods_services_id'] = $servicesMap[$lookupCode]['id'];
                        // Copie le type du service si non fourni explicitement
                        $taskPayload['type'] ??= $servicesMap[$lookupCode]['type'];
                    } else {
                        $logger->warning('operation_code non trouvé dans methods_services — methods_services_id laissé vide', [
                            'lookup_code' => $lookupCode,
                            'task_label'  => $taskData['label'] ?? null,
                            'parent_type' => $parent::class,
                            'parent_id'   => $parent->id,
                        ]);
                    }
                }
            }

            // 1 bis. Article matière d'une ligne de nomenclature (tôle retrouvée par
            // matière, épaisseur et format, ou code donné). Jamais bloquant.
            $serviceType = (int) ($taskPayload['type'] ?? 0);
            if (empty($taskPayload['component_id']) && \in_array($serviceType, [2, 3, 4, 5, 6, 8], true)) {
                $found = app(QuoteComponentResolver::class)->resolve($taskData, $serviceType);
                if ($found['id']) {
                    $taskPayload['component_id'] = $found['id'];
                } elseif ($found['warning']) {
                    $this->componentWarnings[] = $found['warning'];
                }
            }

            // 2. Origine import (8 = Nest4Quote interface)
            $taskPayload['origin'] ??= '8';

            // 3. Ordre auto-incrémenté si absent
            if (empty($taskPayload['ordre'])) {
                $taskPayload['ordre'] = $nextOrdre;
            }
            $nextOrdre = $taskPayload['ordre'] + 1;

            $taskPayload[$parentKey] = $parent->id;

            if ($taskId) {
                $task = Task::where($parentKey, $parent->id)->findOrFail($taskId);
                $task->update($taskPayload);
            } else {
                $task = Task::create($taskPayload);
            }

            $submittedTaskIds[] = $task->id;
            $submitted[]        = ['task' => $task, 'data' => $taskData];
        }

        // Soft-delete tasks not present in the submitted payload
        $parent->Task()
            ->when(!empty($submittedTaskIds), fn ($q) => $q->whereNotIn('id', $submittedTaskIds))
            ->each(fn (Task $task) => $task->delete());

        // syncDependencies ne vaut que pour la gamme technique d'une ligne de devis
        // (opérations avec successeurs). Un sous-ensemble porte une nomenclature
        // matières importée, pas de chaînage inter-opérations à cette maille.
        if ($parent instanceof QuoteLines) {
            $this->syncDependencies($parent, $submitted);
        }
    }

    /**
     * Enregistre récursivement les sous-ensembles d'une ligne (ou d'un autre
     * sous-ensemble). Propagation respectée : seule la racine porte la clé
     * `quote_lines_id`, les nœuds enfants ne portent que `sub_assembly_id`.
     *
     * Chaque nœud accepte à son tour `tasks` (nomenclature matières du sous-ensemble)
     * et `sub_assemblies` (niveau inférieur). Garde-fou de profondeur via
     * SubAssemblyTree::MAX_DEPTH — un niveau au-delà est ignoré et logué.
     *
     * Soft-delete des orphelins seulement au niveau racine : à l'intérieur de la
     * chaîne on ne nettoie pas, pour ne pas supprimer ce que l'appelant a
     * simplement omis dans un payload partiel.
     */
    private function syncSubAssemblies(QuoteLines|SubAssembly $parent, array $subAssembliesData, int $depth = 1): void
    {
        if ($depth > SubAssemblyTree::MAX_DEPTH) {
            Log::channel('quote_import')->warning('sub_assembly tree too deep, ignored', [
                'depth'       => $depth,
                'parent_type' => $parent::class,
                'parent_id'   => $parent->id,
            ]);
            return;
        }

        $parentKey = $parent instanceof QuoteLines ? 'quote_lines_id' : 'sub_assembly_id';
        $submittedIds = [];
        $nextOrdre    = 1;

        foreach ($subAssembliesData as $saData) {
            $saPayload = collect($saData)->only([
                'ordre', 'child_id', 'code', 'label', 'ind', 'equipment_tag',
                'qty', 'unit_cost', 'unit_price', 'origin',
            ])->all();

            // Résolution child_id par child_code : un article existant dans le
            // catalogue de l'ERP est rattaché ; sinon la ligne reste ad hoc et
            // `code` porte le code externe pour un rattachement a posteriori.
            if (empty($saPayload['child_id']) && !empty($saData['child_code'])) {
                $productId = Products::where('code', $saData['child_code'])->value('id');
                if ($productId) {
                    $saPayload['child_id'] = $productId;
                } elseif (empty($saPayload['code'])) {
                    $saPayload['code'] = $saData['child_code'];
                }
            }

            // Au moins un identifiant parlant : sinon l'écran n'aurait rien à afficher.
            if (empty($saPayload['child_id']) && empty($saPayload['label']) && empty($saPayload['code'])) {
                $this->componentWarnings[] = __('api_quotes.sub_assembly_without_identity', [
                    'ordre' => $saPayload['ordre'] ?? '?',
                ]);
                continue;
            }

            $saPayload[$parentKey] = $parent->id;
            $saPayload['ordre']      = $saPayload['ordre'] ?? $nextOrdre;
            $nextOrdre               = $saPayload['ordre'] + 1;
            $saPayload['qty']        = $saPayload['qty'] ?? 1;
            $saPayload['unit_price'] = $saPayload['unit_price'] ?? 0;
            $saPayload['origin']     = $saPayload['origin'] ?? '8';

            $saId = $saData['id'] ?? null;
            if ($saId) {
                $sa = SubAssembly::where($parentKey, $parent->id)->findOrFail($saId);
                $sa->update($saPayload);
            } else {
                $sa = SubAssembly::create($saPayload);
            }

            $submittedIds[] = $sa->id;

            // Détail technique (cotes, matière, plans, commentaires…). Même sémantique
            // que QuoteLineDetails sur une ligne : absent = inchangé, présent = upsert.
            if (\array_key_exists('detail', $saData) && is_array($saData['detail'])) {
                $detailPayload = collect($saData['detail'])->only([
                    'x_size', 'y_size', 'z_size', 'x_oversize', 'y_oversize', 'z_oversize',
                    'diameter', 'diameter_oversize', 'material', 'thickness', 'finishing',
                    'weight', 'bend_count', 'material_loss_rate',
                    'cad_file', 'cam_file', 'cad_file_path', 'cam_file_path', 'picture',
                    'internal_comment', 'external_comment', 'custom_requirements',
                ])->all();

                // Vignette : même traitement que sur QuoteLineDetails (savePictureFromBase64).
                // Valable à tous les niveaux d'imbrication puisque syncSubAssemblies récurse.
                if (!empty($saData['detail']['picture_base64'])) {
                    $filename = $this->savePictureFromBase64($saData['detail']['picture_base64']);
                    if ($filename) {
                        $detailPayload['picture'] = $filename;
                    }
                }

                SubAssemblyDetail::updateOrCreate(
                    ['sub_assemblies_id' => $sa->id],
                    $detailPayload
                );
            }

            if (\array_key_exists('tasks', $saData) && is_array($saData['tasks'])) {
                $this->syncTasks($sa, $saData['tasks']);
            }

            if (\array_key_exists('sub_assemblies', $saData) && is_array($saData['sub_assemblies'])) {
                $this->syncSubAssemblies($sa, $saData['sub_assemblies'], $depth + 1);
            }
        }

        // Nettoyage d'orphelins : seulement au niveau racine (ligne de devis). Dans
        // la chaîne en-dessous, un payload partiel peut omettre un sous-arbre sans
        // vouloir le supprimer — on reste conservateur.
        if ($parent instanceof QuoteLines) {
            SubAssembly::where('quote_lines_id', $parent->id)
                ->when(!empty($submittedIds), fn ($q) => $q->whereNotIn('id', $submittedIds))
                ->each(fn (SubAssembly $sa) => $sa->delete());
        }
    }

    /**
     * Liens reçus par l'API : `predecessors` désigne les opérations amont par leur
     * `ordre` dans la ligne. Clé absente : liens inchangés ; tableau vide : retour
     * à l'enchaînement sur l'opération précédente. Un numéro inconnu, des pièces
     * sur un fin-début ou une boucle annulent tout l'envoi (422).
     *
     * @param  array<int, array{task: Task, data: array}>  $submitted
     */
    private function syncDependencies(QuoteLines $line, array $submitted): void
    {
        $withLinks = array_filter($submitted, fn (array $s) => \array_key_exists('predecessors', $s['data']));
        if ($withLinks === []) {
            return;
        }

        $routing = Task::where('quote_lines_id', $line->id)
            ->whereIn('type', [1, 7])
            ->orderBy('ordre')
            ->orderBy('id')
            ->get();

        $idByOrdre = [];
        foreach ($routing as $task) {
            $idByOrdre[(string) $task->ordre] ??= (int) $task->id;
        }

        foreach ($withLinks as $s) {
            $task = $s['task'];
            TaskDependency::where('task_id', $task->id)->delete();

            foreach ($s['data']['predecessors'] ?? [] as $p) {
                $type = TaskDependencyType::from($p['type'] ?? TaskDependencyType::FinishToStart->value);
                $unit = TaskDependencyLagUnit::from($p['lag_unit'] ?? TaskDependencyLagUnit::Hour->value);
                $from = $idByOrdre[(string) ($p['ordre'] ?? '')] ?? null;

                if (! \in_array((int) $task->type, [1, 7], true)) {
                    throw ValidationException::withMessages(['predecessors' => __('planning.dependency_not_schedulable')]);
                }
                if ($from === null) {
                    throw ValidationException::withMessages(['predecessors' => __('planning.notation_unknown_operation', ['ordre' => $p['ordre'] ?? '?'])]);
                }
                if ($from === (int) $task->id) {
                    throw ValidationException::withMessages(['predecessors' => __('planning.dependency_self')]);
                }
                if ($unit === TaskDependencyLagUnit::Piece && ! $type->acceptsPieceLag()) {
                    throw ValidationException::withMessages(['predecessors' => __('planning.dependency_piece_lag')]);
                }

                TaskDependency::firstOrCreate(
                    ['task_id' => $task->id, 'predecessor_task_id' => $from, 'type' => $type->value],
                    ['lag_value' => (float) ($p['lag_value'] ?? 0), 'lag_unit' => $unit->value],
                );
            }
        }

        $graph = DependencyGraph::fromTasks(Task::with('predecessorLinks')->whereKey($routing->pluck('id'))->get());
        if ($graph->hasCycle()) {
            throw ValidationException::withMessages(['predecessors' => __('planning.dependency_cycle', ['cycle' => $graph->describeCycle()])]);
        }
    }
}
