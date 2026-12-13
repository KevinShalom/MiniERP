<div>
    <x-page-header title="Usuarios" subtitle="Cada persona entra con su correo. Dale uno o varios roles: sus permisos se suman.">
        <flux:button icon="shield-check" :href="route('roles.index')" wire:navigate>Roles y permisos</flux:button>
        <flux:button variant="primary" icon="user-plus" wire:click="create">Nuevo usuario</flux:button>
    </x-page-header>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <div class="mb-4 w-full sm:w-80"><flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Buscar por nombre o correo" /></div>

    <div class="divide-y divide-zinc-100 rounded-xl border border-zinc-200/80 bg-white shadow-xs dark:divide-zinc-800 dark:border-zinc-700 dark:bg-zinc-900">
        @foreach ($users as $user)
            @php
                $manageUser = auth()->user()->canManageUser($user);
                $visibleRoles = $user->roles->reject->isEveryone()->sortByDesc('position');
                $missing = $assignable->reject(fn ($r) => $user->roles->contains('id', $r->id));
            @endphp
            <div class="flex flex-wrap items-center gap-4 px-5 py-3.5" wire:key="user-{{ $user->id }}">
                <flux:avatar :name="$user->name" />
                <div class="w-56 min-w-0">
                    <div class="truncate font-semibold" style="color: {{ $user->topRole()?->hex() }}">{{ $user->name }}@if ($user->is(auth()->user())) <span class="text-xs font-normal text-zinc-400">(tú)</span>@endif</div>
                    <div class="truncate text-xs text-zinc-500">{{ $user->email }}</div>
                </div>

                <div class="flex min-w-0 flex-1 flex-wrap items-center gap-1.5">
                    @forelse ($visibleRoles as $r)
                        @php $removable = $manageUser && auth()->user()->canManageRole($r); @endphp
                        <span class="group inline-flex items-center gap-1.5 rounded-full border border-zinc-200 bg-white py-0.5 pl-2 pr-2.5 text-xs dark:border-zinc-700 dark:bg-zinc-900" wire:key="u{{ $user->id }}-r{{ $r->id }}">
                            @if ($removable)
                                <button type="button" wire:click="removeRole({{ $user->id }}, {{ $r->id }})" class="relative flex size-3 items-center justify-center rounded-full" style="background: {{ $r->hex() }}" aria-label="Quitar {{ $r->displayName() }}">
                                    <flux:icon name="x-mark" class="size-2.5 text-white opacity-0 group-hover:opacity-100" />
                                </button>
                            @else
                                <span class="size-3 rounded-full" style="background: {{ $r->hex() }}"></span>
                            @endif
                            {{ $r->displayName() }}
                        </span>
                    @empty
                        <span class="text-xs text-zinc-400">Sin roles: solo @todos</span>
                    @endforelse

                    @if ($manageUser && $missing->isNotEmpty())
                        <flux:dropdown position="bottom" align="start">
                            <button type="button" class="flex size-6 items-center justify-center rounded-full border border-dashed border-zinc-300 text-zinc-500 hover:border-sky-400 hover:text-sky-600 dark:border-zinc-600" aria-label="Agregar rol">
                                <flux:icon name="plus" variant="micro" />
                            </button>
                            <flux:menu>
                                @foreach ($missing as $r)
                                    <flux:menu.item wire:click="addRole({{ $user->id }}, {{ $r->id }})">
                                        <span class="mr-2 inline-block size-2.5 rounded-full" style="background: {{ $r->hex() }}"></span>{{ $r->displayName() }}
                                    </flux:menu.item>
                                @endforeach
                            </flux:menu>
                        </flux:dropdown>
                    @endif
                </div>

                <div class="flex w-28 flex-wrap justify-end gap-1">
                    @if ($user->hasRole('admin') || $user->warehouses->isEmpty())
                        <flux:badge size="sm" color="zinc">Todos los almacenes</flux:badge>
                    @else
                        @foreach ($user->warehouses as $w)
                            <flux:badge size="sm" color="sky" :title="$w->name">{{ $w->code }}</flux:badge>
                        @endforeach
                    @endif
                </div>

                <div class="w-8 text-right">
                    @if ($manageUser)
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $user->id }})" aria-label="Editar" />
                    @else
                        <flux:tooltip :content="$user->is(auth()->user()) ? 'Es tu cuenta' : 'Tiene un rol igual o más alto que el tuyo'">
                            <flux:icon name="lock-closed" variant="micro" class="ml-auto text-zinc-400" />
                        </flux:tooltip>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    <flux:modal wire:model.self="showForm" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? 'Editar usuario' : 'Nuevo usuario' }}</flux:heading>
            <flux:input wire:model="name" label="Nombre" />
            <flux:input wire:model="email" type="email" label="Correo (con el que inicia sesión)" />
            <flux:input wire:model="password" type="password" :label="$editingId ? 'Nueva contraseña (opcional)' : 'Contraseña'" viewable />

            <flux:checkbox.group wire:model="roleIds" label="Roles" description="Puede tener varios. Todos tienen además @todos.">
                @foreach ($assignable as $r)
                    <flux:checkbox :value="(string) $r->id" :description="$r->description">
                        <x-slot:label><span class="inline-flex items-center gap-2"><span class="size-2.5 rounded-full" style="background: {{ $r->hex() }}"></span>{{ $r->displayName() }}</span></x-slot:label>
                    </flux:checkbox>
                @endforeach
            </flux:checkbox.group>

            <flux:checkbox.group wire:model="warehouseIds" label="Almacenes donde opera" description="Si no marcas ninguno, puede operar en todos.">
                @foreach ($warehouses as $w)
                    <flux:checkbox :value="(string) $w->id" :label="$w->label()" />
                @endforeach
            </flux:checkbox.group>

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ $editingId ? 'Guardar' : 'Crear usuario' }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
