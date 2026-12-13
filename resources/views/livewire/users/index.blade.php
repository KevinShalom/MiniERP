<div>
    <x-page-header title="Usuarios" subtitle="Rol y almacenes en los que opera cada persona">
        <flux:button icon="shield-check" :href="route('roles.index')" wire:navigate>Roles y permisos</flux:button>
        <flux:button variant="primary" icon="user-plus" wire:click="create">Nuevo usuario</flux:button>
    </x-page-header>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Usuario</flux:table.column>
            <flux:table.column>Rol</flux:table.column>
            <flux:table.column>Almacenes</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @foreach ($users as $user)
                @php $locked = $user->is(auth()->user()) || $user->isDemoAccount(); @endphp
                <flux:table.row :key="$user->id">
                    <flux:table.cell>
                        <div class="font-medium">{{ $user->name }}</div>
                        <div class="text-xs text-zinc-500">{{ $user->email }}</div>
                    </flux:table.cell>
                    <flux:table.cell class="w-52">
                        <flux:select size="sm" wire:change="changeRole({{ $user->id }}, $event.target.value)" :disabled="$locked">
                            @foreach ($roles as $r)
                                <flux:select.option :value="$r->name" :selected="$user->hasRole($r->name)">{{ $r->label ?: ucfirst($r->name) }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($user->hasRole('admin') || $user->warehouses->isEmpty())
                            <flux:badge size="sm" color="zinc">Todos</flux:badge>
                        @else
                            <div class="flex flex-wrap gap-1">
                                @foreach ($user->warehouses as $w)
                                    <flux:badge size="sm" color="sky" :title="$w->name">{{ $w->code }}</flux:badge>
                                @endforeach
                            </div>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        @if ($locked)
                            <flux:tooltip :content="$user->isDemoAccount() ? 'Cuenta demo protegida' : 'Es tu cuenta'">
                                <flux:icon name="lock-closed" variant="micro" class="text-zinc-400" />
                            </flux:tooltip>
                        @else
                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $user->id }})" aria-label="Editar" />
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model.self="showForm" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? 'Editar usuario' : 'Nuevo usuario' }}</flux:heading>
            <flux:input wire:model="name" label="Nombre" />
            <flux:input wire:model="email" type="email" label="Correo" />
            <flux:input wire:model="password" type="password" :label="$editingId ? 'Nueva contraseña (opcional)' : 'Contraseña'" viewable />
            <flux:select wire:model="role" label="Rol">
                @foreach ($roles as $r)
                    <flux:select.option :value="$r->name">{{ $r->label ?: ucfirst($r->name) }}{{ $r->description ? ' · '.$r->description : '' }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:checkbox.group wire:model="warehouseIds" label="Almacenes donde opera" description="Si no marcas ninguno, puede operar en todos. El administrador siempre ve todos.">
                @foreach ($warehouses as $w)
                    <flux:checkbox :value="(string) $w->id" :label="$w->label()" />
                @endforeach
            </flux:checkbox.group>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ $editingId ? 'Guardar' : 'Crear' }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
