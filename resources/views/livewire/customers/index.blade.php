@php use App\Support\Money; @endphp

<div>
    <x-page-header title="Clientes" subtitle="Datos fiscales para facturar (CFDI 4.0) y condiciones de crédito">
        @can('ventas.gestionar')
        <flux:button variant="primary" icon="plus" wire:click="create">Nuevo cliente</flux:button>
        @endcan
    </x-page-header>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <div class="mb-4 w-full sm:w-72">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Nombre o RFC" clearable />
    </div>

    <flux:table :paginate="$customers">
        <flux:table.columns>
            <flux:table.column>Cliente</flux:table.column>
            <flux:table.column>RFC</flux:table.column>
            <flux:table.column>Régimen / Uso CFDI</flux:table.column>
            <flux:table.column>Crédito</flux:table.column>
            <flux:table.column align="end">Saldo</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($customers as $customer)
                <flux:table.row :key="$customer->id">
                    <flux:table.cell>
                        <div class="font-medium text-zinc-900 dark:text-white">{{ $customer->name }}</div>
                        <div class="text-xs text-zinc-500">{{ $customer->email ?? 'Sin correo' }} · CP {{ $customer->zip_code }}</div>
                    </flux:table.cell>
                    <flux:table.cell class="font-mono text-xs">{{ $customer->rfc }}</flux:table.cell>
                    <flux:table.cell class="text-xs">{{ $customer->tax_regime }} · {{ $customer->cfdi_use }}</flux:table.cell>
                    <flux:table.cell>
                        {{ $customer->credit_days ? $customer->credit_days.' días' : 'Contado' }}
                        @if ($customer->priceList)<div><flux:badge size="sm" color="emerald" icon="tag">{{ $customer->priceList->name }}</flux:badge></div>@endif
                    </flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums {{ $customer->balance > 0 ? 'text-red-600' : '' }}">{{ Money::format($customer->balance ?? 0) }}</flux:table.cell>
                    <flux:table.cell align="end">
                        @can('ventas.gestionar')
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $customer->id }})" />
                        @endcan
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="py-10 text-center text-zinc-500">No hay clientes.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    @can('ventas.gestionar')
    <flux:modal wire:model.self="showForm" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? 'Editar cliente' : 'Nuevo cliente' }}</flux:heading>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <flux:input wire:model="name" label="Nombre o razón social" description="Tal como aparece en su Constancia de Situación Fiscal." />
                </div>
                <flux:input wire:model="rfc" label="RFC" class="uppercase" maxlength="13" />
                <flux:input wire:model="zip_code" label="Código postal fiscal" maxlength="5" />
                <flux:select wire:model="tax_regime" label="Régimen fiscal">
                    @foreach (config('sat.regimenes') as $key => $label)
                        <flux:select.option :value="$key">{{ $key }} · {{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="cfdi_use" label="Uso del CFDI">
                    @foreach (config('sat.usos_cfdi') as $key => $label)
                        <flux:select.option :value="$key">{{ $key }} · {{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="email" type="email" label="Correo" />
                <flux:input wire:model="phone" label="Teléfono" />
                <flux:input wire:model="credit_days" type="number" min="0" max="180" label="Días de crédito" description="0 = contado (PUE)." />
                @can('precios.gestionar')
                    <flux:select wire:model="price_list_id" label="Lista de precios" placeholder="Precio base">
                        <flux:select.option value="">Precio base</flux:select.option>
                        @foreach ($priceLists as $pl)
                            <flux:select.option :value="$pl->id">{{ $pl->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endcan
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>
    @endcan
</div>
