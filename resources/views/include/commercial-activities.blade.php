{{-- Activités commerciales : onglet de la fiche opportunité et de la fiche société.
     Attend $activities, $routeId (paramètre ignoré des routes), $owner (champs cachés : opportunities_id
     ou companies_id), $UsersSelect ; facultatifs : $opportunityChoices (colonne + choix de
     l'opportunité, fiche société), $returnTo ('company' : retour sur la fiche société). --}}
        <div class="row">
          <div class="col-md-6">
            <x-adminlte-card title="{{ __('general_content.activities_trans_key') }}" theme="primary" maximizable>
              <div class="table-responsive p-0">
                <table class="table table-hover">
                  <thead>
                    <tr>
                      <th>{{ __('general_content.label_trans_key') }}</th>
                      @isset($opportunityChoices)<th>{{ __('general_content.opportunity_trans_key') }}</th>@endisset
                      <th>{{ __('general_content.type_trans_key') }}</th>
                      <th>{{ __('general_content.statu_trans_key') }}</th>
                      <th>{{ __('general_content.priority_trans_key') }}</th>
                      <th>{{ __('general_content.due_date_trans_key') }}</th>
                      <th>{{ __('general_content.assigned_user_trans_key') }}</th>
                      <th></th>
                    </tr>
                  </thead>
                  <tbody>
                    @forelse ($activities as $Activity)
                    <tr>
                      <td>{{ $Activity->label }}</td>
                      @isset($opportunityChoices)
                      <td>
                        @if ($Activity->opportunity)
                          <a href="{{ route('opportunities.show', ['id' => $Activity->opportunities_id]) }}">{{ $Activity->opportunity->label }}</a>
                        @else
                          <span class="text-muted">{{ __('commercial_activities.no_opportunity') }}</span>
                        @endif
                      </td>
                      @endisset
                      <td>
                        @if($Activity->type  == 1) <span class="badge text-bg-info">{{ __('general_content.activity_maketing_trans_key') }}</span> @endif
                        @if($Activity->type  == 2) <span class="badge text-bg-warning">{{ __('general_content.email_send_trans_key') }}</span> @endif
                        @if($Activity->type  == 3) <span class="badge text-bg-primary">{{ __('general_content.pre_sakes_aactivity_trans_key') }}</span> @endif
                        @if($Activity->type  == 4) <span class="badge text-bg-success">{{ __('general_content.sales_activity_trans_key') }}</span> @endif
                        @if($Activity->type  == 5) <span class="badge text-bg-danger">{{ __('general_content.sales_telephone_call_trans_key') }}</span> @endif
                      </td>
                      <td>
                        @if($Activity->statu  == 1) <span class="badge text-bg-info">{{ __('general_content.no_start_trans_key') }}</span> @endif
                        @if($Activity->statu  == 2) <span class="badge text-bg-success">{{ __('general_content.in_progress_trans_key') }}</span> @endif
                        @if($Activity->statu  == 3) <span class="badge text-bg-success">{{ __('general_content.closed_trans_key') }}</span> @endif
                        @if($Activity->statu  == 4) <span class="badge text-bg-warning">{{ __('general_content.waiting_customer_data_trans_key') }}</span> @endif
                      </td>
                      <td>
                        @if(1 == $Activity->priority )  <span class="badge text-bg-danger">{{ __('general_content.burning_trans_key') }}</span>@endif
                        @if(2 == $Activity->priority )  <span class="badge text-bg-warning">{{ __('general_content.hot_trans_key') }}</span>@endif
                        @if(3 == $Activity->priority )  <span class="badge text-bg-primary">{{ __('general_content.lukewarm_trans_key') }}</span>@endif
                        @if(4 == $Activity->priority )  <span class="badge text-bg-success">{{ __('general_content.cold_trans_key') }}</span>@endif
                      </td>
                      <td>{{ $Activity->due_date }}</td>
                      <td>{{ $Activity->user->name ?? '' }}</td>
                      <td class="py-0 align-middle">
                        <!-- Button Modal -->
                        <x-ButtonTextEdit :modalTarget="'Activity' . $Activity->id" />
                        <!-- Modal {{ $Activity->id }} -->
                        <form method="POST" action="{{ route('opportunities.update.activity', ['id' => $routeId]) }}" enctype="multipart/form-data">
                          @csrf
                @if (! empty($returnTo))<input type="hidden" name="return_to" value="{{ $returnTo }}">@endif
                          <x-adminlte-modal id="Activity{{ $Activity->id }}" title="Update {{ $Activity->label }}" theme="teal" icon="fa fa-pen" size='lg' disable-animations>
                            <div class="card-body">
                              <div class="mb-3">
                                <label for="label">{{__('general_content.label_trans_key') }}</label>
                                <div class="input-group">
                                  <span class="input-group-text"><i class="fas fa-tags"></i></span>
                                  <input type="text" class="form-control" name="label"  id="label" placeholder="{{__('general_content.label_trans_key') }}" value="{{ $Activity->label }}">
                                  <input type="hidden"  name="id"  id="id" value="{{ $Activity->id }}" >
                                </div>
                              </div>
                              <div class="mb-3">
                                <label for="type">{{ __('general_content.type_trans_key') }}</label>
                                <div class="input-group">
                                  <span class="input-group-text"><i class="fas fa-exclamation"></i></span>
                                  <select class="form-select" name="type" id="type">
                                    <option value="1" @if($Activity->type == 1 ) Selected @endif>{{ __('general_content.activity_maketing_trans_key') }}</option>
                                    <option value="2" @if($Activity->type == 2  ) Selected @endif>{{ __('general_content.email_send_trans_key') }}</option>
                                    <option value="3" @if($Activity->type == 3 ) Selected @endif>{{ __('general_content.pre_sakes_aactivity_trans_key') }}</option>
                                    <option value="4" @if($Activity->type == 4  ) Selected @endif>{{ __('general_content.sales_activity_trans_key') }}</option>
                                    <option value="5" @if($Activity->type == 5  ) Selected @endif>{{ __('general_content.sales_telephone_call_trans_key') }}</option>
                                  </select>
                                </div>
                              </div>
                              <div class="mb-3">
                                <label for="statu">{{ __('general_content.statu_trans_key') }}</label>
                                <div class="input-group">
                                  <span class="input-group-text"><i class="fas fa-exclamation"></i></span>
                                  <select class="form-select" name="statu" id="statu">
                                    <option value="1" @if($Activity->statu == 1 ) Selected @endif>{{ __('general_content.no_start_trans_key') }}</option>
                                    <option value="2" @if($Activity->statu == 2  ) Selected @endif>{{ __('general_content.in_progress_trans_key') }}</option>
                                    <option value="3" @if($Activity->statu == 3 ) Selected @endif>{{ __('general_content.closed_trans_key') }}</option>
                                    <option value="4" @if($Activity->statu == 4  ) Selected @endif>{{ __('general_content.waiting_customer_data_trans_key') }}</option>
                                  </select>
                                </div>
                              </div>
                              <div class="mb-3">
                                <label for="priority">{{ __('general_content.priority_trans_key') }}</label>
                                <div class="input-group">
                                    <div class="input-group-text text-bg-success bg-gradient">
                                        <i class="fas fa-exclamation"></i>
                                    </div>
                                    <select class="form-select"  name="priority" id="priority">
                                        <option value="1"  @if($Activity->priority == 1 ) Selected @endif>{{ __('general_content.burning_trans_key') }}</option>
                                        <option value="2"  @if($Activity->priority == 2 ) Selected @endif>{{ __('general_content.hot_trans_key') }}</option>
                                        <option value="3"  @if($Activity->priority == 3 ) Selected @endif>{{ __('general_content.lukewarm_trans_key') }}</option>
                                        <option value="4"  @if($Activity->priority == 4 ) Selected @endif>{{ __('general_content.cold_trans_key') }}</option>
                                    </select>
                                </div>
                              </div>
                              <div class="mb-3">
                                <label for="due_date">{{ __('general_content.due_date_trans_key') }}</label>
                                <input type="date" class="form-control" name="due_date"  id="due_date"  value="{{ $Activity->due_date }}" >
                              </div>
                              @include('include.opportunity-user-select', ['selected' => $Activity->user_id])
                              <div class="mb-3">
                                <x-FormTextareaComment  comment="{{ $Activity->comment }}" />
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
                    <x-EmptyDataLine col="{{ isset($opportunityChoices) ? 8 : 7 }}" text="{{ __('general_content.no_data_trans_key') }}"  />
                    @endforelse
                  </tbody>
                  <tfoot>
                    <tr>
                      <th>{{ __('general_content.label_trans_key') }}</th>
                      @isset($opportunityChoices)<th>{{ __('general_content.opportunity_trans_key') }}</th>@endisset
                      <th>{{ __('general_content.type_trans_key') }}</th>
                      <th>{{ __('general_content.statu_trans_key') }}</th>
                      <th>{{ __('general_content.priority_trans_key') }}</th>
                      <th>{{ __('general_content.due_date_trans_key') }}</th>
                      <th>{{ __('general_content.assigned_user_trans_key') }}</th>
                      <th></th>
                    </tr>
                  </tfoot>
                </table>
              </div>
            </x-adminlte-card>
          </div>
          <div class="col-md-6">
            <form  method="POST" action="{{ route('opportunities.store.activity', ['id' => $routeId]) }}" class="form-horizontal" enctype="multipart/form-data">
              <x-adminlte-card title="{{ __('general_content.new_activity_trans_key') }}" theme="secondary" maximizable>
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
                  <label for="new_activities_opportunity">{{ __('general_content.opportunity_trans_key') }}</label>
                  <select class="form-select" name="opportunities_id" id="new_activities_opportunity">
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
                      <option value="2" >{{ __('general_content.email_send_trans_key') }}</option>
                      <option value="3" >{{ __('general_content.pre_sakes_aactivity_trans_key') }}</option>
                      <option value="4" >{{ __('general_content.sales_activity_trans_key') }}</option>
                      <option value="5" >{{ __('general_content.sales_telephone_call_trans_key') }}</option>
                    </select>
                  </div>
                </div>
                <div class="mb-3">
                  <label for="priority">{{ __('general_content.priority_trans_key') }}</label>
                  <div class="input-group">
                      <div class="input-group-text text-bg-success bg-gradient">
                          <i class="fas fa-exclamation"></i>
                      </div>
                      <select class="form-select"  name="priority" id="priority">
                          <option value="1" >{{ __('general_content.burning_trans_key') }}</option>
                          <option value="2" >{{ __('general_content.hot_trans_key') }}</option>
                          <option value="3" >{{ __('general_content.lukewarm_trans_key') }}</option>
                          <option value="4" >{{ __('general_content.cold_trans_key') }}</option>
                      </select>
                  </div>
                </div>
                <div class="mb-3">
                  <label for="due_date">{{ __('general_content.due_date_trans_key') }}</label>
                  <input type="date" class="form-control" name="due_date"  id="due_date"  >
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
