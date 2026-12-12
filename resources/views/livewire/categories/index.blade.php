<div>
    <x-page-header title="Categorías" subtitle="Agrupa tus productos para filtrarlos y reportarlos">
        <flux:button variant="primary" icon="plus" wire:click="create">Nueva categoría</flux:button>
    </x-page-header>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Nombre</flux:table.column>
            <flux:table.column>Descripción</flux:table.column>
            <flux:table.column align="end">Productos</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($categories as $category)
                <flux:table.row :key="$category->id">
                    <flux:table.cell class="font-medium">{{ $category->name }}</flux:table.cell>
                    <flux:table.cell>{{ $category->description ?? '—' }}</flux:table.cell>
                    <flux:table.cell align="end">{{ $category->products_count }}</flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $category->id }})" />
                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $category->id }})"
                            wire:confirm="¿Eliminar la categoría {{ $category->name }}?" />
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4" class="py-10 text-center text-zinc-500">Aún no hay categorías.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model.self="showForm" class="w-full max-w-md">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? 'Editar categoría' : 'Nueva categoría' }}</flux:heading>
            <flux:input wire:model="name" label="Nombre" />
            <flux:input wire:model="description" label="Descripción" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
