@php($class = match ($state) {
    'valid' => 'text-bg-success',
    'expiring', 'confirmation_due' => 'text-bg-warning',
    'confirmation_overdue', 'expired' => 'text-bg-danger',
    default => 'text-bg-secondary',
})
<span class="badge {{ $class }}">{{ __('welding.states.' . $state) }}</span>
