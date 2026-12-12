<div>
    <x-page-header title="Bitácora" subtitle="Quién hizo qué y cuándo: altas, cambios, ventas, cobros y recepciones" />

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <div class="w-full sm:w-72">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Buscar en la descripción" clearable />
        </div>
        <div class="w-full sm:w-44">
            <flux:select wire:model.live="module">
                <flux:select.option value="">Todos los módulos</flux:select.option>
                @foreach (\App\Livewire\Audit\Index::MODULES as $key => $label)
                    <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <div class="w-full sm:w-52">
            <flux:select wire:model.live="userId">
                <flux:select.option value="">Todos los usuarios</flux:select.option>
                @foreach ($users as $u)
                    <flux:select.option :value="$u->id">{{ $u->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    <flux:table :paginate="$activities">
        <flux:table.columns>
            <flux:table.column>Fecha</flux:table.column>
            <flux:table.column>Usuario</flux:table.column>
            <flux:table.column>Acción</flux:table.column>
            <flux:table.column>Módulo</flux:table.column>
            <flux:table.column>Detalle</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($activities as $a)
                @php
                    [$label, $color] = \App\Livewire\Audit\Index::EVENT_LABELS[$a->event] ?? [ucfirst($a->event ?? 'Registro'), 'zinc'];
                    $changes = $a->event === 'updated' ? collect($a->properties['attributes'] ?? [])->except('updated_at') : collect();
                    $old = $a->properties['old'] ?? [];
                    $subjectName = $a->subject?->name ?? $a->subject?->folio ?? null;
                @endphp
                <flux:table.row :key="$a->id">
                    <flux:table.cell class="whitespace-nowrap text-sm">
                        {{ $a->created_at->format('d/m/Y H:i') }}
                        <div class="text-xs text-zinc-500">{{ $a->created_at->diffForHumans() }}</div>
                    </flux:table.cell>
                    <flux:table.cell>{{ $a->causer?->name ?? 'Sistema' }}</flux:table.cell>
                    <flux:table.cell><flux:badge size="sm" :color="$color">{{ $label }}</flux:badge></flux:table.cell>
                    <flux:table.cell>{{ \App\Livewire\Audit\Index::MODULES[$a->log_name] ?? ucfirst($a->log_name) }}</flux:table.cell>
                    <flux:table.cell class="whitespace-normal">
                        @if (in_array($a->event, ['created', 'updated', 'deleted'], true))
                            <span class="font-medium">{{ $subjectName ?? '#'.$a->subject_id }}</span>
                            @if ($changes->isNotEmpty())
                                <div class="mt-1 flex flex-wrap gap-1">
                                    @foreach ($changes as $field => $value)
                                        <span class="rounded bg-zinc-100 px-1.5 py-0.5 text-xs text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                                            {{ \App\Livewire\Audit\Index::fieldLabel($field) }}:
                                            @if (array_key_exists($field, $old))<s class="text-zinc-400">{{ is_bool($old[$field]) ? ($old[$field] ? 'sí' : 'no') : $old[$field] }}</s> → @endif
                                            <b>{{ is_bool($value) ? ($value ? 'sí' : 'no') : $value }}</b>
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                        @else
                            {{ $a->description }}
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row><flux:table.cell colspan="5" class="py-10 text-center text-zinc-500">Sin actividad registrada.</flux:table.cell></flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
