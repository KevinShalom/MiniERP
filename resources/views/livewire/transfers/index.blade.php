<div>
    <x-page-header title="Traspasos" subtitle="Movimiento de mercancía entre almacenes: sale del origen, viaja y entra al destino">
        <flux:button icon="building-office-2" :href="route('warehouses.index')" wire:navigate>Almacenes</flux:button>
        @can('inventario.gestionar')
        <flux:button variant="primary" icon="plus" :href="route('transfers.create')" wire:navigate>Nuevo traspaso</flux:button>
        @endcan
    </x-page-header>

    @if ($inTransit)
        <flux:callout icon="truck" color="amber" class="mb-4" :heading="$inTransit.' traspaso(s) en tránsito: la mercancía salió del origen y aún no se recibe.'" />
    @endif

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <div class="w-full sm:w-48">
            <flux:select wire:model.live="status">
                <flux:select.option value="">Todos los estados</flux:select.option>
                @foreach ($statuses as $s)
                    <flux:select.option :value="$s->value">{{ $s->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <div class="w-full sm:w-64">
            <flux:select wire:model.live="warehouse">
                <flux:select.option value="">Todos los almacenes</flux:select.option>
                @foreach ($warehouses as $w)
                    <flux:select.option :value="$w->id">{{ $w->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    <flux:table :paginate="$transfers">
        <flux:table.columns>
            <flux:table.column>Folio</flux:table.column>
            <flux:table.column>Ruta</flux:table.column>
            <flux:table.column align="end">Productos</flux:table.column>
            <flux:table.column align="end">Piezas</flux:table.column>
            <flux:table.column>Enviado</flux:table.column>
            <flux:table.column>Recibido</flux:table.column>
            <flux:table.column>Estado</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($transfers as $t)
                <flux:table.row :key="$t->id">
                    <flux:table.cell><flux:link :href="route('transfers.show', $t)" wire:navigate class="font-medium">{{ $t->displayFolio() }}</flux:link></flux:table.cell>
                    <flux:table.cell>
                        <span class="inline-flex items-center gap-2">
                            <flux:badge size="sm">{{ $t->fromWarehouse->code }}</flux:badge>
                            <flux:icon name="arrow-long-right" class="size-4 text-zinc-400" />
                            <flux:badge size="sm" color="sky">{{ $t->toWarehouse->code }}</flux:badge>
                        </span>
                    </flux:table.cell>
                    <flux:table.cell align="end">{{ $t->items->count() }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $t->items->sum('quantity') }}</flux:table.cell>
                    <flux:table.cell>{{ $t->sent_at?->format('d/m/Y H:i') ?? '—' }}</flux:table.cell>
                    <flux:table.cell>{{ $t->received_at?->format('d/m/Y H:i') ?? '—' }}</flux:table.cell>
                    <flux:table.cell><flux:badge size="sm" :color="$t->status->color()">{{ $t->status->label() }}</flux:badge></flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row><flux:table.cell colspan="7" class="py-10 text-center text-zinc-500">Aún no hay traspasos.</flux:table.cell></flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
