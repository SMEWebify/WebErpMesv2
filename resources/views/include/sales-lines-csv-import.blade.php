{{-- Import CSV de lignes (fiches devis et commande, onglet « Importation de lignes ») :
     numéro de colonne par champ. $action = route d'import, $withGuide = aide « ? ». --}}
<form method="POST" action="{{ $action }}" enctype="multipart/form-data">
  <x-adminlte-card title="{{ __('general_content.choose_file_trans_key') }}" theme="primary" maximizable>
  @if($withGuide ?? false)
  <x-slot name="toolsSlot">
    <x-guide-help guide="mise-en-route" section="reprendre-vos-donnees" />
  </x-slot>
  @endif
    @csrf
    <div class="card-body">
        {{-- Placeholder, sm size and prepend icon --}}
        <x-adminlte-input-file name="import_file" igroup-size="sm" placeholder="{{ __('general_content.choose_csv_trans_key') }}">
            <x-slot name="prependSlot">
                <div class="input-group-text text-bg-sky">
                    <i class="fas fa-upload"></i>
                </div>
            </x-slot>
        </x-adminlte-input-file>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-4 text-end"><label class="col-form-label"> {{ __('general_content.header_line_ask_trans_key') }}</label></div>
            <div class="col-8">
                <x-adminlte-input-switch name="header" is-checked="true" />
            </div>
        </div>
        
        @php
          $fields = [
              ['name' => 'code', 'label' => __('general_content.external_id_trans_key'), 'icon' => 'fas fa-hashtag', 'color' => 'text-bg-danger', 'required' => true],
              ['name' => 'label', 'label' => __('general_content.label_trans_key'), 'icon' => 'fas fa-hashtag', 'color' => 'text-bg-danger', 'required' => true],
              ['name' => 'qty', 'label' => __('general_content.qty_trans_key'), 'icon' => 'fas fa-circle', 'color' => 'text-bg-primary', 'type' => 'number', 'required' => false],
              ['name' => 'selling_price', 'label' => __('general_content.price_trans_key'), 'icon' => 'fas fa-cash-register', 'color' => 'text-bg-violet', 'required' => true],
              ['name' => 'discount', 'label' => __('general_content.discount_trans_key'), 'icon' => 'fas fa-percentage', 'color' => 'text-bg-warning', 'required' => false],
              ['name' => 'delivery_date', 'label' => __('general_content.delivery_date_trans_key'), 'icon' => 'fas fa-calendar-alt', 'color' => 'text-bg-secondary', 'required' => false],
          ];
        @endphp

        @foreach ($fields as $field)
        <div class="row">
            <div class="col-4 text-end">
                <label class="col-form-label">{{ $field['label'] }}</label>
            </div>
            <div class="col-8">
                @if($field['required'] == true)
                    <x-adminlte-input name="{{ $field['name'] }}" placeholder="{{ __('general_content.set_csv_col_trans_key') }}" required  type="number" min=0>
                        <x-slot name="appendSlot">
                            <div class="input-group-text {{ $field['color'] }}">
                                <i class="{{ $field['icon'] }}"></i>
                            </div>
                        </x-slot>
                    </x-adminlte-input>
                @else
                    <x-adminlte-input name="{{ $field['name'] }}" placeholder="{{ __('general_content.set_csv_col_trans_key') }}"  type="number" min=0>
                        <x-slot name="appendSlot">
                            <div class="input-group-text {{ $field['color'] }}">
                                <i class="{{ $field['icon'] }}"></i>
                            </div>
                        </x-slot>
                    </x-adminlte-input>
                @endif
            </div>
        </div>
        @endforeach

      </div>
      <x-slot name="footerSlot">
        <x-adminlte-button class="rounded-0" type="submit" label="{{ __('general_content.submit_trans_key') }}" theme="danger" icon="fas fa-lg fa-save"/>
      </x-slot>
  </x-adminlte-card>
</form>
