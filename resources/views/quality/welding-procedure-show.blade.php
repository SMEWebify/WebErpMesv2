@extends('adminlte::page')

@section('title', $procedure->reference() . ' - ' . __('welding.procedures'))

@section('content_header')
    <div class="d-flex flex-wrap align-items-center gap-2">
        <h1 class="mb-0">{{ $procedure->reference() }} <small class="text-body-secondary">{{ $procedure->label }}</small></h1>
        @unless ($procedure->active)
            <span class="badge text-bg-secondary">{{ __('welding.inactive') }}</span>
        @endunless
        <a href="{{ route('welding.procedures') }}" class="btn btn-sm btn-outline-secondary ms-auto">
            <i class="fa-solid fa-arrow-left me-1"></i>{{ __('welding.procedures') }}
        </a>
    </div>
@stop

@section('content')
@include('include.alert-result')
<div class="row">
  <div class="col-lg-8">
    @unless ($canManage)
      <div class="alert alert-info py-2">{{ __('welding.read_only') }}</div>
    @endunless
    <form method="POST" action="{{ route('welding.procedures.update', $procedure) }}">
      @csrf
      <fieldset @disabled(! $canManage)>
        <div class="card mb-3">
          <div class="card-body">
            <div class="row">
              <div class="mb-3 col-md-4">
                <label for="p_code">{{ __('welding.code') }}</label>
                <input type="text" class="form-control" id="p_code" value="{{ $procedure->code }}" disabled>
                <div class="form-text">{{ __('welding.code_locked') }}</div>
              </div>
              <div class="mb-3 col-md-2">
                <label for="p_revision">{{ __('welding.revision') }}</label>
                <input type="text" class="form-control" name="revision" id="p_revision" maxlength="10" value="{{ old('revision', $procedure->revision) }}">
              </div>
              <div class="mb-3 col-md-6">
                <label for="p_label">{{ __('welding.label') }}</label>
                <input type="text" class="form-control @error('label') is-invalid @enderror" name="label" id="p_label" maxlength="255" required value="{{ old('label', $procedure->label) }}">
                @error('label')<span class="text-danger small">{{ $message }}</span>@enderror
              </div>
            </div>
            <div class="row">
              <div class="mb-3 col-md-6">
                <label for="p_standard">{{ __('welding.standard') }}</label>
                <input type="text" class="form-control" name="standard" id="p_standard" maxlength="40" value="{{ old('standard', $procedure->standard) }}">
              </div>
              <div class="mb-3 col-md-6">
                <label for="p_wpqr">{{ __('welding.wpqr_reference') }}</label>
                <input type="text" class="form-control" name="wpqr_reference" id="p_wpqr" maxlength="80" value="{{ old('wpqr_reference', $procedure->wpqr_reference) }}">
              </div>
            </div>
            @include('quality.partials.welding-range-fields', ['item' => $procedure, 'idp' => 'p_', 'processRequired' => false])
            <div class="mb-3">
              <label for="p_comment">{{ __('welding.comment') }}</label>
              <textarea class="form-control" name="comment" id="p_comment" rows="3">{{ old('comment', $procedure->comment) }}</textarea>
            </div>
            <div class="form-check form-switch">
              <input type="hidden" name="active" value="0">
              <input type="checkbox" class="form-check-input" name="active" value="1" id="p_active" @checked($procedure->active)>
              <label class="form-check-label" for="p_active">{{ __('welding.active') }}</label>
            </div>
          </div>
          @if ($canManage)
          <div class="card-footer">
            <x-adminlte-button class="rounded-0" type="submit" label="{{ __('general_content.update_trans_key') }}" theme="info" icon="fas fa-lg fa-save"/>
          </div>
          @endif
        </div>
      </fieldset>
    </form>

    <div class="card card-outline card-secondary mb-3">
      <div class="card-header"><h3 class="card-title">{{ __('welding.documents') }}</h3></div>
      <div class="card-body">
        @include('include.file-manager-mount', [
            'fileableType' => 'welding-procedure',
            'fileableId' => $procedure->id,
            'fileRoles' => $fileRoles,
            'fileManagerCanEdit' => $canManage,
        ])
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="card mb-3">
      <div class="card-header"><h3 class="card-title">{{ __('welding.qualified_welders') }}</h3></div>
      <div class="card-body">
        <p class="small text-body-secondary">{{ __('welding.qualified_welders_info') }}</p>
        @forelse ($welders as $row)
          <div class="d-flex align-items-center gap-2 mb-1">
            <a href="{{ route('welding.qualifications.show', $row['qualification']) }}">{{ $row['qualification']->user->name }}</a>
            @if ($row['qualification']->user->welder_stamp)
              <code>{{ $row['qualification']->user->welder_stamp }}</code>
            @endif
            <span class="ms-auto">@include('quality.partials.welding-state-badge', ['state' => $row['state']['state']])</span>
          </div>
        @empty
          <div class="text-body-secondary small">{{ __('welding.no_qualified_welder') }}</div>
        @endforelse
      </div>
    </div>

    <div class="card mb-3">
      <div class="card-header"><h3 class="card-title">{{ __('welding.recent_tasks') }}</h3></div>
      <div class="card-body">
        @forelse ($openTasks as $task)
          <div class="small mb-1">
            {{ $task->OrderLines?->order?->code }} · {{ $task->ordre }} {{ $task->label }}
          </div>
        @empty
          <div class="text-body-secondary small">{{ __('general_content.no_data_trans_key') }}</div>
        @endforelse
      </div>
    </div>
  </div>
</div>
@stop

@section('css')
@viteReactRefresh
@vite(['resources/sass/app.scss', 'resources/js/app.js'])
@stop
