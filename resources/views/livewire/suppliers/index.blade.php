@php use App\Support\Money; @endphp

<div>
    <x-page-header title="Proveedores" subtitle="A quién le compras, en cuántos días entrega y con cuánto crédito">
        @can('compras.gestionar')
        <flux:button variant="primary" icon="plus" wire:click="create">Nuevo proveedor</flux:button>
        @endcan
    </x-page-header>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <div class="mb-4 w-full sm:w-72">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Nombre o RFC" clearable />
    </div>

    <flux:table :paginate="$suppliers">
        <flux:table.columns>
            <flux:table.column>Proveedor</flux:table.column>
            <flux:table.column>RFC</flux:table.column>
            <flux:table.column>Entrega</flux:table.column>
            <flux:table.column>Crédito</flux:table.column>
            <flux:table.column align="end">OC abiertas</flux:table.column>
            <flux:table.column align="end">Comprado</flux:table.column>
            <flux:table.column align="end">Saldo por pagar</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($suppliers as $supplier)
                <flux:table.row :key="$supplier->id">
                    <flux:table.cell>
                        <div class="font-medium text-zinc-900 dark:text-white">{{ $supplier->name }}</div>
                        <div class="text-xs text-zinc-500">{{ $supplier->contact_name ?? 'Sin contacto' }}{{ $supplier->phone ? ' · '.$supplier->phone : '' }}</div>
                    </flux:table.cell>
                    <flux:table.cell class="font-mono text-xs">{{ $supplier->rfc ?? '—' }}</flux:table.cell>
                    <flux:table.cell>{{ $supplier->lead_time_days }} días</flux:table.cell>
                    <flux:table.cell>{{ $supplier->payment_days ? $supplier->payment_days.' días' : 'Contado' }}</flux:table.cell>
                    <flux:table.cell align="end">
                        @if ($supplier->open_orders)
                            <flux:badge size="sm" color="blue">{{ $supplier->open_orders }}</flux:badge>
                        @else
                            <span class="text-zinc-400">0</span>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ Money::format($supplier->purchased) }}</flux:table.cell>
                    <flux:table.cell align="end" @class(['tabular-nums', 'font-medium text-red-600' => $supplier->balance > 0.005, 'text-zinc-400' => $supplier->balance <= 0.005])>{{ Money::format($supplier->balance) }}</flux:table.cell>
                    <flux:table.cell align="end">
                        @can('compras.gestionar')
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $supplier->id }})" />
                        @endcan
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="8" class="py-10 text-center text-zinc-500">No hay proveedores.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    @can('compras.gestionar')
    <flux:modal wire:model.self="showForm" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? 'Editar proveedor' : 'Nuevo proveedor' }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2"><flux:input wire:model="name" label="Nombre o razón social" /></div>
                <flux:input wire:model="rfc" label="RFC" maxlength="13" />
                <flux:input wire:model="contact_name" label="Contacto" />
                <flux:input wire:model="email" type="email" label="Correo" />
                <flux:input wire:model="phone" label="Teléfono" />
                <flux:input wire:model="lead_time_days" type="number" min="0" label="Días de entrega" description="Sugiere la fecha esperada de la OC." />
                <flux:input wire:model="payment_days" type="number" min="0" label="Días de crédito" />
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>
    @endcan
</div>
