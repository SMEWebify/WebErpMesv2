@extends('adminlte::page')

@section('title', 'Tokens API')

@section('content_header')
    <h1><i class="fas fa-key me-2"></i>Tokens API</h1>
@stop

@section('content')
    <div
        id="api-tokens-app"
        data-tokens="{{ json_encode($tokens) }}"
        data-users="{{ json_encode($users) }}"
        data-abilities="{{ json_encode($abilities) }}"
        data-durations="{{ json_encode($durations) }}"
        data-default-duration="{{ $defaultDuration }}"
        data-labels="{{ json_encode(['all_abilities' => __('api_tokens.all_abilities')]) }}"
        data-endpoints="{{ json_encode([
            'store'   => route('admin.api-tokens.store'),
            'update'  => route('admin.api-tokens.update', ':id'),
            'destroy' => route('admin.api-tokens.destroy', ':id'),
        ]) }}"
    ></div>
@stop

@section('css')
@viteReactRefresh
@vite(['resources/sass/app.scss', 'resources/js/app.js'])
@stop

@section('js')
@stop
