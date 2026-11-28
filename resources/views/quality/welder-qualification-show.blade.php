@extends('adminlte::page')

@section('title', $qualification->user?->name . ' - ' . __('welding.welders'))

@section('content_header')
    <div class="d-flex flex-wrap align-items-center gap-2">
        <h1 class="mb-0">{{ $qualification->user?->name }} <small class="text-body-secondary">{{ $qualification->standard }} {{ $qualification->summary() }}</small></h1>
        @include('quality.partials.welding-state-badge', ['state' => $state['state']])
        <a href="{{ route('welding.welders') }}" class="btn btn-sm btn-outline-secondary ms-auto">
            <i class="fa-solid fa-arrow-left me-1"></i>{{ __('welding.welders') }}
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
    <form method="POST" action="{{ route('welding.qualifications.update', $qualification) }}">
      @csrf
      <fieldset @disabled(! $canManage)>
        <div class="card mb-3">
          <div class="card-body">
            <div class="row">
              <div class="mb-3 col-md-4">
                <label for="q_standard">{{ __('welding.standard') }}</label>
                <input type="text" class="form-control" name="standard" id="q_standard" maxlength="40" required value="{{ old('standard', $qualification->standard) }}">
              </div>
              <div class="mb-3 col-md-8">
                <label for="q_designation">{{ __('welding.designation') }}</label>
                <input type="text" class="form-control" name="designation" id="q_designation" maxlength="255" value="{{ old('designation', $qualification->designation) }}">
                <div class="form-text">{{ __('welding.designation_help') }}</div>
              </div>
            </div>
            <div class="row">
              <div class="mb-3 col-md-3">
                <label for="q_product_form">{{ __('welding.product_form') }}</label>
                <select class="form-select" name="product_form" id="q_product_form">
                  <option value=""></option>
                  @foreach ($options['product_forms'] as $value)
                    <option value="{{ $value }}" @selected(old('product_form', $qualification->product_form) === $value)>{{ $value }}</option>
                  @endforeach
                </select>
              </div>
            </div>
            @include('quality.partials.welding-range-fields', ['item' => $qualification, 'idp' => 'q_', 'processRequired' => true])
            <div class="row">
              <div class="mb-3 col-md-4">
                <label for="q_certificate_number">{{ __('welding.certificate_number') }}</label>
                <input type="text" class="form-control" name="certificate_number" id="q_certificate_number" maxlength="80" value="{{ old('certificate_number', $qualification->certificate_number) }}">
              </div>
              <div class="mb-3 col-md-8">
                <label for="q_examiner">{{ __('welding.examiner') }}</label>
                <input type="text" class="form-control" name="examiner" id="q_examiner" maxlength="120" value="{{ old('examiner', $qualification->examiner) }}">
              </div>
            </div>
            <div class="row">
              <div class="mb-3 col-md-4">
                <label for="q_qualified_at">{{ __('welding.qualified_at') }}</label>
                <input type="date" class="form-control @error('qualified_at') is-invalid @enderror" name="qualified_at" id="q_qualified_at" required value="{{ old('qualified_at', $qualification->qualified_at?->toDateString()) }}">
                @error('qualified_at')<span class="text-danger small">{{ $message }}</span>@enderror
              </div>
              <div class="mb-3 col-md-4">
                <label for="q_expires_at">{{ __('welding.expires_at') }}</label>
                <input type="date" class="form-control @error('expires_at') is-invalid @enderror" name="expires_at" id="q_expires_at" value="{{ old('expires_at', $qualification->expires_at?->toDateString()) }}">
                <div class="form-text">{{ __('welding.expires_at_help') }}</div>
                @error('expires_at')<span class="text-danger small">{{ $message }}</span>@enderror
              </div>
            </div>
            <div class="mb-3">
              <label for="q_comment">{{ __('welding.comment') }}</label>
              <textarea class="form-control" name="comment" id="q_comment" rows="3">{{ old('comment', $qualification->comment) }}</textarea>
            </div>
            <div class="form-check form-switch">
              <input type="hidden" name="active" value="0">
              <input type="checkbox" class="form-check-input" name="active" value="1" id="q_active" @checked($qualification->active)>
              <label class="form-check-label" for="q_active">{{ __('welding.active') }}</label>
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
            'fileableType' => 'welder-qualification',
            'fileableId' => $qualification->id,
            'fileRoles' => $fileRoles,
            'fileManagerCanEdit' => $canManage,
        ])
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="card mb-3">
      <div class="card-header"><h3 class="card-title">{{ __('welding.confirmations') }}</h3></div>
      <div class="card-body">
        <p class="small text-body-secondary">{{ __('welding.confirmations_info') }}</p>
        <p class="small mb-2">
          {{ __('welding.next_confirmation') }} : <strong>{{ $state['next_confirmation']->format('d/m/Y') }}</strong>
        </p>
        @if ($canManage && $qualification->active)
          <form method="POST" action="{{ route('welding.qualifications.confirm', $qualification) }}" class="mb-3">
            @csrf
            <div class="row g-1">
              <div class="col-5">
                <input type="date" class="form-control form-control-sm" name="confirmed_on" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required aria-label="{{ __('welding.confirmed_on') }}">
              </div>
              <div class="col-7">
                <input type="text" class="form-control form-control-sm" name="comment" maxlength="255" placeholder="{{ __('welding.comment') }}" aria-label="{{ __('welding.comment') }}">
              </div>
            </div>
            <button type="submit" class="btn btn-sm btn-teal mt-1"><i class="fa-solid fa-check me-1"></i>{{ __('welding.confirm') }}</button>
          </form>
        @endif
        @forelse ($qualification->confirmations as $confirmation)
          <div class="small border-top py-1">
            <strong>{{ $confirmation->confirmed_on?->format('d/m/Y') }}</strong>
            · {{ $confirmation->confirmedBy?->name }}
            @if ($confirmation->comment)
              <div class="text-body-secondary">{{ $confirmation->comment }}</div>
            @endif
          </div>
        @empty
          <div class="text-body-secondary small">{{ __('welding.no_confirmation') }}</div>
        @endforelse
      </div>
    </div>

    <div class="card mb-3">
      <div class="card-header"><h3 class="card-title">{{ __('welding.covered_procedures') }}</h3></div>
      <div class="card-body">
        @forelse ($procedures as $procedure)
          <div class="small mb-1">
            <a href="{{ route('welding.procedures.show', $procedure) }}">{{ $procedure->reference() }}</a> — {{ $procedure->label }}
          </div>
        @empty
          <div class="text-body-secondary small">{{ __('welding.no_covered_procedure') }}</div>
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
