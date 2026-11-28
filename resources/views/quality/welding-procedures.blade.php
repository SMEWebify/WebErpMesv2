@extends('adminlte::page')

@section('title', __('welding.procedures'))

@section('content_header')
    <h1>{{ __('welding.procedures') }}</h1>
@stop

@section('content')
  @include('include.alert-result')
  <x-InfocalloutComponent :note="__('welding.procedures_info')" />
  <div class="row">
    <div @class(['col-lg-8' => $canManage, 'col-12' => ! $canManage])>
      <div class="card mb-3">
        <div class="card-body p-0 table-responsive">
          <table class="table table-hover table-sm align-middle mb-0">
            <thead>
              <tr>
                <th>{{ __('welding.code') }}</th>
                <th>{{ __('welding.label') }}</th>
                <th>{{ __('welding.wpqr_reference') }}</th>
                <th>{{ __('welding.process') }}</th>
                <th>{{ __('welding.thickness') }}</th>
                <th>{{ __('welding.positions') }}</th>
                <th class="text-end"></th>
              </tr>
            </thead>
            <tbody>
              @forelse ($procedures as $procedure)
              <tr @class(['opacity-75' => ! $procedure->active])>
                <td class="text-nowrap">
                  <a href="{{ route('welding.procedures.show', $procedure) }}"><strong>{{ $procedure->reference() }}</strong></a>
                  @unless ($procedure->active)
                    <span class="badge text-bg-secondary">{{ __('welding.inactive') }}</span>
                  @endunless
                </td>
                <td>{{ $procedure->label }}</td>
                <td>{{ $procedure->wpqr_reference }}</td>
                <td>{{ $procedure->process }} {{ $procedure->joint_type }}</td>
                <td class="text-nowrap">
                  @if ($procedure->thickness_min !== null || $procedure->thickness_max !== null)
                    {{ $procedure->thickness_min ?? '…' }} – {{ $procedure->thickness_max ?? '…' }}
                  @endif
                </td>
                <td>{{ $procedure->positions }}</td>
                <td class="text-end small text-body-secondary text-nowrap">{{ trans_choice('welding.tasks_count', $procedure->tasks_count) }}</td>
              </tr>
              @empty
              <tr><td colspan="7" class="text-body-secondary">{{ __('general_content.no_data_trans_key') }}</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
    @if ($canManage)
    <div class="col-lg-4">
      <form method="POST" action="{{ route('welding.procedures.store') }}">
        <x-adminlte-card title="{{ __('welding.new_procedure') }}" theme="secondary">
          @csrf
          <div class="row">
            <div class="mb-3 col-8">
              <label for="code">{{ __('welding.code') }}</label>
              <input type="text" class="form-control @error('code') is-invalid @enderror" name="code" id="code" maxlength="40" required value="{{ old('code') }}" placeholder="DMOS-135-01">
              @error('code')<span class="text-danger small">{{ $message }}</span>@enderror
            </div>
            <div class="mb-3 col-4">
              <label for="revision">{{ __('welding.revision') }}</label>
              <input type="text" class="form-control" name="revision" id="revision" maxlength="10" value="{{ old('revision') }}" placeholder="A">
            </div>
          </div>
          <div class="mb-3">
            <label for="label">{{ __('welding.label') }}</label>
            <input type="text" class="form-control @error('label') is-invalid @enderror" name="label" id="label" maxlength="255" required value="{{ old('label') }}">
            @error('label')<span class="text-danger small">{{ $message }}</span>@enderror
          </div>
          <div class="row">
            <div class="mb-3 col-6">
              <label for="standard">{{ __('welding.standard') }}</label>
              <input type="text" class="form-control" name="standard" id="standard" maxlength="40" value="{{ old('standard', 'ISO 15614-1') }}">
            </div>
            <div class="mb-3 col-6">
              <label for="wpqr_reference">{{ __('welding.wpqr_reference') }}</label>
              <input type="text" class="form-control" name="wpqr_reference" id="wpqr_reference" maxlength="80" value="{{ old('wpqr_reference') }}">
            </div>
          </div>
          <div class="mb-3">
            <label for="process">{{ __('welding.process') }}</label>
            <input type="text" class="form-control" name="process" id="process" list="welding-processes-new" maxlength="20" value="{{ old('process') }}" placeholder="135">
            <datalist id="welding-processes-new">
              @foreach ($options['processes'] as $value)
                <option value="{{ $value }}"></option>
              @endforeach
            </datalist>
          </div>
          <div class="form-text mb-2">{{ __('welding.complete_on_show') }}</div>
          <x-slot name="footerSlot">
            <x-adminlte-button class="rounded-0" type="submit" label="{{ __('general_content.submit_trans_key') }}" theme="danger" icon="fas fa-lg fa-save"/>
          </x-slot>
        </x-adminlte-card>
      </form>
    </div>
    @endif
  </div>
@stop
