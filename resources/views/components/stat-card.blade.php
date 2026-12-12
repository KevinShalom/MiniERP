@props(['label', 'value', 'hint' => null, 'icon' => null, 'tone' => 'zinc'])

@php
    $tones = [
        'zinc' => ['text' => 'text-zinc-500', 'chip' => 'bg-zinc-100 text-zinc-600 dark:bg-zinc-700 dark:text-zinc-300', 'bar' => 'from-zinc-300'],
        'green' => ['text' => 'text-emerald-600 dark:text-emerald-400', 'chip' => 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400', 'bar' => 'from-emerald-400'],
        'red' => ['text' => 'text-red-600 dark:text-red-400', 'chip' => 'bg-red-50 text-red-600 dark:bg-red-500/15 dark:text-red-400', 'bar' => 'from-red-400'],
        'amber' => ['text' => 'text-amber-600 dark:text-amber-400', 'chip' => 'bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400', 'bar' => 'from-amber-400'],
        'blue' => ['text' => 'text-sky-600 dark:text-sky-400', 'chip' => 'bg-sky-50 text-sky-600 dark:bg-sky-500/15 dark:text-sky-400', 'bar' => 'from-sky-400'],
    ];
    $t = $tones[$tone] ?? $tones['zinc'];
@endphp

<div {{ $attributes->class('relative overflow-hidden rounded-xl border border-zinc-200/80 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900') }}>
    <div class="absolute inset-x-0 top-0 h-0.5 bg-gradient-to-r {{ $t['bar'] }} to-transparent"></div>
    <div class="flex items-start justify-between gap-3">
        <flux:text class="text-sm">{{ $label }}</flux:text>
        @if ($icon)
            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg {{ $t['chip'] }}">
                <flux:icon :name="$icon" variant="outline" class="size-5" />
            </span>
        @endif
    </div>
    <div class="mt-1 text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $value }}</div>
    @if ($hint)
        <div class="mt-1 text-xs {{ $t['text'] }}">{{ $hint }}</div>
    @endif
</div>
