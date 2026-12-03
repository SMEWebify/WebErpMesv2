{{-- Mentions du PDF de facture et d'avoir (#1243, point 3), sous les totaux. Rien n'est affiché de ce qui n'est pas renseigné. --}}
@php($mentions = \App\Services\Documents\InvoicePrintMentions::for($Document, $Factory))
@if($mentions['corrected'] || $mentions['reason'] || $mentions['seller'] || $mentions['buyer'] || $mentions['exemptions'] || $mentions['bank'] || $mentions['notices'])
<div style="font-size: smaller; margin-top: 10px;">
    @if($mentions['corrected'])
    <p><strong>{{ __('invoice_print.corrected_invoice', $mentions['corrected']) }}</strong></p>
    @endif
    @if($mentions['reason'])
    <p><strong>{{ __('invoice_print.reason') }} :</strong> {{ $mentions['reason'] }}</p>
    @endif
    @foreach(['seller' => $Factory->name, 'buyer' => optional($Document->companie)['label']] as $party => $partyName)
    @if($mentions[$party])
    <p>{{ $partyName }} — {{ collect($mentions[$party])->map(fn ($value, $key) => __('invoice_print.' . $key) . ' : ' . $value)->implode(' · ') }}</p>
    @endif
    @endforeach
    @foreach($mentions['exemptions'] as $exemption)
    <p>{{ $exemption }}</p>
    @endforeach
    @if($mentions['bank'])
    <p><strong>{{ __('invoice_print.bank') }} :</strong> @if(isset($mentions['bank']['iban'])){{ __('invoice_print.iban') }} {{ $mentions['bank']['iban'] }}@endif @if(isset($mentions['bank']['bic'])) — {{ __('invoice_print.bic') }} {{ $mentions['bank']['bic'] }}@endif</p>
    @endif
    @foreach($mentions['notices'] as $notice)
    <p style="color: #6c757d; margin: 2px 0;">{{ $notice }}</p>
    @endforeach
</div>
@endif
