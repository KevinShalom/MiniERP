<?php

namespace Tests\Feature\Erp;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Payables\Index as Payables;
use App\Livewire\Purchases\Show as PurchaseShow;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PayablesService;
use App\Services\PurchaseService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PayablesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    /** OC de 10 piezas a $100 + IVA, recibida según $received. */
    private function order(int $received = 10, int $paymentDays = 30): PurchaseOrder
    {
        $service = app(PurchaseService::class);
        $supplier = Supplier::factory()->create(['payment_days' => $paymentDays]);
        $product = Product::factory()->create(['tax_rate' => 0.16]);
        $order = $service->place($service->saveDraft(null, ['supplier_id' => $supplier->id], [
            ['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 100],
        ]));

        if ($received > 0) {
            $service->receive($order, [$order->items()->value('id') => $received]);
        }

        return $order->fresh();
    }

    public function test_received_goods_become_a_payable_with_due_date(): void
    {
        $order = $this->order(received: 4, paymentDays: 15);

        $this->assertSame(464.0, (float) $order->payable_total); // 4 × 100 × 1.16
        $this->assertSame(today()->addDays(15)->toDateString(), $order->due_date->toDateString());

        app(PurchaseService::class)->receive($order, [$order->items()->value('id') => 6]);
        $order->refresh();
        $this->assertSame(1160.0, (float) $order->payable_total);
        // El plazo corre desde la primera recepción.
        $this->assertSame(today()->addDays(15)->toDateString(), $order->due_date->toDateString());
    }

    public function test_payments_reduce_the_balance_until_paid(): void
    {
        $order = $this->order();
        $service = app(PayablesService::class);

        $service->registerPayment($order, 500, '03', reference: 'SPEI 1', supplierInvoice: 'A-100');
        $order->refresh();
        $this->assertSame(660.0, $order->payableBalance());
        $this->assertSame('parcial', $order->paymentStatus());
        $this->assertSame('A-100', $order->supplier_invoice);

        $service->registerPayment($order, 660, '03');
        $this->assertSame('pagada', $order->fresh()->paymentStatus());
        $this->assertDatabaseCount('supplier_payments', 2);
    }

    public function test_cannot_overpay_or_pay_what_was_not_received(): void
    {
        $service = app(PayablesService::class);

        try {
            $service->registerPayment($this->order(received: 0), 100, '03');
            $this->fail('Debió rechazar el pago');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('no tiene mercancía recibida', $e->getMessage());
        }

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('excede el saldo');
        $service->registerPayment($this->order(), 2000, '03');
    }

    public function test_payables_screen_groups_by_aging(): void
    {
        $this->actingAs(tap(User::factory()->create())->assignRole('finanzas'));
        $overdue = $this->order();
        $overdue->forceFill(['due_date' => today()->subDays(45)])->save();
        $soon = $this->order();
        $soon->forceFill(['due_date' => today()->addDays(3)])->save();

        Livewire::test(Payables::class)
            ->assertSee($overdue->folio)->assertSee($soon->folio)
            ->assertViewHas('summary', fn ($s) => $s['30+']['count'] === 1 && $s['semana']['count'] === 1)
            ->set('bucket', '30+')
            ->assertSee($overdue->folio)->assertDontSee($soon->folio);
    }

    public function test_finance_pays_from_the_screen_but_warehouse_cannot(): void
    {
        $order = $this->order();

        $this->actingAs(tap(User::factory()->create())->assignRole('finanzas'));
        Livewire::test(Payables::class)
            ->call('openSupplierPayment', $order->id)
            ->assertSet('payAmount', '1160.00')
            ->set('payAmount', '160')
            ->set('payReference', 'SPEI 998877')
            ->call('registerSupplierPayment')
            ->assertHasNoErrors()
            ->assertSet('showSupplierPayment', false);
        $this->assertSame(1000.0, $order->fresh()->payableBalance());

        // Almacén ve la orden y su saldo, pero no registra pagos.
        $this->actingAs(tap(User::factory()->create())->assignRole('almacen'));
        $this->get(route('payables.index'))->assertOk()->assertDontSee('Pagar</');
        Livewire::test(PurchaseShow::class, ['order' => $order])->call('openSupplierPayment', $order->id)->assertForbidden();
    }

    public function test_cashier_cannot_open_payables(): void
    {
        $this->actingAs(tap(User::factory()->create())->assignRole('cajero'));
        $this->get(route('payables.index'))->assertForbidden();
    }

    public function test_payment_is_written_to_the_audit_log(): void
    {
        $order = $this->order();
        $this->actingAs(tap(User::factory()->create())->assignRole('finanzas'));
        app(PayablesService::class)->registerPayment($order, 100, '03', user: auth()->user());

        $this->assertDatabaseHas('activity_log', ['log_name' => 'cuentas-por-pagar', 'event' => 'pago', 'subject_id' => $order->id]);
    }
}
