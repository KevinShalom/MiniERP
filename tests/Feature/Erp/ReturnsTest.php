<?php

namespace Tests\Feature\Erp;

use App\Enums\MovementType;
use App\Exceptions\BusinessRuleException;
use App\Livewire\Dashboard;
use App\Livewire\Returns\Form as ReturnForm;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Models\Warehouse;
use App\Reports\ReportQueries;
use App\Services\Cfdi\CfdiSealer;
use App\Services\Cfdi\CfdiValidator;
use App\Services\CreditNoteXmlBuilder;
use App\Services\PaymentComplementBuilder;
use App\Services\ReturnService;
use App\Services\SaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReturnsTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->product = Product::factory()->withStock(20)->create(['price' => 100, 'cost' => 60, 'tax_rate' => 0.16])->fresh();
    }

    /** Venta confirmada de 5 piezas a $100 + IVA = $580. */
    private function sale(bool $credit = true, array $customer = []): Sale
    {
        $service = app(SaleService::class);
        $customer = $credit ? Customer::factory()->credit()->create($customer) : Customer::factory()->create($customer);
        $sale = $service->saveDraft(null, ['customer_id' => $customer->id], [
            ['product_id' => $this->product->id, 'quantity' => 5, 'unit_price' => 100],
        ]);

        return $service->confirm($sale);
    }

    private function line(Sale $sale, int $qty, bool $restock = true): array
    {
        return [$sale->items()->value('id') => ['quantity' => $qty, 'restock' => $restock]];
    }

    public function test_partial_return_restocks_and_lowers_the_balance(): void
    {
        $sale = $this->sale();
        $this->assertSame(15, $this->product->fresh()->stock);

        $note = app(ReturnService::class)->create($sale, $this->line($sale, 2), 'devolucion');

        $this->assertSame('NC-'.str_pad((string) $note->id, 6, '0', STR_PAD_LEFT), $note->folio);
        $this->assertSame(232.0, (float) $note->total); // 2 × 100 × 1.16
        $this->assertSame(232.0, (float) $note->applied_total);
        $this->assertSame(0.0, (float) $note->refunded_total);
        $this->assertSame(17, $this->product->fresh()->stock);
        $this->assertSame(348.0, $sale->fresh()->balance());
        $this->assertSame(2, $sale->items()->value('returned_quantity'));
        $this->assertDatabaseHas('stock_movements', ['type' => MovementType::Devolucion->value, 'quantity' => 2, 'sale_id' => $sale->id]);
    }

    public function test_damaged_goods_do_not_go_back_to_stock(): void
    {
        $sale = $this->sale();
        app(ReturnService::class)->create($sale, $this->line($sale, 1, restock: false), 'danado');

        $this->assertSame(15, $this->product->fresh()->stock);
        $this->assertSame(464.0, $sale->fresh()->balance());
    }

    public function test_paid_sale_refunds_the_customer(): void
    {
        $sale = $this->sale(credit: false);
        app(SaleService::class)->registerPayment($sale, 580, '01', now());

        try {
            app(ReturnService::class)->create($sale, $this->line($sale, 1), 'devolucion');
            $this->fail('Debió pedir la forma de reembolso');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('reembolsan', $e->getMessage());
        }

        $note = app(ReturnService::class)->create($sale, $this->line($sale, 1), 'devolucion', '01');
        $this->assertSame(0.0, (float) $note->applied_total);
        $this->assertSame(116.0, (float) $note->refunded_total);
        $this->assertSame('01', $note->refund_form);
    }

    public function test_cannot_return_more_than_was_sold(): void
    {
        $sale = $this->sale();
        app(ReturnService::class)->create($sale, $this->line($sale, 4), 'devolucion');

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('como máximo 1');
        app(ReturnService::class)->create($sale, $this->line($sale, 2), 'devolucion');
    }

    public function test_sale_with_credit_notes_cannot_be_cancelled(): void
    {
        $sale = $this->sale();
        app(ReturnService::class)->create($sale, $this->line($sale, 1), 'devolucion');

        $this->expectException(BusinessRuleException::class);
        app(SaleService::class)->cancel($sale->fresh());
    }

    public function test_credit_note_xml_is_a_valid_type_e_cfdi_related_to_the_invoice(): void
    {
        $sale = $this->sale();
        $note = app(ReturnService::class)->create($sale, $this->line($sale, 2), 'devolucion');
        $xml = app(CreditNoteXmlBuilder::class)->build($note);

        $this->assertSame([], app(CfdiValidator::class)->validate($xml));

        $doc = new \DOMDocument;
        $doc->loadXML($xml);
        $x = new \DOMXPath($doc);
        $x->registerNamespace('cfdi', 'http://www.sat.gob.mx/cfd/4');

        $this->assertSame('E', $x->evaluate('string(/cfdi:Comprobante/@TipoDeComprobante)'));
        $this->assertSame('PUE', $x->evaluate('string(/cfdi:Comprobante/@MetodoPago)'));
        $this->assertSame('17', $x->evaluate('string(/cfdi:Comprobante/@FormaPago)'));
        $this->assertSame('232.00', $x->evaluate('string(/cfdi:Comprobante/@Total)'));
        $this->assertSame('01', $x->evaluate('string(//cfdi:CfdiRelacionados/@TipoRelacion)'));
        $this->assertSame(strtoupper($sale->uuid), $x->evaluate('string(//cfdi:CfdiRelacionado/@UUID)'));
        $this->assertSame('G02', $x->evaluate('string(//cfdi:Receptor/@UsoCFDI)'));

        if (CfdiSealer::isAvailable()) {
            $this->assertTrue(app(CfdiSealer::class)->verify($xml));
        }
    }

    public function test_credit_note_to_general_public_keeps_informacion_global_first(): void
    {
        $sale = $this->sale(credit: false, customer: ['rfc' => Customer::RFC_PUBLICO_GENERAL, 'name' => 'Público en general', 'tax_regime' => '616', 'cfdi_use' => 'S01']);
        $note = app(ReturnService::class)->create($sale, $this->line($sale, 1), 'devolucion');

        $this->assertSame([], app(CfdiValidator::class)->validate(app(CreditNoteXmlBuilder::class)->build($note)));
    }

    public function test_payment_complement_balance_considers_previous_credit_notes(): void
    {
        $sale = $this->sale();
        app(ReturnService::class)->create($sale, $this->line($sale, 1), 'devolucion', at: now()->subDay());
        $payment = app(SaleService::class)->registerPayment($sale->fresh(), 200, '03', now());

        $xml = app(PaymentComplementBuilder::class)->build($payment);
        $this->assertStringContainsString('ImpSaldoAnt="464.00"', $xml);
        $this->assertStringContainsString('ImpSaldoInsoluto="264.00"', $xml);
    }

    public function test_reports_net_out_returns(): void
    {
        $sale = $this->sale();
        app(ReturnService::class)->create($sale, $this->line($sale, 2), 'devolucion');

        $q = ReportQueries::forRange(now()->startOfMonth()->toDateString(), now()->toDateString());
        $month = $q->salesByMonth()->first();
        $product = $q->salesByProduct()->first();

        $this->assertSame(300.0, $month['subtotal']);
        $this->assertSame(232.0, $month['returns']);
        $this->assertSame(3, $product['qty']);
        $this->assertSame(300.0, $product['revenue']);
    }

    public function test_seller_registers_a_return_from_the_screen(): void
    {
        $sale = $this->sale();
        $this->actingAs(tap(User::factory()->create())->assignRole('vendedor'));

        Livewire::test(ReturnForm::class, ['sale' => $sale])
            ->set('lines.'.$sale->items()->value('id').'.quantity', 2)
            ->assertViewHas('preview', fn ($p) => $p['total'] === 232.0 && $p['applied'] === 232.0)
            ->set('reason', 'error')
            ->call('save')
            ->assertRedirect(route('sales.show', $sale));

        $this->assertDatabaseHas('credit_notes', ['sale_id' => $sale->id, 'reason' => 'error', 'total' => 232]);
        $this->get(route('sales.show', $sale))->assertSee('NC-')->assertSee('Notas de crédito');
        $this->get(route('returns.index'))->assertOk()->assertSee($sale->folio);
        $this->get(route('returns.xml', $sale->creditNotes()->first()))->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $this->get(route('returns.pdf', $sale->creditNotes()->first()))->assertOk();
    }

    public function test_roles_without_permission_cannot_return(): void
    {
        $sale = $this->sale();

        $this->actingAs(tap(User::factory()->create())->assignRole('finanzas'));
        $this->get(route('returns.create', $sale))->assertForbidden();
        $this->get(route('returns.index'))->assertOk();

        $this->actingAs(tap(User::factory()->create())->assignRole('almacen'));
        $this->get(route('returns.index'))->assertForbidden();
    }

    public function test_restricted_seller_cannot_return_from_another_warehouse(): void
    {
        $sale = $this->sale();
        $user = tap(User::factory()->create())->assignRole('vendedor');
        $user->warehouses()->attach(Warehouse::factory()->create(['code' => 'SUC']));
        $this->actingAs($user);

        $this->get(route('returns.create', $sale))->assertForbidden();
    }

    public function test_dashboard_sales_of_the_month_are_net_of_returns(): void
    {
        $this->actingAs(tap(User::factory()->create())->assignRole('admin'));
        $sale = $this->sale();
        app(ReturnService::class)->create($sale, $this->line($sale, 2), 'devolucion');

        // $580 vendidos − $232 devueltos, igual que el reporte de ventas por mes.
        Livewire::test(Dashboard::class)->assertSee('$348.00');
    }
}
