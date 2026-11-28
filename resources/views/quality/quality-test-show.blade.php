@extends('adminlte::page')

@php($f = fn (string $key) => __('quality_tests.fields.' . $key))
@php($v = fn (string $field) => old($field, $test->{$field}))

@section('title', $test->code . ' - ' . __('quality_tests.plural'))

@section('content_header')
    <div class="d-flex flex-wrap align-items-center gap-2">
        <h1 class="mb-0">{{ $test->code }} <small class="text-body-secondary">{{ __('quality_tests.types.' . $test->type) }}</small></h1>
        @include('quality.partials.quality-test-result-badge', ['result' => $test->result])
        <a href="{{ route('quality.tests') }}" class="btn btn-sm btn-outline-secondary ms-auto">
            <i class="fa-solid fa-arrow-left me-1"></i>{{ __('quality_tests.plural') }}
        </a>
    </div>
@stop

@section('content')
@include('include.alert-result')
<div class="row">
  <div class="col-lg-8">
    @if ($test->isApproved())
      <div class="alert alert-success py-2">
        <i class="fa-solid fa-stamp me-1"></i>
        {{ __('quality_tests.approved_banner', ['date' => $test->approved_at->format('d/m/Y H:i'), 'user' => $test->approvedBy?->name]) }}
      </div>
    @elseif (! $canEdit)
      <div class="alert alert-info py-2">{{ __('quality_tests.read_only') }}</div>
    @endif
    @foreach ($warnings as $warning)
      <div class="alert alert-warning py-2"><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ $warning }}</div>
    @endforeach

    <form method="POST" action="{{ route('quality.tests.update', $test) }}">
      @csrf
      <fieldset @disabled(! $canEdit)>
        <div class="card mb-3">
          <div class="card-header"><h3 class="card-title">{{ __('quality_tests.sections.object') }}</h3></div>
          <div class="card-body">
            <div class="row">
              <div class="mb-3 col-md-4">
                <label for="t_type">{{ $f('type') }}</label>
                <select class="form-select" name="type" id="t_type" required>
                  @foreach ($types as $type)
                    <option value="{{ $type }}" @selected($v('type') === $type)>{{ __('quality_tests.types.' . $type) }}</option>
                  @endforeach
                </select>
              </div>
              <div class="mb-3 col-md-8">
                <label>{{ __('quality_tests.order_line') }}</label>
                <div class="form-control-plaintext">
                  <a href="{{ route('orders.show', ['id' => $test->orderLine?->orders_id]) }}">{{ $test->orderLine?->order?->code }}</a>
                  · {{ $test->orderLine?->ordre }} {{ $test->orderLine?->label }}
                </div>
              </div>
            </div>
            <div class="row">
              <div class="mb-3 col-md-4">
                <label for="t_task">{{ $f('task') }}</label>
                <select class="form-select" name="task_id" id="t_task">
                  <option value=""></option>
                  @foreach ($tasks as $task)
                    <option value="{{ $task->id }}" @selected((int) $v('task_id') === $task->id)>{{ $task->ordre }} {{ $task->label }}</option>
                  @endforeach
                </select>
              </div>
              <div class="mb-3 col-md-4">
                <label for="t_part">{{ $f('part_reference') }}</label>
                <input type="text" class="form-control" name="part_reference" id="t_part" maxlength="80" value="{{ $v('part_reference') }}">
              </div>
              <div class="mb-3 col-md-4">
                <label for="t_weld">{{ $f('weld_reference') }}</label>
                <input type="text" class="form-control" name="weld_reference" id="t_weld" maxlength="80" value="{{ $v('weld_reference') }}" placeholder="S12">
              </div>
            </div>
            <div class="row">
              <div class="mb-3 col-md-4">
                <label for="t_welder">{{ $f('welder') }}</label>
                <select class="form-select" name="welder_user_id" id="t_welder">
                  <option value=""></option>
                  @foreach ($users as $user)
                    <option value="{{ $user->id }}" @selected((int) $v('welder_user_id') === $user->id)>{{ $user->name }}{{ $user->welder_stamp ? ' (' . $user->welder_stamp . ')' : '' }}</option>
                  @endforeach
                </select>
              </div>
            </div>
          </div>
        </div>

        <div class="card mb-3">
          <div class="card-header"><h3 class="card-title">{{ __('quality_tests.sections.method') }}</h3></div>
          <div class="card-body">
            <div class="row">
              <div class="mb-3 col-md-6">
                <label for="t_standard">{{ $f('standard') }}</label>
                <input type="text" class="form-control" name="standard" id="t_standard" maxlength="120" value="{{ $v('standard') }}">
              </div>
              <div class="mb-3 col-md-6">
                <label for="t_extent">{{ $f('extent') }}</label>
                <input type="text" class="form-control" name="extent" id="t_extent" maxlength="80" value="{{ $v('extent') }}" placeholder="100 %">
              </div>
            </div>
            <div class="mb-3">
              <label for="t_criteria">{{ $f('acceptance_criteria') }}</label>
              <textarea class="form-control" name="acceptance_criteria" id="t_criteria" rows="2">{{ $v('acceptance_criteria') }}</textarea>
            </div>
            @if ($test->isPressureTest())
              <h6 class="mt-2">{{ __('quality_tests.sections.pressure') }}</h6>
              <div class="row">
                <div class="mb-3 col-md-3">
                  <label for="t_ps">{{ $f('design_pressure') }}</label>
                  <input type="number" step="0.001" min="0" class="form-control" name="design_pressure" id="t_ps" value="{{ $v('design_pressure') }}">
                </div>
                <div class="mb-3 col-md-3">
                  <label for="t_pt">{{ $f('test_pressure') }}</label>
                  <input type="number" step="0.001" min="0" class="form-control" name="test_pressure" id="t_pt" value="{{ $v('test_pressure') }}">
                </div>
                <div class="mb-3 col-md-2">
                  <label for="t_unit">{{ $f('pressure_unit') }}</label>
                  <select class="form-select" name="pressure_unit" id="t_unit">
                    <option value=""></option>
                    @foreach (config('quality_tests.pressure_units', []) as $unit)
                      <option value="{{ $unit }}" @selected($v('pressure_unit') === $unit)>{{ $unit }}</option>
                    @endforeach
                  </select>
                </div>
                <div class="mb-3 col-md-2">
                  <label for="t_hold">{{ $f('hold_minutes') }}</label>
                  <input type="number" min="0" class="form-control" name="hold_minutes" id="t_hold" value="{{ $v('hold_minutes') }}">
                </div>
                <div class="mb-3 col-md-2">
                  <label for="t_temp">{{ $f('temperature') }}</label>
                  <input type="number" step="0.1" class="form-control" name="temperature" id="t_temp" value="{{ $v('temperature') }}">
                </div>
              </div>
              <div class="mb-3 col-md-6 px-0">
                <label for="t_medium">{{ $f('test_medium') }}</label>
                <input type="text" class="form-control" name="test_medium" id="t_medium" maxlength="60" value="{{ $v('test_medium') }}">
              </div>
            @else
              <div class="mb-3">
                <label for="t_technique">{{ $f('technique') }}</label>
                <input type="text" class="form-control" name="technique" id="t_technique" maxlength="120" value="{{ $v('technique') }}">
              </div>
            @endif
          </div>
        </div>

        <div class="card mb-3">
          <div class="card-header"><h3 class="card-title">{{ __('quality_tests.sections.operator') }}</h3></div>
          <div class="card-body">
            <div class="row">
              <div class="mb-3 col-md-4">
                <label for="t_operator">{{ $f('operator_user') }}</label>
                <select class="form-select" name="operator_user_id" id="t_operator">
                  <option value=""></option>
                  @foreach ($users as $user)
                    <option value="{{ $user->id }}" @selected((int) $v('operator_user_id') === $user->id)>{{ $user->name }}</option>
                  @endforeach
                </select>
              </div>
              <div class="mb-3 col-md-4">
                <label for="t_operator_name">{{ $f('operator_name') }}</label>
                <input type="text" class="form-control" name="operator_name" id="t_operator_name" maxlength="120" value="{{ $v('operator_name') }}">
              </div>
              <div class="mb-3 col-md-4">
                <label for="t_cert">{{ $f('operator_certification') }}</label>
                <input type="text" class="form-control" name="operator_certification" id="t_cert" maxlength="120" value="{{ $v('operator_certification') }}">
              </div>
            </div>
            <div class="row">
              <div class="mb-3 col-md-6">
                <label for="t_device">{{ $f('device') }}</label>
                <select class="form-select" name="quality_control_device_id" id="t_device">
                  <option value=""></option>
                  @foreach ($devices as $device)
                    <option value="{{ $device->id }}" @selected((int) $v('quality_control_device_id') === $device->id)>
                      {{ $device->code }} {{ $device->label }}{{ $device->calibration_due_at ? ' — ' . __('quality_tests.fields.device_due', ['date' => \Illuminate\Support\Carbon::parse($device->calibration_due_at)->format('d/m/Y')]) : '' }}
                    </option>
                  @endforeach
                </select>
              </div>
              <div class="mb-3 col-md-6">
                <label for="t_witness">{{ $f('witness') }}</label>
                <input type="text" class="form-control" name="witness" id="t_witness" maxlength="160" value="{{ $v('witness') }}">
              </div>
            </div>
          </div>
        </div>

        <div class="card mb-3">
          <div class="card-header"><h3 class="card-title">{{ __('quality_tests.sections.result') }}</h3></div>
          <div class="card-body">
            <div class="row">
              <div class="mb-3 col-md-4">
                <label for="t_date">{{ $f('performed_at') }}</label>
                <input type="datetime-local" class="form-control" name="performed_at" id="t_date" value="{{ old('performed_at', $test->performed_at?->format('Y-m-d\TH:i')) }}">
              </div>
              <div class="mb-3 col-md-4">
                <label for="t_result">{{ $f('result') }}</label>
                <select class="form-select" name="result" id="t_result" required>
                  @foreach (\App\Models\Quality\QualityTest::RESULTS as $result)
                    <option value="{{ $result }}" @selected($v('result') === $result)>{{ __('quality_tests.results.' . $result) }}</option>
                  @endforeach
                </select>
              </div>
            </div>
            <div class="mb-3">
              <label for="t_findings">{{ $f('findings') }}</label>
              <textarea class="form-control" name="findings" id="t_findings" rows="3">{{ $v('findings') }}</textarea>
            </div>
            <div class="mb-3">
              <label for="t_comment">{{ $f('comment') }}</label>
              <textarea class="form-control" name="comment" id="t_comment" rows="2">{{ $v('comment') }}</textarea>
            </div>
          </div>
          @if ($canEdit)
          <div class="card-footer">
            <x-adminlte-button class="rounded-0" type="submit" label="{{ __('quality_tests.save') }}" theme="info" icon="fas fa-lg fa-save"/>
          </div>
          @endif
        </div>
      </fieldset>
    </form>

    <div class="card card-outline card-secondary mb-3">
      <div class="card-header"><h3 class="card-title">{{ __('quality_tests.documents') }}</h3></div>
      <div class="card-body">
        @include('include.file-manager-mount', [
            'fileableType' => 'quality-test',
            'fileableId' => $test->id,
            'fileRoles' => $fileRoles,
            'fileManagerCanEdit' => $canEdit,
        ])
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="card mb-3">
      <div class="card-header"><h3 class="card-title">{{ $f('approved') }}</h3></div>
      <div class="card-body">
        <p class="small mb-1">{{ $f('created_by') }} : {{ $test->createdBy?->name }} · {{ $test->created_at?->format('d/m/Y') }}</p>
        @if ($test->isApproved())
          <p class="small mb-1"><i class="fa-solid fa-stamp text-success me-1"></i>{{ $test->approvedBy?->name }} · {{ $test->approved_at->format('d/m/Y H:i') }}</p>
          @if ($test->reportFile)
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('files.raw', ['file' => $test->reportFile->id]) }}" target="_blank" rel="noopener">
              <i class="fa-solid fa-file-pdf me-1"></i>{{ __('quality_tests.report') }}
            </a>
          @endif
        @elseif ($canApprove)
          @if ($missing !== [])
            <p class="small text-body-secondary">{{ __('quality_tests.approve_missing', ['fields' => implode(', ', array_map(fn ($m) => $f($m), $missing))]) }}</p>
          @endif
          <form method="POST" action="{{ route('quality.tests.approve', $test) }}" onsubmit="return confirm(@js(__('quality_tests.approve_confirm')))">
            @csrf
            <button type="submit" class="btn btn-sm btn-teal" @disabled($missing !== [])><i class="fa-solid fa-stamp me-1"></i>{{ __('quality_tests.approve') }}</button>
          </form>
        @endif
      </div>
    </div>

    @if ($test->result === \App\Models\Quality\QualityTest::RESULT_REJECTED || $test->nonConformity)
    <div class="card mb-3">
      <div class="card-header"><h3 class="card-title">{{ __('quality_tests.nc_linked') }}</h3></div>
      <div class="card-body">
        @if ($test->nonConformity)
          <i class="fa-solid fa-triangle-exclamation text-danger me-1"></i><strong>{{ $test->nonConformity->code }}</strong>
        @elseif ($canNc)
          <form method="POST" action="{{ route('quality.tests.nc', $test) }}">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ __('quality_tests.declare_nc') }}</button>
          </form>
        @endif
      </div>
    </div>
    @endif
  </div>
</div>
@stop

@section('css')
@viteReactRefresh
@vite(['resources/sass/app.scss', 'resources/js/app.js'])
@stop
