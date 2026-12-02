@extends('adminlte::page')

@section('title', __('mcp.title'))

@section('content_header')
    <h1><i class="fas fa-robot me-2"></i>{{ __('mcp.title') }}</h1>
@stop

@section('content')
    @unless($enabled)
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle me-1"></i>{{ __('mcp.disabled') }}
        </div>
    @endunless

    <p class="text-secondary small mb-2">
        {{ __('mcp.intro', ['days' => (int) config('mcp_erp.log_retention_days', 365)]) }}
    </p>
    <p class="small mb-3">
        {{ __('mcp.endpoint') }} : <code>{{ url('/mcp/erp') }}</code><br>
        <span class="text-secondary">{{ __('mcp.token_hint') }}</span>
    </p>

    <form method="GET" class="row g-2 align-items-end mb-3">
        <div class="col-md-3">
            <label class="form-label small mb-1">{{ __('mcp.user') }}</label>
            <select name="user_id" class="form-select form-select-sm">
                <option value="">{{ __('mcp.all_users') }}</option>
                @foreach($users as $user)
                    <option value="{{ $user->id }}" @selected(($filters['user_id'] ?? null) == $user->id)>{{ $user->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small mb-1">{{ __('mcp.tool') }}</label>
            <select name="tool" class="form-select form-select-sm">
                <option value="">{{ __('mcp.all_tools') }}</option>
                @foreach($tools as $tool)
                    <option value="{{ $tool }}" @selected(($filters['tool'] ?? null) === $tool)>{{ $tool }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small mb-1">{{ __('mcp.status') }}</label>
            <select name="status" class="form-select form-select-sm">
                <option value="">{{ __('mcp.all_statuses') }}</option>
                @foreach(\App\Models\Admin\McpCall::STATUSES as $status)
                    <option value="{{ $status }}" @selected(($filters['status'] ?? null) === $status)>{{ __('mcp.statuses.' . $status) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small mb-1">{{ __('mcp.from') }}</label>
            <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control form-control-sm">
        </div>
        <div class="col-md-2">
            <label class="form-label small mb-1">{{ __('mcp.to') }}</label>
            <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control form-control-sm">
        </div>
        <div class="col-md-1 d-flex gap-1">
            <button type="submit" class="btn btn-sm btn-primary" title="{{ __('mcp.filter') }}"><i class="fas fa-filter"></i></button>
            <a href="{{ route('admin.mcp-calls.index') }}" class="btn btn-sm btn-outline-secondary" title="{{ __('mcp.reset') }}"><i class="fas fa-xmark"></i></a>
        </div>
    </form>

    <div class="card mb-3">
        <div class="card-body p-0 table-responsive">
            <table class="table table-sm table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>{{ __('mcp.date') }}</th>
                        <th>{{ __('mcp.user') }}</th>
                        <th>{{ __('mcp.token') }}</th>
                        <th>{{ __('mcp.method') }}</th>
                        <th>{{ __('mcp.tool') }}</th>
                        <th>{{ __('mcp.arguments') }}</th>
                        <th class="text-end">{{ __('mcp.rows') }}</th>
                        <th class="text-end">{{ __('mcp.duration') }}</th>
                        <th>{{ __('mcp.status') }}</th>
                        <th>{{ __('mcp.ip') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($calls as $call)
                        <tr>
                            <td class="text-nowrap">{{ $call->created_at?->format('d/m/Y H:i:s') }}</td>
                            <td>{{ $call->user?->name ?? ($call->user_id ? '#' . $call->user_id : '—') }}</td>
                            <td>
                                @if($call->personal_access_token_id)
                                    {{ $tokens[$call->personal_access_token_id] ?? ('#' . $call->personal_access_token_id . ' ' . __('mcp.token_revoked')) }}
                                @else
                                    —
                                @endif
                            </td>
                            <td><code>{{ $call->method ?? '—' }}</code></td>
                            <td>{{ $call->tool ?? '—' }}</td>
                            <td class="small text-break" style="max-width: 24rem;">
                                <code>{{ $call->arguments }}</code>
                                @if($call->error)
                                    <div class="text-danger">{{ $call->error }}</div>
                                @endif
                            </td>
                            <td class="text-end">{{ $call->rows ?? '' }}</td>
                            <td class="text-end">{{ $call->duration_ms ?? '' }}</td>
                            <td>
                                <span class="badge {{ match ($call->status) { 'ok' => 'text-bg-success', 'error' => 'text-bg-danger', 'limited' => 'text-bg-warning', default => 'text-bg-secondary' } }}">
                                    {{ __('mcp.statuses.' . $call->status) }}
                                </span>
                            </td>
                            <td class="small">{{ $call->ip }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="text-center text-secondary py-3">{{ __('mcp.no_data') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{ $calls->links() }}
@stop
