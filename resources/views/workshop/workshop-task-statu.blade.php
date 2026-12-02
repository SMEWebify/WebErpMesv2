@extends('adminlte::page')

@section('title', __('general_content.workshop_interface_trans_key'))

@section('content')
  {{-- Retour d'un écran atelier (NC déclarée…) : message au-dessus de l'écran tâche. --}}
  @include('include.alert-result')
  <div id="task-statu-app"
       data-page-title='{{ __("general_content.workshop_interface_trans_key") }}'
       data-kpi='@json($kpi, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
       data-user-productivity='@json($userProductivity, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
       data-resource-hours='@json($resourceHours, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
       data-task-id='{{ $taskId ?? '' }}'
       data-base-statu-url='{{ route("workshop.task.statu") }}/Id'
       data-api-base-url='{{ url("production/Task/Statu/Api") }}'
       data-andon-store-url='{{ route("workshop.andon.store") }}'
       data-purchases-request-url='{{ route("purchases.request") }}'
       data-production-sheet-url='{{ route("workshop.documents.production-sheet", ["order" => "__ID__"]) }}'
       data-nc-create-url='{{ route("workshop.nc.create", ["task" => "__ID__"]) }}'
       data-cut-declaration-url='{{ auth()->user()->can('stock-cut-declare') ? route('workshop.cut') : '' }}'
       data-workshop='1'
       data-trans='@json($trans + ['ui' => __('production_ui')], JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
       data-file-trans='@json(\App\Services\Files\FileTranslations::all(), JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'>
  </div>
@stop

@section('css')
  @viteReactRefresh
  @vite(['resources/sass/app.scss', 'resources/js/app.js'])
@stop

@section('js')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Écran atelier en plein écran : la sidebar est masquée (public/css/wem-shell.css).
            document.body.classList.add('sidebar-hidden');
        });
    </script>
@stop
