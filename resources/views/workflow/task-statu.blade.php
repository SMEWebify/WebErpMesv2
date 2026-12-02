@extends('adminlte::page')

@section('title', __('general_content.tasks_list_trans_key'))

@section('content')
  <div id="task-statu-app"
       data-page-title='{{ __("general_content.tasks_list_trans_key") }}'
       data-kpi='@json($kpi, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
       data-user-productivity='@json($userProductivity, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
       data-resource-hours='@json($resourceHours, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
       data-task-id='{{ $taskId ?? '' }}'
       data-base-statu-url='{{ route("production.task.statu") }}/Id'
       data-api-base-url='{{ url("production/Task/Statu/Api") }}'
       data-andon-store-url='{{ route("workshop.andon.store") }}'
       data-purchases-request-url='{{ route("purchases.request") }}'
       data-production-sheet-url='{{ route("print.manufacturing.instruction", ["Document" => "__ID__"]) }}'
       data-cut-declaration-url='{{ auth()->user()->can('stock-cut-declare') ? route('products.cuts') : '' }}'
       data-trans='@json($trans + ['ui' => __('production_ui')], JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
       data-file-trans='@json(\App\Services\Files\FileTranslations::all(), JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'>
  </div>
@stop

@section('css')
  @viteReactRefresh
  @vite(['resources/sass/app.scss', 'resources/js/app.js'])
@stop

@section('js')
@stop
