@php $payOrder = $payOrderId ? \App\Models\PurchaseOrder::with('supplier')->find($payOrderId) : null; @endphp
<flux:modal wire:model.self="showSupplierPayment" class="w-full max-w-md">
    <form wire:submit="registerSupplierPayment" class="space-y-5">
        <div>
            <flux:heading size="lg">Pago a proveedor</flux:heading>
            @if ($payOrder)
                <flux:subheading>{{ $payOrder->folio }} · {{ $payOrder->supplier->name }} · saldo {{ \App\Support\Money::format($payOrder->payableBalance()) }}</flux:subheading>
            @endif
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <flux:input wire:model="payAmount" type="number" step="0.01" min="0.01" label="Monto" icon="currency-dollar" />
            <flux:input wire:model="payDate" type="date" label="Fecha de pago" />
        </div>
        <flux:select wire:model.live="payForm" label="Forma de pago">
            @foreach (config('sat.formas_pago') as $key => $label)
                @continue($key === '99')
                <flux:select.option :value="$key">{{ $key }} · {{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
        @php $bankAccounts = \App\Models\BankAccount::active()->orderBy('type')->get(); @endphp
        @if ($bankAccounts->isNotEmpty())
            <flux:select wire:model="payAccount" label="Sale de la cuenta">
                @foreach ($bankAccounts as $ba)
                    <flux:select.option :value="$ba->id">{{ $ba->label() }} ({{ \App\Support\Money::format($ba->balance()) }})</flux:select.option>
                @endforeach
            </flux:select>
        @endif
        <div class="grid gap-4 sm:grid-cols-2">
            <flux:input wire:model="payReference" label="Referencia" placeholder="Folio SPEI, cheque…" />
            <flux:input wire:model="paySupplierInvoice" label="Factura del proveedor" placeholder="Ej. A-10234" />
        </div>
        <div class="flex justify-end gap-2">
            <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
            <flux:button type="submit" variant="primary" icon="banknotes">Registrar pago</flux:button>
        </div>
    </form>
</flux:modal>
