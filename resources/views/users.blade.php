@extends('adminlte::page')

@section('title', __('general_content.users_list_trans_key'))

@section('content_header')
  <h1>{{ __('general_content.users_list_trans_key') }} <x-guide-help guide="mise-en-route" section="roles-et-utilisateurs" /></h1>
@stop

@section('content')
  <div class="row">
      @foreach ($Users as $User)
      <div class="col-3">
        <x-adminlte-profile-widget name="{{ $User->name }}" desc="{{ $User->GetPrettyCreatedAttribute() }}" theme="primary"
          img="{{ $User->adminlte_image() }}">
          {{-- Annuaire ouvert à toute l'usine : e-mail professionnel seulement, le
               téléphone personnel reste dans la fiche salarié (RH). --}}
          <x-adminlte-profile-col-item class="text-primary" icon="far fa-envelope" title="E-mail" text="{{ $User->email }}" size=12 badge="primary"/>
        </x-adminlte-profile-widget>
      </div>
      @endforeach
  </div>
  <!-- /.row -->
  <div class="row">
    <div class="col-5">
      {{ $Users->links() }}
    </div>
  </div>
  <!-- /.row -->
</div>
@stop

@section('css')
@stop

@section('js')
@stop