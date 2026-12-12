@props(['label', 'value', 'hint' => null, 'icon' => null, 'tone' => 'zinc'])

@php
    $tones = [
        'zinc' => 'text-zinc-500',
        'green' => 'text-emerald-600 dark:text-emerald-400',
        'red' => 'text-red-600 dark:text-red-400',
        'amber' => 'text-amber-600 dark:text-amber-400',
        'blue' => 'text-sky-600 dark:text-sky-400',
    ];
@endphp

<div {{ $attributes->class('rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900') }}>
    <div class="flex items-center justify-between">
        <flux:text class="text-sm">{{ $label }}</flux:text>
        @if ($icon)
            <flux:icon :name="$icon" variant="outline" class="size-5 {{ $tones[$tone] ?? $tones['zinc'] }}" />
        @endif
    </div>
    <div class="mt-2 text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $value }}</div>
    @if ($hint)
        <div class="mt-1 text-xs {{ $tones[$tone] ?? $tones['zinc'] }}">{{ $hint }}</div>
    @endif
</div>
