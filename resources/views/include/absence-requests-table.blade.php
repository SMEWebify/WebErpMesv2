{{-- Demandes d'absence : profil du salarié ($manage = false : ses demandes, modifiables tant
     qu'elles sont à valider) et écran Temps des RH ($manage = true : salarié et statut). --}}
<div class="table-responsive p-0">
  <table class="table table-hover">
    <thead>
      <tr>
        <th>{{ __('general_content.user_trans_key') }}</th>
        <th>{{ __('general_content.leave_type_trans_key') }}</th>
        <th>{{ __('general_content.type_trans_key') }}</th>
        <th>{{ __('general_content.type_of_day_trans_key') }}</th>
        <th>{{__('general_content.status_trans_key') }}</th>
        <th>{{ __('general_content.start_date_trans_key') }}</th>
        <th>{{ __('general_content.end_date_trans_key') }}</th>
        <th class="text-end">{{ __('general_content.leave_days_trans_key') }}</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      @forelse ($TimesAbsences as $TimesAbsence)
      <tr>
        <td>{{ $TimesAbsence->User['name'] }}</td>
        <td>
          @if($TimesAbsence->leaveType)
            <span class="badge" style="background-color: {{ $TimesAbsence->leaveType->color ?? '#6c757d' }}">&nbsp;</span>
            {{ $TimesAbsence->leaveType->label }}
          @else
            <span class="text-muted">—</span>
          @endif
        </td>
        <td>
          @if($TimesAbsence->absence_type  == 1){{ __('general_content.full_day_absence_trans_key') }} @endif
          @if($TimesAbsence->absence_type  == 2){{ __('general_content.1_half_day_absence_trans_key') }} @endif
          @if($TimesAbsence->absence_type  == 3){{ __('general_content.2_half_day_absence_trans_key') }} @endif
          @if($TimesAbsence->absence_type  == 4){{ __('general_content.absence_in_hours_trans_key') }} @endif
        </td>
        <td>
          @if($TimesAbsence->absence_type_day  == 1){{ __('general_content.calendar_trans_key') }} @endif
          @if($TimesAbsence->absence_type_day  == 2){{ __('general_content.workable_day_trans_key') }} @endif
          @if($TimesAbsence->absence_type_day  == 3){{ __('general_content.worked_day_trans_key') }} @endif
        </td>
        <td>
          @if($TimesAbsence->statu  == 1){{ __('general_content.to_validate_trans_key') }} @endif
          @if($TimesAbsence->statu  == 2){{ __('general_content.validate_trans_key') }} @endif
          @if($TimesAbsence->statu  == 3){{ __('general_content.unvalidate_trans_key') }} @endif
        </td>
        <td>{{ $TimesAbsence->start_date }}</td>
        <td>{{ $TimesAbsence->end_date }}</td>
        <td class="text-end">{{ number_format((float) $TimesAbsence->days_count, 2, ',', ' ') }}</td>
        <td class=" py-0 align-middle">
          @if($manage || $TimesAbsence->statu == 1)
      <!-- Button Modal -->
          <x-button-text-edit :modalTarget="'TimesAbsence' . $TimesAbsence->id" />
          <!-- Modal {{ $TimesAbsence->id }} -->
          <x-adminlte-modal id="TimesAbsence{{ $TimesAbsence->id }}" title="Update {{ $TimesAbsence->label }}" theme="teal" icon="fa fa-pen" size='lg' disable-animations>
            <form method="POST" action="{{ route('times.absence.update', ['id' => $TimesAbsence->id]) }}" enctype="multipart/form-data">
              @csrf
              <div class="card-body">
                @if($manage)
                <div class="mb-3">
                  <label for="user_id">{{ __('general_content.user_trans_key') }}</label>
                  <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-user"></i></span>
                    <select class="form-select" name="user_id" id="user_id">
                      @foreach ($userSelect as $item)
                      <option value="{{ $item->id }}" @if($TimesAbsence->user_id == $item->id  ) Selected @endif>{{ $item->name }}</option>
                      @endforeach
                    </select>
                  </div>
                </div>
                @else
                <input type="hidden" name="user_id" value="{{ Auth::id() }}">
                @endif
                <div class="mb-3">
                  <label>{{ __('general_content.leave_type_trans_key') }}</label>
                  <select class="form-select" name="leave_type_id">
                      <option value="">--</option>
                      @foreach($LeaveTypes as $LeaveType)
                          <option value="{{ $LeaveType->id }}" @if($TimesAbsence->leave_type_id == $LeaveType->id) Selected @endif>{{ $LeaveType->label }}</option>
                      @endforeach
                  </select>
                </div>
                <div class="mb-3">
                  <label for="absence_type">{{ __('general_content.absence_type_trans_key') }}</label>
                  <select class="form-select" name="absence_type" id="absence_type">
                      <option value="1" @if($TimesAbsence->absence_type == 1  ) Selected @endif>{{ __('general_content.full_day_absence_trans_key') }}</option>
                      <option value="2" @if($TimesAbsence->absence_type == 2  ) Selected @endif>{{ __('general_content.1_half_day_absence_trans_key') }}</option>
                      <option value="3" @if($TimesAbsence->absence_type == 3  ) Selected @endif>{{ __('general_content.2_half_day_absence_trans_key') }}</option>
                      <option value="4" @if($TimesAbsence->absence_type == 4  ) Selected @endif>{{ __('general_content.absence_in_hours_trans_key') }}</option>
                  </select>
                </div>
                <div class="mb-3">
                  <label for="absence_type_day">{{ __('general_content.absence_type_day_trans_key') }}</label>
                  <select class="form-select" name="absence_type_day" id="absence_type_day">
                      <option value="1" @if($TimesAbsence->absence_type_day == 1  ) Selected @endif>{{ __('general_content.calendar_trans_key') }}</option>
                      <option value="2" @if($TimesAbsence->absence_type_day == 2  ) Selected @endif>{{ __('general_content.workable_day_trans_key') }}</option>
                      <option value="3" @if($TimesAbsence->absence_type_day == 3  ) Selected @endif>{{ __('general_content.worked_day_trans_key') }}</option>
                  </select>
                </div>
                @if($manage)
                <div class="mb-3">
                  <label for="statu">{{ __('general_content.statu_trans_key') }}</label>
                  <select class="form-select" name="statu" id="statu">
                      <option value="1" @if($TimesAbsence->statu == 1  ) Selected @endif>{{ __('general_content.to_validate_trans_key') }}</option>
                      <option value="2" @if($TimesAbsence->statu == 2  ) Selected @endif>{{ __('general_content.validate_trans_key') }}</option>
                      <option value="3" @if($TimesAbsence->statu == 3  ) Selected @endif>{{ __('general_content.unvalidate_trans_key') }}</option>
                  </select>
                </div>
                @endif
                <div class="mb-3">
                  <label for="start_date">{{ __('general_content.start_date_trans_key') }}</label>
                  <input type="date" class="form-control" name="start_date"  id="start_date" value="{{ $TimesAbsence->start_date }}">
                </div>
                <div class="mb-3">
                  <label for="end_date">{{ __('general_content.end_date_trans_key') }}</label>
                  <input type="date" class="form-control" name="end_date"  id="end_date" value="{{ $TimesAbsence->end_date }}">
                </div>
                <div class="mb-3">
                  <label>{{ __('general_content.absence_in_hours_trans_key') }}</label>
                  <input type="number" step="0.25" min="0" max="24" class="form-control" name="hours_count" value="{{ $TimesAbsence->hours_count }}">
                </div>
                <div class="mb-3">
                  <label>{{ __('general_content.comment_trans_key') }}</label>
                  <input type="text" class="form-control" name="comment" value="{{ $TimesAbsence->comment }}">
                </div>
              </div>
              <div class="card-footer">
                <x-adminlte-button class="rounded-0" type="submit" label="{{ __('general_content.update_trans_key') }}" theme="info" icon="fas fa-lg fa-save"/>
              </div>
            </form>
          </x-adminlte-modal>
      @endif
        </td>
      </tr>
      @empty
        <x-EmptyDataLine col="9" text="{{ __('general_content.no_data_trans_key') }}"  />
      @endforelse
    </tbody>
    <tfoot>
      <tr>
        <th>{{ __('general_content.user_trans_key') }}</th>
        <th>{{ __('general_content.leave_type_trans_key') }}</th>
        <th>{{ __('general_content.type_trans_key') }}</th>
        <th>{{ __('general_content.type_of_day_trans_key') }}</th>
        <th>{{__('general_content.status_trans_key') }}</th>
        <th>{{ __('general_content.start_date_trans_key') }}</th>
        <th>{{ __('general_content.end_date_trans_key') }}</th>
        <th class="text-end">{{ __('general_content.leave_days_trans_key') }}</th>
        <th></th>
      </tr>
    </tfoot>
  </table>
</div>
