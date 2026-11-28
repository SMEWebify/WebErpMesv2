@extends('adminlte::page')

@section('title', __('welding.welders'))

@section('content_header')
    <h1>{{ __('welding.welders') }}</h1>
@stop

@section('content')
  @include('include.alert-result')
  <x-InfocalloutComponent :note="__('welding.welders_info', ['months' => config('welding.confirmation_months', 6)])" />
  <div class="row">
    <div @class(['col-lg-8' => $canManage, 'col-12' => ! $canManage])>
      @forelse ($groups as $userId => $rows)
        @php($welder = $rows->first()['qualification']->user)
        <div class="card mb-3">
          <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <strong>{{ $welder->name }}</strong>
            @if ($canManage)
              <form method="POST" action="{{ route('welding.welders.stamp', $welder->id) }}" class="d-flex gap-1 ms-auto">
                @csrf
                <input type="text" class="form-control form-control-sm" style="width: 8rem;" name="welder_stamp" maxlength="20"
                       value="{{ $welder->welder_stamp }}" placeholder="{{ __('welding.stamp') }}" aria-label="{{ __('welding.stamp') }}" title="{{ __('welding.stamp_help') }}">
                <button type="submit" class="btn btn-sm btn-outline-secondary" title="{{ __('general_content.update_trans_key') }}"><i class="fa-solid fa-floppy-disk"></i></button>
              </form>
            @elseif ($welder->welder_stamp)
              <span class="ms-auto">{{ __('welding.stamp') }} <code>{{ $welder->welder_stamp }}</code></span>
            @endif
          </div>
          <div class="card-body p-0 table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead>
                <tr>
                  <th>{{ __('welding.designation') }}</th>
                  <th>{{ __('welding.certificate_number') }}</th>
                  <th>{{ __('welding.qualified_at') }}</th>
                  <th>{{ __('welding.expires_at') }}</th>
                  <th>{{ __('welding.next_confirmation') }}</th>
                  <th>{{ __('welding.state') }}</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($rows as $row)
                  @php($q = $row['qualification'])
                  <tr @class(['opacity-75' => ! $q->active])>
                    <td><a href="{{ route('welding.qualifications.show', $q) }}">{{ $q->standard }} {{ $q->summary() }}</a></td>
                    <td>{{ $q->certificate_number }}</td>
                    <td class="text-nowrap">{{ $q->qualified_at?->format('d/m/Y') }}</td>
                    <td class="text-nowrap">{{ $q->expires_at?->format('d/m/Y') }}</td>
                    <td class="text-nowrap">{{ $q->active ? $row['state']['next_confirmation']->format('d/m/Y') : '' }}</td>
                    <td>@include('quality.partials.welding-state-badge', ['state' => $row['state']['state']])</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        </div>
      @empty
        <div class="card mb-3"><div class="card-body text-body-secondary">{{ __('welding.no_qualification') }}</div></div>
      @endforelse
    </div>

    @if ($canManage)
    <div class="col-lg-4">
      <form method="POST" action="{{ route('welding.qualifications.store') }}">
        <x-adminlte-card title="{{ __('welding.new_qualification') }}" theme="secondary">
          @csrf
          <div class="mb-3">
            <label for="user_id">{{ __('welding.welder') }}</label>
            <select class="form-select @error('user_id') is-invalid @enderror" name="user_id" id="user_id" required>
              <option value=""></option>
              @foreach ($users as $user)
                <option value="{{ $user->id }}" @selected((int) old('user_id') === $user->id)>{{ $user->name }}</option>
              @endforeach
            </select>
            @error('user_id')<span class="text-danger small">{{ $message }}</span>@enderror
          </div>
          <div class="row">
            <div class="mb-3 col-6">
              <label for="standard">{{ __('welding.standard') }}</label>
              <input type="text" class="form-control" name="standard" id="standard" maxlength="40" required value="{{ old('standard', 'ISO 9606-1') }}">
            </div>
            <div class="mb-3 col-6">
              <label for="process">{{ __('welding.process') }}</label>
              <input type="text" class="form-control @error('process') is-invalid @enderror" name="process" id="process" list="welding-processes-new" maxlength="20" required value="{{ old('process') }}" placeholder="135">
              <datalist id="welding-processes-new">
                @foreach ($options['processes'] as $value)
                  <option value="{{ $value }}"></option>
                @endforeach
              </datalist>
              @error('process')<span class="text-danger small">{{ $message }}</span>@enderror
            </div>
          </div>
          <div class="row">
            <div class="mb-3 col-6">
              <label for="qualified_at">{{ __('welding.qualified_at') }}</label>
              <input type="date" class="form-control @error('qualified_at') is-invalid @enderror" name="qualified_at" id="qualified_at" required value="{{ old('qualified_at') }}">
              @error('qualified_at')<span class="text-danger small">{{ $message }}</span>@enderror
            </div>
            <div class="mb-3 col-6">
              <label for="expires_at">{{ __('welding.expires_at') }}</label>
              <input type="date" class="form-control @error('expires_at') is-invalid @enderror" name="expires_at" id="expires_at" value="{{ old('expires_at') }}">
              @error('expires_at')<span class="text-danger small">{{ $message }}</span>@enderror
            </div>
          </div>
          <div class="mb-3">
            <label for="certificate_number">{{ __('welding.certificate_number') }}</label>
            <input type="text" class="form-control" name="certificate_number" id="certificate_number" maxlength="80" value="{{ old('certificate_number') }}">
          </div>
          <div class="form-text mb-2">{{ __('welding.complete_qualification_on_show') }}</div>
          <x-slot name="footerSlot">
            <x-adminlte-button class="rounded-0" type="submit" label="{{ __('general_content.submit_trans_key') }}" theme="danger" icon="fas fa-lg fa-save"/>
          </x-slot>
        </x-adminlte-card>
      </form>
    </div>
    @endif
  </div>
@stop
