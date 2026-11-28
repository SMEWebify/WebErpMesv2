@extends('adminlte::page')

@php($f = fn (string $key) => __('subcontracting.fields.' . $key))
@php($v = fn (string $field) => old($field, $shipment->{$field}))
@php($kg = fn ($w) => $w === null ? '' : rtrim(rtrim(number_format((float) $w, 3, ',', ' '), '0'), ','))

@section('title', $shipment->code . ' - ' . __('subcontracting.plural'))

@section('content_header')
    <div class="d-flex flex-wrap align-items-center gap-2">
        <h1 class="mb-0">{{ $shipment->code }} <small class="text-body-secondary">{{ $shipment->companie?->label }}</small></h1>
        @include('purchases.partials.subcontract-shipment-badge', ['statu' => $shipment->statu])
        <a href="{{ route('purchases.subcontracting.pdf', $shipment) }}" class="btn btn-sm btn-outline-secondary ms-auto" target="_blank" rel="noopener">
            <i class="fa-solid fa-file-pdf me-1"></i>{{ __('subcontracting.pdf') }}
        </a>
        <a href="{{ route('purchases.subcontracting') }}" class="btn btn-sm btn-outline-secondary">
            <i class="fa-solid fa-arrow-left me-1"></i>{{ __('subcontracting.back') }}
        </a>
    </div>
@stop

@section('content')
@include('include.alert-result')
<div class="row">
  <div class="col-lg-8">
    @if ($shipment->isShipped())
      <div class="alert alert-success py-2">
        <i class="fa-solid fa-truck me-1"></i>{{ __('subcontracting.shipped_banner', ['date' => $shipment->shipped_at?->format('d/m/Y H:i'), 'user' => $shipment->shippedBy?->name]) }}
        <div class="small">{{ __('subcontracting.read_only') }}</div>
      </div>
    @elseif ($shipment->isCancelled())
      <div class="alert alert-secondary py-2">
        <i class="fa-solid fa-ban me-1"></i>{{ __('subcontracting.cancelled_banner', ['date' => $shipment->cancelled_at?->format('d/m/Y H:i'), 'user' => $shipment->cancelledBy?->name, 'reason' => $shipment->cancel_reason]) }}
      </div>
    @endif

    <div class="card mb-3">
      <div class="card-header"><h3 class="card-title">{{ $f('lines') }}</h3></div>
      <div class="card-body p-0 table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead>
            <tr>
              <th>{{ $f('order') }}</th>
              <th>{{ $f('task') }}</th>
              <th>{{ $f('purchase') }}</th>
              <th style="width: 8rem">{{ $f('qty') }}</th>
              <th style="width: 9rem">{{ $f('weight_kg') }}</th>
              <th>{{ $f('line_comment') }}</th>
              @if ($shipment->isDraft())<th></th>@endif
            </tr>
          </thead>
          <tbody>
            @forelse ($shipment->lines as $line)
              @php($orderLine = $line->task?->OrderLines)
              <tr>
                <td class="text-nowrap">
                  @if ($orderLine)
                    <a href="{{ route('orders.show', ['id' => $orderLine->orders_id]) }}">{{ $orderLine->order?->code }}</a>
                    <div class="small text-body-secondary">OF{{ $orderLine->id }} · {{ $orderLine->ordre }} {{ $orderLine->label }}</div>
                  @endif
                </td>
                <td>
                  @if ($line->task)
                    <a href="{{ route('production.task.statu.id', ['id' => $line->task->id]) }}">{{ $line->task->ordre }} {{ $line->task->label }}</a>
                    <div class="small text-body-secondary">{{ $line->task->status?->title }}</div>
                  @endif
                </td>
                <td class="text-nowrap">
                  @if ($line->purchaseLine?->purchase)
                    <a href="{{ route('purchases.show', ['id' => $line->purchaseLine->purchases_id]) }}">{{ $line->purchaseLine->purchase->code }}</a>
                  @endif
                </td>
                @if ($shipment->isDraft())
                  <td><input type="number" class="form-control form-control-sm" name="qty" min="1" step="1" value="{{ $line->qty }}" form="line-{{ $line->id }}" required aria-label="{{ $f('qty') }}"></td>
                  <td><input type="number" class="form-control form-control-sm" name="weight_kg" min="0" step="0.001" value="{{ $line->weight_kg }}" form="line-{{ $line->id }}" aria-label="{{ $f('weight_kg') }}"></td>
                  <td><input type="text" class="form-control form-control-sm" name="comment" maxlength="255" value="{{ $line->comment }}" form="line-{{ $line->id }}" aria-label="{{ $f('line_comment') }}"></td>
                  <td class="text-nowrap">
                    <button type="submit" class="btn btn-sm btn-outline-primary" form="line-{{ $line->id }}" title="{{ __('general_content.submit_trans_key') }}"><i class="fa-solid fa-floppy-disk"></i></button>
                    <button type="submit" class="btn btn-sm btn-outline-danger" form="line-delete-{{ $line->id }}" title="{{ __('subcontracting.delete') }}"><i class="fa-solid fa-xmark"></i></button>
                  </td>
                @else
                  <td>{{ $line->qty }}</td>
                  <td>{{ $kg($line->weight_kg) }}</td>
                  <td>{{ $line->comment }}</td>
                @endif
              </tr>
            @empty
              <tr><td colspan="7" class="text-body-secondary">{{ __('general_content.no_data_trans_key') }}</td></tr>
            @endforelse
          </tbody>
          @if ($shipment->lines->isNotEmpty())
          <tfoot>
            <tr class="fw-bold">
              <td colspan="3" class="text-end">{{ __('subcontracting.totals') }}</td>
              <td>{{ $shipment->lines->sum('qty') }}</td>
              <td>{{ $kg($shipment->lines->whereNotNull('weight_kg')->isEmpty() ? null : $shipment->lines->sum('weight_kg')) }}</td>
              <td colspan="2"></td>
            </tr>
          </tfoot>
          @endif
        </table>
        @if ($shipment->isDraft())
          @foreach ($shipment->lines as $line)
            <form method="POST" id="line-{{ $line->id }}" action="{{ route('purchases.subcontracting.lines.update', [$shipment, $line]) }}">@csrf</form>
            <form method="POST" id="line-delete-{{ $line->id }}" action="{{ route('purchases.subcontracting.lines.destroy', [$shipment, $line]) }}">@csrf @method('DELETE')</form>
          @endforeach
        @endif
      </div>
    </div>

    @if ($shipment->isDraft())
    <div class="card mb-3">
      <div class="card-header"><h3 class="card-title">{{ __('subcontracting.add_line') }}</h3></div>
      <div class="card-body">
        @if ($candidates->isEmpty())
          <p class="text-body-secondary mb-0">{{ __('subcontracting.no_candidate') }}</p>
        @else
          <form method="POST" action="{{ route('purchases.subcontracting.lines.store', $shipment) }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-6">
              <label for="purchase_line_id">{{ $f('task') }}</label>
              <select class="form-select" name="purchase_line_id" id="purchase_line_id" required>
                @foreach ($candidates as $c)
                  <option value="{{ $c['purchase_line_id'] }}" data-remaining="{{ $c['remaining'] }}" @selected((int) old('purchase_line_id') === $c['purchase_line_id'])>
                    {{ $c['purchase_code'] }} · {{ $c['order_code'] }} {{ $c['of_code'] }} · {{ $c['task_label'] }} ({{ __('subcontracting.remaining', ['qty' => $c['remaining']]) }})
                  </option>
                @endforeach
              </select>
            </div>
            <div class="col-md-2">
              <label for="add_qty">{{ $f('qty') }}</label>
              <input type="number" class="form-control" name="qty" id="add_qty" min="1" step="1" value="{{ old('qty', $candidates->first()['remaining']) }}" required>
            </div>
            <div class="col-md-2">
              <label for="add_weight">{{ $f('weight_kg') }}</label>
              <input type="number" class="form-control" name="weight_kg" id="add_weight" min="0" step="0.001" value="{{ old('weight_kg') }}" title="{{ __('subcontracting.weight_hint') }}">
            </div>
            <div class="col-md-2">
              <button type="submit" class="btn btn-outline-primary w-100"><i class="fa-solid fa-plus me-1"></i>{{ __('subcontracting.add_line') }}</button>
            </div>
            <div class="col-12">
              <input type="text" class="form-control" name="comment" maxlength="255" value="{{ old('comment') }}" placeholder="{{ $f('line_comment') }}" aria-label="{{ $f('line_comment') }}">
              <div class="form-text">{{ __('subcontracting.weight_hint') }}</div>
            </div>
          </form>
        @endif
      </div>
    </div>
    @endif

    <div class="card card-outline card-secondary mb-3">
      <div class="card-header"><h3 class="card-title">{{ __('subcontracting.documents') }}</h3></div>
      <div class="card-body">
        @include('include.file-manager-mount', [
            'fileableType' => 'subcontract-shipment',
            'fileableId' => $shipment->id,
            'fileRoles' => $fileRoles,
            'fileManagerCanEdit' => ! $shipment->isCancelled(),
        ])
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <form method="POST" action="{{ route('purchases.subcontracting.update', $shipment) }}">
      @csrf
      <fieldset @disabled($shipment->isCancelled())>
        <div class="card mb-3">
          <div class="card-body">
            <div class="mb-3">
              <label for="s_address">{{ $f('address') }}</label>
              <select class="form-select" name="companies_addresses_id" id="s_address">
                <option value=""></option>
                @foreach ($addresses as $address)
                  <option value="{{ $address->id }}" @selected((int) $v('companies_addresses_id') === $address->id)>{{ $address->label }} - {{ $address->adress }} {{ $address->zipcode }} {{ $address->city }}</option>
                @endforeach
              </select>
            </div>
            <div class="mb-3">
              <label for="s_contact">{{ $f('contact') }}</label>
              <select class="form-select" name="companies_contacts_id" id="s_contact">
                <option value=""></option>
                @foreach ($contacts as $contact)
                  <option value="{{ $contact->id }}" @selected((int) $v('companies_contacts_id') === $contact->id)>{{ trim($contact->first_name . ' ' . $contact->name) }}</option>
                @endforeach
              </select>
            </div>
            <div class="row">
              <div class="mb-3 col-6">
                <label for="s_return">{{ $f('planned_return_date') }}</label>
                <input type="date" class="form-control" name="planned_return_date" id="s_return" value="{{ old('planned_return_date', $shipment->planned_return_date?->format('Y-m-d')) }}">
              </div>
              <div class="mb-3 col-6">
                <label for="s_packages">{{ $f('packages_count') }}</label>
                <input type="number" class="form-control" name="packages_count" id="s_packages" min="0" step="1" value="{{ $v('packages_count') }}">
              </div>
            </div>
            <div class="row">
              <div class="mb-3 col-6">
                <label for="s_carrier">{{ $f('carrier') }}</label>
                <input type="text" class="form-control" name="carrier" id="s_carrier" maxlength="100" value="{{ $v('carrier') }}">
              </div>
              <div class="mb-3 col-6">
                <label for="s_tracking">{{ $f('tracking_number') }}</label>
                <input type="text" class="form-control" name="tracking_number" id="s_tracking" maxlength="100" value="{{ $v('tracking_number') }}">
              </div>
            </div>
            <div class="mb-3">
              <label for="s_comment">{{ $f('comment') }}</label>
              <textarea class="form-control" name="comment" id="s_comment" rows="3" maxlength="5000">{{ $v('comment') }}</textarea>
            </div>
            <p class="small text-body-secondary mb-0">{{ $f('user') }} : {{ $shipment->user?->name }} · {{ $shipment->created_at?->format('d/m/Y') }}</p>
          </div>
          @unless ($shipment->isCancelled())
          <div class="card-footer">
            <x-adminlte-button class="rounded-0" type="submit" label="{{ __('general_content.submit_trans_key') }}" theme="danger" icon="fas fa-lg fa-save"/>
          </div>
          @endunless
        </div>
      </fieldset>
    </form>

    @if ($shipment->isDraft())
      <div class="card mb-3">
        <div class="card-body d-flex flex-wrap gap-2">
          <form method="POST" action="{{ route('purchases.subcontracting.ship', $shipment) }}" onsubmit="return confirm(@js(__('subcontracting.ship_confirm')))">
            @csrf
            <button type="submit" class="btn btn-teal" @disabled($shipment->lines->isEmpty())><i class="fa-solid fa-truck me-1"></i>{{ __('subcontracting.ship') }}</button>
          </form>
          <form method="POST" action="{{ route('purchases.subcontracting.destroy', $shipment) }}" onsubmit="return confirm(@js(__('subcontracting.delete_confirm')))" class="ms-auto">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn-outline-danger"><i class="fa-solid fa-trash me-1"></i>{{ __('subcontracting.delete') }}</button>
          </form>
        </div>
      </div>
    @elseif ($shipment->isShipped())
      <div class="card mb-3">
        <div class="card-header"><h3 class="card-title">{{ __('subcontracting.cancel') }}</h3></div>
        <div class="card-body">
          <form method="POST" action="{{ route('purchases.subcontracting.cancel', $shipment) }}">
            @csrf
            <div class="mb-2">
              <label for="cancel_reason">{{ $f('cancel_reason') }}</label>
              <input type="text" class="form-control" name="cancel_reason" id="cancel_reason" minlength="3" maxlength="255" required>
            </div>
            <div class="form-text mb-2">{{ __('subcontracting.cancel_help') }}</div>
            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-ban me-1"></i>{{ __('subcontracting.cancel') }}</button>
          </form>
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
