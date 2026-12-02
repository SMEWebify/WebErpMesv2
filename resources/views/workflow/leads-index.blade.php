@extends('adminlte::page')

@section('title', __('general_content.leads_trans_key'))

@section('content_header')
  <div class="row mb-2">
      <h1>{{ __('general_content.leads_trans_key') }}<x-guide-help guide="vente-complete" section="enregistrer-le-lead" /></h1>
  </div>
@stop

@section('content')

@php
$trans = [
    // statuses
    'new'         => __('general_content.new_trans_key'),
    'assigned'    => __('general_content.assigned_trans_key'),
    'in_progress' => __('general_content.in_progress_trans_key'),
    'converted'   => __('general_content.converted_trans_key'),
    'lost'        => __('general_content.lost_trans_key'),
    // priorities
    'burning'  => __('general_content.burning_trans_key'),
    'hot'      => __('general_content.hot_trans_key'),
    'lukewarm' => __('general_content.lukewarm_trans_key'),
    'cold'     => __('general_content.cold_trans_key'),
    // dashboard
    'statistics'  => __('general_content.statistiques_trans_key'),
    'by_company'  => __('general_content.opportunities_by_company_trans_key'),
    'by_priority' => __('general_content.priority_trans_key'),
    'by_user'     => __('general_content.user_trans_key'),
    'lead_count'  => __('general_content.lead_count_trans_key'),
    // table
    'company'    => __('general_content.companie_trans_key'),
    'contact'    => __('general_content.contact_name_trans_key'),
    'user'       => __('general_content.user_trans_key'),
    'source'     => __('general_content.source_trans_key'),
    'priority'   => __('general_content.priority_trans_key'),
    'campaign'   => __('general_content.campaign_trans_key'),
    'status'     => __('general_content.status_trans_key'),
    'created_at' => __('general_content.created_at_trans_key'),
    'subject'     => __('inbound_leads.subject'),
    'received_at' => __('inbound_leads.received_at'),
    // incoming e-mail
    'import_button' => __('inbound_leads.import_button'),
    'import_title'  => __('inbound_leads.import_title'),
    'import_hint'   => __('inbound_leads.import_hint'),
    'import_submit' => __('inbound_leads.import_submit'),
    'import_file'   => __('inbound_leads.file_label'),
    'import_drop'   => __('inbound_leads.import_drop'),
    'import_browse' => __('inbound_leads.import_browse'),
    'import_wrong_type' => __('inbound_leads.import_wrong_type'),
    'action'     => __('general_content.action_trans_key'),
    // form
    'address_select' => __('general_content.select_address_trans_key'),
    'contact_select' => __('general_content.select_contact_trans_key'),
    'comment'        => __('general_content.comment_trans_key'),
    'close'          => __('general_content.close_trans_key'),
    'submit'         => __('general_content.submit_trans_key'),
    'new_lead'       => __('general_content.new_leads_trans_key'),
    // misc
    'dashboard' => __('general_content.dashboard_trans_key'),
    'list'      => __('general_content.list_leads_trans_key'),
    'no_data'   => __('general_content.no_data_trans_key'),
    'search'    => __('general_content.search_trans_key'),
    'page'      => 'Page',
    'locale'    => str_replace('_', '-', config('app.locale')),
];

$endpoints = [
    'list'       => route('leads.json.list'),
    'kanban'     => route('leads.json.kanban'),
    'kanbanMove' => route('leads.json.kanban-move', ['id' => '__ID__']),
    'store'      => route('leads.json.store'),
    'importMail' => route('leads.json.import-mail'),
    'selectData' => route('leads.json.select-data'),
    'addresses'  => route('leads.json.addresses', ['companyId' => '__ID__']),
    'contacts'   => route('leads.json.contacts',  ['companyId' => '__ID__']),
];

// Dictée d'une piste : fournisseur d'IA configuré ET envoi de données personnelles autorisé (carte IA).
$leadDictation = app(\App\Services\Crm\LeadDictation::class);
if ($leadDictation->isAvailable()) {
    $endpoints['dictationPropose'] = route('leads.json.dictation.propose');
    $endpoints['dictationStore']   = route('leads.json.dictation.store');
    if (app(\App\Services\Visits\VisitTranscriptionService::class)->isAvailable()) {
        $endpoints['dictationTranscribe'] = route('leads.json.dictation.transcribe');
    }
    // Textes du micro repris de la dictée de devis, le reste propre à la piste.
    $trans['lead_dictation'] = array_merge(__('quote_dictation'), __('lead_dictation'), [
        'privacy'  => \App\Services\AI\AISettingsResolver::privacyNotice('lead_dictation.privacy_text', $leadDictation->provider()),
        'locale'   => app()->getLocale(),
    ]);
}
@endphp

<div
  id="leads-index-app"
  data-kpi='@json($kpi, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
  data-chart='@json($chart, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
  data-by-company='@json($byCompany, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
  data-by-priority='@json($byPriority, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
  data-by-user='@json($byUser, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
  data-endpoints='@json($endpoints, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
  data-trans='@json($trans, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
></div>

@stop

@section('css')
@stop

@section('js')
@viteReactRefresh
@vite(['resources/sass/app.scss', 'resources/js/app.js'])
@stop
