<div>
    <x-page-header title="Usuarios y roles" subtitle="Control de acceso con Spatie Permission">
        <flux:button variant="primary" icon="user-plus" wire:click="create">Nuevo usuario</flux:button>
    </x-page-header>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Usuario</flux:table.column>
                    <flux:table.column>Rol</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($users as $user)
                        <flux:table.row :key="$user->id">
                            <flux:table.cell>
                                <div class="font-medium">{{ $user->name }}</div>
                                <div class="text-xs text-zinc-500">{{ $user->email }}</div>
                            </flux:table.cell>
                            <flux:table.cell class="w-48">
                                <flux:select size="sm" wire:change="changeRole({{ $user->id }}, $event.target.value)" :disabled="$user->is(auth()->user())">
                                    @foreach ($roles as $r)
                                        <flux:select.option :value="$r->name" :selected="$user->hasRole($r->name)">{{ ucfirst($r->name) }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </div>

        <div class="space-y-4">
            @foreach ($roles as $r)
                <div class="rounded-xl border border-zinc-200/80 bg-white shadow-xs p-4 text-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="font-semibold">{{ ucfirst($r->name) }}</div>
                    <div class="mt-2 flex flex-wrap gap-1">
                        @if ($r->name === 'admin')
                            <flux:badge size="sm" color="green">Todos los permisos</flux:badge>
                        @else
                            @foreach ($r->permissions as $p)
                                <flux:badge size="sm">{{ $p->name }}</flux:badge>
                            @endforeach
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <flux:modal wire:model.self="showForm" class="w-full max-w-md">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">Nuevo usuario</flux:heading>
            <flux:input wire:model="name" label="Nombre" />
            <flux:input wire:model="email" type="email" label="Correo" />
            <flux:input wire:model="password" type="password" label="Contraseña" viewable />
            <flux:select wire:model="role" label="Rol">
                @foreach ($roles as $r)
                    <flux:select.option :value="$r->name">{{ ucfirst($r->name) }}</flux:select.option>
                @endforeach
            </flux:select>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Crear</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
