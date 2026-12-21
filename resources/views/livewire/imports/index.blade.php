<div>
    <x-page-header title="Importar desde Excel" subtitle="Carga productos, clientes o existencias iniciales de una sola vez. Primero ves qué va a pasar con cada fila y luego confirmas." />

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <div class="mb-6 grid gap-3 sm:grid-cols-3">
        @foreach ($types as $key => $t)
            <button type="button" wire:click="$set('type', '{{ $key }}')"
                @class(['flex items-center gap-3 rounded-xl border bg-white p-4 text-left shadow-xs transition dark:bg-zinc-900', 'border-sky-400 ring-1 ring-sky-400' => $type === $key, 'border-zinc-200/80 hover:border-zinc-300 dark:border-zinc-700' => $type !== $key])>
                <span class="flex size-10 items-center justify-center rounded-lg bg-sky-50 text-sky-600 dark:bg-sky-950/50">
                    <flux:icon :name="match ($key) { 'productos' => 'cube', 'clientes' => 'users', default => 'archive-box' }" class="size-5" />
                </span>
                <span>
                    <span class="block font-semibold">{{ $t['label'] }}</span>
                    <span class="block text-xs text-zinc-500">{{ count($t['columns']) }} columnas · {{ count(array_filter($t['columns'])) }} obligatorias</span>
                </span>
            </button>
        @endforeach
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-4">
            <div class="rounded-xl border border-zinc-200/80 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                <div class="mb-1 flex items-center gap-2"><span class="flex size-6 items-center justify-center rounded-full bg-sky-600 text-xs font-bold text-white">1</span><flux:heading>Descarga la plantilla</flux:heading></div>
                <flux:text class="mb-3 text-sm">{{ $config['help'] }}</flux:text>
                <div class="mb-3 flex flex-wrap gap-1">
                    @foreach ($config['columns'] as $col => $required)
                        <flux:badge size="sm" :color="$required ? 'sky' : 'zinc'">{{ $col }}{{ $required ? ' *' : '' }}</flux:badge>
                    @endforeach
                </div>
                <flux:button icon="arrow-down-tray" :href="route('imports.template', $type)" class="w-full">Plantilla de {{ mb_strtolower($config['label']) }}</flux:button>
            </div>

            <div class="rounded-xl border border-zinc-200/80 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                <div class="mb-3 flex items-center gap-2"><span class="flex size-6 items-center justify-center rounded-full bg-sky-600 text-xs font-bold text-white">2</span><flux:heading>Sube tu archivo</flux:heading></div>
                <label class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed border-zinc-300 px-4 py-8 text-center text-sm text-zinc-500 transition hover:border-sky-400 hover:text-sky-600 dark:border-zinc-700">
                    <flux:icon name="document-arrow-up" class="size-8" />
                    <span wire:loading.remove wire:target="file">{{ $fileName ?? 'Elige un .xlsx o .csv (máx. 2 MB, 1,000 filas)' }}</span>
                    <span wire:loading wire:target="file">Leyendo archivo…</span>
                    <input type="file" wire:model="file" accept=".xlsx,.xls,.csv" class="sr-only">
                </label>
                @error('file') <flux:text class="mt-2 text-sm !text-red-600">{{ $message }}</flux:text> @enderror
                @if ($type !== 'existencias')
                    <div class="mt-4"><flux:switch wire:model.live="updateExisting" label="Actualizar los que ya existen" :description="$type === 'productos' ? 'Se identifican por SKU.' : 'Se identifican por RFC.'" /></div>
                @endif
            </div>
        </div>

        <div class="lg:col-span-2">
            <div class="rounded-xl border border-zinc-200/80 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-5 py-3 dark:border-zinc-800">
                    <div class="flex items-center gap-2"><span class="flex size-6 items-center justify-center rounded-full bg-sky-600 text-xs font-bold text-white">3</span><flux:heading>Revisa y confirma</flux:heading></div>
                    @if ($preview)
                        <div class="flex flex-wrap gap-1.5 text-xs">
                            @foreach (['crear' => ['Nuevos', 'emerald'], 'actualizar' => ['Actualizar', 'sky'], 'ajustar' => ['Ajustar', 'sky'], 'omitir' => ['Sin cambios', 'zinc'], 'error' => ['Con error', 'red']] as $a => [$label, $color])
                                @if ($counts[$a] ?? 0)<flux:badge size="sm" :color="$color">{{ $label }}: {{ $counts[$a] }}</flux:badge>@endif
                            @endforeach
                        </div>
                    @endif
                </div>

                @if ($preview)
                    <div class="max-h-[55vh] overflow-y-auto">
                        <table class="w-full text-sm">
                            <thead class="sticky top-0 bg-zinc-50 text-left text-xs text-zinc-500 dark:bg-zinc-800">
                                <tr><th class="px-4 py-2 font-medium">Fila</th><th class="px-4 py-2 font-medium">Registro</th><th class="px-4 py-2 font-medium">Resultado</th></tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                @foreach ($preview as $row)
                                    <tr wire:key="pv-{{ $row['line'] }}" @class(['bg-red-50/60 dark:bg-red-950/20' => $row['action'] === 'error'])>
                                        <td class="px-4 py-2 align-top font-mono text-xs text-zinc-400">{{ $row['line'] }}</td>
                                        <td class="px-4 py-2 align-top">
                                            <div class="font-medium">{{ $row['label'] }}</div>
                                            <div class="text-xs text-zinc-500">{{ $row['detail'] }}</div>
                                        </td>
                                        <td class="px-4 py-2 align-top">
                                            @if ($row['action'] === 'error')
                                                @foreach ($row['errors'] as $e)<div class="text-xs text-red-600">{{ $e }}</div>@endforeach
                                            @else
                                                <flux:badge size="sm" :color="match ($row['action']) { 'crear' => 'emerald', 'omitir' => 'zinc', default => 'sky' }">{{ match ($row['action']) { 'crear' => 'Nuevo', 'actualizar' => 'Se actualiza', 'ajustar' => 'Se ajusta', default => 'Sin cambios' } }}</flux:badge>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-100 px-5 py-3 dark:border-zinc-800">
                        <flux:text class="text-sm">{{ ($counts['error'] ?? 0) ? 'Corrige las filas en rojo en tu archivo y súbelo otra vez.' : 'Todo listo. Nada se guarda hasta que confirmes.' }}</flux:text>
                        <div class="flex gap-2">
                            <flux:button variant="ghost" wire:click="startOver">Cancelar</flux:button>
                            <flux:button variant="primary" icon="check" wire:click="import" :disabled="! $importable" wire:confirm="Se guardarán los cambios. ¿Importar?">Importar</flux:button>
                        </div>
                    </div>
                @else
                    <div class="flex flex-col items-center justify-center gap-2 px-6 py-16 text-center text-sm text-zinc-500">
                        <flux:icon name="table-cells" class="size-10 text-zinc-300" />
                        Sube un archivo para ver aquí qué pasará con cada fila.
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
