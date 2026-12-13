@php use App\Support\Money; use App\Models\CreditNote; @endphp

<div>
    <x-page-header title="Devoluciones" subtitle="Notas de crédito (CFDI tipo E) por mercancía devuelta">
        <flux:button icon="shopping-cart" :href="route('sales.index')" wire:navigate>Ventas</flux:button>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-stat-card label="Devuelto este mes" :value="Money::format($monthTotal)" icon="arrow-uturn-left" tone="amber" :hint="$monthCount.' '.($monthCount === 1 ? 'nota de crédito' : 'notas de crédito')" />
        <x-stat-card label="Reembolsado al cliente" :value="Money::format($monthRefunded)" icon="banknotes" tone="red" hint="El resto se aplicó a saldos por cobrar" />
        <x-stat-card label="Aplicado a saldos" :value="Money::format($monthTotal - $monthRefunded)" icon="scale" tone="blue" hint="Bajó lo que los clientes debían" />
    </div>

    <div class="mb-4 flex flex-wrap gap-2">
        <div class="w-full sm:w-72"><flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Folio, venta o cliente" /></div>
        <div class="w-full sm:w-64">
            <flux:select wire:model.live="reason">
                <flux:select.option value="">Todos los motivos</flux:select.option>
                @foreach (CreditNote::REASONS as $key => $label)
                    <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    <flux:table :paginate="$notes">
        <flux:table.columns>
            <flux:table.column>Nota</flux:table.column>
            <flux:table.column>Venta</flux:table.column>
            <flux:table.column>Cliente</flux:table.column>
            <flux:table.column>Motivo</flux:table.column>
            <flux:table.column align="end">Piezas</flux:table.column>
            <flux:table.column align="end">Total</flux:table.column>
            <flux:table.column>Aplicación</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($notes as $note)
                <flux:table.row :key="$note->id">
                    <flux:table.cell>
                        <div class="font-medium">{{ $note->folio }}</div>
                        <div class="text-xs text-zinc-500">{{ $note->issued_at->format('d/m/Y H:i') }}</div>
                    </flux:table.cell>
                    <flux:table.cell><flux:link :href="route('sales.show', $note->sale)" wire:navigate>{{ $note->sale->folio }}</flux:link></flux:table.cell>
                    <flux:table.cell class="max-w-[13rem] truncate">{{ $note->customer->name }}</flux:table.cell>
                    <flux:table.cell><flux:badge size="sm" :color="match ($note->reason) { 'danado' => 'red', 'garantia' => 'violet', 'error' => 'amber', default => 'zinc' }">{{ $note->reasonLabel() }}</flux:badge></flux:table.cell>
                    <flux:table.cell align="end">{{ $note->items->sum('quantity') }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums font-medium">{{ Money::format($note->total) }}</flux:table.cell>
                    <flux:table.cell class="text-xs">
                        @if ((float) $note->applied_total > 0)<div>Saldo: <span class="tabular-nums">{{ Money::format($note->applied_total) }}</span></div>@endif
                        @if ((float) $note->refunded_total > 0)<div class="text-amber-600">Reembolso: <span class="tabular-nums">{{ Money::format($note->refunded_total) }}</span></div>@endif
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <div class="flex justify-end gap-1">
                            <flux:tooltip content="PDF"><flux:button size="xs" icon="document-arrow-down" :href="route('returns.pdf', $note)" target="_blank" aria-label="PDF" /></flux:tooltip>
                            <flux:tooltip content="XML CFDI tipo E"><flux:button size="xs" icon="code-bracket" :href="route('returns.xml', $note)" aria-label="XML" /></flux:tooltip>
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row><flux:table.cell colspan="8" class="py-10 text-center text-zinc-500">No hay devoluciones registradas.</flux:table.cell></flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
