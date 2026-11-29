@extends('adminlte::page')

@section('title', __('workshop_receipt.stock_title'))

@section('content_header')
  <h1><i class="fas fa-boxes me-2"></i>{{ __('workshop_receipt.stock_title') }} — {{ $receipt->code }}@if($receipt->companie) · {{ $receipt->companie->label }}@endif</h1>
@stop

@section('content')
<div class="container-fluid">
  @include('include.alert-result')

  <p class="text-body-secondary fs-5">{{ __('workshop_receipt.stock_intro') }}</p>

  @php($pending = $lines->filter(fn ($line) => $line['product'] && ! $line['stocked_in']))

  @foreach($lines as $line)
    <div class="card mb-3 @if($line['stocked_in']) border-success @endif">
      <div class="card-body">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
          <span class="fs-5 fw-semibold flex-grow-1">{{ $line['product'] ?? $line['label'] }}</span>
          <span class="badge text-bg-secondary fs-5">{{ __('workshop_receipt.qty') }} {{ $line['qty'] }}</span>
        </div>

        @if($line['stocked_in'])
          <div class="text-success fs-5"><i class="fas fa-check-circle me-1"></i>{{ __('workshop_receipt.stocked_in', ['location' => $line['stocked_in']]) }}</div>
        @elseif(! $line['product'])
          <div class="text-body-secondary"><i class="fas fa-minus-circle me-1"></i>{{ __('workshop_receipt.no_product') }}</div>
        @else
          <form method="POST" action="{{ route('workshop.receipt.stock.store', ['receipt' => $receipt->id, 'line' => $line['id']]) }}">
            @csrf
            <div class="row g-3 align-items-end">
              <div class="col-md-5">
                <label class="form-label fs-5" for="ws-target-{{ $line['id'] }}">{{ __('workshop_receipt.stock_where') }}</label>
                <select name="target" id="ws-target-{{ $line['id'] }}" class="form-select form-select-lg" required>
                  <option value="">{{ __('workshop_receipt.stock_choose') }}</option>
                  @if($line['stock_lines']->isNotEmpty())
                    <optgroup label="{{ __('workshop_receipt.stock_existing') }}">
                      @foreach($line['stock_lines'] as $slp)
                        <option value="slp:{{ $slp['id'] }}" @selected($line['stock_lines']->count() === 1)>{{ $slp['label'] }}</option>
                      @endforeach
                    </optgroup>
                  @endif
                  <optgroup label="{{ __('workshop_receipt.stock_new') }}">
                    @foreach($locations as $location)
                      <option value="loc:{{ $location->id }}">{{ trim($location->code . ' ' . $location->label) }}</option>
                    @endforeach
                  </optgroup>
                </select>
              </div>
              <div class="col-md-3">
                <label class="form-label fs-5" for="ws-heat-{{ $line['id'] }}">{{ __('workshop_receipt.heat_number') }}</label>
                <input type="text" name="heat_number" id="ws-heat-{{ $line['id'] }}" maxlength="255" class="form-control form-control-lg" autocomplete="off">
              </div>
              <div class="col-md-2">
                <label class="form-label fs-5" for="ws-batch-{{ $line['id'] }}">{{ __('workshop_receipt.supplier_batch_code') }}</label>
                <input type="text" name="supplier_batch_code" id="ws-batch-{{ $line['id'] }}" maxlength="255" class="form-control form-control-lg" autocomplete="off">
              </div>
              <div class="col-md-2 d-grid">
                <button type="submit" class="btn btn-success btn-lg">
                  <i class="fas fa-box me-1"></i>{{ __('workshop_receipt.stock_submit') }}
                </button>
              </div>
            </div>
            @if($line['tracked'])
              <div class="form-text"><i class="fas fa-barcode me-1"></i>{{ __('workshop_receipt.tracked_hint') }}</div>
            @endif
          </form>
        @endif
      </div>
    </div>
  @endforeach

  @if($pending->isEmpty())
    <div class="alert alert-success fs-5"><i class="fas fa-check me-2"></i>{{ __('workshop_receipt.stock_done') }}</div>
  @endif

  <div class="d-flex flex-wrap justify-content-center gap-3 mb-4">
    <a href="{{ route('workshop.receipt') }}" class="btn btn-outline-secondary btn-lg">
      <i class="fas fa-truck-loading me-2"></i>{{ $pending->isEmpty() ? __('workshop_receipt.title') : __('workshop_receipt.stock_later') }}
    </a>
    <a href="{{ route('workshop') }}" class="btn btn-outline-secondary btn-lg">
      <i class="fas fa-arrow-left me-2"></i>{{ __('general_content.back_trans_key') }}
    </a>
  </div>
</div>
@stop

@section('js')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Écran atelier en plein écran : la sidebar est masquée (public/css/wem-shell.css).
            document.body.classList.add('sidebar-hidden');
        });
    </script>
@stop
