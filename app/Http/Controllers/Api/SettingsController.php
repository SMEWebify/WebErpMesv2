<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\FactoryResource;
use App\Models\Accounting\AccountingPaymentConditions;
use App\Models\Accounting\AccountingPaymentMethod;
use App\Models\Admin\Factory;

/**
 * Données de référence en lecture (capacité settings:read) : identité de l'entreprise
 * utilisatrice, conditions et modes de règlement. Ce qui s'imprime sur chaque document :
 * aucun droit métier exigé, sauf les coordonnées bancaires (FactoryResource).
 */
class SettingsController extends Controller
{
    /** Identité de l'entreprise ; `?with_logo=1` ajoute le logo en base64. */
    public function company()
    {
        $factory = Factory::with('VAT')->first();
        abort_if($factory === null, 404);

        return new FactoryResource($factory);
    }

    /** Conditions de règlement (ids attendus par `POST /quote`). Défaut en premier. */
    public function paymentConditions()
    {
        $conditions = AccountingPaymentConditions::orderByDesc('default')->orderBy('code')->get();

        return ['data' => $conditions->map(fn (AccountingPaymentConditions $c) => [
            'id'              => $c->id,
            'code'            => $c->code,
            'label'           => $c->label,
            'number_of_month' => (int) $c->number_of_month,
            'number_of_day'   => (int) $c->number_of_day,
            // 1 = oui ; 2 (écran comptable) ou 0 (assistant d'installation) = non.
            'month_end'       => (int) $c->month_end === 1,
            'default'         => (bool) $c->default,
        ])->values()];
    }

    /** Modes de règlement (ids attendus par `POST /quote`). Défaut en premier. */
    public function paymentMethods()
    {
        $methods = AccountingPaymentMethod::orderByDesc('default')->orderBy('code')->get();

        return ['data' => $methods->map(fn (AccountingPaymentMethod $m) => [
            'id'      => $m->id,
            'code'    => $m->code,
            'label'   => $m->label,
            'default' => (bool) $m->default,
        ])->values()];
    }
}
