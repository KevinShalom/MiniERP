<?php

namespace Tests\Feature\Erp;

use App\Enums\PurchaseStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\PurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseServiceTest extends TestCase
{
    use RefreshDatabase;

    private PurchaseService $purchases;

    protected function setUp(): void
    {
        parent::setUp();
        $this->purchases = app(PurchaseService::class);
    }

    private function placedOrder(Product $product, int $qty = 10, float $cost = 50): PurchaseOrder
    {
        $order = $this->purchases->saveDraft(null, ['supplier_id' => Supplier::factory()->create()->id], [
            ['product_id' => $product->id, 'quantity' => $qty, 'unit_cost' => $cost],
        ]);

        return $this->purchases->place($order);
    }

    public function test_draft_does_not_touch_inventory_and_calculates_totals(): void
    {
        $product = Product::factory()->withStock(5)->create();
        $order = $this->purchases->saveDraft(null, ['supplier_id' => Supplier::factory()->create()->id], [
            ['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 50],
        ]);

        $this->assertSame(PurchaseStatus::Borrador, $order->status);
        $this->assertEquals(580.00, (float) $order->total);
        $this->assertSame(5, $product->fresh()->stock);
    }

    public function test_place_assigns_folio_and_expected_date_from_lead_time(): void
    {
        $supplier = Supplier::factory()->create(['lead_time_days' => 4]);
        $order = $this->purchases->saveDraft(null, ['supplier_id' => $supplier->id], [
            ['product_id' => Product::factory()->create()->id, 'quantity' => 1],
        ]);

        $order = $this->purchases->place($order);

        $this->assertSame('OC-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT), $order->folio);
        $this->assertSame(now()->addDays(4)->toDateString(), $order->expected_at->toDateString());
    }

    public function test_full_receipt_adds_stock_updates_average_cost_and_closes_order(): void
    {
        $product = Product::factory()->withStock(10)->create(['cost' => 40]);
        $order = $this->placedOrder($product, 10, 60);

        $order = $this->purchases->receive($order, [$order->items()->first()->id => 10]);

        $this->assertSame(PurchaseStatus::Recibida, $order->status);
        $this->assertSame(20, $product->fresh()->stock);
        $this->assertEquals(50.00, (float) $product->fresh()->cost);
        $this->assertDatabaseHas('stock_movements', ['purchase_order_id' => $order->id, 'type' => 'compra', 'quantity' => 10]);
    }

    public function test_partial_receipt_keeps_order_open(): void
    {
        $product = Product::factory()->create();
        $order = $this->placedOrder($product, 10);
        $item = $order->items()->first();

        $order = $this->purchases->receive($order, [$item->id => 4]);
        $this->assertSame(PurchaseStatus::Parcial, $order->status);
        $this->assertSame(6, $item->fresh()->pending());

        $order = $this->purchases->receive($order, [$item->id => 6]);
        $this->assertSame(PurchaseStatus::Recibida, $order->status);
    }

    public function test_cannot_receive_more_than_pending(): void
    {
        $order = $this->placedOrder(Product::factory()->create(), 5);

        $this->expectException(BusinessRuleException::class);
        $this->purchases->receive($order, [$order->items()->first()->id => 6]);
    }

    public function test_cannot_receive_a_draft(): void
    {
        $order = $this->purchases->saveDraft(null, ['supplier_id' => Supplier::factory()->create()->id], [
            ['product_id' => Product::factory()->create()->id, 'quantity' => 1],
        ]);

        $this->expectException(BusinessRuleException::class);
        $this->purchases->receive($order, [$order->items()->first()->id => 1]);
    }

    public function test_cannot_cancel_after_receiving(): void
    {
        $order = $this->placedOrder(Product::factory()->create(), 5);
        $this->purchases->receive($order, [$order->items()->first()->id => 2]);

        $this->expectException(BusinessRuleException::class);
        $this->purchases->cancel($order);
    }

    public function test_suggested_items_bring_low_stock_products_to_twice_the_minimum(): void
    {
        Product::factory()->withStock(2)->create(['min_stock' => 5]);
        Product::factory()->withStock(50)->create(['min_stock' => 5]);

        $suggested = $this->purchases->suggestedItems();

        $this->assertCount(1, $suggested);
        $this->assertSame(8, $suggested[0]['quantity']);
    }

    public function test_events_are_written_to_the_audit_log(): void
    {
        $order = $this->placedOrder(Product::factory()->create(), 3);
        $this->purchases->receive($order, [$order->items()->first()->id => 3]);

        $this->assertDatabaseHas('activity_log', ['log_name' => 'compras', 'event' => 'ordenada', 'subject_id' => $order->id]);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'compras', 'event' => 'recibida', 'subject_id' => $order->id]);
    }
}
