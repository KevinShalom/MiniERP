<?php

namespace Tests\Feature\Erp;

use App\Exceptions\BusinessRuleException;
use App\Livewire\PriceLists\Index as PriceLists;
use App\Livewire\Sales\Form as SaleForm;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CashRegisterService;
use App\Services\Cfdi\CfdiValidator;
use App\Services\CfdiXmlBuilder;
use App\Services\CreditNoteXmlBuilder;
use App\Services\PriceResolver;
use App\Services\ReturnService;
use App\Services\SaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PriceListsTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private PriceList $wholesale;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->product = Product::factory()->withStock(200)->create(['price' => 100, 'cost' => 60, 'tax_rate' => 0.16])->fresh();
        $this->wholesale = PriceList::create(['name' => 'Mayoreo', 'discount_percent' => 5]);
        $this->wholesale->items()->create(['product_id' => $this->product->id, 'min_quantity' => 12, 'price' => 88]);
        $this->wholesale->items()->create(['product_id' => $this->product->id, 'min_quantity' => 50, 'price' => 80]);
    }

    private function customer(?PriceList $list = null): Customer
    {
        return Customer::factory()->credit()->create(['price_list_id' => $list?->id]);
    }

    private function seller(): User
    {
        return tap(User::factory()->create())->assignRole('vendedor');
    }

    public function test_resolver_picks_tier_then_general_percent_then_base(): void
    {
        $resolver = app(PriceResolver::class);
        $customer = $this->customer($this->wholesale)->load('priceList');
        $other = Product::factory()->create(['price' => 200])->fresh();

        $this->assertSame(95.0, $resolver->resolve($this->product, $customer, 5)['price']);   // 5% general
        $this->assertSame(88.0, $resolver->resolve($this->product, $customer, 12)['price']);  // desde 12
        $this->assertSame(80.0, $resolver->resolve($this->product, $customer, 60)['price']);  // desde 50
        $this->assertSame(190.0, $resolver->resolve($other, $customer, 1)['price']);          // sin especial: 5%
        $this->assertSame(100.0, $resolver->resolve($this->product, $this->customer(), 60)['price']); // sin lista
        $this->assertStringContainsString('desde 12', $resolver->resolve($this->product, $customer, 20)['source']);

        $this->wholesale->update(['is_active' => false]);
        $this->assertSame(100.0, $resolver->resolve($this->product, $customer->fresh('priceList'), 60)['price']);
    }

    public function test_sale_uses_the_customer_list_and_line_discounts(): void
    {
        $sale = app(SaleService::class)->saveDraft(null, ['customer_id' => $this->customer($this->wholesale)->id], [
            ['product_id' => $this->product->id, 'quantity' => 12, 'discount_percent' => 10],
        ], $this->seller());

        $item = $sale->items->first();
        $this->assertSame(88.0, (float) $item->unit_price);
        $this->assertSame(100.0, (float) $item->list_price);
        $this->assertSame(105.6, (float) $item->discount);   // 12 × 88 = 1056 × 10%
        $this->assertSame(950.4, (float) $item->subtotal);
        $this->assertSame(105.6, (float) $sale->discount);
        $this->assertSame(1102.46, (float) $sale->total);     // 950.40 + 152.06 IVA
    }

    public function test_seller_cannot_type_a_price_or_exceed_the_discount_cap(): void
    {
        $customer = $this->customer();
        $sale = app(SaleService::class)->saveDraft(null, ['customer_id' => $customer->id], [
            ['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 1],
        ], $this->seller());
        $this->assertSame(100.0, (float) $sale->items->first()->unit_price);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('entre 0% y 10%');
        app(SaleService::class)->saveDraft(null, ['customer_id' => $customer->id], [
            ['product_id' => $this->product->id, 'quantity' => 1, 'discount_percent' => 25],
        ], $this->seller());
    }

    public function test_manager_can_set_prices_and_bigger_discounts(): void
    {
        $manager = tap(User::factory()->create())->assignRole('gerente');
        $sale = app(SaleService::class)->saveDraft(null, ['customer_id' => $this->customer()->id], [
            ['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 90, 'discount_percent' => 25],
        ], $manager);

        $this->assertSame(90.0, (float) $sale->items->first()->unit_price);
        $this->assertSame(22.5, (float) $sale->items->first()->discount);
    }

    public function test_discounted_invoice_and_credit_note_are_valid_cfdi(): void
    {
        $service = app(SaleService::class);
        $sale = $service->confirm($service->saveDraft(null, ['customer_id' => $this->customer($this->wholesale)->id], [
            ['product_id' => $this->product->id, 'quantity' => 12, 'discount_percent' => 10],
        ], $this->seller()));

        $xml = app(CfdiXmlBuilder::class)->build($sale);
        $this->assertSame([], app(CfdiValidator::class)->validate($xml));
        $this->assertStringContainsString('SubTotal="1056.00" Descuento="105.60"', $xml);
        $this->assertStringContainsString('Base="950.40"', $xml);

        // La devolución respeta el descuento de la partida.
        $note = app(ReturnService::class)->create($sale, [$sale->items->first()->id => ['quantity' => 2]], 'devolucion');
        $this->assertSame(183.74, (float) $note->total); // 2 × 88 = 176 − 17.60 = 158.40 + 25.34
        $this->assertSame([], app(CfdiValidator::class)->validate(app(CreditNoteXmlBuilder::class)->build($note)));
    }

    public function test_point_of_sale_charges_list_prices_for_the_chosen_customer(): void
    {
        $store = Warehouse::default();
        $cashier = tap(User::factory()->create())->assignRole('cajero');
        $session = app(CashRegisterService::class)->open($cashier, $store, 0);

        $sale = app(CashRegisterService::class)->checkout($session, [['product_id' => $this->product->id, 'quantity' => 12]], '28', customer: $this->customer($this->wholesale), user: $cashier);

        $this->assertSame(88.0, (float) $sale->items->first()->unit_price);
        $this->assertInstanceOf(CashSession::class, $sale->cashSession);
    }

    public function test_sales_form_reprices_when_customer_or_quantity_changes(): void
    {
        $this->actingAs($this->seller());
        $listCustomer = $this->customer($this->wholesale);

        Livewire::test(SaleForm::class)
            ->set('customer_id', (string) $this->customer()->id)
            ->set('items.0.product_id', (string) $this->product->id)
            ->assertSet('items.0.unit_price', '100.00')
            ->set('customer_id', (string) $listCustomer->id)
            ->assertSet('items.0.unit_price', '95.00')
            ->set('items.0.quantity', 12)
            ->assertSet('items.0.unit_price', '88.00')
            ->set('items.0.discount_percent', '15')
            ->call('save')
            ->assertHasErrors('items.0.discount_percent');
    }

    public function test_price_list_screen_manages_tiers_and_customers(): void
    {
        $this->actingAs(tap(User::factory()->create())->assignRole('gerente'));
        $customer = $this->customer();
        $other = Product::factory()->create(['price' => 50, 'cost' => 30])->fresh();

        Livewire::test(PriceLists::class)
            ->call('select', $this->wholesale->id)
            ->set('itemProductId', (string) $other->id)->set('itemMinQuantity', '24')->set('itemPrice', '20')
            ->call('addItem')
            ->assertSet('flashError', fn ($m) => str_contains((string) $m, 'debajo del costo'))
            ->set('itemPrice', '42')->call('addItem')
            ->set('customerToAdd', (string) $customer->id)->call('assignCustomer')
            ->set('discount_percent', '7')->call('save')->assertHasNoErrors();

        $this->assertDatabaseHas('price_list_items', ['product_id' => $other->id, 'min_quantity' => 24, 'price' => 42]);
        $this->assertSame($this->wholesale->id, $customer->fresh()->price_list_id);
        $this->assertSame(7.0, (float) $this->wholesale->fresh()->discount_percent);
    }

    public function test_only_price_managers_open_price_lists(): void
    {
        $this->actingAs($this->seller());
        $this->get(route('price-lists.index'))->assertForbidden();

        $this->actingAs(tap(User::factory()->create())->assignRole('gerente'));
        $this->get(route('price-lists.index'))->assertOk()->assertSee('Mayoreo');
    }
}
