{{-- Bon d'envoi au sous-traitant : App\Services\Purchases\SubcontractShipments::pdf(). Aucun prix ; le client final n'est pas cité. --}}
@php
    $t = static fn (string $key, array $replace = []) => __('subcontracting.' . $key, $replace);
    $f = static fn (string $key) => __('subcontracting.fields.' . $key);
    $val = static fn ($v) => filled($v) ? e($v) : '&nbsp;';
    $kg = static fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 3, ',', ' '), '0'), ',');
    $address = $shipment->address;
    $contact = $shipment->contact;
    $lines = $shipment->lines;
    $weights = $lines->whereNotNull('weight_kg');
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <title>{{ $t('print.title') }} — {{ $shipment->code }}</title>
    <style>
        @page { margin: 24px 28px; }
        * { font-family: 'DejaVu Sans', sans-serif; }
        body { font-size: 10px; color: #222; }
        h1 { font-size: 16px; margin: 0 0 2px; }
        table { width: 100%; border-collapse: collapse; }
        td, th { border: 1px solid #888; padding: 4px 6px; vertical-align: top; }
        th { background: #e9ecef; text-align: left; font-size: 9px; }
        .label { display: block; font-size: 7px; color: #555; text-transform: uppercase; }
        .head td { border: none; padding: 0; }
        .muted { color: #777; }
        .num { text-align: right; white-space: nowrap; }
        .pre { white-space: pre-line; }
        .sign td { height: 60px; width: 33%; }
        .block { margin-top: 12px; }
    </style>
</head>
<body>
<table class="head">
    <tr>
        <td>
            <h1>{{ $t('print.title') }}</h1>
            <span class="muted">{{ $shipment->code }}</span>
        </td>
        <td style="text-align:right">
            <span class="label">{{ $t('print.date') }}</span>
            {{ ($shipment->shipped_at ?? $shipment->created_at)?->format('d/m/Y') }}
        </td>
    </tr>
</table>

<table class="block">
    <tr>
        <td style="width:50%">
            <span class="label">{{ $t('print.sender') }}</span>
            <strong>{{ $factory?->name }}</strong><br>
            {{ $factory?->address }}<br>
            {{ $factory?->zipcode }} {{ $factory?->city }}<br>
            {{ $factory?->phone_number }} {{ $factory?->mail }}
        </td>
        <td>
            <span class="label">{{ $t('print.recipient') }}</span>
            <strong>{{ $shipment->companie?->label }}</strong><br>
            @if ($address)
                {{ $address->adress }}<br>
                {{ $address->zipcode }} {{ $address->city }} {{ $address->country }}<br>
            @endif
            @if ($contact)
                {{ trim(($contact->first_name ?? '') . ' ' . ($contact->name ?? '')) }} {{ $contact->number }}
            @endif
        </td>
    </tr>
</table>

<table class="block">
    <thead>
        <tr>
            <th>{{ $f('purchase') }}</th>
            <th>{{ $f('of') }}</th>
            <th>{{ $f('product') }}</th>
            <th>{{ $f('task') }}</th>
            <th class="num">{{ $f('qty') }}</th>
            <th class="num">{{ $f('weight_kg') }}</th>
            <th>{{ $f('line_comment') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($lines as $line)
            @php($orderLine = $line->task?->OrderLines)
            <tr>
                <td>{!! $val($line->purchaseLine?->purchase?->code) !!}</td>
                <td>{!! $val($orderLine ? 'OF' . $orderLine->id : null) !!}</td>
                <td>
                    {!! $val($orderLine?->Product?->code ?? $orderLine?->code) !!}
                    @if ($orderLine?->ind) <span class="muted">ind. {{ $orderLine->ind }}</span>@endif
                    <div class="muted">{{ $orderLine?->label }}</div>
                </td>
                <td>{!! $val($line->task?->label) !!}</td>
                <td class="num">{{ $line->qty }}</td>
                <td class="num">{{ $kg($line->weight_kg) }}</td>
                <td>{!! $val($line->comment) !!}</td>
            </tr>
        @endforeach
        <tr>
            <td colspan="4" class="num"><strong>{{ $t('totals') }}</strong></td>
            <td class="num"><strong>{{ $lines->sum('qty') }}</strong></td>
            <td class="num"><strong>{{ $weights->isEmpty() ? '' : $kg($weights->sum('weight_kg')) }}</strong></td>
            <td></td>
        </tr>
    </tbody>
</table>

<table class="block">
    <tr>
        <td><span class="label">{{ $f('carrier') }}</span>{!! $val($shipment->carrier) !!}</td>
        <td><span class="label">{{ $f('tracking_number') }}</span>{!! $val($shipment->tracking_number) !!}</td>
        <td><span class="label">{{ $f('packages_count') }}</span>{!! $val($shipment->packages_count) !!}</td>
        <td><span class="label">{{ $f('planned_return_date') }}</span>{!! $val($shipment->planned_return_date?->format('d/m/Y')) !!}</td>
    </tr>
    @if (filled($shipment->comment))
    <tr>
        <td colspan="4"><span class="label">{{ $f('comment') }}</span><div class="pre">{{ $shipment->comment }}</div></td>
    </tr>
    @endif
</table>

<p class="muted block">{{ $t('print.notice') }}</p>

<table class="sign">
    <tr>
        <td><span class="label">{{ $t('print.signature_sender') }}</span></td>
        <td><span class="label">{{ $t('print.signature_carrier') }}</span></td>
        <td><span class="label">{{ $t('print.signature_receiver') }}</span></td>
    </tr>
</table>
</body>
</html>
