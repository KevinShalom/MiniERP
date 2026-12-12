<?php

namespace App\Livewire\Categories;

use App\Livewire\Concerns\HasFlashMessages;
use App\Models\Category;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Categorías')]
class Index extends Component
{
    use HasFlashMessages;

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public ?string $description = null;

    public function mount(): void
    {
        $this->authorize('productos.gestionar');
    }

    public function create(): void
    {
        $this->authorize('productos.gestionar');
        $this->resetValidation();
        $this->reset(['editingId', 'name', 'description']);
        $this->showForm = true;
    }

    public function edit(Category $category): void
    {
        $this->authorize('productos.gestionar');
        $this->resetValidation();
        $this->editingId = $category->id;
        $this->name = $category->name;
        $this->description = $category->description;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('productos.gestionar');
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($this->editingId)],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        Category::updateOrCreate(['id' => $this->editingId], $data);
        $this->success($this->editingId ? 'Categoría actualizada.' : 'Categoría creada.');
        $this->showForm = false;
    }

    public function delete(Category $category): void
    {
        $this->authorize('productos.gestionar');
        if ($category->products()->exists()) {
            $this->failure("No se puede borrar «{$category->name}» porque tiene productos.");

            return;
        }

        $category->delete();
        $this->success('Categoría eliminada.');
    }

    public function render()
    {
        return view('livewire.categories.index', [
            'categories' => Category::withCount('products')->orderBy('name')->get(),
        ]);
    }
}
