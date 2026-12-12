<?php

namespace Tests\Feature\Erp;

use App\Enums\PaymentStatus;
use App\Enums\SaleStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Customer;
use App\Models\Product;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaleServiceTest extends TestCase
{
    use RefreshDatabase;

    private SaleService $sales;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sales = app(SaleService::class);
    }

    private function draft(Product $product, int $qty = 2, ?Customer $customer = null)
    {
        return $this->sales->saveDraft(null, ['customer_id' => ($customer ?? Customer::factory()->create())->id], [
            ['product_id' => $product->id, 'quantity' => $qty, 'unit_price' => 100],
        ]);
    }

    public function test_draft_calculates_totals_with_iva(): void
    {
        $sale = $this->draft(Product::factory()->create(), 3);

        $this->assertEquals(300.00, (float) $sale->subtotal);
        $this->assertEquals(48.00, (float) $sale->tax);
        $this->assertEquals(348.00, (float) $sale->total);
        $this->assertSame(SaleStatus::Borrador, $sale->status);
        $this->assertNull($sale->folio);
    }

    public function test_draft_does_not_touch_inventory(): void
    {
        $product = Product::factory()->withStock(10)->create();
        $this->draft($product, 4);

        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_credit_customer_gets_due_date_and_ppd(): void
    {
        $customer = Customer::factory()->credit(30)->create();
        $sale = $this->sales->saveDraft(null, ['customer_id' => $customer->id, 'issued_at' => '2026-01-10'], [
            ['product_id' => Product::factory()->create()->id, 'quantity' => 1],
        ]);

        $this->assertSame('2026-02-09', $sale->due_date->toDateString());
        $this->assertSame('PPD', $sale->payment_method);
    }

    public function test_confirm_discounts_stock_and_assigns_folio(): void
    {
        $product = Product::factory()->withStock(10)->create();
        $sale = $this->sales->confirm($this->draft($product, 4));

        $this->assertSame(SaleStatus::Confirmada, $sale->status);
        $this->assertSame('V-'.str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT), $sale->folio);
        $this->assertSame(6, $product->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', ['sale_id' => $sale->id, 'quantity' => -4, 'type' => 'venta']);
    }

    public function test_confirm_fails_without_stock_and_rolls_back(): void
    {
        $ok = Product::factory()->withStock(10)->create();
        $short = Product::factory()->withStock(1)->create();
        $sale = $this->sales->saveDraft(null, ['customer_id' => Customer::factory()->create()->id], [
            ['product_id' => $ok->id, 'quantity' => 2],
            ['product_id' => $short->id, 'quantity' => 5],
        ]);

        try {
            $this->sales->confirm($sale);
            $this->fail('Debió lanzar excepción por stock insuficiente.');
        } catch (BusinessRuleException) {
        }

        $this->assertSame(10, $ok->fresh()->stock, 'La primera línea no debe descontarse si la segunda falla.');
        $this->assertSame(SaleStatus::Borrador, $sale->fresh()->status);
    }

    public function test_cancel_returns_stock(): void
    {
        $product = Product::factory()->withStock(10)->create();
        $sale = $this->sales->confirm($this->draft($product, 4));

        $this->sales->cancel($sale);

        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame(SaleStatus::Cancelada, $sale->fresh()->status);
    }

    public function test_cannot_cancel_sale_with_payments(): void
    {
        $sale = $this->sales->confirm($this->draft(Product::factory()->withStock(10)->create()));
        $this->sales->registerPayment($sale, 50, '01');

        $this->expectException(BusinessRuleException::class);
        $this->sales->cancel($sale);
    }

    public function test_partial_and_full_payments_update_status(): void
    {
        $sale = $this->sales->confirm($this->draft(Product::factory()->withStock(10)->create(), 1)); // total 116

        $this->sales->registerPayment($sale, 50, '03');
        $this->assertSame(PaymentStatus::Parcial, $sale->fresh()->paymentStatus());
        $this->assertEquals(66.00, $sale->fresh()->balance());

        $this->sales->registerPayment($sale, 66, '03');
        $this->assertSame(PaymentStatus::Pagada, $sale->fresh()->paymentStatus());
    }

    public function test_payment_cannot_exceed_balance(): void
    {
        $sale = $this->sales->confirm($this->draft(Product::factory()->withStock(10)->create(), 1));

        $this->expectException(BusinessRuleException::class);
        $this->sales->registerPayment($sale, 117, '03');
    }

    public function test_cannot_pay_a_draft(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->sales->registerPayment($this->draft(Product::factory()->create()), 10, '01');
    }
}
