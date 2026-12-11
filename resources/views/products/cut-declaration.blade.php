@extends('adminlte::page')

@section('title', __('cut_declaration.title'))

@section('content_header')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h1 class="mb-0"><i class="fas fa-cut me-2"></i>{{ __('cut_declaration.title') }}</h1>
        @if($workshop)
            <a href="{{ route('workshop') }}" class="btn btn-outline-secondary btn-lg">
                <i class="fas fa-arrow-left me-1"></i>{{ __('general_content.workshop_interface_trans_key') }}
            </a>
        @endif
    </div>
@stop

@section('content')
    @php
        $endpoints = [
            'programs' => route('products.cuts.json.programs'),
            'products' => route('products.cuts.json.products'),
            'read'     => route('products.cuts.json.read'),
            'prepare'  => route('products.cuts.json.prepare'),
            'store'    => route('products.cuts.json.store'),
        ];
        if ($reportReading) {
            $endpoints['readReport'] = route('products.cuts.json.read-report');
        }
    @endphp
    <p class="text-body-secondary">{{ __('cut_declaration.intro') }}</p>
    <div
        data-react="cut-declaration"
        data-workshop="{{ $workshop ? '1' : '0' }}"
        data-initial='@json($initial)'
        data-trans='@json(__('cut_declaration'))'
        data-endpoints='@json($endpoints)'
    ></div>
@stop

@section('css')
  @viteReactRefresh
  @vite(['resources/sass/app.scss', 'resources/js/app.js'])
@stop

@if($workshop)
@section('js')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Écran atelier en plein écran : la sidebar est masquée (public/css/wem-shell.css).
            document.body.classList.add('sidebar-hidden');
        });
    </script>
@stop
@endif
