@extends('adminlte::page')

@section('title', $StockLocationProduct->code . ' - ' . $Product->code . ' ' . __('general_content.stock_location_trans_key')) 

@section('content_header')
    <div class="row mb-2">
      <div class="col-sm-6">
        <h1>{{ $StockLocationProduct->code }} {{ __('general_content.stock_location_trans_key') }}<x-guide-help guide="article" section="entrees-sorties-et-transferts" /></h1>
        <div class="text-muted">
          {{ __('general_content.product_trans_key') }}: {{ $Product->code }} - {{ $Product->label }}
        </div>
      </div>
      <div class="col-sm-6">
          <ol class="breadcrumb float-sm-end">
              <li class="breadcrumb-item"><a href="{{ route('products.stock') }}">{{ __('general_content.stock_list_trans_key') }}</a></li>
              <li class="breadcrumb-item"><a href="{{ route('products.stock.show', ['id' => $StockLocation->stocks_id]) }}">{{ __('general_content.stock_trans_key') }} {{ $Stock->label }}</a></li>
              <li class="breadcrumb-item"><a href="{{ route('products.stocklocation.show', ['id' => $StockLocationProduct->stock_locations_id]) }}">{{ __('general_content.stock_location_trans_key') }} {{ $StockLocation->label }}</a></li>
          </ol>
      </div>
    </div>
@stop

@section('content')
  @include('include.alert-result')
  <div class="row">
    <div class="col-md-8 card-primary">
      <div class="row">
        <div class="col-12 col-sm-3">
          <x-adminlte-info-box title="{{__('general_content.weighted_average_price_trans_key') }}" text="{{ $averageCost }} {{ $Factory->curency }}" icon="fas fa-shopping-cart" theme="info"/>
        </div>
        <div class="col-12 col-sm-3">
          <x-adminlte-info-box title="{{__('general_content.entries_stock_trans_key') }}" text="{{ $StockLocationProduct->getTotalEntryStockMove() }} item(s)" icon="fa fa-arrow-up" theme="warning"/>
        </div>
        <div class="col-12 col-sm-3">
          <x-adminlte-info-box title="{{__('general_content.sortings_stock_trans_key') }}" text="{{ $StockLocationProduct->getTotalSortingStockMove() }} item(s)" icon="fa fa-arrow-down" theme="danger "/>
        </div>
        <div class="col-12 col-sm-3">
          <x-adminlte-info-box title=" {{__('general_content.current_stock_trans_key') }}" text="{{ $StockLocationProduct->getCurrentStockMove() }} item(s)" icon="fa fa-database" theme="success"/>
        </div>
      </div>
        @if($handlesRemnants)
        <x-adminlte-card title="{{ __('stock_remnants.pieces_title') }}" theme="primary" theme-mode="outline" icon="fas fa-layer-group">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <p class="small text-body-secondary mb-0">{{ __('stock_remnants.pieces_hint') }}</p>
            @if(count($Pieces) > 0)
            <a href="{{ route('products.nests.create', ['stock_line' => $StockLocationProduct->id]) }}" class="btn btn-sm btn-outline-primary" title="{{ __('nests.declare_hint') }}">
              <i class="fa-solid fa-table-cells me-1"></i>{{ __('nests.declare') }}
            </a>
            @endif
          </div>
          <div class="table-responsive p-0">
            <table class="table table-sm table-hover mb-0">
              <thead>
                <tr>
                  <th>{{ __('stock_remnants.kind') }}</th>
                  <th>{{ __('stock_remnants.format') }}</th>
                  <th>{{ __('general_content.tracability_trans_key') }}</th>
                  <th class="text-end">{{ __('general_content.qty_trans_key') }}</th>
                </tr>
              </thead>
              <tbody>
                @forelse ($Pieces as $piece)
                <tr>
                  <td>
                    @if($piece['is_remnant'])
                      <span class="badge text-bg-warning">{{ __('stock_remnants.remnant') }}</span>
                    @else
                      <span class="badge text-bg-success">{{ __('stock_remnants.full_piece') }}</span>
                    @endif
                  </td>
                  <td>{{ $piece['format'] ?? __('stock_remnants.format_standard') }}
                    @if($piece['drawings'])<br>@include('include.remnant-drawings', ['drawings' => $piece['drawings']])@endif
                  </td>
                  <td>
                    {{ $piece['batch_code'] ?? $piece['tracability'] }}
                    @if($piece['heat_number'])
                      <span class="small text-body-secondary">{{ __('batches.heat_short') }} {{ $piece['heat_number'] }}</span>
                    @endif
                  </td>
                  <td class="text-end">{{ $piece['qty'] + 0 }}</td>
                </tr>
                @empty
                <tr><td colspan="4" class="text-body-secondary">{{ __('stock_remnants.no_pieces') }}</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
        </x-adminlte-card>
        @endif
        <x-adminlte-card title="{{ __('general_content.stock_location_product_list_trans_key') }}" theme="teal" theme-mode="outline" maximizable>
          <div class="table-responsive p-0">
            <table class="table table-hover">
              <thead>
                <tr>
                  <th>{{ __('general_content.user_trans_key') }}</th>
                  <th>{{__('general_content.date_time_trans_key') }}</th>
                  <th>{{ __('general_content.qty_trans_key') }}</th>
                  <th>{{ __('general_content.tracability_trans_key') }}</th>
                  <th>{{ __('general_content.order_trans_key') }}</th>
                  <th>{{ __('general_content.task_trans_key') }}</th>
                  <th>{{__('general_content.po_receipt_trans_key') }}</th>
                  <th>{{ __('general_content.type_trans_key') }}</th>
                  <th>{{ __('general_content.price_trans_key') }}</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                @forelse ($StockMoves as $StockMove)
                @php
                  // Sens du mouvement, mêmes listes que le calcul du stock (StockLocationProducts).
                  $moveIn  = in_array((int) $StockMove->typ_move, [1, 3, 5, 12, 14], true);
                  $moveOut = in_array((int) $StockMove->typ_move, [2, 4, 6, 9, 15], true);
                @endphp
                <tr>
                  <td @if($moveIn || $moveOut) style="box-shadow: inset 3px 0 0 var(--bs-{{ $moveIn ? 'success' : 'danger' }})" @endif>{{ $StockMove->UserManagement['name'] }}</td>
                  <td>{{ $StockMove->GetPrettyCreatedAttribute() }}</td>
                  <td class="text-nowrap fw-semibold {{ $moveIn ? 'text-success' : ($moveOut ? 'text-danger' : 'text-body-secondary') }}">
                    @if($moveIn)<i class="fas fa-arrow-up me-1" aria-hidden="true"></i>+@elseif($moveOut)<i class="fas fa-arrow-down me-1" aria-hidden="true"></i>−@endif{{ $StockMove->qty + 0 }}
                  </td>
                  <td>{{ $StockMove->tracability }}
                    @if($StockMove->batch?->heat_number)
                      <br><a href="{{ route('products.batches.show', ['batch' => $StockMove->batch_id]) }}" class="small">{{ __('batches.heat_short') }} {{ $StockMove->batch->heat_number }}</a>
                    @endif
                  </td>
                  <td>
                  @if($StockMove->order_line_id)
                    @can('orders-menu')
                      <x-OrderButton id="{{ $StockMove->OrderLine->order['id'] }}" code="{{ $StockMove->OrderLine->order['code'] }}"  />
                    @else
                      {{ $StockMove->OrderLine->order['code'] }}
                    @endcan
                  @endif
                  </td>
                  <td>
                  @if($StockMove->task_id)
                    @can('scheduling-menu')
                      <a href="{{ route('production.task.statu.id', ['id' => $StockMove->task_id]) }}" class="btn btn-sm btn-success">{{__('general_content.view_trans_key') }} </a>
                    @else
                      #{{ $StockMove->task_id }}
                    @endcan
                  @endif
                  </td>
                  <td>
                  @if($StockMove->purchase_receipt_line_id)
                    @can('purchases-menu')
                      <a class="btn btn-primary btn-sm" href="{{ route('purchase.receipts.show', ['id' => $StockMove->purchaseReceiptLines->purchase_receipt_id])}}">
                        <i class="fas fa-folder"></i>
                        {{ $StockMove->purchaseReceiptLines->purchaseReceipt->code }}
                      </a>
                    @else
                      {{ $StockMove->purchaseReceiptLines->purchaseReceipt->code }}
                    @endcan
                  @endif
                  </td>
                  <td>
                    @if(1 == $StockMove->typ_move ){{__('general_content.inventories_trans_key') }} @endif
                    @if(2 == $StockMove->typ_move ){{__('general_content.task_allocation_trans_key') }} @endif
                    @if(3 == $StockMove->typ_move ){{__('general_content.purchase_order_reception_trans_key') }} @endif
                    @if(4 == $StockMove->typ_move ){{__('general_content.inter_stock_mvts_trans_key') }} @endif
                    @if(5 == $StockMove->typ_move && $StockMove->remnant_source_move_id){{ __('stock_remnants.remnant_entry') }}
                      <br><span class="small text-body-secondary">{{ $StockMove->x_size + 0 }} × {{ $StockMove->y_size + 0 }} — {{ __('stock_remnants.remnant_of', ['id' => $StockMove->remnant_source_move_id]) }}</span>
                      @if($StockMove->files->isNotEmpty())<br>@include('include.remnant-drawings', ['drawings' => $StockMove->files->map(fn ($f) => ['id' => $f->id, 'name' => $f->original_file_name ?: $f->name])])@endif
                    @elseif(5 == $StockMove->typ_move ){{__('general_content.manual_stock_recep_trans_key') }} @endif
                    @if(6 == $StockMove->typ_move ){{__('general_content.manual_stock_dispatching_trans_key') }} @endif
                    @if(7 == $StockMove->typ_move ){{__('general_content.reservation_trans_key') }} @endif
                    @if(8 == $StockMove->typ_move ){{__('general_content.reservation_cancellation_trans_key') }} @endif
                    @if(9 == $StockMove->typ_move ){{__('general_content.part_delivery_trans_key') }} @endif
                    @if(10 == $StockMove->typ_move ){{__('general_content.in_production_trans_key') }} @endif
                    @if(11 == $StockMove->typ_move ){{__('general_content.reservation_component_production_trans_key') }} @endif
                    @if(12 == $StockMove->typ_move ){{__('general_content.manufactured_component_entry_trans_key') }} @endif
                    @if(13 == $StockMove->typ_move ){{__('general_content.direct_inventory_trans_key') }} @endif
                    @if(14 == $StockMove->typ_move ){{__('general_content.transfer_stock_entry_trans_key') }} @endif
                    @if(15 == $StockMove->typ_move ){{__('general_content.inventory_shortage_trans_key') }} @endif
                    @if($StockMove->nest_id)
                      <br><a href="{{ route('products.nests.show', ['nest' => $StockMove->nest_id]) }}" class="small"><i class="fa-solid fa-table-cells me-1"></i>{{ __('nests.nest') }} #{{ $StockMove->nest_id }}</a>
                    @endif
                  </td>
                  <td>{{ $StockMove->formatted_component_price }}</td>
                  <td>
                    <div class="btn-group btn-group-sm">
                      <x-ButtonTextView route="{{ route('products.stock.detail.show', ['id' => $StockMove->id])}}" />
                    </div>
                  </td>
                </tr>
                @empty
                  <x-EmptyDataLine col="9" text="{{ __('general_content.no_data_trans_key') }}"  />
                @endforelse
              </tbody>
              <tfoot>
                <tr>
                  <th>{{ __('general_content.user_trans_key') }}</th>
                  <th>{{__('general_content.date_time_trans_key') }}</th>
                  <th>{{ __('general_content.qty_trans_key') }}</th>
                  <th>{{ __('general_content.tracability_trans_key') }}</th>
                  <th>{{ __('general_content.order_trans_key') }}</th>
                  <th>{{ __('general_content.task_trans_key') }}</th>
                  <th>{{__('general_content.po_receipt_trans_key') }}</th>
                  <th>{{ __('general_content.type_trans_key') }}</th>
                  <th>{{ __('general_content.price_trans_key') }}</th>
                  <th></th>
                </tr>
              </tfoot>
            </table>
          </div>
        </x-adminlte-card>
    </div>
    <!-- /.col-md-8 card-secondary-->
    <div class="col-md-4">
      <form  method="POST" action="{{ route('products.stockline.manual.entry') }}" class="form-horizontal">
        <x-adminlte-card title="{{ __('general_content.new_entry_stock_trans_key') }}" theme="secondary" maximizable>
          @csrf
          <div class="mb-3">
            <label for="typ_move">{{__('general_content.move_Type_trans_key') }}</label>
            <div class="input-group">
              <span class="input-group-text"><i class="fas fa-list"></i></span>
              <select class="form-select" name="typ_move" id="typ_move">
                <option value="5" >{{__('general_content.manual_stock_recep_trans_key') }}</option>
                <option value="1" >{{__('general_content.inventories_trans_key') }}</option>
                <option value="3" >{{__('general_content.purchase_order_reception_trans_key') }}</option>
                <option value="12" >{{__('general_content.manufactured_component_entry_trans_key') }}</option>
              </select>
            </div>
          </div>
          <div class="mb-3">
            <label for="qty">{{__('general_content.qty_trans_key') }} :</label>
            <div class="input-group">
              <span class="input-group-text"><i class="fas fa-times"></i></span>
              <input type="number" class="form-control" name="qty" id="qty" placeholder="Ex: 10" min="1" step=".001">
              <input type="hidden" name="stock_location_products_id" id="stock_location_products_id" value="{{ $StockLocationProduct->id }}">
              <input type="hidden" name="user_id" id="user_id" value="{{ Auth::id() }}">
            </div>
          </div>
          <div class="mb-3">
            <label for="batch_id">{{ __('Batch') }} :</label>
            <div class="input-group">
              <input type="text" class="form-control" name="batch_id" id="batch_id" placeholder="{{ __('Batch ID') }}">
            </div>
          </div>
          <div class="mb-3">
            <div class="input-group">
                <span class="input-group-text"><i class="fas fa-ruler-combined"></i></span><span class="input-group-text">X</span>
                <input type="number" class="form-control"  name="x_size" id="x_size"  placeholder="{{ __('general_content.x_size_trans_key') }}" step=".001">
            </div>
          </div>
          <div class="mb-3">
            <div class="input-group">
                <span class="input-group-text"><i class="fas fa-ruler-combined"></i></span><span class="input-group-text">Y</span>
                <input type="number" class="form-control"   name="y_size" id="y_size"  placeholder="{{ __('general_content.y_size_trans_key') }}" step=".001">
            </div>
          </div>
          <div class="mb-3">
            <div class="input-group">
                <span class="input-group-text"><i class="fas fa-ruler-combined"></i></span><span class="input-group-text">Z</span>
                <input type="number" class="form-control"  name="z_size" id="z_size"  placeholder="{{ __('general_content.z_size_trans_key') }}" step=".001">
            </div>
          </div>
          <div class="mb-3">
            <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-ruler-combined"></i></span><span class="input-group-text">M²</span>
                    <input type="number" class="form-control"  name="surface_perc" id="surface_perc"  placeholder="M²" step=".001">
                </div>
          </div>
          <div class="mb-3">
            <label for="tracability">{{ __('general_content.tracability_trans_key') }}</label>
            <div class="input-group">
                <span class="input-group-text"><i class="fas fa-ruler-combined"></i></span>
                <input type="text" class="form-control"  name="tracability" id="tracability"  placeholder="{{ __('general_content.tracability_trans_key') }}" step=".001">
            </div>
          </div>
          <x-slot name="footerSlot">
            <x-adminlte-button class="rounded-0" type="submit" label="{{ __('general_content.submit_trans_key') }}" theme="danger" icon="fas fa-lg fa-save"/>
          </x-slot>
        </x-adminlte-card>
      </form>

      <form  method="POST" action="{{ route('products.stockline.sorting') }}" class="form-horizontal" enctype="multipart/form-data">
        <x-adminlte-card title="{{ __('general_content.new_sorting_stock_trans_key') }}" theme="warning" maximizable>
          @csrf
          <div class="mb-3">
            <label for="typ_move">{{__('general_content.move_Type_trans_key') }}</label>
            <div class="input-group">
              <span class="input-group-text"><i class="fas fa-list"></i></span>
              <select class="form-select" name="typ_move" id="typ_move">
                <option value="6" >{{__('general_content.manual_stock_dispatching_trans_key') }}</option>
                <option value="9" >{{__('general_content.part_delivery_trans_key') }}</option>
              </select>
            </div>
          </div>
          <div class="mb-3">
            <label for="qty">{{__('general_content.qty_trans_key') }} :</label>
            <div class="input-group">
              <span class="input-group-text"><i class="fas fa-times"></i></span>
              <input type="number" class="form-control" name="qty" id="qty" placeholder="Ex: 10" min="1" step=".001">
              <input type="hidden" name="stock_location_products_id" id="stock_location_products_id" value="{{ $StockLocationProduct->id }}">
              <input type="hidden" name="user_id" id="user_id" value="{{ Auth::id() }}">
            </div>
          </div>
          <div class="mb-3">
            <label for="batch_id">{{ __('Batch') }} :</label>
            <div class="input-group">
              <input type="text" class="form-control" name="batch_id" id="batch_id" placeholder="{{ __('Batch ID') }}">
            </div>
          </div>
          @if($handlesRemnants)
          <div class="mb-3">
            <label for="sorting_piece">{{ __('stock_remnants.piece') }}</label>
            <select class="form-select" name="piece" id="sorting_piece">
              <option value="">{{ __('stock_remnants.piece_auto') }}</option>
              @foreach ($Pieces as $piece)
              <option value="{{ $piece['key'] }}" @selected(old('piece') === $piece['key'])>
                {{ $piece['is_remnant'] ? __('stock_remnants.remnant') : __('stock_remnants.full_piece') }}
                {{ $piece['format'] ?? __('stock_remnants.format_standard') }}
                @if($piece['batch_code'] ?? $piece['tracability']) — {{ $piece['batch_code'] ?? $piece['tracability'] }} @endif
                ({{ $piece['qty'] + 0 }})
              </option>
              @endforeach
            </select>
            <div class="form-text">{{ __('stock_remnants.piece_hint') }}</div>
          </div>
          <div class="mb-3">
            <label>{{ __('stock_remnants.remnants_title') }}</label>
            @php($isBar = \App\Services\Stock\SheetRemnants::isBar($Product))
            <div class="form-text mt-0 mb-1">{{ __($isBar ? 'stock_remnants.remnants_hint_bar' : 'stock_remnants.remnants_hint') }}</div>
            @for ($i = 0; $i < 2; $i++)
            <div class="input-group input-group-sm mb-1">
              <span class="input-group-text">{{ __('stock_remnants.remnant_n', ['n' => $i + 1]) }}</span>
              @if($isBar)
              <input type="number" class="form-control" name="remnants[{{ $i }}][x_size]" placeholder="{{ __('stock_remnants.length') }}" min="0" step=".001" aria-label="{{ __('stock_remnants.length') }}">
              <span class="input-group-text">mm</span>
              @else
              <input type="number" class="form-control" name="remnants[{{ $i }}][x_size]" placeholder="X" min="0" step=".001" aria-label="X">
              <span class="input-group-text">×</span>
              <input type="number" class="form-control" name="remnants[{{ $i }}][y_size]" placeholder="Y" min="0" step=".001" aria-label="Y">
              @endif
              <input type="number" class="form-control" style="max-width: 4.5rem" name="remnants[{{ $i }}][qty]" placeholder="1" min="1" step="1" aria-label="{{ __('stock_remnants.remnant_qty') }}">
            </div>
            <input type="file" class="form-control form-control-sm mb-2" name="remnants[{{ $i }}][drawing]" accept=".dxf,.svg"
                   aria-label="{{ __('stock_remnants.drawing') }} {{ $i + 1 }}" title="{{ __('stock_remnants.drawing_hint') }}">
            @endfor
          </div>
          @endif
          <div class="mb-3">
              <x-adminlte-select-bs name="order_line_id" id="order_line_id" label="{{ __('general_content.select_order_line_trans_key') }}" label-class="text-secondary"
                igroup-size="s" data-placeholder="{{ __('general_content.select_order_line_trans_key') }}">
                <x-slot name="prependSlot">
                    <div class="input-group-text text-bg-secondary bg-gradient">
                        <i class="fas fa-list"></i>
                    </div>
                </x-slot>
                <option value="null">{{ __('general_content.select_order_line_trans_key') }}</option>
                @foreach ($OrderLineList as $item)
                <option value="{{ $item->id }}">#{{ $item->id }} {{ $item->label }} - {{ $item->Order->code }}</option>
                @endforeach
              </x-adminlte-select-bs>
          </div>
          <div class="mb-3">
              <x-adminlte-select-bs name="task_id" id="task_id" label="{{ __('general_content.task_trans_key') }}" label-class="text-sky"
                igroup-size="s" data-placeholder="{{ __('general_content.select_task_trans_key') }}">
                <x-slot name="prependSlot">
                    <div class="input-group-text text-bg-info bg-gradient">
                        <i class="fas fa-list"></i>
                    </div>
                </x-slot>
                <option value="null">{{ __('general_content.select_task_trans_key') }}</option>
                @foreach ($TaskList as $item)
                <option value="{{ $item->id }}">#{{ $item->id }}</option>
                @endforeach
              </x-adminlte-select-bs>
          </div>
          <div class="mb-3">
            <label for="tracability">{{ __('general_content.tracability_trans_key') }}</label>
            <div class="input-group">
                <span class="input-group-text"><i class="fas fa-ruler-combined"></i></span>
                <input type="text" class="form-control"  name="tracability" id="tracability"  placeholder="{{ __('general_content.tracability_trans_key') }}" step=".001">
            </div>
          </div>
          <x-slot name="footerSlot">
            <x-adminlte-button class="rounded-0" type="submit" label="{{ __('general_content.submit_trans_key') }}" theme="danger" icon="fas fa-lg fa-save"/>
          </x-slot>
        </x-adminlte-card>
      </form>
    <!-- /.card secondary -->

      <form method="POST" action="{{ route('products.stockline.transfer') }}" class="form-horizontal">
        <x-adminlte-card title="{{ __('general_content.new_transfer_stock_trans_key') }}" theme="info" maximizable>
          @csrf
          <input type="hidden" name="source_stock_location_products_id" value="{{ $StockLocationProduct->id }}">
          <input type="hidden" name="user_id" value="{{ Auth::id() }}">

          <div class="mb-3">
            <x-adminlte-select-bs :config="['allowEmptyOption' => true]" name="destination_stock_locations_id" id="destination_stock_locations_id"
              label="{{ __('general_content.transfer_destination_trans_key') }}" label-class="text-info"
              igroup-size="s" data-placeholder="{{ __('general_content.transfer_select_destination_trans_key') }}">
              <x-slot name="prependSlot">
                <div class="input-group-text text-bg-info bg-gradient">
                  <i class="fas fa-map-marker-alt"></i>
                </div>
              </x-slot>
              <option value="">{{ __('general_content.transfer_select_destination_trans_key') }}</option>
              @foreach ($AllStockLocations as $location)
                <option value="{{ $location->id }}">{{ $location->label }} ({{ $location->Stocks->label ?? '' }})</option>
              @endforeach
            </x-adminlte-select-bs>
          </div>

          <div class="mb-3">
            <label for="transfer_qty">{{ __('general_content.qty_trans_key') }} :</label>
            <div class="input-group">
              <span class="input-group-text"><i class="fas fa-exchange-alt"></i></span>
              <input type="number" class="form-control" name="qty" id="transfer_qty" placeholder="Ex: 10" min="0.001" step=".001">
            </div>
          </div>

          <div class="mb-3">
            <label for="transfer_tracability">{{ __('general_content.tracability_trans_key') }}</label>
            <div class="input-group">
              <span class="input-group-text"><i class="fas fa-ruler-combined"></i></span>
              <input type="text" class="form-control" name="tracability" id="transfer_tracability"
                placeholder="{{ __('general_content.tracability_trans_key') }}">
            </div>
          </div>

          <x-slot name="footerSlot">
            <x-adminlte-button class="rounded-0" type="submit" label="{{ __('general_content.submit_trans_key') }}" theme="info" icon="fas fa-lg fa-exchange-alt"/>
          </x-slot>
        </x-adminlte-card>
      </form>

    </div>
    <!-- /.col-md-4 -->
  </div>
  <!-- /.row -->
@stop

@section('css')
@stop

@section('js')
@stop
