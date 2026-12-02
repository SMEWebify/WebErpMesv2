<?php

namespace App\Services\Workflow;

use App\Listeners\CheckOrderLineTaskStatus;
use App\Models\Methods\MethodsServices;
use App\Models\Planning\Status;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;
use App\Models\Products\Products;
use App\Models\Workflow\OrderLines;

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
 * - aucun poste matière / fourniture n'existe (types 2 à 6).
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
        if (! $service) {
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
            'status_id'           => Status::orderBy('order')->value('id'),
            'origin'              => '0',
        ]);

        CheckOrderLineTaskStatus::syncOrderLine($line->id);

        return $task;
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
