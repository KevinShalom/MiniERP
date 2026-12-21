@php use App\Support\Money; @endphp

<div>
    <x-page-header title="Listas de precios" subtitle="Precios de mayoreo y precios especiales por cliente. El vendedor ya no teclea precios: salen de la lista del cliente.">
        <flux:button variant="primary" icon="plus" wire:click="create">Nueva lista</flux:button>
    </x-page-header>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <div class="grid gap-6 lg:grid-cols-[18rem_1fr]">
        <div class="space-y-2">
            @forelse ($lists as $l)
                <button type="button" wire:click="select({{ $l->id }})" wire:key="pl-{{ $l->id }}"
                    @class(['w-full rounded-xl border p-4 text-left shadow-xs transition', 'border-sky-400 bg-sky-50 ring-1 ring-sky-400 dark:bg-sky-950/40' => $l->id === $listId, 'border-zinc-200/80 bg-white hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900' => $l->id !== $listId])>
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-semibold">{{ $l->name }}</span>
                        @unless ($l->is_active)<flux:badge size="sm" color="zinc">Inactiva</flux:badge>@endunless
                    </div>
                    <div class="mt-1 flex flex-wrap gap-x-3 text-xs text-zinc-500">
                        @if ((float) $l->discount_percent > 0)<span class="text-emerald-600">−{{ rtrim(rtrim(number_format((float) $l->discount_percent, 2), '0'), '.') }}% general</span>@endif
                        <span>{{ $l->items_count }} precios especiales</span>
                        <span>{{ $l->customers_count }} {{ $l->customers_count === 1 ? 'cliente' : 'clientes' }}</span>
                    </div>
                </button>
            @empty
                <div class="rounded-xl border border-dashed border-zinc-300 p-6 text-center text-sm text-zinc-500 dark:border-zinc-700">Aún no hay listas. Crea la primera, por ejemplo "Mayoreo".</div>
            @endforelse
            <flux:text class="px-1 text-xs">Cómo se decide el precio: precio especial para esa cantidad → % general de la lista → precio base del producto.</flux:text>
        </div>

        @if ($list)
            <div class="space-y-6">
                <div class="rounded-xl border border-zinc-200/80 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                    <form wire:submit="save" class="grid gap-4 sm:grid-cols-6">
                        <div class="sm:col-span-2"><flux:input wire:model="name" label="Nombre" /></div>
                        <div class="sm:col-span-2"><flux:input wire:model="description" label="Descripción" placeholder="Para quién es" /></div>
                        <div class="sm:col-span-1"><flux:input wire:model="discount_percent" type="number" step="0.5" min="0" max="90" label="% general" icon-trailing="percent-badge" /></div>
                        <div class="flex items-end sm:col-span-1"><flux:switch wire:model="is_active" label="Activa" /></div>
                        <div class="flex justify-end gap-2 sm:col-span-6">
                            <flux:button variant="danger" size="sm" icon="trash" wire:click="delete" wire:confirm="¿Borrar la lista {{ $list->name }}? Sus clientes vuelven al precio base.">Borrar</flux:button>
                            <flux:button type="submit" variant="primary" size="sm">Guardar</flux:button>
                        </div>
                    </form>
                </div>

                <div class="rounded-xl border border-zinc-200/80 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="border-b border-zinc-100 px-5 py-3 dark:border-zinc-800">
                        <flux:heading>Precios especiales</flux:heading>
                        <flux:text class="text-sm">Un mismo producto puede tener escalones: por ejemplo $95 desde 1 pieza y $88 desde 12.</flux:text>
                    </div>
                    <form wire:submit="addItem" class="grid items-end gap-3 border-b border-zinc-100 px-5 py-4 sm:grid-cols-12 dark:border-zinc-800">
                        <div class="sm:col-span-6">
                            <flux:select wire:model="itemProductId" label="Producto" placeholder="Elige un producto…">
                                @foreach ($products as $p)
                                    <flux:select.option :value="$p->id">{{ $p->sku }} · {{ $p->name }} ({{ Money::format($p->price) }})</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>
                        <div class="sm:col-span-2"><flux:input wire:model="itemMinQuantity" type="number" min="1" label="Desde (pzas)" /></div>
                        <div class="sm:col-span-2"><flux:input wire:model="itemPrice" type="number" step="0.01" min="0" label="Precio s/IVA" icon="currency-dollar" /></div>
                        <div class="sm:col-span-2"><flux:button type="submit" class="w-full" icon="plus">Agregar</flux:button></div>
                        @error('itemProductId') <flux:text class="text-xs !text-red-600 sm:col-span-12">{{ $message }}</flux:text> @enderror
                        @error('itemPrice') <flux:text class="text-xs !text-red-600 sm:col-span-12">{{ $message }}</flux:text> @enderror
                    </form>
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Producto</flux:table.column>
                            <flux:table.column align="end">Desde</flux:table.column>
                            <flux:table.column align="end">Precio base</flux:table.column>
                            <flux:table.column align="end">Precio lista</flux:table.column>
                            <flux:table.column align="end">Ahorro</flux:table.column>
                            @if ($showCosts)<flux:table.column align="end">Margen</flux:table.column>@endif
                            <flux:table.column></flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @forelse ($list->items as $it)
                                @php $base = (float) $it->product->price; $saving = $base > 0 ? (1 - (float) $it->price / $base) * 100 : 0; $margin = (float) $it->price > 0 ? (1 - (float) $it->product->cost / (float) $it->price) * 100 : 0; @endphp
                                <flux:table.row :key="'it-'.$it->id">
                                    <flux:table.cell>
                                        <div class="font-medium">{{ $it->product->name }}</div>
                                        <div class="font-mono text-xs text-zinc-500">{{ $it->product->sku }}</div>
                                    </flux:table.cell>
                                    <flux:table.cell align="end">{{ $it->min_quantity }} {{ $it->min_quantity === 1 ? 'pza' : 'pzas' }}</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums text-zinc-500">{{ Money::format($base) }}</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums font-medium">{{ Money::format($it->price) }}</flux:table.cell>
                                    <flux:table.cell align="end"><flux:badge size="sm" :color="$saving > 0 ? 'emerald' : 'zinc'">{{ $saving > 0 ? '−' : '' }}{{ number_format(abs($saving), 1) }}%</flux:badge></flux:table.cell>
                                    @if ($showCosts)
                                        <flux:table.cell align="end"><span @class(['text-xs tabular-nums', 'text-red-600' => $margin < 15, 'text-zinc-600 dark:text-zinc-400' => $margin >= 15])>{{ number_format($margin, 1) }}%</span></flux:table.cell>
                                    @endif
                                    <flux:table.cell align="end"><flux:button size="xs" variant="ghost" icon="x-mark" wire:click="removeItem({{ $it->id }})" aria-label="Quitar" /></flux:table.cell>
                                </flux:table.row>
                            @empty
                                <flux:table.row><flux:table.cell colspan="7" class="py-8 text-center text-sm text-zinc-500">Sin precios especiales: aplica solo el % general.</flux:table.cell></flux:table.row>
                            @endforelse
                        </flux:table.rows>
                    </flux:table>
                </div>

                <div class="rounded-xl border border-zinc-200/80 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                    <flux:heading class="mb-3">Clientes con esta lista</flux:heading>
                    <form wire:submit="assignCustomer" class="mb-4 flex gap-2">
                        <div class="flex-1">
                            <flux:select wire:model="customerToAdd" placeholder="Asignar a un cliente…">
                                @foreach ($otherCustomers as $c)
                                    <flux:select.option :value="$c->id">{{ $c->name }}{{ $c->price_list_id ? ' (tiene otra lista)' : '' }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>
                        <flux:button type="submit" icon="user-plus">Asignar</flux:button>
                    </form>
                    <div class="flex flex-wrap gap-2">
                        @forelse ($list->customers as $c)
                            <span class="inline-flex items-center gap-1.5 rounded-full border border-zinc-200 bg-white py-1 pl-3 pr-1.5 text-sm dark:border-zinc-700 dark:bg-zinc-900" wire:key="lc-{{ $c->id }}">
                                {{ $c->name }}
                                <button type="button" wire:click="unassignCustomer({{ $c->id }})" class="rounded-full p-0.5 text-zinc-400 hover:bg-zinc-100 hover:text-zinc-700 dark:hover:bg-zinc-800" aria-label="Quitar"><flux:icon name="x-mark" variant="micro" /></button>
                            </span>
                        @empty
                            <flux:text class="text-sm">Ningún cliente usa esta lista todavía.</flux:text>
                        @endforelse
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>
