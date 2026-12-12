@props(['success' => null, 'error' => null])

@if ($success)
    <flux:callout variant="success" icon="check-circle" :heading="$success" class="mb-4" />
@endif

@if ($error)
    <flux:callout variant="danger" icon="exclamation-triangle" :heading="$error" class="mb-4" />
@endif
