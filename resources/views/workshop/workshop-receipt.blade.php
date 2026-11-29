@extends('adminlte::page')

@section('title', __('workshop_receipt.title'))

@section('content_header')
  <h1><i class="fas fa-truck-loading me-2"></i>{{ __('workshop_receipt.title') }}@if($supplier) — {{ $supplier['label'] }}@endif</h1>
@stop

@section('content')
<div class="container-fluid">
  @include('include.alert-result')

  @if(! $supplier)
    @if($toStock->isNotEmpty())
      <div class="card card-warning card-outline mb-3">
        <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-boxes me-2"></i>{{ __('workshop_receipt.to_stock') }}</h3></div>
        <div class="list-group list-group-flush">
          @foreach($toStock as $row)
            <a href="{{ route('workshop.receipt.stock', $row['receipt']) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3">
              <span class="flex-grow-1">
                <span class="fs-5 fw-semibold">{{ $row['receipt']->code }}</span>
                <small class="text-body-secondary ms-2">{{ $row['receipt']->companie?->label }} · {{ $row['receipt']->created_at?->format('d/m/Y') }}</small>
              </span>
              <span class="badge text-bg-warning fs-6">{{ __('workshop_receipt.to_stock_count', ['count' => $row['pending']]) }}</span>
            </a>
          @endforeach
        </div>
      </div>
    @endif

    {{-- Étape 1 : le fournisseur, en grosses tuiles. --}}
    <h2 class="h4 mb-3">{{ __('workshop_receipt.choose_supplier') }}</h2>
    <div class="row g-3 mb-4">
      @forelse($suppliers as $company)
        <div class="col-12 col-md-6 col-xl-4">
          <a href="{{ route('workshop.receipt', ['supplier' => $company['id']]) }}" class="ws-receipt-supplier card h-100 text-decoration-none mb-0">
            <div class="card-body">
              <div class="fs-4 fw-bold">{{ $company['label'] }}</div>
              <div class="text-body-secondary">{{ $company['code'] }}</div>
              <span class="badge text-bg-primary fs-6 mt-2">{{ __('workshop_receipt.lines_count', ['count' => $company['lines']]) }}</span>
            </div>
          </a>
        </div>
      @empty
        <div class="col-12">
          <div class="alert alert-info fs-5">{{ __('workshop_receipt.no_supplier') }}</div>
        </div>
      @endforelse
    </div>
  @else
    {{-- Étape 2 : les lignes arrivées, le BL. --}}
    <form method="POST" action="{{ route('workshop.receipt.store') }}" enctype="multipart/form-data" id="ws-receipt-form">
      @csrf
      <input type="hidden" name="companies_id" value="{{ $supplier['id'] }}">

      <div class="card mb-3">
        <div class="card-header d-flex align-items-center">
          <h3 class="card-title mb-0">{{ __('workshop_receipt.check_lines') }}</h3>
          <button type="button" class="btn btn-outline-primary ms-auto" id="ws-receipt-all">
            <i class="fas fa-check-double me-1"></i>{{ __('workshop_receipt.check_all') }}
          </button>
        </div>
        <div class="list-group list-group-flush">
          @foreach($lines as $line)
            <label class="list-group-item d-flex align-items-center gap-3 py-3 ws-receipt-line">
              <input type="checkbox" name="line_ids[]" value="{{ $line['id'] }}" class="form-check-input m-0 flex-shrink-0"
                     @checked(in_array($line['id'], old('line_ids', [])))>
              <span class="flex-grow-1">
                <span class="d-block fs-5 fw-semibold">{{ trim($line['code'] . ' ' . $line['label']) }}</span>
                <small class="text-body-secondary">
                  {{ __('workshop_receipt.purchase') }} {{ $line['purchase_code'] }}
                  @if($line['order_code']) · {{ __('workshop_receipt.order') }} {{ $line['order_code'] }}@endif
                  @if($line['task_label']) · {{ $line['task_label'] }}@endif
                  @if($line['delivery_date']) · {{ __('workshop_receipt.expected') }} {{ \Illuminate\Support\Carbon::parse($line['delivery_date'])->format('d/m/Y') }}@endif
                </small>
              </span>
              <span class="badge text-bg-secondary fs-5 flex-shrink-0">{{ __('workshop_receipt.qty') }} {{ $line['qty'] + 0 }}</span>
            </label>
          @endforeach
        </div>
      </div>

      <div class="card mb-3">
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-6">
              <label for="ws-receipt-dn" class="form-label fs-5">{{ __('workshop_receipt.delivery_note_number') }}</label>
              <input type="text" name="delivery_note_number" id="ws-receipt-dn" maxlength="255"
                     class="form-control form-control-lg" value="{{ old('delivery_note_number') }}" autocomplete="off">
            </div>
            <div class="col-md-6">
              <label for="ws-receipt-file" class="form-label fs-5">{{ __('workshop_receipt.delivery_note_file') }}</label>
              <input type="file" name="delivery_note_file" id="ws-receipt-file" class="form-control form-control-lg"
                     accept="image/jpeg,image/png,application/pdf" capture="environment">
              <div class="form-text">{{ __('workshop_receipt.delivery_note_hint') }}</div>
            </div>
          </div>
          <p class="text-body-secondary mt-3 mb-0"><i class="fas fa-info-circle me-1"></i>{{ __('workshop_receipt.full_qty_hint') }}</p>
        </div>
      </div>

      <div class="d-flex flex-wrap gap-3 mb-4">
        <button type="submit" class="btn btn-success btn-lg px-5 py-3 fs-4">
          <i class="fas fa-check me-2"></i>{{ __('workshop_receipt.submit') }}
        </button>
        <a href="{{ route('workshop.receipt') }}" class="btn btn-outline-secondary btn-lg py-3">
          <i class="fas fa-exchange-alt me-2"></i>{{ __('workshop_receipt.other_supplier') }}
        </a>
      </div>
    </form>
  @endif

  <div class="text-center mb-4">
    <a href="{{ route('workshop') }}" class="btn btn-outline-secondary btn-lg">
      <i class="fas fa-arrow-left me-2"></i>{{ __('general_content.back_trans_key') }}
    </a>
  </div>
</div>
@stop

@section('css')
<style>
    .ws-receipt-supplier { border-left: 6px solid var(--bs-primary); color: var(--bs-body-color); }
    .ws-receipt-supplier:active { transform: scale(0.98); }
    .ws-receipt-line { cursor: pointer; }
    /* Case à cocher visable au doigt, gants compris. */
    .ws-receipt-line .form-check-input { width: 2rem; height: 2rem; }
</style>
@stop

@section('js')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Écran atelier en plein écran : la sidebar est masquée (public/css/wem-shell.css).
            document.body.classList.add('sidebar-hidden');

            var all = document.getElementById('ws-receipt-all');
            if (all) {
                all.addEventListener('click', function () {
                    document.querySelectorAll('#ws-receipt-form input[name="line_ids[]"]').forEach(function (box) { box.checked = true; });
                });
            }
        });
    </script>
@stop
