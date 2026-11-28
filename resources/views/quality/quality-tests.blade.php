@extends('adminlte::page')

@section('title', __('quality_tests.plural'))

@section('content_header')
    <h1>{{ __('quality_tests.plural') }}</h1>
@stop

@section('content')
  @include('include.alert-result')
  <x-InfocalloutComponent :note="__('quality_tests.info')" />
  <div class="row">
    <div @class(['col-lg-9' => $canEdit, 'col-12' => ! $canEdit])>
      <form method="GET" action="{{ route('quality.tests') }}" class="row g-2 mb-3">
        <div class="col-md-3">
          <select class="form-select" name="type" aria-label="{{ __('quality_tests.fields.type') }}">
            <option value="">{{ __('quality_tests.all_types') }}</option>
            @foreach ($types as $type)
              <option value="{{ $type }}" @selected($filters['type'] === $type)>{{ __('quality_tests.types.' . $type) }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-3">
          <select class="form-select" name="result" aria-label="{{ __('quality_tests.fields.result') }}">
            <option value="">{{ __('quality_tests.all_results') }}</option>
            @foreach (\App\Models\Quality\QualityTest::RESULTS as $result)
              <option value="{{ $result }}" @selected($filters['result'] === $result)>{{ __('quality_tests.results.' . $result) }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-3">
          <input type="search" class="form-control" name="search" value="{{ $filters['search'] }}" placeholder="{{ __('quality_tests.search') }}" aria-label="{{ __('quality_tests.search') }}">
        </div>
        <div class="col-md-3 d-flex gap-2 align-items-center">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="state" value="to_approve" id="state_to_approve" @checked($filters['state'] === 'to_approve')>
            <label class="form-check-label" for="state_to_approve">{{ __('quality_tests.to_approve') }}</label>
          </div>
          <button type="submit" class="btn btn-outline-secondary ms-auto"><i class="fa-solid fa-filter me-1"></i>{{ __('quality_tests.filter') }}</button>
        </div>
      </form>

      <div class="card mb-3">
        <div class="card-body p-0 table-responsive">
          <table class="table table-hover table-sm align-middle mb-0">
            <thead>
              <tr>
                <th>{{ __('quality_tests.fields.code') }}</th>
                <th>{{ __('quality_tests.fields.type') }}</th>
                <th>{{ __('quality_tests.order_line') }}</th>
                <th>{{ __('quality_tests.fields.weld_reference') }}</th>
                <th>{{ __('quality_tests.fields.performed_at') }}</th>
                <th>{{ __('quality_tests.fields.result') }}</th>
                <th>{{ __('quality_tests.fields.approved') }}</th>
              </tr>
            </thead>
            <tbody>
              @forelse ($tests as $test)
              <tr>
                <td class="text-nowrap"><a href="{{ route('quality.tests.show', $test) }}"><strong>{{ $test->code }}</strong></a></td>
                <td>{{ __('quality_tests.types.' . $test->type) }}</td>
                <td>{{ $test->orderLine?->order?->code }} · {{ $test->orderLine?->ordre }} {{ $test->orderLine?->label }}</td>
                <td>{{ $test->weld_reference ?: $test->part_reference }}</td>
                <td class="text-nowrap">{{ $test->performed_at?->format('d/m/Y') }}</td>
                <td>@include('quality.partials.quality-test-result-badge', ['result' => $test->result])</td>
                <td class="small text-nowrap">
                  @if ($test->approved_at)
                    <i class="fa-solid fa-stamp text-success me-1"></i>{{ $test->approved_at->format('d/m/Y') }} · {{ $test->approvedBy?->name }}
                  @endif
                </td>
              </tr>
              @empty
              <tr><td colspan="7" class="text-body-secondary">{{ __('general_content.no_data_trans_key') }}</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
      {{ $tests->links() }}
    </div>

    @if ($canEdit)
    <div class="col-lg-3">
      <form method="POST" action="{{ route('quality.tests.store') }}">
        <x-adminlte-card title="{{ __('quality_tests.new') }}" theme="secondary">
          @csrf
          <div class="mb-3">
            <label for="order_lines_id">{{ __('quality_tests.order_line') }}</label>
            <select class="form-select @error('order_lines_id') is-invalid @enderror" name="order_lines_id" id="order_lines_id" required>
              <option value=""></option>
              @foreach ($orderLines->groupBy(fn ($l) => $l->order?->code) as $orderCode => $lines)
                <optgroup label="{{ $orderCode }}">
                  @foreach ($lines as $line)
                    <option value="{{ $line->id }}" @selected((int) old('order_lines_id', $preselect) === $line->id)>{{ $orderCode }} · {{ $line->ordre }} {{ $line->label }}</option>
                  @endforeach
                </optgroup>
              @endforeach
            </select>
            @error('order_lines_id')<span class="text-danger small">{{ $message }}</span>@enderror
          </div>
          <div class="mb-3">
            <label for="type">{{ __('quality_tests.fields.type') }}</label>
            <select class="form-select" name="type" id="type" required>
              @foreach ($types as $type)
                <option value="{{ $type }}" @selected(old('type') === $type)>{{ __('quality_tests.types.' . $type) }}</option>
              @endforeach
            </select>
          </div>
          <div class="form-text">{{ __('quality_tests.new_help') }}</div>
          <x-slot name="footerSlot">
            <x-adminlte-button class="rounded-0" type="submit" label="{{ __('general_content.submit_trans_key') }}" theme="danger" icon="fas fa-lg fa-save"/>
          </x-slot>
        </x-adminlte-card>
      </form>
    </div>
    @endif
  </div>
@stop
