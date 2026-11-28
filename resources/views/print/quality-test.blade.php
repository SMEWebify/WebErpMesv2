{{-- Procès-verbal d'un essai ou d'un CND visé : App\Services\Quality\QualityTests::generateReport(). --}}
@php
    $t = static fn (string $key, array $replace = []) => __('quality_tests.' . $key, $replace);
    $f = static fn (string $key) => __('quality_tests.fields.' . $key);
    $val = static fn ($v) => filled($v) ? e($v) : '&nbsp;';
    $num = static fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 3, ',', ''), '0'), ',');
    $line = $test->orderLine;
    $order = $line?->order;
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <title>{{ $t('report_title') }} — {{ $test->code }}</title>
    <style>
        @page { margin: 24px 28px; }
        * { font-family: 'DejaVu Sans', sans-serif; }
        body { font-size: 10px; color: #222; }
        h1 { font-size: 16px; margin: 0 0 2px; }
        h2 { font-size: 12px; margin: 14px 0 4px; padding: 3px 6px; background: #e9ecef; }
        table { width: 100%; border-collapse: collapse; }
        td, th { border: 1px solid #888; padding: 4px 6px; vertical-align: top; }
        .label { display: block; font-size: 7px; color: #555; text-transform: uppercase; }
        .head td { border: none; padding: 0; }
        .ok { color: #146c43; font-weight: bold; }
        .nok { color: #b02a37; font-weight: bold; }
        .muted { color: #777; }
        .pre { white-space: pre-line; }
        .sign td { height: 60px; }
    </style>
</head>
<body>
<table class="head">
    <tr>
        <td>
            <h1>{{ $t('report_title') }} — {{ __('quality_tests.types.' . $test->type) }}</h1>
            <span class="muted">{{ $factory?->name }} — {{ $test->code }}</span>
        </td>
        <td style="text-align:right">
            <span class="{{ $test->result === 'accepted' ? 'ok' : ($test->result === 'rejected' ? 'nok' : 'muted') }}" style="font-size: 14px;">
                {{ __('quality_tests.results.' . $test->result) }}
            </span>
        </td>
    </tr>
</table>

<h2>{{ $t('sections.object') }}</h2>
<table>
    <tr>
        <td><span class="label">{{ $t('print.customer') }}</span>{!! $val($order?->companie?->label) !!}</td>
        <td><span class="label">{{ $t('print.order') }}</span>{!! $val($order?->code) !!}</td>
        <td colspan="2"><span class="label">{{ $t('print.line') }}</span>{!! $val(trim(($line?->ordre ?? '') . ' ' . ($line?->code ?? '') . ' ' . ($line?->label ?? ''))) !!}</td>
    </tr>
    <tr>
        <td><span class="label">{{ $f('task') }}</span>{!! $val($test->task ? trim($test->task->ordre . ' ' . $test->task->label) : null) !!}</td>
        <td><span class="label">{{ $f('part_reference') }}</span>{!! $val($test->part_reference) !!}</td>
        <td><span class="label">{{ $f('weld_reference') }}</span>{!! $val($test->weld_reference) !!}</td>
        <td><span class="label">{{ $f('welder') }}</span>{!! $val($test->welder ? trim($test->welder->name . ($test->welder->welder_stamp ? ' (' . $test->welder->welder_stamp . ')' : '')) : null) !!}</td>
    </tr>
</table>

<h2>{{ $t('sections.method') }}</h2>
<table>
    <tr>
        <td><span class="label">{{ $f('standard') }}</span>{!! $val($test->standard) !!}</td>
        <td><span class="label">{{ $f('extent') }}</span>{!! $val($test->extent) !!}</td>
        <td colspan="2"><span class="label">{{ $f('acceptance_criteria') }}</span><span class="pre">{!! $val($test->acceptance_criteria) !!}</span></td>
    </tr>
    @if ($test->isPressureTest())
    <tr>
        <td><span class="label">{{ $f('design_pressure') }}</span>{{ $num($test->design_pressure) }} {{ $test->pressure_unit }}</td>
        <td><span class="label">{{ $f('test_pressure') }}</span>{{ $num($test->test_pressure) }} {{ $test->pressure_unit }}</td>
        <td><span class="label">{{ $f('hold_minutes') }}</span>{!! $val($test->hold_minutes) !!}</td>
        <td><span class="label">{{ $f('test_medium') }} / {{ $f('temperature') }}</span>{{ $test->test_medium }}{{ $test->temperature !== null ? ' — ' . $num($test->temperature) . ' °C' : '' }}</td>
    </tr>
    @else
    <tr>
        <td colspan="4"><span class="label">{{ $f('technique') }}</span>{!! $val($test->technique) !!}</td>
    </tr>
    @endif
</table>

<h2>{{ $t('sections.operator') }}</h2>
<table>
    <tr>
        <td><span class="label">{{ $f('operator') }}</span>{!! $val($test->operatorLabel()) !!}</td>
        <td><span class="label">{{ $f('operator_certification') }}</span>{!! $val($test->operator_certification) !!}</td>
        <td><span class="label">{{ $f('device') }}</span>{!! $val($test->device ? trim($test->device->code . ' ' . $test->device->label) : null) !!}
            @if ($test->device_calibration_due_at)
                <div class="muted">{{ __('quality_tests.fields.device_due', ['date' => $test->device_calibration_due_at->format('d/m/Y')]) }}</div>
            @endif
        </td>
        <td><span class="label">{{ $f('witness') }}</span>{!! $val($test->witness) !!}</td>
    </tr>
</table>

<h2>{{ $t('sections.result') }}</h2>
<table>
    <tr>
        <td style="width: 25%"><span class="label">{{ $f('performed_at') }}</span>{{ $test->performed_at?->format('d/m/Y H:i') }}</td>
        <td style="width: 25%"><span class="label">{{ $f('result') }}</span>
            <span class="{{ $test->result === 'accepted' ? 'ok' : ($test->result === 'rejected' ? 'nok' : '') }}">{{ __('quality_tests.results.' . $test->result) }}</span>
            @if ($test->nonConformity)
                <div class="muted">{{ $t('nc_linked') }} : {{ $test->nonConformity->code }}</div>
            @endif
        </td>
        <td colspan="2"><span class="label">{{ $f('findings') }}</span><span class="pre">{!! $val($test->findings) !!}</span></td>
    </tr>
    @if (filled($test->comment))
    <tr>
        <td colspan="4"><span class="label">{{ $f('comment') }}</span><span class="pre">{{ $test->comment }}</span></td>
    </tr>
    @endif
</table>

<h2>{{ $t('print.signatures') }}</h2>
<table class="sign">
    <tr>
        <td><span class="label">{{ $t('print.performed_by') }}</span>{!! $val($test->operatorLabel()) !!}</td>
        <td><span class="label">{{ $t('print.witness') }}</span>{!! $val($test->witness) !!}</td>
        <td><span class="label">{{ $t('print.approved_by') }}</span>{!! $val($test->approvedBy?->name) !!}
            <div class="muted">{{ $test->approved_at?->format('d/m/Y H:i') }}</div>
        </td>
    </tr>
</table>
</body>
</html>
