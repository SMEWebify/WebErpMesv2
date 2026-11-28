{{--
    Domaine de validité commun au mode opératoire et à la qualification.
    $item : modèle ou null (création) ; $idp : préfixe des id ; $processRequired : bool.
--}}
@php($v = fn (string $field) => old($field, $item?->{$field}))
<div class="row">
  <div class="mb-3 col-md-3">
    <label for="{{ $idp }}process">{{ __('welding.process') }}</label>
    <input type="text" class="form-control @error('process') is-invalid @enderror" name="process" id="{{ $idp }}process"
           list="welding-processes" maxlength="20" value="{{ $v('process') }}" @required($processRequired) placeholder="135">
    @error('process')<span class="text-danger small">{{ $message }}</span>@enderror
  </div>
  <div class="mb-3 col-md-3">
    <label for="{{ $idp }}joint_type">{{ __('welding.joint_type') }}</label>
    <select class="form-select" name="joint_type" id="{{ $idp }}joint_type">
      <option value=""></option>
      @foreach ($options['joint_types'] as $value)
        <option value="{{ $value }}" @selected($v('joint_type') === $value)>{{ $value }}</option>
      @endforeach
    </select>
  </div>
  <div class="mb-3 col-md-3">
    <label for="{{ $idp }}material_group">{{ __('welding.material_group') }}</label>
    <input type="text" class="form-control" name="material_group" id="{{ $idp }}material_group" maxlength="40" value="{{ $v('material_group') }}" placeholder="FM1">
  </div>
  <div class="mb-3 col-md-3">
    <label for="{{ $idp }}filler_material">{{ __('welding.filler_material') }}</label>
    <input type="text" class="form-control" name="filler_material" id="{{ $idp }}filler_material" maxlength="80" value="{{ $v('filler_material') }}">
  </div>
</div>
<div class="row">
  <div class="mb-3 col-md-3">
    <label for="{{ $idp }}thickness_min">{{ __('welding.thickness_min') }}</label>
    <input type="number" step="0.01" min="0" class="form-control" name="thickness_min" id="{{ $idp }}thickness_min" value="{{ $v('thickness_min') }}">
  </div>
  <div class="mb-3 col-md-3">
    <label for="{{ $idp }}thickness_max">{{ __('welding.thickness_max') }}</label>
    <input type="number" step="0.01" min="0" class="form-control @error('thickness_max') is-invalid @enderror" name="thickness_max" id="{{ $idp }}thickness_max" value="{{ $v('thickness_max') }}">
    @error('thickness_max')<span class="text-danger small">{{ $message }}</span>@enderror
  </div>
  <div class="mb-3 col-md-3">
    <label for="{{ $idp }}diameter_min">{{ __('welding.diameter_min') }}</label>
    <input type="number" step="0.01" min="0" class="form-control" name="diameter_min" id="{{ $idp }}diameter_min" value="{{ $v('diameter_min') }}">
  </div>
  <div class="mb-3 col-md-3">
    <label for="{{ $idp }}positions">{{ __('welding.positions') }}</label>
    <input type="text" class="form-control" name="positions" id="{{ $idp }}positions" maxlength="80" value="{{ $v('positions') }}" placeholder="PA PB PF">
    <div class="form-text">{{ __('welding.positions_help') }} ({{ implode(' ', $options['positions']) }})</div>
  </div>
</div>
@once
<datalist id="welding-processes">
  @foreach ($options['processes'] as $value)
    <option value="{{ $value }}"></option>
  @endforeach
</datalist>
@endonce
