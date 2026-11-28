@php($class = match ((int) $statu) { 2 => 'text-bg-success', 3 => 'text-bg-secondary', default => 'text-bg-warning' })
<span class="badge {{ $class }}">{{ __('subcontracting.statuses.' . (int) $statu) }}</span>
