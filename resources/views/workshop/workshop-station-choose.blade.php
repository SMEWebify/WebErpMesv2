@extends('adminlte::page')

@section('title', __('workshop_station.title'))

@section('content_header')
  <h1><i class="fas fa-industry me-2"></i>{{ __('workshop_station.choose') }}</h1>
@stop

@section('content')
<div class="container-fluid">
  <p class="text-body-secondary fs-5">{{ __('workshop_station.choose_hint') }}</p>

  <div class="row g-3 mb-4">
    @foreach($resources as $resource)
      <div class="col-12 col-md-6 col-xl-3">
        <a href="{{ route('workshop.station.show', $resource) }}" class="ws-station-pick card h-100 text-decoration-none mb-0"
           @if($resource->color) style="border-left-color: {{ $resource->color }};" @endif>
          <div class="card-body">
            <div class="fs-4 fw-bold">{{ $resource->label }}</div>
            <div class="text-body-secondary">
              {{ $resource->code }}@if($resource->service) · {{ $resource->service->label }}@endif
              @if($resource->is_labor) · {{ __('workshop_station.labor') }}@endif
            </div>
          </div>
        </a>
      </div>
    @endforeach
  </div>

  <div class="text-center mb-4">
    <a href="{{ route('workshop') }}" class="btn btn-outline-secondary btn-lg">
      <i class="fas fa-arrow-left me-2"></i>{{ __('general_content.back_trans_key') }}
    </a>
  </div>
</div>
@stop

@section('css')
<style>
    .ws-station-pick { border-left: 6px solid var(--bs-primary); color: var(--bs-body-color); }
    .ws-station-pick:active { transform: scale(0.98); }
</style>
@stop

@section('js')
    <script>
        // Tablette déjà rattachée à un poste : on y retourne, sauf « Changer de poste » (?choose=1).
        (function () {
            if (new URLSearchParams(window.location.search).has('choose')) return;
            try {
                var saved = window.localStorage.getItem('ws_station_url');
                if (saved) window.location.replace(saved);
            } catch (e) { /* stockage indisponible : on choisit à chaque fois */ }
        })();
        document.addEventListener('DOMContentLoaded', function () {
            // Écran atelier en plein écran : la sidebar est masquée (public/css/wem-shell.css).
            document.body.classList.add('sidebar-hidden');
        });
    </script>
@stop
