@extends('adminlte::page')

@section('title', __('workshop_nc.title'))

@section('content_header')
  <h1><i class="fas fa-exclamation-triangle me-2 text-danger"></i>{{ __('workshop_nc.title') }}</h1>
@stop

@section('content')
<div class="container-fluid">
  @include('include.alert-result')

  <div class="row justify-content-center">
    <div class="col-xl-8">
      <div class="card card-danger card-outline mb-3">
        <div class="card-body">
          <div class="fs-5 mb-3">
            <span class="text-body-secondary">{{ __('workshop_nc.task') }}</span>
            <strong>#{{ $task->id }} {{ $task->label }}</strong>
            @if($orderCode)
              <span class="text-body-secondary ms-3">{{ __('workshop_nc.order') }}</span> <strong>{{ $orderCode }}</strong>
            @endif
          </div>

          <form method="POST" action="{{ route('workshop.nc.store', ['task' => $task->id]) }}" enctype="multipart/form-data">
            @csrf
            <div class="row g-3">
              <div class="col-md-4">
                <label for="ws-nc-qty" class="form-label fs-5">{{ __('workshop_nc.qty') }}</label>
                <input type="number" name="qty" id="ws-nc-qty" min="1" step="1" required
                       class="form-control form-control-lg" value="{{ old('qty', 1) }}" inputmode="numeric">
              </div>
              <div class="col-md-8">
                <label for="ws-nc-failure" class="form-label fs-5">{{ __('workshop_nc.failure') }}</label>
                <select name="failure_id" id="ws-nc-failure" class="form-select form-select-lg">
                  <option value="">{{ __('workshop_nc.failure_none') }}</option>
                  @foreach($failures as $failure)
                    <option value="{{ $failure->id }}" @selected((string) old('failure_id') === (string) $failure->id)>{{ $failure->label }}</option>
                  @endforeach
                </select>
              </div>
              <div class="col-12">
                <label for="ws-nc-description" class="form-label fs-5">{{ __('workshop_nc.description') }}</label>
                <textarea name="description" id="ws-nc-description" rows="4" maxlength="5000" required
                          class="form-control form-control-lg" placeholder="{{ __('workshop_nc.description_hint') }}">{{ old('description') }}</textarea>
              </div>
              <div class="col-12">
                <label for="ws-nc-photos" class="form-label fs-5">{{ __('workshop_nc.photos') }}</label>
                <input type="file" name="photos[]" id="ws-nc-photos" class="form-control form-control-lg"
                       accept="image/jpeg,image/png,image/webp" capture="environment" multiple>
                <div class="form-text">{{ __('workshop_nc.photos_hint', ['max' => $maxPhotos]) }}</div>
              </div>
            </div>

            <div class="d-flex flex-wrap gap-3 mt-4">
              <button type="submit" class="btn btn-danger btn-lg px-5 py-3 fs-4">
                <i class="fas fa-paper-plane me-2"></i>{{ __('workshop_nc.submit') }}
              </button>
              <a href="{{ route('workshop.task.statu.id', ['id' => $task->id]) }}" class="btn btn-outline-secondary btn-lg py-3">
                {{ __('workshop_nc.cancel') }}
              </a>
            </div>
          </form>
        </div>
      </div>
    </div>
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
