@extends('adminlte::page')

@section('title', __('general_content.opportunity_trans_key')  . ' - ' . $Opportunity->label)
@section('plugins.Quill', true)

@php
$affairEndpoints = [
    'summary'  => route('opportunities.json.summary', $Opportunity->id),
    'timeline' => route('opportunities.json.timeline', $Opportunity->id),
];
$oppSteps = json_encode([
    ['value' => 1, 'label' => __('general_content.new_trans_key')],
    ['value' => 2, 'label' => __('general_content.quote_made_trans_key')],
    ['value' => 3, 'label' => __('general_content.negotiation_trans_key')],
    ['value' => 4, 'label' => __('general_content.closed_won_trans_key')],
    ['value' => 5, 'label' => __('general_content.closed_lost_trans_key')],
    ['value' => 6, 'label' => __('general_content.informational_trans_key')],
]);
$riskEndpoints = [
    'index'  => route('opportunities.json.risks', $Opportunity->id),
    'store'  => route('opportunities.json.risks.store', $Opportunity->id),
    'update' => route('opportunities.json.risks.update', ['id' => $Opportunity->id, 'risk' => '__RISK__']),
];
$riskCount = \App\Models\Workflow\AffairRisk::where('opportunities_id', $Opportunity->id)->count();
$riskUsers = \App\Models\User::orderBy('name')->get(['id', 'name']);
$lossDialog = app(\App\Services\Workflow\LossReasonRecorder::class)->dialog($Opportunity, 'opportunity')
    + ['endpoint' => route('opportunities.json.loss-reason', $Opportunity->id)];
@endphp

@section('content_header')
    <x-document-header :h1="__('general_content.opportunity_trans_key') . ' : ' . $Opportunity->label"
                       previous="{{ $previousUrl }}" list="{{ route('opportunities') }}" next="{{ $nextUrl }}"
                       :steps="$oppSteps" statu="{{ $Opportunity->statu }}"
                       endpoint="{{ route('opportunities.json.statu', $Opportunity->id) }}"
                       redirect="{{ route('opportunities.show', $Opportunity->id) }}"
                       :loss="$lossDialog">
        <x-slot name="help"><x-guide-help guide="vente-complete" section="transformer-le-lead-en-opportunite" /></x-slot>
    </x-document-header>
@stop

@section('right-sidebar')

@section('content')


<div class="card mb-3">
  <div class="card-header p-2">
    <ul class="nav nav-pills">
      <li class="nav-item"><a class="nav-link active" href="#Summary" data-bs-toggle="tab"><i class="fas fa-tachometer-alt"></i> {{ __('affairs.summary_tab') }}</a></li>
      <li class="nav-item"><a class="nav-link" href="#Opportunity" data-bs-toggle="tab">{{ __('general_content.opportunity_info_trans_key') }}</a></li>
      <li class="nav-item"><a class="nav-link" href="#Risks" data-bs-toggle="tab"><i class="fas fa-shield-alt"></i> {{ __('affairs.risks.tab') }} ({{ $riskCount }})</a></li>
      <li class="nav-item"><a class="nav-link" href="#TimeLine" data-bs-toggle="tab"><i class="fas fa-stream"></i> {{ __('affairs.timeline_tab') }}</a></li>
      <li class="nav-item"><a class="nav-link" href="#Activities" data-bs-toggle="tab">{{ __('general_content.activities_trans_key') }} ({{ count($ActivitiesList) }})</a></li>
      <li class="nav-item"><a class="nav-link" href="#Events" data-bs-toggle="tab">{{ __('general_content.events_trans_key') }} ({{ count($EventsList) }})</a></li>
      <li class="nav-item"><a class="nav-link" href="#Visits" data-bs-toggle="tab"><i class="fas fa-mobile-alt"></i> {{ __('visits.visits') }} ({{ count($VisitsList) }})</a></li>
      <li class="nav-item"><a class="nav-link" href="#Documents" data-bs-toggle="tab"><i class="far fa-folder-open"></i> {{ __('general_content.documents_trans_key') }} ({{ count($Opportunity->files) }})</a></li>
      <li class="nav-item"><a class="nav-link" href="#Logs" data-bs-toggle="tab">Logs</a></li>
    </ul>
  </div>
  <!-- /.card-header -->
  <div class="card-body">
    <div class="tab-content">
      <div class="tab-pane active" id="Summary">
        <div data-react="affair-summary"
             data-endpoints='@json($affairEndpoints, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
             data-trans='@json(__('affairs'), JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
             data-locale="{{ app()->getLocale() }}"
             data-currency="{{ app('Factory')->curency ?? 'EUR' }}"></div>
      </div>
      <div class="tab-pane" id="Opportunity">
        <x-relational-breadcrumb :entity="$Opportunity" />
        <div class="row">
          <div class="col-md-9">
            @include('include.alert-result')
            <form method="POST" action="{{ route('opportunities.update', ['id' => $Opportunity->id]) }}" enctype="multipart/form-data">
              @csrf 
              <x-adminlte-card title="{{ __('general_content.informations_trans_key') }}" theme="danger" theme-mode="outline" maximizable>
                <div class="row">
                  <div class="mb-3 col-md-6">
                    @include('include.form.form-input-label',['label' =>__('general_content.name_opportunity_trans_key'), 'Value' =>  $Opportunity->label])
                  </div>
                  <div class="mb-3 col-md-6">
                    @include('include.form.form-select-affair-category',['affairCategoryId' => $Opportunity->affair_category_id])
                  </div>
                </div>
                <div class="row">
                  <div class="col-md-6">
                    @include('include.opportunity-user-select', ['selected' => $Opportunity->user_id])
                  </div>
                </div>
                @if($Opportunity->companie['active'] == 1)
                  <div class="row">
                    <label for="CutomerInfo" class="text-info">{{ __('general_content.customer_info_trans_key') }}</label>
                  </div>
                  <div class="row">
                    <div class="mb-3 col-md-12">
                      @if($Opportunity->opportunities_id or $Opportunity->statu != 1)
                          {{ __('general_content.companie_trans_key') }} :  <x-CompanieButton id="{{ $Opportunity->companie['id'] }}" :label="$Opportunity->companie['label']"  />
                          <input type="hidden" name="companies_id" value="{{ $Opportunity->companies_id }}">
                      @else
                          @include('include.form.form-select-companie',['companiesId' =>  $Opportunity->companies_id])
                      @endif
                    </div>
                  </div>
                  <div class="row">
                    <div class="mb-3 col-md-6">
                      @include('include.form.form-select-adress',['adressId' =>   $Opportunity->companies_addresses_id])
                    </div>
                    <div class="mb-3 col-md-6">
                      @include('include.form.form-select-contact',['contactId' =>   $Opportunity->companies_contacts_id])
                    </div>
                  </div>
                  @else
                  <input type="hidden" name="companies_id" value="{{ $Opportunity->companies_id }}">
                  <input type="hidden" name="customer_reference" value="{{ $Opportunity->customer_reference }}">
                  <input type="hidden" name="companies_addresses_id" value="{{ $Opportunity->companies_addresses_id }}">
                  <input type="hidden" name="companies_contacts_id" value="{{ $Opportunity->companies_contacts_id }}">
                  <x-adminlte-alert theme="info" title="Info">
                    The customer <x-CompanieButton id="{{ $Opportunity->companie['id'] }}" :label="$Opportunity->companie['label']"  /> is currently disabled, you cannot change the you cannot change the customer name, contact and address.
                  </x-adminlte-alert>
                  @endif
                  <div class="row">
                    <label for="GeneralInfo">{{ __('general_content.general_information_trans_key') }}</label>
                  </div>
                  <div class="row">
                    <div class="mb-3 col-md-6">
                      <x-adminlte-input type="number" name="probality" label="{{ __('general_content.probality_trans_key') }}" placeholder="50" value="{{  $Opportunity->probality }}" label-class="text-success">
                        <x-slot name="prependSlot">
                            <div class="input-group-text text-bg-success bg-gradient">
                                <i class="fas fa-percentage"></i>
                            </div>
                        </x-slot>
                      </x-adminlte-input>
                    </div>
                    <div class="mb-3 col-md-6">
                      <x-adminlte-input  type="number" name="budget" label="{{ __('general_content.budget_trans_key') }}" placeholder="0" value="{{  $Opportunity->budget }}" label-class="text-success">
                        <x-slot name="prependSlot">
                          <span class="input-group-text">{{ $Factory->curency }}</span>
                        </x-slot>
                      </x-adminlte-input>
                    </div>
                  </div>
                  <div class="row">
                    <div class="col-12">
                        @php
                        $config = [
                            "height" => "200",
                            "toolbar" => [
                                // [groupName, [list of button]]
                                ['style', ['bold', 'italic', 'underline', 'clear']],
                                ['font', ['strikethrough', 'superscript', 'subscript']],
                                ['fontsize', ['fontsize']],
                                ['color', ['color']],
                                ['para', ['ul', 'ol', 'paragraph']],
                                ['height', ['height']],
                                ['table', ['table']],
                                ['insert', ['link', 'picture', 'video']],
                                ['view', ['fullscreen', 'codeview', 'help']],
                            ],
                        ]
                        @endphp
                        <x-adminlte-text-editor name="comment" label="{{ __('general_content.comment_trans_key') }}" label-class="text-primary"
                            igroup-size="sm" placeholder="..." :config="$config"> 
                            {{  $Opportunity->comment }}
                        </x-adminlte-text-editor>
                        @include('include.ai-rewrite-rich', ['target' => 'comment', 'personal' => true])
                    </div>
                  </div>
                  <x-slot name="footerSlot">
                    <x-adminlte-button class="rounded-0" type="submit" label="{{ __('general_content.update_trans_key') }}" theme="info" icon="fas fa-lg fa-save"/>
                  </x-slot>
              </x-adminlte-card>
            </form>
          </div>
          <div class="col-md-3">
            <x-adminlte-card title="{{ __('general_content.options_trans_key') }}" theme="secondary" theme-mode="outline" collapsible="collapsed" maximizable>
              <x-slot name="toolsSlot">
                <x-guide-help guide="vente-complete" section="etablir-le-devis" />
              </x-slot>
              <p>
                <a class="btn btn-success btn-sm" href="{{ route('opportunities.store.quote', ['id' => $Opportunity->id ]) }}">
                  <i class="fas fa-folder"></i>
                  {{ __('general_content.new_quote_trans_key') }}
                </a>
              </p>
              <p><x-ButtonTextEmail route="{{ route('email.create', ['type' => 'opportunity', 'id' => $Opportunity->id]) }}" /></p>
              @forelse($Opportunity->Quotes as $Quote)
                <hr>
                <x-QuoteButton id="{{ $Quote->id }}" code="{{ $Quote->code }}"  />
                <x-ButtonTextPDF route="{{ route('pdf.quote', ['Document' => $Quote->id])}}" /><br/>
              @empty
              {{ __('general_content.no_data_trans_key') }}
              @endforelse
            </x-adminlte-card>
            @include('include.email-list', ['mailsList' => $Opportunity->emailLogs])
          </div>
        </div>
      </div>   
      <div class="tab-pane" id="Risks">
        <div data-react="affair-risks"
             data-endpoints='@json($riskEndpoints, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
             data-trans='@json(__('affairs'), JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
             data-users='@json($riskUsers, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
             data-can-edit="{{ auth()->user()->can('opportunities-menu') ? '1' : '0' }}"
             data-locale="{{ app()->getLocale() }}"></div>
      </div>
      <div class="tab-pane" id="TimeLine">
        <div data-react="affair-timeline"
             data-endpoint="{{ $affairEndpoints['timeline'] }}"
             data-trans='@json(__('affairs') + ['delays' => __('order_delays')], JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG)'
             data-locale="{{ app()->getLocale() }}"
             data-currency="{{ app('Factory')->curency ?? 'EUR' }}"></div>
      </div>
      <div class="tab-pane " id="Activities">
        @include('include.commercial-activities', ['activities' => $ActivitiesList, 'routeId' => $Opportunity->id, 'owner' => ['opportunities_id' => $Opportunity->id]])
      </div>
      <div class="tab-pane " id="Events">
        @include('include.commercial-events', ['events' => $EventsList, 'routeId' => $Opportunity->id, 'owner' => ['opportunities_id' => $Opportunity->id]])
      </div>
      <div class="tab-pane" id="Visits">
        <a href="{{ route('opportunities.visit', $Opportunity->id) }}" class="btn btn-primary mb-3">
          <i class="fas fa-mobile-alt"></i> {{ __('visits.open_visit') }}
        </a>
        <div class="table-responsive p-0">
          <table class="table table-hover">
            <thead>
              <tr>
                <th>{{ __('visits.visited_at') }}</th>
                <th>{{ __('general_content.assigned_user_trans_key') }}</th>
                <th>{{ __('visits.measurements') }}</th>
                <th>{{ __('general_content.status_trans_key') }}</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              @forelse ($VisitsList as $Visit)
              <tr>
                <td>{{ $Visit->visited_at->format('d/m/Y H:i') }}</td>
                <td>{{ $Visit->user->name ?? '' }}</td>
                <td>{{ count($Visit->measurements ?? []) }}</td>
                <td>
                  @if($Visit->isDraft())
                    <span class="badge text-bg-secondary">{{ __('visits.draft') }}</span>
                  @else
                    <span class="badge text-bg-success">{{ __('visits.validated') }}</span>
                  @endif
                </td>
                <td>
                  <a href="{{ route('opportunities.visit', ['id' => $Opportunity->id, 'visit' => $Visit->id]) }}" class="btn btn-sm btn-outline-primary">
                    {{ $Visit->isDraft() ? __('visits.continue') : __('visits.view') }}
                  </a>
                </td>
              </tr>
              @empty
              <tr><td colspan="5" class="text-muted">{{ __('visits.no_visit') }}</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
      <div class="tab-pane" id="Documents">
        @include('include.file-manager-mount', [
          'fileableType' => 'opportunity',
          'fileableId'   => $Opportunity->id,
        ])
      </div>
      <div class="tab-pane " id="Logs">
        @include('include.logs-viewer-mount', ['logsSubjectType' => 'App\Models\Workflow\Opportunities', 'logsSubjectId' => $Opportunity->id])
      </div>
    </div>
  <!-- /.card-body -->
  </div>
<!-- /.card -->

@stop

@section('css')
  @viteReactRefresh
  @vite(['resources/sass/app.scss', 'resources/js/app.js'])
@stop

@section('js')
<script>
    // Ouvre l'onglet ciblé par l'ancre (liens du calendrier commercial : #Activities, #Events)
    (function () {
        var hash = window.location.hash;
        var link = hash ? document.querySelector('a[data-bs-toggle="tab"][href="' + CSS.escape(hash) + '"]') : null;
        if (link) {
            bootstrap.Tab.getOrCreateInstance(link).show();
        }
    })();
</script>
@stop