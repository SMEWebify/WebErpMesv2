@extends('adminlte::page')

@section('title', __('workshop_station.title') . ' — ' . $resource->label)

@section('content_header')
  <div class="d-flex flex-wrap align-items-center gap-2">
    <h1 class="mb-0 flex-grow-1"><i class="fas fa-industry me-2"></i>{{ $resource->label }}
      @if($resource->service)<small class="text-body-secondary fs-5 ms-2">{{ $resource->service->label }}</small>@endif
    </h1>
    <a href="{{ route('workshop.station', ['choose' => 1]) }}" class="btn btn-outline-secondary btn-lg">
      <i class="fas fa-exchange-alt me-1"></i>{{ __('workshop_station.change') }}
    </a>
    <a href="{{ route('workshop') }}" class="btn btn-outline-secondary btn-lg" aria-label="{{ __('general_content.back_trans_key') }}">
      <i class="fas fa-home"></i>
    </a>
  </div>
@stop

@section('content')
<div class="container-fluid">
  @forelse($tasks as $task)
    <a href="{{ route('workshop.task.statu.id', ['id' => $task['id']]) }}"
       class="ws-station-task card mb-3 text-decoration-none @if($task['running']) ws-station-task--running @endif">
      <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <div class="flex-grow-1">
          @if($task['running'])
            <span class="badge text-bg-success fs-6 mb-1"><i class="fas fa-play me-1"></i>{{ __('workshop_station.running', ['name' => $task['running']]) }}</span>
          @elseif($loop->first || $tasks[$loop->index - 1]['running'])
            <span class="badge text-bg-primary fs-6 mb-1">{{ __('workshop_station.next') }}</span>
          @endif
          <div class="fs-4 fw-bold">{{ $task['part'] ?? $task['label'] }}</div>
          <div class="text-body-secondary fs-6">
            #{{ $task['id'] }} · {{ $task['label'] }}
            @if($task['order']) · {{ __('workshop_station.order') }} {{ $task['order'] }}@endif
            @if($task['status']) · {{ $task['status'] }}@endif
          </div>
        </div>
        <div class="text-end">
          <div class="fs-3 fw-bold">{{ $task['good'] + 0 }} / {{ $task['required'] + 0 }}</div>
          <div class="text-body-secondary">{{ __('workshop_station.good') }}</div>
        </div>
        <div class="text-end" style="min-width: 9rem;">
          @if($task['end'])
            <div class="fs-5 @if($task['late']) text-danger fw-bold @endif">
              {{ __('workshop_station.due') }} {{ $task['end']->format('d/m') }}
            </div>
            @if($task['late'])<span class="badge text-bg-danger">{{ __('workshop_station.late') }}</span>@endif
          @elseif($task['start'])
            <div class="fs-5">{{ __('workshop_station.planned') }} {{ $task['start']->format('d/m') }}</div>
          @endif
        </div>
      </div>
    </a>
  @empty
    <div class="alert alert-info fs-4">{{ __('workshop_station.empty') }}</div>
  @endforelse

  <p class="text-body-secondary small text-center mb-4">
    {{ __('workshop_station.unassigned_hint') }}<br>
    {{ __('workshop_station.refreshed', ['time' => now()->format('H:i')]) }}
  </p>
</div>
@stop

@section('css')
<style>
    .ws-station-task { color: var(--bs-body-color); border-left: 6px solid var(--bs-border-color); }
    .ws-station-task:hover { color: var(--bs-body-color); filter: brightness(0.98); }
    .ws-station-task:active { transform: scale(0.99); }
    .ws-station-task--running { border-left-color: var(--bs-success); }
</style>
@stop

@section('js')
    <script>
        // La tablette retient son poste : la tuile « Poste » y revient directement.
        try { window.localStorage.setItem('ws_station_url', @json(route('workshop.station.show', $resource))); } catch (e) {}
        // File relue chaque minute.
        setInterval(function () { window.location.reload(); }, 60000);
        document.addEventListener('DOMContentLoaded', function () {
            // Écran atelier en plein écran : la sidebar est masquée (public/css/wem-shell.css).
            document.body.classList.add('sidebar-hidden');
        });
    </script>
@stop
