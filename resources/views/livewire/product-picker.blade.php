@php use App\Support\Money; @endphp

<div class="relative" x-data="{ open: false, active: 0 }" @click.outside="open = false">
    @if ($this->selected)
        @php $p = $this->selected; @endphp
        <div class="flex h-10 items-center gap-2 rounded-lg border border-zinc-200 bg-white px-3 shadow-xs dark:border-white/10 dark:bg-white/10">
            <span class="font-mono text-xs text-zinc-500">{{ $p->sku }}</span>
            <span class="min-w-0 flex-1 truncate text-sm text-zinc-900 dark:text-white">{{ $p->name }}</span>
            @php $qty = $this->stockFor($p); @endphp
            <flux:badge size="sm" :color="$qty == 0 ? 'red' : ($qty <= $p->min_stock ? 'amber' : 'zinc')">{{ $qty }} {{ $warehouseId ? 'aquí' : 'en stock' }}</flux:badge>
            <button type="button" wire:click="clear" class="text-zinc-400 hover:text-zinc-700 dark:hover:text-white" aria-label="Cambiar producto">
                <flux:icon name="x-mark" class="size-4" />
            </button>
        </div>
    @else
        <flux:input
            wire:model.live.debounce.250ms="search"
            icon="magnifying-glass"
            placeholder="Buscar producto por nombre o SKU…"
            autocomplete="off"
            @focus="open = true"
            @input="open = true; active = 0"
            @keydown.escape="open = false"
            @keydown.arrow-down.prevent="active = Math.min(active + 1, {{ max($this->results->count() - 1, 0) }})"
            @keydown.arrow-up.prevent="active = Math.max(active - 1, 0)"
            @keydown.enter.prevent="$refs['opt' + active]?.click()"
            :invalid="$invalid"
        />

        <div x-show="open" x-cloak x-transition.opacity.duration.100ms
             class="absolute z-30 mt-1 max-h-72 w-full overflow-y-auto rounded-lg border border-zinc-200 bg-white p-1 shadow-lg dark:border-zinc-700 dark:bg-zinc-800">
            @if (trim($search) === '')
                <div class="px-2 py-1 text-xs text-zinc-400">Escribe para buscar · recientes:</div>
            @endif
            @forelse ($this->results as $index => $product)
                <button type="button" x-ref="opt{{ $index }}"
                        wire:click="select({{ $product->id }})" @click="open = false"
                        @mouseenter="active = {{ $index }}"
                        :class="active === {{ $index }} ? 'bg-zinc-100 dark:bg-zinc-700' : ''"
                        class="flex w-full items-center gap-3 rounded-md px-2 py-2 text-left text-sm">
                    <span class="w-20 shrink-0 font-mono text-xs text-zinc-500">{{ $product->sku }}</span>
                    <span class="min-w-0 flex-1 truncate">{{ $product->name }}</span>
                    <span class="shrink-0 tabular-nums text-xs text-zinc-500">{{ Money::format($context === 'purchase' ? $product->cost : $product->price) }}</span>
                    @php $qty = $this->stockFor($product); @endphp
                    <span @class(['shrink-0 rounded px-1.5 text-xs tabular-nums', 'bg-red-100 text-red-700' => $qty == 0, 'bg-amber-100 text-amber-700' => $qty > 0 && $qty <= $product->min_stock, 'bg-zinc-100 text-zinc-600 dark:bg-zinc-700 dark:text-zinc-300' => $qty > $product->min_stock])>{{ $qty }}</span>
                </button>
            @empty
                <div class="px-2 py-6 text-center text-sm text-zinc-500">Sin resultados para «{{ $search }}».</div>
            @endforelse
        </div>
    @endif
</div>
