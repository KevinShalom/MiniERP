<?php

namespace Tests\Feature\Erp;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Banks\Index as Banks;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CashRegisterService;
use App\Services\PayablesService;
use App\Services\PurchaseService;
use App\Services\ReturnService;
use App\Services\SaleService;
use App\Services\TreasuryService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class TreasuryTest extends TestCase
{
    use RefreshDatabase;

    private BankAccount $vault;

    private BankAccount $bank;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->vault = BankAccount::create(['name' => 'Caja general', 'type' => 'caja', 'opening_balance' => 1000, 'is_default' => true]);
        $this->bank = BankAccount::create(['name' => 'BBVA', 'type' => 'banco', 'last4' => '4821', 'opening_balance' => 10000, 'is_default' => true]);
        $this->product = Product::factory()->withStock(50)->create(['price' => 100, 'tax_rate' => 0.16])->fresh();
    }

    private function confirmedSale(int $qty = 5): Sale
    {
        $service = app(SaleService::class);

        return $service->confirm($service->saveDraft(null, ['customer_id' => Customer::factory()->credit()->create()->id], [
            ['product_id' => $this->product->id, 'quantity' => $qty],
        ]));
    }

    public function test_customer_payments_land_in_the_account_for_their_payment_form(): void
    {
        $sale = $this->confirmedSale();
        app(SaleService::class)->registerPayment($sale, 100, '01', now());
        app(SaleService::class)->registerPayment($sale->fresh(), 200, '03', now(), 'SPEI 1');

        $this->assertSame(1100.0, $this->vault->balance());
        $this->assertSame(10200.0, $this->bank->balance());
        $this->assertDatabaseHas('bank_transactions', ['category' => 'cobro_cliente', 'reference' => 'SPEI 1', 'source_type' => Payment::class]);
        $this->assertSame($this->bank->id, $sale->payments()->latest('id')->value('bank_account_id'));
    }

    public function test_chosen_account_overrides_the_default(): void
    {
        $other = BankAccount::create(['name' => 'Banorte', 'type' => 'banco']);
        app(SaleService::class)->registerPayment($this->confirmedSale(), 50, '03', now(), account: $other);

        $this->assertSame(50.0, $other->balance());
        $this->assertSame(10000.0, $this->bank->balance());
    }

    public function test_supplier_payments_and_refunds_go_out_of_the_right_account(): void
    {
        $purchases = app(PurchaseService::class);
        $order = $purchases->place($purchases->saveDraft(null, ['supplier_id' => Supplier::factory()->create()->id], [['product_id' => $this->product->id, 'quantity' => 10, 'unit_cost' => 50]]));
        $purchases->receive($order, [$order->items()->value('id') => 10]);
        app(PayablesService::class)->registerPayment($order->fresh(), 580, '03');
        $this->assertSame(9420.0, $this->bank->balance());

        $sale = $this->confirmedSale(2);
        app(SaleService::class)->registerPayment($sale, 232, '01', now());
        app(ReturnService::class)->create($sale, [$sale->items->first()->id => ['quantity' => 1]], 'devolucion', '01');
        $this->assertSame(1116.0, $this->vault->balance()); // 1000 + 232 − 116
        $this->assertDatabaseHas('bank_transactions', ['category' => 'reembolso', 'amount' => 116]);
    }

    public function test_point_of_sale_moves_money_at_the_close_not_per_ticket(): void
    {
        $cashier = tap(User::factory()->create())->assignRole('cajero');
        $register = app(CashRegisterService::class);
        $session = $register->open($cashier, Warehouse::default(), 500);
        $register->checkout($session, [['product_id' => $this->product->id, 'quantity' => 2]], '01', 300, user: $cashier); // 232 efectivo
        $register->checkout($session, [['product_id' => $this->product->id, 'quantity' => 1]], '28', user: $cashier);    // 116 tarjeta
        $this->assertSame(1000.0, $this->vault->balance());

        $register->addMovement($session, 'retiro', 200, 'Resguardo', $cashier);
        $this->assertSame(1200.0, $this->vault->balance());

        $register->close($session, 532, user: $cashier); // 500 + 232 − 200
        $this->assertSame(1232.0, $this->vault->balance()); // + (532 − 500 de fondo)
        $this->assertSame(10116.0, $this->bank->balance());
    }

    public function test_manual_expense_transfer_and_overdraft_rules(): void
    {
        $t = app(TreasuryService::class);
        $t->manual($this->bank, 'egreso', 4800, today(), 'renta', 'Renta diciembre');
        $t->transfer($this->vault, $this->bank, 700, today());

        $this->assertSame(300.0, $this->vault->balance());
        $this->assertSame(5900.0, $this->bank->balance());

        try {
            $t->transfer($this->vault, $this->bank, 1000, today());
            $this->fail('Debió rechazar por saldo');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('Saldo insuficiente', $e->getMessage());
        }

        $this->expectException(BusinessRuleException::class);
        $t->manual($this->bank, 'egreso', 100, today(), 'pago_proveedor', 'A mano');
    }

    public function test_cash_flow_excludes_internal_transfers(): void
    {
        $t = app(TreasuryService::class);
        $t->manual($this->bank, 'ingreso', 1000, today(), 'otros_ingresos', 'Venta de chatarra');
        $t->manual($this->bank, 'egreso', 300, today(), 'servicios', 'Luz');
        $t->transfer($this->bank, $this->vault, 500, today());

        $flow = $t->cashFlow(today()->startOfMonth(), today())->last();
        $this->assertSame(1000.0, $flow['income']);
        $this->assertSame(300.0, $flow['expense']);
    }

    public function test_finance_uses_the_banks_screen(): void
    {
        $this->actingAs(tap(User::factory()->create())->assignRole('finanzas'));

        Livewire::test(Banks::class)
            ->assertSee('BBVA')
            ->call('openMovement', 'egreso')
            ->set('mvAccount', (string) $this->bank->id)->set('mvCategory', 'renta')->set('mvAmount', '4800')->set('mvConcept', 'Renta')
            ->call('saveMovement')->assertHasNoErrors()
            ->call('openTransfer')->set('trFrom', (string) $this->vault->id)->set('trTo', (string) $this->bank->id)->set('trAmount', '500')
            ->call('saveTransfer')->assertHasNoErrors()
            ->call('toggleReconciled', BankTransaction::where('category', 'renta')->value('id'))
            ->call('openAccount')->set('acName', 'Santander')->set('acBank', 'Santander')->set('acLast4', '7777')->set('acOpening', '0')
            ->call('saveAccount')->assertHasNoErrors();

        $this->assertNotNull(BankTransaction::where('category', 'renta')->value('reconciled_at'));
        $this->assertSame(5700.0, $this->bank->fresh()->balance());
        $this->assertDatabaseHas('bank_accounts', ['name' => 'Santander', 'last4' => '7777']);
        $this->get(route('reports.index', ['tab' => 'flujo']))->assertOk()->assertSee('Flujo de efectivo');
        $this->get(route('reports.export', 'flujo'))->assertOk();
    }

    public function test_read_only_and_unauthorized_access(): void
    {
        $this->actingAs(tap(User::factory()->create())->assignRole('consulta'));
        $this->get(route('banks.index'))->assertOk()->assertDontSee('Registrar gasto');
        Livewire::test(Banks::class)->call('openMovement', 'egreso')->assertForbidden();

        $this->actingAs(tap(User::factory()->create())->assignRole('vendedor'));
        $this->get(route('banks.index'))->assertForbidden();
    }

    public function test_without_accounts_payments_still_work(): void
    {
        BankAccount::query()->delete();
        $payment = app(SaleService::class)->registerPayment($this->confirmedSale(), 100, '03', Carbon::now());

        $this->assertNull($payment->bank_account_id);
        $this->assertDatabaseCount('bank_transactions', 0);
    }
}
