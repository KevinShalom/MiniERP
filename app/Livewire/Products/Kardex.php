<?php

namespace App\Livewire\Products;

use App\Models\Product;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
class Kardex extends Component
{
    use WithPagination;

    public Product $product;

    public function render()
    {
        return view('livewire.products.kardex', [
            'movements' => $this->product->movements()->with(['user', 'sale'])->latest('id')->paginate(15),
        ])->title('Kardex '.$this->product->sku);
    }
}
