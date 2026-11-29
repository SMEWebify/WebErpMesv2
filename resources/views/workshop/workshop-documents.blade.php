@extends('adminlte::page')

@section('title', __('workshop_documents.title'))

@section('content_header')
  <h1><i class="fas fa-file-pdf me-2"></i>{{ __('workshop_documents.title') }}</h1>
@stop

@section('content')
<div class="container-fluid">
  <form method="GET" action="{{ route('workshop.documents') }}" autocomplete="off" class="mb-3">
    <div class="input-group input-group-lg">
      <input type="text" name="q" value="{{ $search }}" class="form-control form-control-lg"
             style="font-size: 1.4rem; height: 3.75rem;" placeholder="{{ __('workshop_documents.search_placeholder') }}" autofocus>
      <button type="submit" class="btn btn-primary btn-lg px-4">
        <i class="fas fa-search me-2"></i>{{ __('general_content.search_trans_key') }}
      </button>
    </div>
  </form>

  <div class="row g-3">
    <div class="col-lg-6">
      <div class="card mb-3">
        <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-clipboard-list me-2"></i>{{ __('workshop_documents.production_sheets') }}</h3></div>
        <div class="list-group list-group-flush">
          @forelse($orders as $order)
            <a href="{{ route('workshop.documents.production-sheet', ['order' => $order->id]) }}" target="_blank" rel="noopener"
               class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3">
              <span class="flex-grow-1">
                <span class="d-block fs-5 fw-semibold">{{ $order->code }}</span>
                <small class="text-body-secondary">{{ $order->label }}@if($order->companie) · {{ $order->companie->label }}@endif</small>
              </span>
              <span class="btn btn-outline-primary btn-lg flex-shrink-0"><i class="fas fa-file-pdf me-1"></i>{{ __('workshop_documents.open_pdf') }}</span>
            </a>
          @empty
            <div class="list-group-item text-center text-body-secondary p-4">{{ __('workshop_documents.no_order') }}</div>
          @endforelse
        </div>
      </div>
    </div>

    <div class="col-lg-6">
      <div class="card mb-3">
        <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-shipping-fast me-2"></i>{{ __('workshop_documents.subcontract_shipments') }}</h3></div>
        <div class="list-group list-group-flush">
          @forelse($shipments as $shipment)
            <a href="{{ route('workshop.documents.subcontract-shipment', ['shipment' => $shipment->id]) }}" target="_blank" rel="noopener"
               class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3">
              <span class="flex-grow-1">
                <span class="d-block fs-5 fw-semibold">
                  {{ $shipment->code }}
                  @if($shipment->statu === \App\Models\Purchases\SubcontractShipment::STATU_SHIPPED)
                    <span class="badge text-bg-success ms-1">{{ __('workshop_documents.statu_shipped') }}</span>
                  @else
                    <span class="badge text-bg-secondary ms-1">{{ __('workshop_documents.statu_draft') }}</span>
                  @endif
                </span>
                <small class="text-body-secondary">
                  {{ $shipment->companie?->label }} · {{ __('workshop_documents.lines', ['count' => $shipment->lines_count]) }}
                  @if($shipment->planned_return_date) · {{ __('workshop_documents.planned_return') }} {{ $shipment->planned_return_date->format('d/m/Y') }}@endif
                </small>
              </span>
              <span class="btn btn-outline-primary btn-lg flex-shrink-0"><i class="fas fa-file-pdf me-1"></i>{{ __('workshop_documents.open_pdf') }}</span>
            </a>
          @empty
            <div class="list-group-item text-center text-body-secondary p-4">{{ __('workshop_documents.no_shipment') }}</div>
          @endforelse
        </div>
      </div>
    </div>
  </div>

  <div class="text-center mb-4">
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
