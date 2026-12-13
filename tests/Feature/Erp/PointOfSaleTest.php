<?php

namespace Tests\Feature\Erp;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Pos\Close;
use App\Livewire\Pos\Terminal;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CashRegisterService;
use App\Services\ReturnService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PointOfSaleTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $store;

    private Product $product;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->store = Warehouse::factory()->create(['code' => 'MOS']);
        $this->product = Product::factory()->withStock(10, $this->store)->create(['price' => 100, 'tax_rate' => 0.16])->fresh();
        $this->cashier = tap(User::factory()->create())->assignRole('cajero');
        $this->cashier->warehouses()->attach($this->store);
    }

    private function register(): CashRegisterService
    {
        return app(CashRegisterService::class);
    }

    private function openSession(float $fund = 500): CashSession
    {
        return $this->register()->open($this->cashier, $this->store, $fund);
    }

    public function test_cash_sale_creates_a_paid_invoice_with_change(): void
    {
        $session = $this->openSession();
        $sale = $this->register()->checkout($session, [['product_id' => $this->product->id, 'quantity' => 2]], '01', 300, user: $this->cashier);

        $this->assertSame('confirmada', $sale->status->value);
        $this->assertSame('PUE', $sale->payment_method);
        $this->assertSame(232.0, (float) $sale->total);
        $this->assertSame(0.0, $sale->balance());
        $this->assertSame(68.0, (float) $sale->pos_change);
        $this->assertSame(Customer::RFC_PUBLICO_GENERAL, $sale->customer->rfc);
        $this->assertSame($session->id, $sale->cash_session_id);
        $this->assertSame(8, $this->product->fresh()->stockIn($this->store));
    }

    public function test_cash_received_must_cover_the_total(): void
    {
        $session = $this->openSession();

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('no cubre el total');
        $this->register()->checkout($session, [['product_id' => $this->product->id, 'quantity' => 2]], '01', 200, user: $this->cashier);
    }

    public function test_only_one_open_register_per_cashier(): void
    {
        $this->openSession();

        $this->expectException(BusinessRuleException::class);
        $this->openSession();
    }

    public function test_cashier_cannot_open_a_register_in_another_store(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('No tienes acceso');
        $this->register()->open($this->cashier, Warehouse::factory()->create(['code' => 'BOD']), 500);
    }

    public function test_close_compares_counted_cash_against_expected(): void
    {
        $session = $this->openSession(500);
        $register = $this->register();
        $register->checkout($session, [['product_id' => $this->product->id, 'quantity' => 1]], '01', 200, user: $this->cashier);  // +116 efectivo
        $register->checkout($session, [['product_id' => $this->product->id, 'quantity' => 1]], '28', user: $this->cashier);       // tarjeta, no entra a caja
        $register->addMovement($session, 'retiro', 100, 'Resguardo', $this->cashier);
        $register->addMovement($session, 'entrada', 50, 'Cambio en monedas', $this->cashier);

        $summary = $register->summary($session);
        $this->assertSame(566.0, $summary['expected_cash']); // 500 + 116 - 100 + 50
        $this->assertSame(232.0, $summary['sales_total']);
        $this->assertSame(1, $summary['by_form']['28']['count']);

        $closed = $register->close($session, 560, ['500' => 1, '50' => 1, '10' => 1], 'Faltan 6 pesos', $this->cashier);

        $this->assertSame('cerrada', $closed->status);
        $this->assertSame(-6.0, (float) $closed->difference);
        $this->assertSame(['500' => 1, '50' => 1, '10' => 1], $closed->denominations);

        $this->expectException(BusinessRuleException::class);
        $register->checkout($closed, [['product_id' => $this->product->id, 'quantity' => 1]], '01', 200, user: $this->cashier);
    }

    public function test_cannot_withdraw_more_cash_than_there_is(): void
    {
        $session = $this->openSession(100);

        $this->expectException(BusinessRuleException::class);
        $this->register()->addMovement($session, 'retiro', 150, 'Pago de luz', $this->cashier);
    }

    public function test_cash_refund_from_a_return_comes_out_of_the_drawer(): void
    {
        $session = $this->openSession(500);
        $sale = $this->register()->checkout($session, [['product_id' => $this->product->id, 'quantity' => 2]], '01', 232, user: $this->cashier);

        app(ReturnService::class)->create($sale, [$sale->items->first()->id => ['quantity' => 1]], 'devolucion', '01', user: $this->cashier, cashSession: $session);

        $this->assertSame(116.0, $this->register()->summary($session)['refunds']);
        $this->assertSame(616.0, $this->register()->summary($session)['expected_cash']); // 500 + 232 - 116
    }

    public function test_cashier_sells_from_the_terminal(): void
    {
        $this->actingAs($this->cashier);

        Livewire::test(Terminal::class)
            ->assertSee('Abrir caja')
            ->set('openingAmount', '300')
            ->call('openRegister')
            ->assertSee('CJ-')
            ->set('search', $this->product->sku)
            ->call('scan')
            ->call('add', $this->product->id)
            ->assertSet('cart', [$this->product->id => 2])
            ->set('received', '500')
            ->assertViewHas('change', 268.0)
            ->call('charge')
            ->assertHasNoErrors()
            ->assertSet('cart', [])
            ->assertSet('showReceipt', true)
            ->assertSee('Entrega de cambio');

        $this->assertDatabaseHas('sales', ['cash_session_id' => CashSession::first()->id, 'total' => 232, 'pos_change' => 268]);
    }

    public function test_terminal_does_not_add_more_than_the_store_has(): void
    {
        $this->actingAs($this->cashier);
        $this->openSession();
        $scarce = Product::factory()->withStock(1, $this->store)->create()->fresh();

        Livewire::test(Terminal::class)
            ->call('add', $scarce->id)
            ->call('add', $scarce->id)
            ->assertSet('cart', [$scarce->id => 1])
            ->assertSet('flashError', fn ($m) => str_contains((string) $m, 'Solo hay 1'));
    }

    public function test_cashier_closes_from_the_close_screen(): void
    {
        $this->actingAs($this->cashier);
        $session = $this->openSession(500);

        Livewire::test(Close::class)
            ->set('count.500', 1)
            ->assertViewHas('difference', 0.0)
            ->call('close')
            ->assertRedirect(route('cash.show', $session));

        $this->assertSame('cerrada', $session->fresh()->status);
        $this->get(route('cash.show', $session))->assertOk()->assertSee('Cuadra');
        $this->get(route('cash.print', $session))->assertOk()->assertSee('CORTE DE CAJA');
    }

    public function test_ticket_is_printable_by_its_cashier(): void
    {
        $session = $this->openSession();
        $sale = $this->register()->checkout($session, [['product_id' => $this->product->id, 'quantity' => 1]], '01', 200, user: $this->cashier);

        $this->actingAs($this->cashier)->get(route('pos.ticket', $sale))->assertOk()->assertSee($sale->folio)->assertSee('Cambio');

        $other = tap(User::factory()->create())->assignRole('cajero');
        $this->actingAs($other)->get(route('pos.ticket', $sale))->assertForbidden();
    }

    public function test_cashiers_only_see_their_own_shifts_but_supervisors_see_all(): void
    {
        $mine = $this->openSession();
        $colleague = tap(User::factory()->create(['name' => 'Otra Cajera']))->assignRole('cajero');
        $theirs = $this->register()->open($colleague, $this->store, 200);

        $this->actingAs($this->cashier);
        $this->get(route('cash.index'))->assertOk()->assertSee($mine->folio)->assertDontSee($theirs->folio);
        $this->get(route('cash.show', $theirs))->assertForbidden();

        $this->actingAs(tap(User::factory()->create())->assignRole('finanzas'));
        $this->get(route('cash.index'))->assertOk()->assertSee($mine->folio)->assertSee($theirs->folio);
        $this->get(route('pos.index'))->assertForbidden();
    }

    public function test_warehouse_role_has_no_access_to_the_register(): void
    {
        $this->actingAs(tap(User::factory()->create())->assignRole('almacen'));
        $this->get(route('pos.index'))->assertForbidden();
        $this->get(route('cash.index'))->assertForbidden();
    }
}
