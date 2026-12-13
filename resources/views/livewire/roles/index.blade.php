@php use App\Support\Permissions; @endphp

<div>
    <x-page-header title="Roles y permisos" subtitle="Qué puede ver y hacer cada rol. Los cambios aplican de inmediato a todos sus usuarios.">
        <flux:button icon="users" :href="route('users.index')" wire:navigate>Usuarios</flux:button>
        <flux:button variant="primary" icon="plus" wire:click="create">Nuevo rol</flux:button>
    </x-page-header>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($roles as $role)
            @php $count = count($granted[$role->id]); @endphp
            <div class="flex flex-col rounded-xl border border-zinc-200/80 bg-white p-4 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="font-semibold">{{ $role->label ?: ucfirst($role->name) }}</span>
                            @if (Permissions::isBaseRole($role->name))
                                <flux:badge size="sm" color="zinc">Base</flux:badge>
                            @else
                                <flux:badge size="sm" color="sky">Personalizado</flux:badge>
                            @endif
                        </div>
                        <div class="mt-1 text-xs text-zinc-500">{{ $role->description ?: 'Sin descripción' }}</div>
                    </div>
                    <flux:dropdown position="bottom" align="end">
                        <flux:button size="xs" variant="ghost" icon="ellipsis-horizontal" aria-label="Acciones" />
                        <flux:menu>
                            @if ($role->name !== 'admin')
                                <flux:menu.item icon="pencil-square" wire:click="edit({{ $role->id }})">Editar permisos</flux:menu.item>
                            @endif
                            <flux:menu.item icon="document-duplicate" wire:click="create({{ $role->id }})">Duplicar</flux:menu.item>
                            @unless (Permissions::isBaseRole($role->name))
                                <flux:menu.item icon="trash" variant="danger" wire:click="delete({{ $role->id }})" wire:confirm="¿Borrar el rol {{ $role->label }}?">Borrar</flux:menu.item>
                            @endunless
                        </flux:menu>
                    </flux:dropdown>
                </div>
                <div class="mt-auto flex items-center justify-between pt-4 text-xs text-zinc-500">
                    <span><flux:icon name="users" variant="micro" class="inline" /> {{ $role->users_count }} {{ $role->users_count === 1 ? 'usuario' : 'usuarios' }}</span>
                    <span>{{ $role->name === 'admin' ? 'Todos los permisos' : $count.' de '.count(Permissions::all()).' permisos' }}</span>
                </div>
                <div class="mt-2 h-1.5 rounded-full bg-zinc-100 dark:bg-zinc-800">
                    <div class="h-1.5 rounded-full bg-sky-500" style="width: {{ $count / count(Permissions::all()) * 100 }}%"></div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Matriz: filas = permisos, columnas = roles --}}
    <div class="overflow-x-auto rounded-xl border border-zinc-200/80 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
        <table class="w-full min-w-[720px] text-sm">
            <thead>
                <tr class="border-b border-zinc-200 text-left dark:border-zinc-700">
                    <th class="sticky left-0 bg-white px-4 py-3 font-medium text-zinc-600 dark:bg-zinc-900">Permiso</th>
                    @foreach ($roles as $role)
                        <th class="px-2 py-3 text-center text-xs font-medium text-zinc-600">{{ $role->label ?: ucfirst($role->name) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($groups as $group => $permissions)
                    <tr class="bg-zinc-50 dark:bg-zinc-800/50">
                        <td colspan="{{ $roles->count() + 1 }}" class="sticky left-0 px-4 py-1.5 text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ $group }}</td>
                    </tr>
                    @foreach ($permissions as $permission => $description)
                        <tr class="border-b border-zinc-100 last:border-0 dark:border-zinc-800">
                            <td class="sticky left-0 bg-white px-4 py-2 dark:bg-zinc-900">
                                <div>{{ $description }}</div>
                                <div class="font-mono text-[11px] text-zinc-400">{{ $permission }}</div>
                            </td>
                            @foreach ($roles as $role)
                                <td class="px-2 py-2 text-center">
                                    @if (in_array($permission, $granted[$role->id], true))
                                        <flux:icon name="check-circle" variant="solid" class="mx-auto size-5 text-emerald-500" />
                                    @else
                                        <span class="text-zinc-300 dark:text-zinc-600">—</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>

    <flux:modal wire:model.self="showForm" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ $editingId ? 'Editar rol' : 'Nuevo rol' }}</flux:heading>
                <flux:subheading>Al marcar "gestionar" se marca también "ver": no se puede editar lo que no se ve.</flux:subheading>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="label" label="Nombre" placeholder="Ej. Supervisor de sucursal" />
                <flux:input wire:model="description" label="Descripción" placeholder="Para qué sirve este rol" />
            </div>
            @error('name') <flux:text class="text-sm !text-red-600">{{ $message }}</flux:text> @enderror

            <div class="max-h-[55vh] space-y-4 overflow-y-auto pr-1">
                @foreach ($groups as $group => $permissions)
                    @php $allOn = array_diff(array_keys($permissions), $selected) === []; @endphp
                    <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                        <div class="mb-2 flex items-center justify-between">
                            <span class="text-sm font-semibold">{{ $group }}</span>
                            <flux:button size="xs" variant="ghost" wire:click="toggleGroup('{{ $group }}')">{{ $allOn ? 'Quitar todo' : 'Marcar todo' }}</flux:button>
                        </div>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ($permissions as $permission => $description)
                                <flux:checkbox wire:model.live="selected" :value="$permission" :label="$description" :description="$permission" />
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
            @error('selected') <flux:text class="text-sm !text-red-600">{{ $message }}</flux:text> @enderror

            <div class="flex items-center justify-between gap-2">
                <flux:text class="text-sm">{{ count($selected) }} permisos marcados</flux:text>
                <div class="flex gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">Guardar rol</flux:button>
                </div>
            </div>
        </form>
    </flux:modal>
</div>
