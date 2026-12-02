@extends('adminlte::page')

@section('title', 'Assistant IA')

@section('content_header')
    <h1>
        <i class="fas fa-robot me-1"></i> Assistant IA
        <small class="text-muted">provider, clé API et modèle</small>
    </h1>
@stop

@section('content')

    @if(session('success'))
        <x-adminlte-alert theme="success" dismissable>{{ session('success') }}</x-adminlte-alert>
    @endif

    @if($errors->any())
        <x-adminlte-alert theme="danger" dismissable>
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-adminlte-alert>
    @endif

    <div class="row">
        <div class="col-lg-8">
            <div class="card card-outline card-primary mb-3">
                <div class="card-header">
                    <h3 class="card-title">Configuration</h3>
                    <div class="card-tools">
                        @if($source === 'db')
                            <span class="badge text-bg-success" title="Lue depuis la base — modifiable ici.">DB</span>
                        @else
                            <span class="badge text-bg-warning" title="Lue depuis le fichier .env — cliquez sur « Importer depuis .env » pour basculer.">
                                .env
                            </span>
                        @endif
                        @if($has_key)
                            <span class="badge text-bg-info ms-1">Clé configurée</span>
                        @elseif($active === 'ollama')
                            <span class="badge text-bg-secondary ms-1" title="Serveur Ollama installé chez vous : pas de clé.">Sans clé</span>
                        @elseif(! $providers[$active]['key_required'])
                            <span class="badge text-bg-secondary ms-1" title="Fonctionne sans clé, avec un débit fortement limité.">Accès anonyme</span>
                        @else
                            <span class="badge text-bg-danger ms-1">Clé manquante</span>
                        @endif
                    </div>
                </div>

                <form method="POST" action="{{ route('admin.integrations.ai.update') }}">
                    @csrf
                    @method('PUT')

                    <div class="card-body">
                        <div class="mb-3">
                            <label for="provider">Provider</label>
                            <select id="provider" name="provider" class="form-select" required>
                                @foreach($providers as $key => $info)
                                    <option value="{{ $key }}"
                                            data-default-model="{{ $info['default_model'] }}"
                                            data-base-url="{{ $info['base_url'] }}"
                                            @if(! $info['enabled']) disabled @endif
                                            @selected(($setting->provider ?? 'claude') === $key)>
                                        {{ $info['label'] }}
                                        @if(! $info['enabled']) — prochainement @endif
                                    </option>
                                @endforeach
                            </select>
                            <small class="form-text text-muted">
                                <strong>OVHcloud AI Endpoints</strong> : modèles open source hébergés en France
                                (données hors des États-Unis). Choisissez un modèle marqué
                                <em>Function Calling</em> au catalogue OVH, sinon l'assistant ne peut pas interroger l'ERP.
                                <strong>Mistral AI</strong> : modèles de Mistral (société française), clé obligatoire.
                                <strong>Ollama</strong> : modèle installé sur une machine de l'entreprise, rien ne sort
                                du réseau ; choisir un modèle qui sait appeler des outils (qwen2.5, llama3.1, mistral-nemo…)
                                et prévoir une machine puissante, sinon les réponses sont lentes et moins justes.
                                Changer de provider sans saisir de clé efface la clé précédente.
                            </small>
                        </div>

                        <div class="mb-3">
                            <label for="api_key">
                                Clé API
                                @if($has_key)
                                    <small class="text-success">(déjà enregistrée — laissez vide pour ne pas changer)</small>
                                @endif
                            </label>
                            <input type="password"
                                   id="api_key"
                                   name="api_key"
                                   class="form-control"
                                   autocomplete="off"
                                   placeholder="{{ $has_key ? '••••••••••••••••' : match ($active) { 'ovh' => 'Jeton AI Endpoints (facultatif)', 'mistral' => 'Clé La Plateforme', 'ollama' => 'Aucune (sauf serveur protégé)', default => 'sk-ant-...' } }}">
                            <small class="form-text text-muted">
                                Chiffrée au repos avec la clé <code>APP_KEY</code> de Laravel.
                                Ne sera jamais renvoyée en clair dans une réponse HTTP.
                            </small>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="model">Modèle</label>
                                    <input type="text"
                                           id="model"
                                           name="model"
                                           class="form-control"
                                           value="{{ old('model', $setting->model ?? $default_model) }}"
                                           placeholder="{{ $providers[$active]['default_model'] }}">
                                </div>
                            </div>

                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label for="max_tokens">Max tokens</label>
                                    <input type="number"
                                           id="max_tokens"
                                           name="max_tokens"
                                           class="form-control"
                                           min="256" max="8192"
                                           value="{{ old('max_tokens', $setting->max_tokens ?? 2048) }}">
                                </div>
                            </div>

                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label for="timeout_seconds">Timeout (s)</label>
                                    <input type="number"
                                           id="timeout_seconds"
                                           name="timeout_seconds"
                                           class="form-control"
                                           min="5" max="300"
                                           value="{{ old('timeout_seconds', $setting->timeout_seconds ?? 60) }}">
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="base_url">Base URL <small class="text-muted">(laissez vide pour l'URL officielle du provider)</small></label>
                            <input type="url"
                                   id="base_url"
                                   name="base_url"
                                   class="form-control"
                                   value="{{ old('base_url', $setting->base_url ?? '') }}"
                                   placeholder="{{ $providers[$active]['base_url'] }}">
                        </div>

                        <div class="form-check form-switch">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox"
                                   id="is_active"
                                   name="is_active"
                                   value="1"
                                   class="form-check-input"
                                   @checked(old('is_active', $setting->is_active ?? true))>
                            <label class="form-check-label" for="is_active">Configuration active</label>
                        </div>

                        {{-- Données personnelles : décision de l'entreprise, propre au provider choisi. --}}
                        <hr>
                        <div class="form-check form-switch">
                            <input type="hidden" name="allow_personal_data" value="0">
                            <input type="checkbox"
                                   id="allow_personal_data"
                                   name="allow_personal_data"
                                   value="1"
                                   class="form-check-input"
                                   @checked(old('allow_personal_data', $setting->allow_personal_data ?? false))>
                            <label class="form-check-label fw-bold" for="allow_personal_data">
                                Autoriser les fonctions qui envoient des données personnelles à ce provider
                            </label>
                        </div>
                        <small class="form-text text-muted d-block">
                            Noms, e-mails et téléphones de vos clients et prospects partent chez le provider pour être
                            analysés. Aujourd'hui : <strong>dictée d'une piste</strong> (société et contact reconnus dans
                            la dictée). Vérifiez que le provider convient à votre registre des traitements :
                            <strong>Anthropic Claude</strong> traite les données hors de l'Union européenne ;
                            <strong>OVHcloud</strong> les traite en France ; <strong>Mistral AI</strong> dans l'Union
                            européenne ; avec <strong>Ollama</strong> elles restent sur votre machine. Changer de provider retire l'autorisation.
                            Sans elle, ces fonctions sont masquées ; les autres (dictée de devis et de commande,
                            assistant, compte rendu de visite, justificatifs) ne changent pas.
                        </small>
                        @if($setting?->allow_personal_data && $setting->personal_data_allowed_at)
                            <small class="text-success d-block mt-1">
                                <i class="fas fa-check-circle"></i>
                                Autorisé le {{ $setting->personal_data_allowed_at->format('d/m/Y à H:i') }}@if($personal_data_by) par {{ $personal_data_by }}@endif.
                            </small>
                        @endif
                    </div>

                    <div class="card-footer d-flex justify-content-between align-items-center">
                        <div>
                            @if($source === 'env' && $env_key_set)
                                <button type="submit"
                                        form="import-env-form"
                                        class="btn btn-outline-warning">
                                    <i class="fas fa-file-import"></i> Importer depuis .env
                                </button>
                            @endif

                            <button type="button" id="btn-test" class="btn btn-outline-info">
                                <i class="fas fa-plug"></i> Tester la connexion
                            </button>
                        </div>

                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Enregistrer
                        </button>
                    </div>
                </form>
            </div>

            {{-- Formulaire séparé pour l'import (bouton ci-dessus le déclenche) --}}
            @if($source === 'env' && $env_key_set)
                <form id="import-env-form"
                      method="POST"
                      action="{{ route('admin.integrations.ai.import-env') }}"
                      class="d-none">
                    @csrf
                </form>
            @endif
        </div>

        <div class="col-lg-4">
            <div class="card card-outline card-info mb-3">
                <div class="card-header">
                    <h3 class="card-title">Où se sert la config ?</h3>
                </div>
                <div class="card-body">
                    <p class="mb-2">Ce provider est utilisé par :</p>
                    <ul class="mb-3">
                        <li><strong>ChatWidget</strong> (bulle en bas à droite) — assistant ERP.</li>
                        <li><strong>get_daily_journal</strong> — génération du journal.</li>
                        <li><strong>UniversalQueryTool</strong> — requêtes ad hoc (top clients, retards…).</li>
                        <li><strong>Dictée</strong> de lignes de devis et de commande.</li>
                        <li><strong>Dictée d'une piste</strong> — seulement si l'envoi de données personnelles est autorisé.</li>
                    </ul>
                    <p class="mb-2 text-muted">
                        La modification est prise en compte au bout de <strong>60 secondes</strong>
                        (cache interne), ou immédiatement après un <em>Enregistrer</em>.
                    </p>
                </div>
            </div>

            <div id="test-result" class="mt-3"></div>
        </div>
    </div>
@stop

@push('js')
<script>
(function () {
    const providerEl = document.getElementById('provider');
    providerEl?.addEventListener('change', () => {
        const opt = providerEl.selectedOptions[0];
        document.getElementById('model').placeholder    = opt.dataset.defaultModel || '';
        document.getElementById('base_url').placeholder = opt.dataset.baseUrl || '';
    });

    const btn      = document.getElementById('btn-test');
    const resultEl = document.getElementById('test-result');
    if (! btn) return;

    btn.addEventListener('click', async () => {
        btn.disabled = true;
        const original = btn.innerHTML;
        btn.innerHTML  = '<i class="fas fa-spinner fa-spin"></i> Test en cours…';
        resultEl.innerHTML = '';

        try {
            const res = await fetch(@json(route('admin.integrations.ai.test')), {
                method:  'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Accept':       'application/json',
                },
            });
            const data = await res.json();

            const theme = data.ok ? 'success' : 'danger';
            const icon  = data.ok ? 'check-circle' : 'times-circle';
            const esc   = (v) => String(v ?? '').replace(/[&<>"]/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
            const parts = [];
            parts.push(`<strong>${esc(data.message)}</strong>`);
            if (data.ok) {
                if (data.model)  parts.push(`Modèle : <code>${esc(data.model)}</code>`);
                if (data.reply)  parts.push(`Réponse : <em>${esc(data.reply)}</em>`);
                if (data.source) parts.push(`Source : <code>${data.source}</code>`);
            } else if (Array.isArray(data.models) && data.models.length) {
                parts.push(`Modèles disponibles : ${data.models.map((m) => `<code>${esc(m)}</code>`).join(', ')}`);
            }

            resultEl.innerHTML = `
                <div class="alert alert-${theme}">
                    <i class="fas fa-${icon}"></i>
                    ${parts.join(' — ')}
                </div>
            `;
        } catch (e) {
            resultEl.innerHTML = `<div class="alert alert-danger">Erreur réseau : ${e.message}</div>`;
        } finally {
            btn.disabled = false;
            btn.innerHTML = original;
        }
    });
})();
</script>
@endpush
