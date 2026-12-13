@php use App\Support\Permissions; @endphp

<div>
    <x-page-header title="Roles y permisos" subtitle="Como en Discord: cada persona puede tener varios roles, sus permisos se suman y el orden define quién puede administrar a quién.">
        <flux:button.group>
            <flux:button size="sm" :variant="$view === 'roles' ? 'primary' : 'outline'" icon="shield-check" wire:click="$set('view', 'roles')">Roles</flux:button>
            <flux:button size="sm" :variant="$view === 'matriz' ? 'primary' : 'outline'" icon="table-cells" wire:click="$set('view', 'matriz')">Comparar</flux:button>
        </flux:button.group>
        <flux:button icon="users" :href="route('users.index')" wire:navigate>Miembros</flux:button>
    </x-page-header>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    @if ($view === 'matriz')
        <div class="overflow-x-auto rounded-xl border border-zinc-200/80 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
            <table class="w-full min-w-[760px] text-sm">
                <thead>
                    <tr class="border-b border-zinc-200 text-left dark:border-zinc-700">
                        <th class="sticky left-0 bg-white px-4 py-3 font-medium text-zinc-600 dark:bg-zinc-900">Permiso</th>
                        @foreach ($roles as $r)
                            <th class="px-2 py-3 text-center text-xs font-medium">
                                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-full" style="background: {{ $r->hex() }}"></span>{{ $r->displayName() }}</span>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($groups as $group => $permissions)
                        <tr class="bg-zinc-50 dark:bg-zinc-800/50">
                            <td colspan="{{ $roles->count() + 1 }}" class="sticky left-0 px-4 py-1.5 text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ $group }}</td>
                        </tr>
                        @foreach ($permissions as $permission => $text)
                            <tr class="border-b border-zinc-100 last:border-0 dark:border-zinc-800">
                                <td class="sticky left-0 bg-white px-4 py-2 dark:bg-zinc-900">{{ $text }}</td>
                                @foreach ($roles as $r)
                                    <td class="px-2 py-2 text-center">
                                        @if (in_array($permission, $granted[$r->id], true))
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
    @else
        <div class="grid gap-6 lg:grid-cols-[18rem_1fr]">
            {{-- Lista de roles por jerarquía --}}
            <div class="rounded-xl border border-zinc-200/80 bg-white p-3 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                <div class="mb-2 flex items-center justify-between px-2">
                    <span class="text-xs font-semibold uppercase tracking-wide text-zinc-500">Roles — {{ $roles->count() }}</span>
                    <flux:button size="xs" variant="primary" icon="plus" wire:click="createRole">Crear rol</flux:button>
                </div>
                <ul class="space-y-0.5">
                    @foreach ($roles as $r)
                        @php $movable = ! in_array($r->name, ['admin', Permissions::EVERYONE], true) && auth()->user()->canManageRole($r); @endphp
                        <li wire:key="role-{{ $r->id }}" @class(['group flex items-center gap-1 rounded-lg pr-1', 'bg-sky-50 dark:bg-sky-950/40' => $r->id === $roleId, 'hover:bg-zinc-50 dark:hover:bg-zinc-800/60' => $r->id !== $roleId])>
                            <button type="button" wire:click="select({{ $r->id }})" class="flex min-w-0 flex-1 items-center gap-2.5 px-2 py-2 text-left">
                                <span class="size-3 shrink-0 rounded-full" style="background: {{ $r->hex() }}"></span>
                                <span @class(['truncate text-sm', 'font-semibold' => $r->id === $roleId])>{{ $r->displayName() }}</span>
                                @if ($r->name === 'admin')
                                    <flux:icon name="star" variant="micro" class="text-amber-500" />
                                @elseif ($r->isBase() && ! $r->isEveryone())
                                    <flux:icon name="lock-closed" variant="micro" class="text-zinc-300" />
                                @endif
                                <span class="ml-auto text-xs text-zinc-400">{{ $r->isEveryone() ? '' : $r->users_count }}</span>
                            </button>
                            @if ($movable)
                                <span class="flex flex-col opacity-0 transition group-hover:opacity-100">
                                    <button type="button" wire:click="move({{ $r->id }}, 'up')" class="text-zinc-400 hover:text-zinc-800 dark:hover:text-white" aria-label="Subir"><flux:icon name="chevron-up" variant="micro" /></button>
                                    <button type="button" wire:click="move({{ $r->id }}, 'down')" class="text-zinc-400 hover:text-zinc-800 dark:hover:text-white" aria-label="Bajar"><flux:icon name="chevron-down" variant="micro" /></button>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <p class="mt-3 px-2 text-xs text-zinc-500">Los roles de arriba mandan sobre los de abajo. Solo puedes dar, quitar o editar roles que estén por debajo de tu rol más alto.</p>
            </div>

            {{-- Rol seleccionado --}}
            @if ($role)
                <div class="relative rounded-xl border border-zinc-200/80 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-5 py-4 dark:border-zinc-800">
                        <div class="flex items-center gap-3">
                            <span class="size-4 rounded-full" style="background: {{ Permissions::COLORS[$color] ?? '#71717a' }}"></span>
                            <div>
                                <flux:heading size="lg">Editar rol — {{ $role->displayName() }}</flux:heading>
                                <flux:text class="text-sm">{{ $role->isEveryone() ? 'Todos los usuarios' : $role->users_count.' '.($role->users_count === 1 ? 'miembro' : 'miembros') }} · {{ $role->name === 'admin' ? 'todos los permisos' : count($granted[$role->id]).' permisos' }}</flux:text>
                            </div>
                        </div>
                        <div class="flex gap-2">
                            @unless ($role->isEveryone())
                                <flux:button size="sm" icon="document-duplicate" wire:click="duplicate({{ $role->id }})">Duplicar</flux:button>
                            @endunless
                            @if (! $role->isBase() && ! $lock)
                                <flux:button size="sm" variant="danger" icon="trash" wire:click="delete({{ $role->id }})" wire:confirm="¿Borrar el rol {{ $role->displayName() }}? Se le quitará a sus miembros.">Borrar</flux:button>
                            @endif
                        </div>
                    </div>

                    <div class="px-5 pt-3">
                        <flux:navbar class="-mb-px">
                            <flux:navbar.item :current="$tab === 'apariencia'" wire:click="$set('tab', 'apariencia')" icon="paint-brush">Apariencia</flux:navbar.item>
                            <flux:navbar.item :current="$tab === 'permisos'" wire:click="$set('tab', 'permisos')" icon="key">Permisos</flux:navbar.item>
                            @unless ($role->isEveryone())
                                <flux:navbar.item :current="$tab === 'miembros'" wire:click="$set('tab', 'miembros')" icon="users">Miembros ({{ $members->count() }})</flux:navbar.item>
                            @endunless
                        </flux:navbar>
                    </div>

                    <div class="px-5 pb-24 pt-5">
                        @if ($lock && $tab !== 'miembros')
                            <flux:callout icon="lock-closed" color="zinc" class="mb-5" :heading="$lock" />
                        @endif

                        @if ($tab === 'apariencia')
                            <div class="max-w-xl space-y-5">
                                <flux:input wire:model.live.debounce.300ms="label" label="Nombre del rol" :disabled="(bool) $lock || $role->isEveryone()" />
                                <flux:field>
                                    <flux:label>Color del rol</flux:label>
                                    <flux:description>Se muestra junto al nombre de sus miembros.</flux:description>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        @foreach (Permissions::COLORS as $name => $hex)
                                            <button type="button" wire:click="$set('color', '{{ $name }}')" @disabled((bool) $lock) aria-label="{{ $name }}"
                                                @class(['flex size-9 items-center justify-center rounded-lg ring-offset-2 transition disabled:cursor-not-allowed dark:ring-offset-zinc-900', 'ring-2 ring-zinc-900 dark:ring-white' => $color === $name])
                                                style="background: {{ $hex }}">
                                                @if ($color === $name)<flux:icon name="check" variant="micro" class="text-white" />@endif
                                            </button>
                                        @endforeach
                                    </div>
                                </flux:field>
                                <flux:input wire:model.live.debounce.300ms="description" label="Descripción" placeholder="Para qué sirve este rol" :disabled="(bool) $lock" />

                                <div class="rounded-lg bg-zinc-50 p-4 dark:bg-zinc-800/60">
                                    <div class="mb-2 text-xs font-semibold uppercase tracking-wide text-zinc-500">Vista previa</div>
                                    <div class="flex items-center gap-3">
                                        <flux:avatar size="sm" name="Ana Pérez" />
                                        <div>
                                            <div class="text-sm font-semibold" style="color: {{ Permissions::COLORS[$color] ?? '#71717a' }}">Ana Pérez</div>
                                            <span class="inline-flex items-center gap-1.5 rounded-full border border-zinc-200 bg-white px-2 py-0.5 text-xs dark:border-zinc-700 dark:bg-zinc-900">
                                                <span class="size-2 rounded-full" style="background: {{ Permissions::COLORS[$color] ?? '#71717a' }}"></span>{{ $label ?: 'nuevo rol' }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @elseif ($tab === 'permisos')
                            @if ($role->isEveryone())
                                <flux:callout icon="information-circle" color="sky" class="mb-5" heading="Lo que actives aquí lo tendrá cualquier usuario, aunque no tenga otro rol." />
                            @endif
                            <div class="space-y-6">
                                @foreach ($groups as $group => $permissions)
                                    @php $allOn = array_diff(array_keys($permissions), $selected) === []; @endphp
                                    <section wire:key="grp-{{ \Illuminate\Support\Str::slug($group) }}">
                                        <div class="mb-2 flex items-center justify-between">
                                            <h3 class="text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ $group }}</h3>
                                            @unless ($lock)
                                                <flux:button size="xs" variant="ghost" wire:click="toggleGroup('{{ $group }}')">{{ $allOn ? 'Quitar todos' : 'Activar todos' }}</flux:button>
                                            @endunless
                                        </div>
                                        <div class="divide-y divide-zinc-100 rounded-lg border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700">
                                            @foreach ($permissions as $permission => $text)
                                                <label class="flex cursor-pointer items-center justify-between gap-4 px-4 py-3" wire:key="perm-{{ $permission }}">
                                                    <span>
                                                        <span class="block text-sm font-medium">{{ $text }}</span>
                                                        @if (! empty(Permissions::IMPLIES[$permission]))
                                                            <span class="block text-xs text-zinc-500">Incluye: {{ collect(Permissions::IMPLIES[$permission])->map(fn ($p) => Permissions::label($p))->join(', ') }}</span>
                                                        @endif
                                                    </span>
                                                    <flux:switch wire:model.live="selected" :value="$permission" :disabled="(bool) $lock" aria-label="{{ $text }}" />
                                                </label>
                                            @endforeach
                                        </div>
                                    </section>
                                @endforeach
                            </div>
                        @else
                            <div class="max-w-2xl">
                                @if ($canManageMembers)
                                    <div class="relative mb-4">
                                        <flux:input wire:model.live.debounce.250ms="memberSearch" icon="user-plus" placeholder="Agregar miembros: busca por nombre o correo" />
                                        @if ($candidates->isNotEmpty())
                                            <div class="absolute z-10 mt-1 w-full overflow-hidden rounded-lg border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
                                                @foreach ($candidates as $c)
                                                    @php $ok = auth()->user()->canManageUser($c); @endphp
                                                    <button type="button" wire:click="addMember({{ $c->id }})" @disabled(! $ok) class="flex w-full items-center gap-3 px-3 py-2 text-left hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-50 dark:hover:bg-zinc-800">
                                                        <flux:avatar size="xs" :name="$c->name" />
                                                        <span class="min-w-0 flex-1"><span class="block truncate text-sm">{{ $c->name }}</span><span class="block truncate text-xs text-zinc-500">{{ $c->email }}</span></span>
                                                        <span class="text-xs text-zinc-400">{{ $ok ? 'Agregar' : 'Rol superior al tuyo' }}</span>
                                                    </button>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                @endif

                                <ul class="divide-y divide-zinc-100 rounded-lg border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700">
                                    @forelse ($members as $m)
                                        <li class="flex items-center gap-3 px-4 py-2.5" wire:key="member-{{ $m->id }}">
                                            <flux:avatar size="sm" :name="$m->name" />
                                            <div class="min-w-0 flex-1">
                                                <div class="truncate text-sm font-medium" style="color: {{ $m->topRole()?->hex() }}">{{ $m->name }}</div>
                                                <div class="truncate text-xs text-zinc-500">{{ $m->email }}</div>
                                            </div>
                                            @if ($canManageMembers && auth()->user()->canManageUser($m))
                                                <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="removeMember({{ $m->id }})" aria-label="Quitar del rol" />
                                            @endif
                                        </li>
                                    @empty
                                        <li class="px-4 py-8 text-center text-sm text-zinc-500">Este rol todavía no tiene miembros.</li>
                                    @endforelse
                                </ul>
                            </div>
                        @endif
                    </div>

                    {{-- Barra de cambios sin guardar, como en Discord --}}
                    @if ($dirty && ! $lock)
                        <div class="absolute inset-x-4 bottom-4 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-zinc-900 px-4 py-3 text-sm text-white shadow-xl dark:bg-zinc-800">
                            <span>¡Cuidado! Tienes cambios sin guardar.</span>
                            <div class="flex gap-2">
                                <button type="button" wire:click="resetForm" class="rounded-md px-3 py-1.5 hover:underline">Restablecer</button>
                                <button type="button" wire:click="save" class="rounded-md bg-emerald-600 px-3 py-1.5 font-medium hover:bg-emerald-500">Guardar cambios</button>
                            </div>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    @endif
</div>
