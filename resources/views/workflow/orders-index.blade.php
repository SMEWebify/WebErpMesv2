@extends('adminlte::page')

@section('title', __('general_content.orders_list_trans_key'))

@section('content_header')
  <h1>{{ __('general_content.orders_list_trans_key') }}<x-guide-help guide="commande-revue-contrat" section="reperer-les-commandes-a-revoir" /></h1>
@stop

@php
  $reactKpi = [
    'deliveredOrdersPercentage' => $deliveredOrdersPercentage,
    'invoicedOrdersPercentage'  => $invoicedOrdersPercentage,
    'serviceRate'               => $serviceRate,
    'pendingDeliveries'         => $pendingDeliveries,
    'lateOrdersCount'           => $lateOrdersCount,
    'remainingDeliveryOrder'    => $remainingDeliveryOrder,
    'remainingInvoiceOrder'     => $remainingInvoiceOrder,
    'averageProcessingTime'     => $averageProcessingTime,
  ];

  $reactChart = [
    'ordersDataRate'                => $data['ordersDataRate'],
    'orderMonthlyRecap'             => $data['orderMonthlyRecap'],
    'orderMonthlyRecapPreviousYear' => $data['orderMonthlyRecapPreviousYear'],
    'fiscalYearStartMonth'          => (int) (app('Factory')->fiscal_year_start_month ?? 1),
  ];

  $reactTopCustomers = $topCustomers->map(fn($c) => [
    'order_count' => $c->order_count,
    'companie'    => $c->companie ? ['label' => $c->companie->label] : null,
  ])->values()->all();

  $reactEndpoints = [
    'list'         => route('orders.json.list'),
    'store'        => route('orders.json.store'),
    'selectData'   => route('orders.json.select-data'),
    'addresses'    => route('orders.json.addresses',      ['companyId' => '__ID__']),
    'contacts'     => route('orders.json.contacts',       ['companyId' => '__ID__']),
    'storeAddress' => route('orders.json.address.store'),
    'storeContact' => route('orders.json.contact.store'),
  ];

  $reactTrans = \App\Support\OrdersIndexTranslations::all();
@endphp

@section('content')
<div
  id="orders-index-app"
  data-kpi='@json($reactKpi, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
  data-chart='@json($reactChart, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
  data-top-customers='@json($reactTopCustomers, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
  data-endpoints='@json($reactEndpoints, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
  data-trans='@json($reactTrans, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'>
</div>
@stop

@section('css')
@viteReactRefresh
@vite(['resources/sass/app.scss', 'resources/js/app.js'])
@stop
