@extends('adminlte::page')

@section('title', __('general_content.workshop_interface_trans_key'))

@section('content')
{{--
  Accueil atelier : des tuiles qui remplissent l'écran de la tablette (5 x 2, scanner sur deux lignes).
  Toute la tuile est cliquable — pas de petit bouton à viser avec des gants.
--}}
@php($canCut = auth()->user()->can('stock-cut-declare'))
<div class="ws-home @if($canCut) ws-home--more @endif">
    <a class="ws-tile ws-tile--scan" href="{{ route('workshop.scan') }}">
        <i class="ws-tile__icon fas fa-qrcode"></i>
        <span class="ws-tile__title">{{ __('scan_station.screen.title') }}</span>
        <span class="ws-tile__text">{{ __('scan_station.modes.' . \App\Services\Production\ScanStation::mode()) }}</span>
    </a>

    <a class="ws-tile ws-tile--station" href="{{ route('workshop.station') }}">
        <i class="ws-tile__icon fas fa-industry"></i>
        <span class="ws-tile__title">{{ __('workshop_station.title') }}</span>
        <span class="ws-tile__text">{{ __('workshop_station.tile_text') }}</span>
    </a>

    <a class="ws-tile ws-tile--tasks" href="{{ route('workshop.task.lines') }}">
        <i class="ws-tile__icon fas fa-tasks"></i>
        <span class="ws-tile__title">{{ __('general_content.tasks_list_trans_key') }}</span>
        <span class="ws-tile__text">{{ __('general_content.note_1_trans_key') }}</span>
    </a>

    <a class="ws-tile ws-tile--production" href="{{ route('workshop.task.statu') }}">
        <i class="ws-tile__icon fas fa-play-circle"></i>
        <span class="ws-tile__title">{{ __('general_content.production_declaration_trans_key') }}</span>
        <span class="ws-tile__text">{{ __('general_content.note_2_trans_key') }}</span>
    </a>

    <a class="ws-tile ws-tile--stock" href="{{ route('workshop.stock.detail') }}">
        <i class="ws-tile__icon fas fa-barcode"></i>
        <span class="ws-tile__title">Stocks</span>
        <span class="ws-tile__text">Scannez une étiquette de mouvement de stock</span>
    </a>

    <a class="ws-tile ws-tile--reports" href="{{ route('workshop.reports') }}">
        <i class="ws-tile__icon fas fa-chart-line"></i>
        <span class="ws-tile__title">Reports</span>
        <span class="ws-tile__text">Réalisé pointé, rebuts, charge machine, andon</span>
    </a>

    @if($canCut)
    <a class="ws-tile ws-tile--cut" href="{{ route('workshop.cut') }}">
        <i class="ws-tile__icon fas fa-cut"></i>
        <span class="ws-tile__title">{{ __('cut_declaration.title') }}</span>
        <span class="ws-tile__text">{{ __('cut_declaration.tile_text') }}</span>
    </a>
    @endif

    <a class="ws-tile ws-tile--receipt" href="{{ route('workshop.receipt') }}">
        <i class="ws-tile__icon fas fa-truck-loading"></i>
        <span class="ws-tile__title">{{ __('workshop_receipt.title') }}</span>
        <span class="ws-tile__text">{{ __('workshop_receipt.tile_text') }}</span>
    </a>

    <a class="ws-tile ws-tile--andon" href="{{ route('workshop.andon') }}">
        <i class="ws-tile__icon fas fa-bell"></i>
        <span class="ws-tile__title">{{ __('workshop_documents.andon') }}</span>
        <span class="ws-tile__text">{{ __('workshop_documents.andon_text') }}</span>
    </a>

    <a class="ws-tile ws-tile--documents" href="{{ route('workshop.documents') }}">
        <i class="ws-tile__icon fas fa-file-pdf"></i>
        <span class="ws-tile__title">{{ __('workshop_documents.title') }}</span>
        <span class="ws-tile__text">{{ __('workshop_documents.tile_text') }}</span>
    </a>
</div>
@stop

@section('css')
<style>
    /*
      La grille doit remplir la hauteur utile : on rend la chaîne AdminLTE flex
      (.app-main > .app-content > .container-fluid) et les enfants s'étirent.

      Le min-height déduit la seule navbar (3,5 rem) : sans ce recalcul une
      bande vide reste sous la 2e ligne de tuiles.
    */
    .app-main { display: flex; flex-direction: column; }
    .app-wrapper .app-main { min-height: calc(100vh - 3.5rem - 1px); }
    .app-main > .app-content { flex: 1 1 auto; display: flex; padding: 0; }
    .app-main > .app-content > .container-fluid { flex: 1 1 auto; display: flex; padding: 0; }

    .ws-home {
        flex: 1 1 auto;
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        grid-template-rows: 1fr 1fr;
        gap: 12px;
        padding: 12px;
        box-sizing: border-box;
    }
    /* Tuile « Déclarer une découpe » en plus : le scanner rend sa 2e ligne (5 x 2 plein). */
    .ws-home--more .ws-tile--scan { grid-row: auto; }

    .ws-tile {
        position: relative;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        padding: 1rem;
        border-radius: 10px;
        color: #fff;
        text-decoration: none;
        box-shadow: 0 3px 10px rgba(0, 0, 0, 0.22);
        transition: transform 0.08s ease-out, filter 0.08s ease-out;
        -webkit-tap-highlight-color: transparent;
        overflow: hidden;
    }

    .ws-tile:hover,
    .ws-tile:focus { color: #fff; text-decoration: none; filter: brightness(1.06); }

    /* Retour tactile : la tuile s'enfonce sous le doigt. */
    .ws-tile:active { transform: scale(0.97); filter: brightness(0.94); }

    .ws-tile__icon  { font-size: clamp(2.5rem, 7vh, 5rem); margin-bottom: 0.6rem; opacity: 0.95; }
    .ws-tile__title { font-size: clamp(1.25rem, 3.2vh, 2.25rem); font-weight: 700; line-height: 1.15; }
    .ws-tile__text  { font-size: clamp(0.85rem, 1.9vh, 1.15rem); margin-top: 0.35rem; opacity: 0.9; max-width: 90%; }

    /* Scanner : la tuile la plus utilisée au poste, sur toute la hauteur. */
    .ws-tile--scan       { background-color: #6f42c1; grid-row: span 2; }
    .ws-tile--tasks      { background-color: #17a2b8; }
    .ws-tile--production { background-color: #28a745; }
    .ws-tile--stock      { background-color: #dc3545; }
    .ws-tile--reports    { background-color: #ffc107; color: #212529; }
    .ws-tile--reports:hover,
    .ws-tile--reports:focus { color: #212529; }
    .ws-tile--receipt    { background-color: #fd7e14; }
    .ws-tile--documents  { background-color: #0d6efd; }
    .ws-tile--andon      { background-color: #6c757d; }
    .ws-tile--station    { background-color: #20c997; }
    .ws-tile--cut        { background-color: #6610f2; }

    /* Tablette en portrait : 2 colonnes, le scanner sur toute la largeur. */
    @media (max-width: 991px) {
        .ws-home {
            grid-template-columns: 1fr 1fr;
            grid-template-rows: none;
            grid-auto-rows: minmax(140px, 1fr);
        }
        .ws-tile--scan { grid-row: auto; grid-column: span 2; }
    }

    /* Téléphone en portrait : on empile plutôt que d'écraser les tuiles. */
    @media (max-width: 575px) {
        .ws-home {
            grid-template-columns: 1fr;
            grid-template-rows: none;
            grid-auto-rows: minmax(110px, 1fr);
        }
        .ws-tile--scan { grid-row: auto; grid-column: auto; }
        .ws-tile__text { display: none; }
    }
</style>
@stop

@section('js')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Écran atelier en plein écran : la sidebar est masquée (public/css/wem-shell.css).
            document.body.classList.add('sidebar-hidden');
        });
    </script>
@stop
