{{-- Champs d'une nouvelle demande d'absence ; $manage = choix du salarié (RH). --}}
@if($manage)
<div class="mb-3">
  <label for="user_id">{{ __('general_content.user_trans_key') }}</label>
  <div class="input-group">
    <span class="input-group-text"><i class="fas fa-user"></i></span>
    <select class="form-select" name="user_id" id="user_id">
      @foreach ($userSelect as $item)
      <option value="{{ $item->id }}" @selected($item->id == auth()->id())>{{ $item->name }}</option>
      @endforeach
    </select>
  </div>
</div>
@else
<input type="hidden" name="user_id" id="user_id" value="{{ Auth::id() }}">
@endif
<div class="mb-3">
  <label for="leave_type_id">{{ __('general_content.leave_type_trans_key') }}</label>
  <select class="form-select" name="leave_type_id" id="leave_type_id">
      <option value="">--</option>
      @foreach($LeaveTypes as $LeaveType)
          <option value="{{ $LeaveType->id }}">{{ $LeaveType->label }}</option>
      @endforeach
  </select>
</div>
<div class="mb-3">
  <label for="absence_type">{{ __('general_content.absence_type_trans_key') }}</label>
  <select class="form-select" name="absence_type" id="absence_type">
      <option value="1">{{ __('general_content.full_day_absence_trans_key') }}</option>
      <option value="2">{{ __('general_content.1_half_day_absence_trans_key') }}</option>
      <option value="3">{{ __('general_content.2_half_day_absence_trans_key') }}</option>
      <option value="4">{{ __('general_content.absence_in_hours_trans_key') }}</option>
  </select>
</div>
<div class="mb-3">
  <label for="absence_type_day">{{ __('general_content.absence_type_day_trans_key') }}</label>
  <select class="form-select" name="absence_type_day" id="absence_type_day">
      <option value="1">{{ __('general_content.calendar_trans_key') }}</option>
      <option value="2">{{ __('general_content.workable_day_trans_key') }}</option>
      <option value="3">{{ __('general_content.worked_day_trans_key') }}</option>
  </select>
</div>
<div class="mb-3">
  <label for="start_date">{{ __('general_content.start_date_trans_key') }}</label>
  <input type="date" class="form-control" name="start_date"  id="start_date" >
</div>
<div class="mb-3">
  <label for="end_date">{{ __('general_content.end_date_trans_key') }}</label>
  <input type="date" class="form-control" name="end_date"  id="end_date" >
</div>
<div class="mb-3">
  <label for="hours_count">{{ __('general_content.absence_in_hours_trans_key') }}</label>
  <input type="number" step="0.25" min="0" max="24" class="form-control" name="hours_count" id="hours_count">
</div>
<div class="mb-3">
  <label for="comment">{{ __('general_content.comment_trans_key') }}</label>
  <input type="text" class="form-control" name="comment" id="comment">
</div>
