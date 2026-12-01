{{--
  Code d'un client chez un fournisseur (customer_supplier_codes), imprimé sur les
  commandes d'achat passées pour ce client. Deux cartes selon le rôle de la société :
  client → codes chez nos fournisseurs ; fournisseur → codes de nos clients chez lui.
  Paramètres : $company, $codes (CompaniesController::show).
--}}
@foreach([
  ['rows' => $codes['atSuppliers'], 'other' => 'supplier', 'choices' => $codes['suppliers'], 'title' => __('customer_supplier_codes.at_suppliers_title'), 'help' => __('customer_supplier_codes.at_suppliers_help'), 'column' => __('customer_supplier_codes.supplier')],
  ['rows' => $codes['ofCustomers'], 'other' => 'customer', 'choices' => $codes['customers'], 'title' => __('customer_supplier_codes.of_customers_title'), 'help' => __('customer_supplier_codes.of_customers_help'), 'column' => __('customer_supplier_codes.customer')],
] as $section)
  @continue($section['rows'] === null)
  <div class="card card-outline card-violet mb-3">
    <div class="card-header">
      <h3 class="card-title"><i class="fas fa-id-badge me-1"></i>{{ $section['title'] }}</h3>
    </div>
    <div class="card-body p-2">
      <p class="small text-body-secondary mb-2">{{ $section['help'] }}</p>
      @if($section['rows']->isNotEmpty())
        <table class="table table-sm mb-2">
          <thead>
            <tr>
              <th>{{ $section['column'] }}</th>
              <th>{{ __('customer_supplier_codes.code') }}</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            @foreach($section['rows'] as $row)
              @php $other = $row->{$section['other']}; @endphp
              <tr>
                <td>
                  @if($other)
                    <a href="{{ route('companies.show', ['id' => $other->id]) }}">{{ $other->label }}</a>
                  @endif
                </td>
                <td><strong>{{ $row->code }}</strong></td>
                <td class="text-end">
                  <form method="POST" action="{{ route('companies.supplier-codes.destroy', ['code' => $row->id]) }}" class="m-0"
                        onsubmit="return confirm(@js(__('customer_supplier_codes.confirm_delete')))">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="return_to" value="{{ $company->id }}">
                    <button type="submit" class="btn btn-link btn-sm text-danger p-0" title="{{ __('general_content.delete_trans_key') }}">
                      <i class="fas fa-trash-alt"></i>
                    </button>
                  </form>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif

      @if($section['choices']->isNotEmpty())
        <form method="POST" action="{{ route('companies.supplier-codes.store') }}">
          @csrf
          <input type="hidden" name="return_to" value="{{ $company->id }}">
          @if($section['other'] === 'supplier')
            <input type="hidden" name="customer_id" value="{{ $company->id }}">
          @else
            <input type="hidden" name="supplier_id" value="{{ $company->id }}">
          @endif
          <x-adminlte-select-bs name="{{ $section['other'] }}_id" id="csc_{{ $section['other'] }}_id" igroup-size="sm">
            <option value="">{{ $section['column'] }}</option>
            @foreach($section['choices'] as $choice)
              <option value="{{ $choice->id }}">{{ $choice->label }} ({{ $choice->code }})</option>
            @endforeach
          </x-adminlte-select-bs>
          <div class="input-group input-group-sm">
            <input type="text" name="code" class="form-control" maxlength="100" required
                   placeholder="{{ __('customer_supplier_codes.code') }}" aria-label="{{ __('customer_supplier_codes.code') }}">
            <button type="submit" class="btn btn-violet">
              <i class="fas fa-save"></i>
            </button>
          </div>
          <div class="form-text">{{ __('customer_supplier_codes.replace_help') }}</div>
        </form>
      @endif
    </div>
  </div>
@endforeach
