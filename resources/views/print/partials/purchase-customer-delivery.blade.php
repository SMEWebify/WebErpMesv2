{{-- Adresse du client final (modèle « Livraison directe chez le client », PurchaseCustomerDelivery). --}}
@php
    $cdCompany = $customerDelivery['company'] ?? null;
    $cdAddress = $customerDelivery['address'] ?? null;
    $cdContact = $customerDelivery['contact'] ?? null;
    $cdOrders  = $customerDelivery['orders'] ?? [];
@endphp
<strong>{{ __('pdf_layouts.direct_delivery_title') }}</strong><br>
@if($cdCompany)
    {{ $cdCompany->label }}<br>
    @if($cdContact){{ trim($cdContact->civility . ' ' . $cdContact->first_name . ' ' . $cdContact->name) }}<br>@endif
    @if($cdAddress)
        {{ $cdAddress->adress }}<br>
        {{ $cdAddress->zipcode }} {{ mb_strtoupper((string) $cdAddress->city) }}<br>
        @if($cdAddress->country){{ $cdAddress->country }}<br>@endif
    @endif
    @if($cdContact?->number){{ __('general_content.phone_trans_key') }} : {{ $cdContact->number }}<br>@endif
@else
    <em>{{ __(($customerDelivery['ambiguous'] ?? false) ? 'pdf_layouts.direct_delivery_ambiguous' : 'pdf_layouts.direct_delivery_missing') }}</em><br>
@endif
@if($cdOrders !== [])
    {{ __('pdf_layouts.direct_delivery_orders') }} : {{ implode(', ', $cdOrders) }}
@endif
