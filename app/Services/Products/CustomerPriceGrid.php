<?php

namespace App\Services\Products;

use App\Models\Companies\Companies;
use App\Models\Products\CustomerPriceList;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;

/**
 * Grille tarifaire d'un article pour un client (tiroir des lignes de devis et de
 * commande) : prix propres au client, sinon à son segment, sinon prix généraux.
 */
class CustomerPriceGrid
{
    public static function forProduct(int $productId, ?Companies $company): Collection
    {
        $factory      = app('Factory');
        $currency     = $factory->curency ?? 'EUR';
        $locale       = config('app.locale', 'fr');
        $customerId   = $company?->id;
        $customerType = $company?->client_type !== null ? (int) $company->client_type : null;

        return CustomerPriceList::with('company')
            ->where('products_id', $productId)
            ->get()
            ->filter(function ($price) use ($customerId, $customerType) {
                if ($price->companies_id && $customerId && (int) $price->companies_id === (int) $customerId) {
                    return true;
                }
                if ($price->companies_id) {
                    return false;
                }
                if ($price->customer_type !== null && $customerType !== null) {
                    return (int) $price->customer_type === (int) $customerType;
                }
                return $price->companies_id === null && $price->customer_type === null;
            })
            ->values()
            ->map(fn ($p) => [
                'id'              => $p->id,
                'min_qty'         => (int) $p->min_qty,
                'max_qty'         => $p->max_qty !== null ? (int) $p->max_qty : null,
                'price'           => (float) $p->price,
                'formatted_price' => Number::currency($p->price, $currency, $locale),
                'scope'           => $p->companies_id ? 'company' : ($p->customer_type !== null ? 'segment' : 'general'),
                'scope_label'     => $p->companies_id
                    ? ('Client - ' . ($p->company?->label ?? '#' . $p->companies_id))
                    : ($p->customer_type !== null ? 'Segment ' . $p->customer_type : 'Général'),
            ]);
    }
}
