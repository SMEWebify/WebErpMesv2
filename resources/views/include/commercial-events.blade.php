{{-- Événements commerciaux : onglet de la fiche opportunité et de la fiche société.
     Attend $events, $routeId (paramètre ignoré des routes), $owner (champs cachés : opportunities_id
     ou companies_id), $UsersSelect ; facultatifs : $opportunityChoices (colonne + choix de
     l'opportunité, fiche société), $returnTo ('company' : retour sur la fiche société). --}}
        <div class="row">
          <div class="col-md-6 card-primary">
            <x-adminlte-card title="{{ __('general_content.events_trans_key') }}" theme="primary" maximizable>
              <div class="table-responsive p-0">
                <table class="table table-hover">
                  <thead>
                    <tr>
                      <th>{{ __('general_content.label_trans_key') }}</th>
                      @isset($opportunityChoices)<th>{{ __('general_content.opportunity_trans_key') }}</th>@endisset
                      <th>{{ __('general_content.type_trans_key') }}</th>
                      <th>{{ __('general_content.start_date_trans_key') }}</th>
                      <th>{{ __('general_content.end_date_trans_key') }}</th>
                      <th>{{ __('general_content.assigned_user_trans_key') }}</th>
                      <th></th>
                    </tr>
                  </thead>
                  <tbody>
                    @forelse ($events as $Event)
                    <tr>
                      <td>{{ $Event->label }}</td>
                      @isset($opportunityChoices)
                      <td>
                        @if ($Event->opportunity)
                          <a href="{{ route('opportunities.show', ['id' => $Event->opportunities_id]) }}">{{ $Event->opportunity->label }}</a>
                        @else
                          <span class="text-muted">{{ __('commercial_activities.no_opportunity') }}</span>
                        @endif
                      </td>
                      @endisset
                      <td>
                        @if($Event->type  == 1) <span class="badge text-bg-info">{{ __('general_content.activity_maketing_trans_key') }}</span> @endif
                        @if($Event->type  == 2) <span class="badge text-bg-warning">{{ __('general_content.internal_meeting_trans_key') }}</span> @endif
                        @if($Event->type  == 3) <span class="badge text-bg-primary">{{ __('general_content.onsite_visite_trans_key') }}</span> @endif
                        @if($Event->type  == 4) <span class="badge text-bg-success">{{ __('general_content.sales_meeting_trans_key') }}</span> @endif
                      </td>
                      <td>{{ $Event->start_date }}</td>
                      <td>{{ $Event->end_date }}</td>
                      <td>{{ $Event->user->name ?? '' }}</td>
                      <td class="py-0 align-middle">
                        <!-- Button Modal -->
                        <x-ButtonTextEdit :modalTarget="'Event' . $Event->id" />
                        <!-- Modal {{ $Event->id }} -->
                        <form method="POST" action="{{ route('opportunities.update.event', ['id' => $routeId]) }}" enctype="multipart/form-data">
                          @csrf
                @if (! empty($returnTo))<input type="hidden" name="return_to" value="{{ $returnTo }}">@endif
                          <x-adminlte-modal id="Event{{ $Event->id }}" title="Update {{ $Event->label }}" theme="teal" icon="fa fa-pen" size='lg' disable-animations>
                            <div class="card-body">
                              <div class="mb-3">
                                <label for="label">{{__('general_content.label_trans_key') }}</label>
                                <div class="input-group">
                                  <span class="input-group-text"><i class="fas fa-tags"></i></span>
                                  <input type="text" class="form-control" name="label"  id="label" placeholder="{{__('general_content.label_trans_key') }}" value="{{ $Event->label }}">
                                  <input type="hidden"  name="id"  id="id" value="{{ $Event->id }}" >
                                </div>
                              </div>
                              <div class="mb-3">
                                <label for="type">{{ __('general_content.type_trans_key') }}</label>
                                <div class="input-group">
                                  <span class="input-group-text"><i class="fas fa-exclamation"></i></span>
                                  <select class="form-select" name="type" id="type">
                                    <option value="1" @if($Event->type == 1 ) Selected @endif>{{ __('general_content.activity_maketing_trans_key') }}</option>
                                    <option value="2" @if($Event->type == 2  ) Selected @endif>{{ __('general_content.internal_meeting_trans_key') }}</option>
                                    <option value="3" @if($Event->type == 3 ) Selected @endif>{{ __('general_content.onsite_visite_trans_key') }}</option>
                                    <option value="4" @if($Event->type == 4  ) Selected @endif>{{ __('general_content.sales_meeting_trans_key') }}</option>
                                  </select>
                                </div>
                              </div>
                              <div class="mb-3">
                                <label for="start_date">{{ __('general_content.start_date_trans_key') }}</label>
                                <input type="date" class="form-control" name="start_date"  id="start_date"  value="{{ $Event->start_date }}" >
                              </div>
                              <div class="mb-3">
                                <label for="end_date">{{ __('general_content.end_date_trans_key') }}</label>
                                <input type="date" class="form-control" name="end_date"  id="end_date"  value="{{ $Event->end_date }}" >
                              </div>
                              @include('include.opportunity-user-select', ['selected' => $Event->user_id])
                              <div class="mb-3">
                                <x-FormTextareaComment  comment="{{ $Event->comment }}" />
                              </div>
                            </div>
                            <x-slot name="footerSlot">
                              <x-adminlte-button class="rounded-0" type="submit" label="{{ __('general_content.update_trans_key') }}" theme="info" icon="fas fa-lg fa-save"/>
                            </x-slot>
                          </x-adminlte-modal>
                        </form>
                      </td>
                    </tr>
                    @empty
                    <x-EmptyDataLine col="{{ isset($opportunityChoices) ? 7 : 6 }}" text="{{ __('general_content.no_data_trans_key') }}"  />
                    @endforelse
                  </tbody>
                  <tfoot>
                    <tr>
                      <th>{{ __('general_content.label_trans_key') }}</th>
                      @isset($opportunityChoices)<th>{{ __('general_content.opportunity_trans_key') }}</th>@endisset
                      <th>{{ __('general_content.type_trans_key') }}</th>
                      <th>{{ __('general_content.start_date_trans_key') }}</th>
                      <th>{{ __('general_content.end_date_trans_key') }}</th>
                      <th>{{ __('general_content.assigned_user_trans_key') }}</th>
                      <th></th>
                    </tr>
                  </tfoot>
                </table>
              </div>
            </x-adminlte-card>
          </div>
          <div class="col-md-6">
            <form  method="POST" action="{{ route('opportunities.store.event', ['id' => $routeId]) }}" class="form-horizontal" enctype="multipart/form-data">
              <x-adminlte-card title="{{ __('general_content.new_event_trans_key') }}" theme="secondary" maximizable>
                @csrf
                @if (! empty($returnTo))<input type="hidden" name="return_to" value="{{ $returnTo }}">@endif
                <div class="mb-3">
                  <label for="label">{{__('general_content.label_trans_key') }}</label>
                  <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-tags"></i></span>
                    <input type="text" class="form-control" name="label"  id="label" placeholder="{{__('general_content.label_trans_key') }}" >
                    @foreach ($owner as $ownerField => $ownerValue)
                    <input type="hidden" name="{{ $ownerField }}" value="{{ $ownerValue }}">
                    @endforeach
                  </div>
                </div>
                @isset($opportunityChoices)
                <div class="mb-3">
                  <label for="new_events_opportunity">{{ __('general_content.opportunity_trans_key') }}</label>
                  <select class="form-select" name="opportunities_id" id="new_events_opportunity">
                    <option value="">{{ __('commercial_activities.no_opportunity_option') }}</option>
                    @foreach ($opportunityChoices as $choice)
                      <option value="{{ $choice->id }}">{{ $choice->label }}</option>
                    @endforeach
                  </select>
                </div>
                @endisset
                <div class="mb-3">
                  <label for="type">{{ __('general_content.type_trans_key') }}</label>
                  <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-exclamation"></i></span>
                    <select class="form-select" name="type" id="type">
                      <option value="1" >{{ __('general_content.activity_maketing_trans_key') }}</option>
                      <option value="2" >{{ __('general_content.internal_meeting_trans_key') }}</option>
                      <option value="3" >{{ __('general_content.onsite_visite_trans_key') }}</option>
                      <option value="4" >{{ __('general_content.sales_meeting_trans_key') }}</option>
                    </select>
                  </div>
                </div>
                <div class="mb-3">
                  <label for="start_date">{{ __('general_content.start_date_trans_key') }}</label>
                  <input type="date" class="form-control" name="start_date"  id="start_date"  >
                </div>
                <div class="mb-3">
                  <label for="end_date">{{ __('general_content.end_date_trans_key') }}</label>
                  <input type="date" class="form-control" name="end_date"  id="end_date"  >
                </div>
                @include('include.opportunity-user-select', ['selected' => auth()->id()])
                <div class="mb-3">
                  <label>{{ __('general_content.comment_trans_key') }}</label>
                  <textarea class="form-control" rows="3" name="comment"  placeholder="..."></textarea>
                </div>
                <x-slot name="footerSlot">
                  <x-adminlte-button class="rounded-0" type="submit" label="{{ __('general_content.submit_trans_key') }}" theme="danger" icon="fas fa-lg fa-save"/>
                </x-slot>
              </x-adminlte-card>
            </form>
          </div>
        </div>
