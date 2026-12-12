<?php

namespace Tests\Feature\Erp;

use App\Enums\MovementType;
use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryServiceTest extends TestCase
{
    use RefreshDatabase;

    private InventoryService $inventory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->inventory = app(InventoryService::class);
    }

    public function test_entry_increases_stock_and_writes_kardex(): void
    {
        $product = Product::factory()->create();

        $movement = $this->inventory->entry($product, 10, notes: 'Compra');

        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame(MovementType::Entrada, $movement->type);
        $this->assertSame(10, $movement->stock_after);
    }

    public function test_entry_recalculates_weighted_average_cost(): void
    {
        $product = Product::factory()->create(['cost' => 100]);
        $this->inventory->entry($product, 10, 100);
        $this->inventory->entry($product, 10, 120);

        $this->assertEquals(110.00, (float) $product->fresh()->cost);
    }

    public function test_exit_cannot_leave_negative_stock(): void
    {
        $product = Product::factory()->withStock(3)->create();

        $this->expectException(BusinessRuleException::class);
        $this->inventory->exit($product, 5);
    }

    public function test_failed_exit_does_not_change_stock_or_kardex(): void
    {
        $product = Product::factory()->withStock(3)->create();

        try {
            $this->inventory->exit($product, 5);
        } catch (BusinessRuleException) {
        }

        $this->assertSame(3, $product->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_adjustment_sets_stock_to_physical_count(): void
    {
        $product = Product::factory()->withStock(20)->create();

        $movement = $this->inventory->adjustTo($product, 17, 'Conteo');

        $this->assertSame(17, $product->fresh()->stock);
        $this->assertSame(-3, $movement->quantity);
    }

    public function test_quantity_must_be_positive(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->inventory->entry(Product::factory()->create(), 0);
    }
}
