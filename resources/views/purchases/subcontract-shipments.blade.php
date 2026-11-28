@extends('adminlte::page')

@section('title', __('subcontracting.plural'))

@section('content_header')
    <h1>{{ __('subcontracting.plural') }}</h1>
@stop

@section('content')
  @include('include.alert-result')
  <x-InfocalloutComponent :note="__('subcontracting.info')" />
  <div class="row">
    <div class="col-lg-9">
      <form method="GET" action="{{ route('purchases.subcontracting') }}" class="row g-2 mb-3">
        <div class="col-md-5">
          <select class="form-select" name="companies_id" aria-label="{{ __('subcontracting.fields.supplier') }}">
            <option value="">{{ __('subcontracting.all_suppliers') }}</option>
            @foreach ($suppliers as $supplier)
              <option value="{{ $supplier->id }}" @selected($filters['companies_id'] === $supplier->id)>{{ $supplier->code }} - {{ $supplier->label }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-4">
          <select class="form-select" name="statu" aria-label="{{ __('subcontracting.fields.statu') }}">
            <option value="">{{ __('subcontracting.all_statuses') }}</option>
            @foreach ([1, 2, 3] as $statu)
              <option value="{{ $statu }}" @selected($filters['statu'] === $statu)>{{ __('subcontracting.statuses.' . $statu) }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-3">
          <button type="submit" class="btn btn-outline-secondary"><i class="fa-solid fa-filter me-1"></i>{{ __('subcontracting.filter') }}</button>
        </div>
      </form>

      <div class="card mb-3">
        <div class="card-header"><h3 class="card-title"><i class="fa-solid fa-truck-arrow-right me-1"></i>{{ __('subcontracting.outstanding.title') }}</h3></div>
        <div class="card-body p-0 table-responsive">
          <table class="table table-hover table-sm align-middle mb-0">
            <thead>
              <tr>
                <th>{{ __('subcontracting.fields.supplier') }}</th>
                <th>{{ __('subcontracting.fields.order') }}</th>
                <th>{{ __('subcontracting.fields.of') }}</th>
                <th>{{ __('subcontracting.fields.task') }}</th>
                <th class="text-end">{{ __('subcontracting.outstanding.sent') }}</th>
                <th class="text-end">{{ __('subcontracting.outstanding.returned') }}</th>
                <th class="text-end">{{ __('subcontracting.outstanding.at_supplier') }}</th>
                <th>{{ __('subcontracting.outstanding.since') }}</th>
                <th>{{ __('subcontracting.fields.planned_return_date') }}</th>
              </tr>
            </thead>
            <tbody>
              @forelse ($outstanding as $row)
              <tr>
                <td>{{ $row['supplier'] }}</td>
                <td class="text-nowrap">
                  @if ($row['orders_id'])
                    <a href="{{ route('orders.show', ['id' => $row['orders_id']]) }}">{{ $row['order_code'] }}</a>
                  @endif
                  <div class="small text-body-secondary">{{ $row['order_line'] }}</div>
                </td>
                <td class="text-nowrap">{{ $row['of_code'] }}</td>
                <td><a href="{{ route('production.task.statu.id', ['id' => $row['task_id']]) }}">{{ $row['task_label'] }}</a></td>
                <td class="text-end">{{ $row['sent'] }}</td>
                <td class="text-end">{{ $row['returned'] }}</td>
                <td class="text-end"><strong>{{ $row['at_supplier'] }}</strong></td>
                <td class="text-nowrap">{{ $row['first_shipped_at']?->format('d/m/Y') }}</td>
                <td class="text-nowrap">
                  @if ($row['planned_return_date'])
                    <span @class(['badge text-bg-danger' => $row['late']])>{{ $row['planned_return_date']->format('d/m/Y') }}</span>
                    @if ($row['late'])<span class="visually-hidden">{{ __('subcontracting.outstanding.late') }}</span>@endif
                  @endif
                </td>
              </tr>
              @empty
              <tr><td colspan="9" class="text-body-secondary">{{ __('subcontracting.outstanding.empty') }}</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>

      <div class="card mb-3">
        <div class="card-header"><h3 class="card-title">{{ __('subcontracting.plural') }}</h3></div>
        <div class="card-body p-0 table-responsive">
          <table class="table table-hover table-sm align-middle mb-0">
            <thead>
              <tr>
                <th>{{ __('subcontracting.fields.code') }}</th>
                <th>{{ __('subcontracting.fields.supplier') }}</th>
                <th>{{ __('subcontracting.fields.statu') }}</th>
                <th>{{ __('subcontracting.fields.shipped_at') }}</th>
                <th>{{ __('subcontracting.fields.planned_return_date') }}</th>
                <th class="text-end">{{ __('subcontracting.fields.lines') }}</th>
                <th class="text-end">{{ __('subcontracting.fields.qty') }}</th>
                <th class="text-end">{{ __('subcontracting.fields.weight_kg') }}</th>
              </tr>
            </thead>
            <tbody>
              @forelse ($shipments as $shipment)
              <tr>
                <td class="text-nowrap"><a href="{{ route('purchases.subcontracting.show', $shipment) }}"><strong>{{ $shipment->code }}</strong></a></td>
                <td>{{ $shipment->companie?->label }}</td>
                <td>@include('purchases.partials.subcontract-shipment-badge', ['statu' => $shipment->statu])</td>
                <td class="text-nowrap">{{ $shipment->shipped_at?->format('d/m/Y') }}</td>
                <td class="text-nowrap">{{ $shipment->planned_return_date?->format('d/m/Y') }}</td>
                <td class="text-end">{{ $shipment->lines_count }}</td>
                <td class="text-end">{{ (int) $shipment->lines_sum_qty }}</td>
                <td class="text-end">{{ $shipment->lines_sum_weight_kg !== null ? number_format((float) $shipment->lines_sum_weight_kg, 3, ',', ' ') : '' }}</td>
              </tr>
              @empty
              <tr><td colspan="8" class="text-body-secondary">{{ __('general_content.no_data_trans_key') }}</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
      {{ $shipments->links() }}
    </div>

    <div class="col-lg-3">
      <form method="POST" action="{{ route('purchases.subcontracting.store') }}">
        <x-adminlte-card title="{{ __('subcontracting.new') }}" theme="secondary">
          @csrf
          @if ($toShip->isEmpty())
            <p class="text-body-secondary mb-0">{{ __('subcontracting.nothing_to_ship_any') }}</p>
          @else
          <div class="mb-3">
            <label for="companies_id">{{ __('subcontracting.fields.supplier') }}</label>
            <select class="form-select @error('companies_id') is-invalid @enderror" name="companies_id" id="companies_id" required>
              <option value=""></option>
              @foreach ($shipSuppliers as $supplier)
                <option value="{{ $supplier->id }}" @selected((int) old('companies_id', $filters['companies_id']) === $supplier->id)>{{ $supplier->code }} - {{ $supplier->label }} ({{ trans_choice('subcontracting.operations_count', $toShip[$supplier->id], ['count' => $toShip[$supplier->id]]) }})</option>
              @endforeach
            </select>
            @error('companies_id')<span class="text-danger small">{{ $message }}</span>@enderror
          </div>
          @endif
          <div class="form-text">{{ __('subcontracting.new_help') }}</div>
          @if ($toShip->isNotEmpty())
          <x-slot name="footerSlot">
            <x-adminlte-button class="rounded-0" type="submit" label="{{ __('subcontracting.create') }}" theme="danger" icon="fas fa-lg fa-save"/>
          </x-slot>
          @endif
        </x-adminlte-card>
      </form>
    </div>
  </div>
@stop
