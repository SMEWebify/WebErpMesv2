<?php

namespace App\Services\Workflow;

use App\Listeners\CheckOrderLineTaskStatus;
use App\Models\Methods\MethodsServices;
use App\Models\Planning\Status;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;
use App\Models\Products\Products;
use App\Models\Workflow\LineConfigurationItem;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\QuoteLines;

/**
 * Achat-revente : une ligne de commande qui porte un article acheté
 * (`products.purchased = 1`) sans gamme reçoit une tâche de fourniture,
 * pour apparaître dans la Demande d'achat comme n'importe quel besoin.
 *
 * L'achat suit toujours une tâche (lignes d'achat, réceptions, suivi
 * d'affaire passent par `tasks_id`) : plutôt qu'un second circuit, on
 * crée la tâche que l'utilisateur aurait saisie à la main.
 *
 * Rien n'est créé quand :
 * - la ligne n'est pas un article, n'a pas d'article, ou a déjà une gamme ;
 * - l'article n'est pas acheté, ou a sa propre gamme / nomenclature
 *   (c'est alors une pièce fabriquée : « Décomposer » la recopie) ;
 * - aucun poste matière / fourniture n'existe (types 2 à 6), ou le Kanban
 *   n'a aucun statut.
 *
 * Ligne d'un configurateur externe sans article de l'ERP (poinçon configuré) :
 * `provisionConfigured()` crée la même tâche **sans composant**, sur la ligne de
 * devis ou de commande ; la référence du fabricant passe sur la ligne d'achat.
 */
class ResaleSupplyTask
{
    /** Postes acceptés pour la tâche : matières et fournitures. */
    public const SERVICE_TYPES = [
        MethodsServices::TYPE_RAW_MATERIAL,
        MethodsServices::TYPE_RAW_SHEET,
        MethodsServices::TYPE_RAW_PROFILE,
        MethodsServices::TYPE_RAW_BLOCK,
        MethodsServices::TYPE_SUPPLIES,
    ];

    public function provision(OrderLines $line): ?Task
    {
        if (! $line->isArticle() || ! $line->product_id) {
            return null;
        }

        $product = Products::find($line->product_id);
        if (! $product || (int) $product->purchased !== 1) {
            return null;
        }

        if ($this->hasRouting('order_lines_id', $line->id) || $this->hasRouting('products_id', $product->id)) {
            return null;
        }

        $service = $this->serviceFor($product);
        $statusId = Status::orderBy('order')->value('id');
        if (! $service || ! $statusId) {
            return null;
        }

        $cost = (float) ($product->purchased_price ?? 0);

        $task = Task::create([
            'code'                => $service->code,
            'label'               => $product->label ?: $line->label,
            'ordre'               => 10,
            'order_lines_id'      => $line->id,
            'methods_services_id' => $service->id,
            'component_id'        => $product->id,
            'type'                => $service->type,
            'qty'                 => 1,
            'qty_init'            => 1,
            'unit_cost'           => $cost,
            // Même règle que la saisie d'une opération : coût × (1 + marge du poste).
            'unit_price'          => round($cost * (1 + (float) $service->margin / 100), 4),
            'methods_units_id'    => $product->methods_units_id ?? $line->methods_units_id,
            'status_id'           => $statusId,
            'origin'              => '0',
        ]);

        CheckOrderLineTaskStatus::syncOrderLine($line->id);

        return $task;
    }

    /**
     * Tâche de fourniture sans composant pour une ligne de configurateur sans article,
     * achetée chez le fabricant : le résultat porte une référence fournisseur ou un prix
     * d'achat. Une ligne qui a un article passe par `provision()` (commande) ou par la
     * conversion du devis ; une ligne qui a déjà une gamme n'est pas touchée.
     */
    public function provisionConfigured(QuoteLines|OrderLines $line, ?float $purchasePrice): ?Task
    {
        if (! $line->isArticle() || $line->product_id) {
            return null;
        }

        $key = $line instanceof QuoteLines ? 'quote_lines_id' : 'order_lines_id';
        if ($this->hasRouting($key, $line->id)) {
            return null;
        }

        $hasSupplier = $line->configurationItems()->where('kind', LineConfigurationItem::KIND_SUPPLIER)->exists();
        if (! $hasSupplier && $purchasePrice === null) {
            return null;
        }

        $service = MethodsServices::where('type', MethodsServices::TYPE_SUPPLIES)->orderBy('ordre')->first();
        $statusId = Status::orderBy('order')->value('id');
        if (! $service || ! $statusId) {
            return null;
        }

        $cost = (float) ($purchasePrice ?? 0);

        $task = Task::create([
            'code'                => $service->code,
            'label'               => $line->label,
            'ordre'               => 10,
            $key                  => $line->id,
            'methods_services_id' => $service->id,
            'component_id'        => null,
            'type'                => $service->type,
            'qty'                 => 1,
            'qty_init'            => 1,
            'unit_cost'           => $cost,
            'unit_price'          => round($cost * (1 + (float) $service->margin / 100), 4),
            'methods_units_id'    => $line->methods_units_id,
            'status_id'           => $statusId,
            'origin'              => '0',
        ]);

        if ($line instanceof OrderLines) {
            CheckOrderLineTaskStatus::syncOrderLine($line->id);
        }

        return $task;
    }

    /**
     * Référence et désignation chez le fabricant que le configurateur a données pour la
     * ligne de la tâche (commande, sinon devis), pour la ligne de commande d'achat.
     *
     * @return array{reference: string, label: ?string}|null
     */
    public static function supplierReference(Task $task): ?array
    {
        [$type, $id] = $task->order_lines_id
            ? [(new OrderLines)->getMorphClass(), $task->order_lines_id]
            : [(new QuoteLines)->getMorphClass(), $task->quote_lines_id];
        if (! $id) {
            return null;
        }

        $item = LineConfigurationItem::where('configurable_type', $type)
            ->where('configurable_id', $id)
            ->where('kind', LineConfigurationItem::KIND_SUPPLIER)
            ->orderBy('sort')
            ->first();

        return $item ? ['reference' => (string) $item->value, 'label' => $item->label] : null;
    }

    private function hasRouting(string $key, int $id): bool
    {
        return Task::where($key, $id)->exists() || SubAssembly::where($key, $id)->exists();
    }

    /** Poste de l'article s'il est matière / fourniture, sinon le premier poste « Fourniture ». */
    private function serviceFor(Products $product): ?MethodsServices
    {
        $own = $product->methods_services_id ? MethodsServices::find($product->methods_services_id) : null;
        if ($own && in_array((int) $own->type, self::SERVICE_TYPES, true)) {
            return $own;
        }

        return MethodsServices::where('type', MethodsServices::TYPE_SUPPLIES)->orderBy('ordre')->first();
    }
}
