@extends('adminlte::page')

@section('title', __('general_content.email_trans_key'))
@section('plugins.Quill', true)

@section('content_header')
<h1>{{ __('general_content.email_trans_key') }}</h1>
@stop

@section('content')

    @if(session('pdfErrorTitle'))
        <x-adminlte-alert theme="danger" dismissable>
            <strong>{{ session('pdfErrorTitle') }}</strong>
            @if(session('pdfErrorItems'))
                <ul class="mb-0 mt-2">
                    @foreach(session('pdfErrorItems') as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
            @endif
        </x-adminlte-alert>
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

    <form action="{{ route('email.send', ['type' => $type, 'id' => $model->id]) }}" method="POST" enctype="multipart/form-data">
        <x-adminlte-card title="{{ __('general_content.new_mail_trans_key') }}" theme="primary" maximizable>
            @csrf
            @php
                $copyOpen = old('cc') || old('bcc') || $errors->hasAny(['cc', 'bcc']);
            @endphp
            <div class="mb-3">
                <input type="email" name="to" class="form-control" placeholder="" value="{{ old('to', $contactMail) }}" required>
                <div class="d-flex gap-3 mt-1 small">
                    <a href="#email-copy" class="link-secondary text-decoration-none" data-bs-toggle="collapse"
                       role="button" aria-expanded="{{ $copyOpen ? 'true' : 'false' }}" aria-controls="email-copy">
                        <i class="fas fa-user-plus me-1"></i>{{ __('email_copy.show') }}
                    </a>
                    @if(auth()->user()?->email)
                        <a href="#" class="link-secondary text-decoration-none" id="email-copy-me" data-email="{{ auth()->user()->email }}">
                            <i class="fas fa-user me-1"></i>{{ __('email_copy.add_me') }}
                        </a>
                    @endif
                </div>
            </div>
            {{-- Saisie rapide (Tom Select) : soi-même, collègues, contacts de la société ;
                 toute autre adresse se tape. Sans JavaScript : adresses séparées par des virgules. --}}
            <div class="collapse {{ $copyOpen ? 'show' : '' }}" id="email-copy">
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label for="email-cc" class="form-label small mb-1">{{ __('email_copy.cc') }}</label>
                        <input type="text" name="cc" id="email-cc" class="form-control @error('cc') is-invalid @enderror"
                               value="{{ old('cc') }}" placeholder="{{ __('email_copy.placeholder') }}" autocomplete="off">
                    </div>
                    <div class="col-md-6">
                        <label for="email-bcc" class="form-label small mb-1">{{ __('email_copy.bcc') }}</label>
                        <input type="text" name="bcc" id="email-bcc" class="form-control @error('bcc') is-invalid @enderror"
                               value="{{ old('bcc') }}" placeholder="{{ __('email_copy.placeholder') }}" autocomplete="off">
                    </div>
                </div>
            </div>
            <div class="mb-3">
                <input type="text" name="subject" class="form-control" placeholder="{{ __('general_content.object_trans_key') }} :" value="{{ old('subject', $object) }}" required>
            </div>
            <div class="mb-3">
                @php
                $config = [
                    "height" => "200",
                    "toolbar" => [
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
                <x-adminlte-text-editor name="message" label="{{ __('general_content.message_trans_key') }}" label-class="text-primary"
                    igroup-size="sm" placeholder="..." :config="$config">{{ \App\Support\SafeHtml::clean(old('message', $message)) }}
                </x-adminlte-text-editor>
                @include('include.ai-rewrite-rich', ['target' => 'message', 'personal' => true])
            </div>

            @if($hasPdf ?? true)
            <div class="mb-3">
                <div class="form-check form-switch">
                    <input type="hidden" name="attach_pdf" value="0">
                    <input type="checkbox" id="attach_pdf" name="attach_pdf" value="1"
                           class="form-check-input"
                           @checked(old('attach_pdf', true))>
                    <label class="form-check-label" for="attach_pdf">
                        <i class="fas fa-file-pdf text-danger"></i>
                        {{ __('general_content.attach_document_pdf_trans_key') }}
                        <small class="text-muted">({{ $model->code }}.pdf)</small>
                    </label>
                </div>
                @if($pdfPreviewUrl)
                    <a href="{{ $pdfPreviewUrl }}" target="_blank" class="btn btn-link btn-sm p-0 mt-1">
                        <i class="fas fa-external-link-alt"></i> {{ __('general_content.open_in_new_tab_trans_key') }}
                    </a>
                @endif
            </div>
            @endif

            <div class="mb-3">
                <label for="attachment">{{ __('general_content.attachment_trans_key') }}
                    <small class="text-muted">({{ __('general_content.optional_trans_key') }})</small>
                </label>
                <div class="input-group">
                    <span class="input-group-text"><i class="far fa-file"></i></span>
                    <input type="file" name="attachment" class="form-control" id="chooseFile">
                </div>
            </div>

            <div class="card-footer">
                <a href="{{ url()->previous() }}" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> {{ __('general_content.back_trans_key') }}</a>
                <button type="submit" class="btn btn-primary m-4"><i class="fas fa-envelope"></i> {{ __('general_content.to_submit_trans_key') }}</button>
            </div>
        </x-adminlte-card>
    </form>

    @if($pdfPreviewUrl)
        <x-adminlte-card title="{{ __('general_content.attachment_preview_trans_key') }}" theme="secondary" theme-mode="outline" collapsible>
            <div id="pdf-preview-wrapper" class="border rounded" style="height: 700px;">
                <iframe id="pdf-preview"
                        src="{{ $pdfPreviewUrl }}#toolbar=1&view=FitH"
                        style="width: 100%; height: 100%; border: 0;"
                        title="{{ __('general_content.attachment_preview_trans_key') }}"></iframe>
            </div>
            <small class="text-muted d-block mt-2">
                <i class="fas fa-info-circle"></i>
                {{ __('general_content.attachment_preview_hint_trans_key') }}
            </small>
        </x-adminlte-card>
    @endif

    @if($model->emailLogs->isNotEmpty())
        <x-adminlte-card title="{{ __('general_content.email_history_trans_key') }}" theme="secondary" collapsible>
            <table class="table table-sm mb-0">
                <thead>
                    <tr>
                        <th>{{ __('general_content.date_trans_key') }}</th>
                        <th>{{ __('general_content.to_trans_key') }}</th>
                        <th>{{ __('general_content.object_trans_key') }}</th>
                        <th>{{ __('general_content.by_trans_key') }}</th>
                        <th>{{ __('general_content.status_trans_key') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($model->emailLogs()->latest()->get() as $log)
                        <tr>
                            <td>{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                            <td>
                                {{ $log->to }}
                                @if($log->cc)<small class="d-block text-body-secondary">Cc : {{ implode(', ', $log->cc) }}</small>@endif
                                @if($log->bcc)<small class="d-block text-body-secondary">{{ __('email_copy.bcc') }} : {{ implode(', ', $log->bcc) }}</small>@endif
                            </td>
                            <td>{{ \Illuminate\Support\Str::limit($log->subject, 60) }}</td>
                            <td>{{ $log->sender->name ?? '—' }}</td>
                            <td>
                                @switch($log->status)
                                    @case('sent')
                                        <span class="badge text-bg-success" title="{{ $log->sent_at?->format('d/m/Y H:i') }}">
                                            <i class="fas fa-check"></i> {{ __('general_content.email_status_sent_trans_key') }}
                                        </span>
                                        @break
                                    @case('failed')
                                        <span class="badge text-bg-danger" title="{{ $log->error }}">
                                            <i class="fas fa-times"></i> {{ __('general_content.email_status_failed_trans_key') }}
                                        </span>
                                        @break
                                    @default
                                        <span class="badge text-bg-secondary">
                                            <i class="fas fa-clock"></i> {{ __('general_content.email_status_pending_trans_key') }}
                                        </span>
                                @endswitch
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-adminlte-card>
    @endif

@stop

@section('js')
    {{-- « Réécrire sans fautes » sous l'éditeur (lib/aiRewrite.js). --}}
    @vite(['resources/js/app.js'])
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const suggestions = @json($copySuggestions ?? []);
            const groups = [
                { value: 'colleagues', label: @json(__('email_copy.colleagues')) },
                { value: 'contacts', label: @json(__('email_copy.contacts')) },
            ];
            const emailPattern = /^[^\s@,;]+@[^\s@,;]+\.[^\s@,;]+$/;
            const fields = ['email-cc', 'email-bcc'].map((id) => document.getElementById(id)).filter(Boolean);

            if (window.TomSelect) {
                fields.forEach((input) => new TomSelect(input, {
                    options: suggestions.map((s) => ({ ...s })),
                    optgroups: groups,
                    optgroupField: 'group',
                    valueField: 'value',
                    labelField: 'text',
                    searchField: ['text', 'value'],
                    delimiter: ',',
                    persist: false,
                    create: (value) => ({ value: value.trim(), text: value.trim() }),
                    createFilter: (value) => emailPattern.test(value.trim()),
                    createOnBlur: true,
                    splitOn: /[\s,;]+/,
                    plugins: ['remove_button'],
                    render: {
                        option: (item, escape) => item.text && item.text !== item.value
                            ? `<div>${escape(item.text)} <small class="text-body-secondary">${escape(item.value)}</small></div>`
                            : `<div>${escape(item.value)}</div>`,
                        item: (item, escape) => `<div title="${escape(item.value)}">${escape(item.text || item.value)}</div>`,
                    },
                }));
            }

            // « Me mettre en copie » : ouvre le bloc Cc / Cci et ajoute sa propre adresse en Cc.
            document.getElementById('email-copy-me')?.addEventListener('click', (event) => {
                event.preventDefault();
                const mail = event.currentTarget.dataset.email;
                const cc = document.getElementById('email-cc');
                window.bootstrap?.Collapse.getOrCreateInstance(document.getElementById('email-copy'), { toggle: false }).show();
                if (cc.tomselect) {
                    if (!cc.tomselect.options[mail]) {
                        cc.tomselect.addOption({ value: mail, text: mail });
                    }
                    cc.tomselect.addItem(mail);
                } else if (!cc.value.split(/[\s,;]+/).includes(mail)) {
                    cc.value = cc.value ? `${cc.value}, ${mail}` : mail;
                }
            });
        });
    </script>
@stop
