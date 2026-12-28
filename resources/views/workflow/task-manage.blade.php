@extends('adminlte::page')

@section('title', __('general_content.tasks_trans_key') .''. $Document->code .' - #'. $LineInfo->id .' '. $LineInfo->label  )

@php
// Bouton « Retour » : lien direct vers la racine documentaire, pas un back
// navigateur. Depuis un sous-ensemble à N niveaux, le history.back ramenait
// au parent intermédiaire alors que l'utilisateur attend le devis / commande.
$backUrl = match ($id_type) {
    'quote_lines_id', 'sub_assembly_id' => route('quotes.show', ['id' => $Document->id]) . '#Lines',
    'order_lines_id'                    => route('orders.show', ['id' => $Document->id]) . '#Lines',
    'products_id'                       => route('products.show', ['id' => $Document->id]),
    default                             => url()->previous(),
};
// `sub_assembly_id` peut descendre d'une commande, d'un article ou d'un
// modèle : on affine quand on a l'info sur le LineInfo.
if ($id_type === 'sub_assembly_id' && isset($LineInfo)) {
    if ($LineInfo->order_lines_id || ($LineInfo->OrderLines ?? null)) {
        $backUrl = route('orders.show', ['id' => $Document->id]) . '#Lines';
    } elseif ($LineInfo->products_id) {
        $backUrl = route('products.show', ['id' => $Document->id]);
    }
}
@endphp

@section('content_header')

<div class="row mb-2">
  <div class="col-sm-6">
    <h1>{{ __('general_content.tasks_trans_key') }} {{ $Document->code }} - #{{  $LineInfo->id }} {{  $LineInfo->label }}<x-guide-help guide="methodes" section="services-ce-que-latelier-sait-faire" /></h1>
  </div>
  <div class="col-sm-6">
      <ol class="breadcrumb float-sm-end">
          <li class="breadcrumb-item"><a href="{{ $backUrl }}">{{ __('general_content.back_trans_key') }}</a></li>
      </ol>
  </div>
</div>

@stop

@section('right-sidebar')

@section('content')

@php
use App\Services\Files\FileKindResolver;
use App\Services\Files\FileRole;
use App\Services\Files\FileTranslations;

// GED : endpoints + rôles + traductions injectés pour monter le FileManager
// dans un modal React quand l'utilisateur ouvre la GED d'un sous-ensemble.
$filesConfig = [
    'endpoints' => [
        'list'        => route('files.json.list'),
        'store'       => route('files.json.store'),
        'update'      => route('files.json.update', ['file' => '__ID__']),
        'destroy'     => route('files.json.destroy', ['file' => '__ID__']),
        'replace'     => route('files.json.replace', ['file' => '__ID__']),
        'versions'    => route('files.json.versions', ['file' => '__ID__']),
        'office_edit' => route('files.json.office-edit', ['file' => '__ID__']),
    ],
    'roles'  => FileRole::options(null),
    'accept' => collect(FileKindResolver::allowedExtensions())
        ->map(fn (string $ext) => '.' . $ext)
        ->implode(','),
    'trans'  => FileTranslations::all(),
];

$endpoints = [
    'initial_data'          => route('task.manage.json.initial',      [$id_type, $id_page, $id_line]),
    'select_data'           => route('task.manage.json.select-data',  [$id_type, $id_page, $id_line]),
    'tree'                  => route('task.manage.json.tree',         [$id_type, $id_page, $id_line]),
    // Modèle d'URL pour naviguer (drill-down, breadcrumb, vue arbre) : le front
    // remplace __TYPE__ et __LINE__. L'id_page est constant sur toute la session.
    'task_manage_url'       => route('task.manage', ['__TYPE__', $id_page, '__LINE__']),
    'task_store'            => route('task.manage.json.task.store',   [$id_type, $id_page, $id_line]),
    'task_update'           => route('task.manage.json.task.update',  [$id_type, $id_page, '__ID__']),
    'task_destroy'          => route('task.manage.json.task.destroy', [$id_type, $id_page, '__ID__']),
    'task_duplicate'        => route('task.manage.json.task.duplicate', [$id_type, $id_page, '__ID__']),
    'task_dependencies'     => route('task.manage.json.task.dependencies', [$id_type, $id_page, '__ID__']),
    'task_planned_qty'      => route('task.manage.json.task.planned-qty', [$id_type, $id_page, '__ID__']),
    'subassembly_store'     => route('task.manage.json.subassembly.store',     [$id_type, $id_page, $id_line]),
    'subassembly_update'    => route('task.manage.json.subassembly.update',    [$id_type, $id_page, '__ID__']),
    'subassembly_destroy'   => route('task.manage.json.subassembly.destroy',   [$id_type, $id_page, '__ID__']),
    'subassembly_duplicate' => route('task.manage.json.subassembly.duplicate', [$id_type, $id_page, '__ID__']),
    'subassembly_detail'    => route('task.manage.json.subassembly.detail',    [$id_type, $id_page, '__ID__']),
    'import_csv'            => route('task.manage.json.import-csv',            [$id_type, $id_page, $id_line]),
    'apply_nomenclature'    => route('task.manage.json.apply-nomenclature',    [$id_type, $id_page, $id_line, '__TPL_ID__']),
    // Écran de suivi opérateur : n'a de sens que pour les tâches de commande.
    'task_statu'            => route('production.task.statu.id', ['id' => '__ID__']),
];
@endphp

<div
  id="task-manage-app"
  data-id-type="{{ $id_type }}"
  data-id-page="{{ $id_page }}"
  data-id-line="{{ $id_line }}"
  data-statu="{{ $Document->statu }}"
  data-currency="{{ $Factory->curency ?? '€' }}"
  data-endpoints="{{ json_encode($endpoints) }}"
  data-trans="{{ json_encode(['ui' => __('production_ui'), 'lines' => __('sales_lines')]) }}"
  data-files-config="{{ json_encode($filesConfig) }}"
></div>

@stop

@section('css')
@viteReactRefresh
@vite(['resources/sass/app.scss', 'resources/js/app.js'])
@stop

@section('js')
@vite(['resources/js/app.js'])
@stop