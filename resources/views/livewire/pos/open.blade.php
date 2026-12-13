@php use App\Support\Money; @endphp

<div>
    <x-page-header title="Punto de venta" subtitle="Abre tu caja con el fondo para cambio y empieza a cobrar" />

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <div class="mx-auto mt-6 max-w-lg">
        <div class="rounded-2xl border border-zinc-200/80 bg-white p-8 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
            <div class="mb-6 flex items-center gap-4">
                <span class="flex size-12 items-center justify-center rounded-xl bg-sky-50 text-sky-600 dark:bg-sky-950/50">
                    <flux:icon name="calculator" class="size-6" />
                </span>
                <div>
                    <flux:heading size="lg">Abrir caja</flux:heading>
                    <flux:subheading>{{ auth()->user()->name }} · {{ now()->translatedFormat('l j \\d\\e F, H:i') }}</flux:subheading>
                </div>
            </div>

            <form wire:submit="openRegister" class="space-y-5">
                <flux:select wire:model="openWarehouseId" label="Almacén / tienda">
                    @foreach ($warehouses as $w)
                        <flux:select.option :value="$w->id">{{ $w->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="openingAmount" type="number" step="0.01" min="0" label="Fondo inicial (efectivo para cambio)" icon="banknotes" />
                <flux:button type="submit" variant="primary" class="w-full" icon="lock-open">Abrir caja</flux:button>
            </form>

            @if ($lastClosed)
                <div class="mt-6 rounded-lg bg-zinc-50 p-3 text-sm text-zinc-600 dark:bg-zinc-800/60 dark:text-zinc-300">
                    Último corte: {{ $lastClosed->folio }} del {{ $lastClosed->closed_at->format('d/m/Y H:i') }} ·
                    <span @class(['font-medium', 'text-emerald-600' => (float) $lastClosed->difference == 0, 'text-red-600' => (float) $lastClosed->difference < 0, 'text-amber-600' => (float) $lastClosed->difference > 0])>
                        {{ (float) $lastClosed->difference == 0 ? 'cuadró' : ((float) $lastClosed->difference > 0 ? 'sobrante ' : 'faltante ').Money::format(abs((float) $lastClosed->difference)) }}
                    </span>
                    · <flux:link :href="route('cash.show', $lastClosed)" wire:navigate>ver</flux:link>
                </div>
            @endif
        </div>
    </div>
</div>
