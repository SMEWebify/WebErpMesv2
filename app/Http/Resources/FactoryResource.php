<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Entreprise utilisatrice pour l'API (capacité settings:read) : identité, adresse,
 * identifiants légaux, logo. Jamais les réglages d'impression ni d'atelier.
 * Coordonnées bancaires seulement si l'utilisateur du jeton a le droit Factures.
 *
 * @mixin \App\Models\Admin\Factory
 */
class FactoryResource extends JsonResource
{
    public function toArray($request): array
    {
        $hasLogo = $this->hasPictureFile();

        return [
            'name'                      => $this->name,
            'address'                   => $this->address,
            'zipcode'                   => $this->zipcode,
            'city'                      => $this->city,
            'region'                    => $this->region,
            'country'                   => $this->country,
            'phone_number'              => $this->phone_number,
            'mail'                      => $this->mail,
            'web_site'                  => $this->web_site,
            'siren'                     => $this->siren,
            'national_registration_number' => $this->nat_regis_num,
            'vat_number'                => $this->vat_num,
            'share_capital'             => $this->share_capital,
            'currency'                  => $this->curency,
            'electronic_address'        => $this->electronic_address,
            'electronic_address_scheme' => $this->electronic_address_scheme,
            'default_vat'               => $this->VAT ? [
                'id'    => $this->VAT->id,
                'label' => $this->VAT->label,
                'rate'  => (float) $this->VAT->rate,
            ] : null,
            'logo_url'                  => $hasLogo ? asset('images/factory/'.$this->picture) : null,
            'logo_base64'               => $this->when(
                $request->boolean('with_logo'),
                fn () => $hasLogo ? $this->getImageFactoryPath() : null,
            ),
            'logo_mime'                 => $hasLogo ? (mime_content_type(public_path('images/factory/'.$this->picture)) ?: null) : null,
            'bank'                      => $this->when($request->user()?->can('invoices-menu'), fn () => [
                'iban' => $this->iban,
                'bic'  => $this->bic,
            ]),
            'updated_at'                => $this->updated_at?->toIso8601String(),
        ];
    }
}
