@php use App\Enums\TransferStatus; $s = $transfer->status; @endphp

<div>
    <flux:breadcrumbs class="mb-4">
        <flux:breadcrumbs.item :href="route('transfers.index')" wire:navigate>Traspasos</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ $transfer->displayFolio() }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <x-page-header :title="$transfer->displayFolio()" :subtitle="$transfer->fromWarehouse->name.' → '.$transfer->toWarehouse->name">
        <flux:badge :color="$s->color()">{{ $s->label() }}</flux:badge>
    </x-page-header>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    {{-- Línea de tiempo del traspaso --}}
    @php
        $steps = [
            ['Borrador', true, $transfer->created_at],
            ['Enviado (sale del origen)', in_array($s, [TransferStatus::EnTransito, TransferStatus::Recibido], true), $transfer->sent_at],
            ['Recibido (entra al destino)', $s === TransferStatus::Recibido, $transfer->received_at],
        ];
    @endphp
    <div class="mb-6 rounded-xl border border-zinc-200/80 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
        <ol class="grid gap-4 sm:grid-cols-3">
            @foreach ($steps as $n => [$label, $done, $date])
                <li class="flex items-center gap-3">
                    <span @class(['flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold', 'bg-emerald-500 text-white' => $done, 'bg-zinc-100 text-zinc-400 dark:bg-zinc-800' => ! $done])>
                        @if ($done)<flux:icon name="check" class="size-4" />@else{{ $n + 1 }}@endif
                    </span>
                    <div>
                        <div class="text-sm font-medium">{{ $label }}</div>
                        <div class="text-xs text-zinc-500">{{ $done && $date ? $date->format('d/m/Y H:i') : 'Pendiente' }}</div>
                    </div>
                </li>
            @endforeach
        </ol>
        @if ($s === TransferStatus::Cancelado)
            <flux:text class="mt-3 text-sm !text-red-600">Cancelado el {{ $transfer->cancelled_at?->format('d/m/Y H:i') }}{{ $transfer->sent_at ? ': la mercancía regresó al origen.' : '.' }}</flux:text>
        @endif
    </div>

    <div class="mb-6 flex flex-wrap gap-2">
        @if ($s === TransferStatus::Borrador)
            @can('inventario.gestionar')
            <flux:button icon="pencil-square" :href="route('transfers.edit', $transfer)" wire:navigate>Editar</flux:button>
            @endcan
            @can('inventario.gestionar')
            <flux:button variant="primary" icon="truck" wire:click="send">Enviar</flux:button>
            @endcan
        @endif
        @if ($s === TransferStatus::EnTransito)
            @can('inventario.gestionar')
            <flux:button variant="primary" icon="inbox-arrow-down" wire:click="receive" wire:confirm="¿Confirmas que llegó toda la mercancía a {{ $transfer->toWarehouse->name }}?">Recibir en {{ $transfer->toWarehouse->code }}</flux:button>
            @endcan
        @endif
        @if (in_array($s, [TransferStatus::Borrador, TransferStatus::EnTransito], true))
            @can('inventario.gestionar')
            <flux:button variant="ghost" icon="x-circle" class="ml-auto !text-red-600" wire:click="cancel"
                wire:confirm="{{ $s === TransferStatus::EnTransito ? 'La mercancía regresará al origen. ¿Cancelar?' : '¿Cancelar el borrador?' }}">Cancelar traspaso</flux:button>
            @endcan
        @endif
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Producto</flux:table.column>
                    <flux:table.column align="end">Piezas</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($transfer->items as $item)
                        <flux:table.row :key="$item->id">
                            <flux:table.cell>
                                <flux:link :href="route('products.kardex', $item->product_id)" wire:navigate class="font-medium">{{ $item->product->name }}</flux:link>
                                <div class="font-mono text-xs text-zinc-500">{{ $item->product->sku }}</div>
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $item->quantity }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>

            @if ($transfer->movements->isNotEmpty())
                <div>
                    <flux:heading class="mb-3">Movimientos en el kardex</flux:heading>
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Fecha</flux:table.column>
                            <flux:table.column>Almacén</flux:table.column>
                            <flux:table.column>Producto</flux:table.column>
                            <flux:table.column align="end">Piezas</flux:table.column>
                            <flux:table.column align="end">Saldo almacén</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($transfer->movements->sortBy('id') as $m)
                                <flux:table.row :key="$m->id">
                                    <flux:table.cell>{{ $m->created_at->format('d/m/Y H:i') }}</flux:table.cell>
                                    <flux:table.cell><flux:badge size="sm">{{ $m->warehouse->code }}</flux:badge></flux:table.cell>
                                    <flux:table.cell>{{ $m->product->name }}</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums {{ $m->quantity > 0 ? 'text-emerald-600' : 'text-red-600' }}">{{ $m->quantity > 0 ? '+' : '' }}{{ $m->quantity }}</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums">{{ $m->stock_after }}</flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>
            @endif
        </div>

        <div class="space-y-4">
            @foreach ([['Origen', $transfer->fromWarehouse], ['Destino', $transfer->toWarehouse]] as [$title, $w])
                <div class="rounded-xl border border-zinc-200/80 bg-white p-5 text-sm shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                    <flux:heading class="mb-2">{{ $title }}</flux:heading>
                    <div class="font-medium">{{ $w->label() }}</div>
                    <div class="text-zinc-500">{{ $w->address ?? 'Sin dirección' }}</div>
                </div>
            @endforeach
            <div class="rounded-xl border border-zinc-200/80 bg-white p-5 text-sm shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading class="mb-2">Detalle</flux:heading>
                <div class="text-zinc-600 dark:text-zinc-400">Creó: {{ $transfer->user?->name ?? '—' }}</div>
                <div class="text-zinc-600 dark:text-zinc-400">Piezas: {{ $transfer->items->sum('quantity') }}</div>
                @if ($transfer->notes)<p class="mt-2 text-zinc-600 dark:text-zinc-400">{{ $transfer->notes }}</p>@endif
            </div>
        </div>
    </div>
</div>
