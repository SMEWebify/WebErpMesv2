@php($class = match ($result) {
    'accepted' => 'text-bg-success',
    'rejected' => 'text-bg-danger',
    default => 'text-bg-secondary',
})
<span class="badge {{ $class }}">{{ __('quality_tests.results.' . $result) }}</span>
