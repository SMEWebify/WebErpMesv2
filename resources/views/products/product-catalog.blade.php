@extends('adminlte::page')

@section('title', __('product_catalog.title'))

@section('content_header')
    <h1 class="mb-0"><i class="fas fa-book-open me-2"></i>{{ __('product_catalog.title') }}</h1>
@stop

@section('content')
    @php
        $endpoints = [
            'reference' => route('products.catalog.json.reference'),
            'preview'   => route('products.catalog.json.preview'),
            'store'     => route('products.catalog.json.store'),
            'products'  => route('products'),
        ];
    @endphp
    <p class="text-body-secondary">{{ __('product_catalog.intro') }}</p>
    <div
        data-react="product-catalog"
        data-trans='@json(__('product_catalog'))'
        data-endpoints='@json($endpoints)'
    ></div>
@stop

@section('css')
  @viteReactRefresh
  @vite(['resources/sass/app.scss', 'resources/js/app.js'])
@stop
