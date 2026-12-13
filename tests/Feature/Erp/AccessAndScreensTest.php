<?php

namespace Tests\Feature\Erp;

use App\Livewire\Inventory\Movements;
use App\Livewire\Products\Index as ProductsIndex;
use App\Livewire\Sales\Form as SaleForm;
use App\Livewire\Sales\Show as SaleShow;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Services\SaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AccessAndScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        return tap(User::factory()->create())->assignRole($role);
    }

    public function test_admin_can_open_every_screen(): void
    {
        $this->actingAs($this->userWithRole('admin'));

        foreach (['dashboard', 'products.index', 'categories.index', 'movements.index', 'customers.index', 'sales.index', 'sales.create', 'receivables.index', 'users.index', 'purchases.index', 'purchases.create', 'suppliers.index', 'reports.index', 'audit.index', 'warehouses.index', 'transfers.index', 'transfers.create'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_seller_cannot_manage_inventory_or_users(): void
    {
        $this->actingAs($this->userWithRole('vendedor'));

        $this->get(route('sales.index'))->assertOk();
        // Puede consultar existencias y movimientos, pero no registrar ajustes.
        $this->get(route('movements.index'))->assertOk()->assertDontSee('Registrar movimiento');
        $this->get(route('categories.index'))->assertForbidden();
        $this->get(route('users.index'))->assertForbidden();
    }

    public function test_warehouse_cannot_see_sales(): void
    {
        $this->actingAs($this->userWithRole('almacen'));

        $this->get(route('movements.index'))->assertOk();
        $this->get(route('sales.index'))->assertForbidden();
    }

    public function test_product_can_be_created_with_initial_stock(): void
    {
        $this->actingAs($this->userWithRole('almacen'));

        Livewire::test(ProductsIndex::class)
            ->call('create')
            ->set('sku', 'abc-123')
            ->set('name', 'Pala cuadrada')
            ->set('sat_product_key', '27112000')
            ->set('price', '250')
            ->set('cost', '150')
            ->set('initial_stock', 12)
            ->call('save')
            ->assertHasNoErrors();

        $product = Product::where('sku', 'ABC-123')->firstOrFail();
        $this->assertSame(12, $product->stock);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->id, 'type' => 'entrada', 'quantity' => 12]);
    }

    public function test_product_validation(): void
    {
        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(ProductsIndex::class)
            ->call('create')
            ->set('sat_product_key', '123')
            ->call('save')
            ->assertHasErrors(['sku', 'name', 'price', 'sat_product_key']);
    }

    public function test_seller_cannot_create_products(): void
    {
        $this->actingAs($this->userWithRole('vendedor'));

        Livewire::test(ProductsIndex::class)->call('create')->assertForbidden();
    }

    public function test_movement_screen_shows_business_error_instead_of_crashing(): void
    {
        $this->actingAs($this->userWithRole('almacen'));
        $product = Product::factory()->withStock(2)->create();

        Livewire::test(Movements::class)
            ->set('productId', (string) $product->id)
            ->set('movementType', 'salida')
            ->set('quantity', 5)
            ->call('save')
            ->assertSet('flashError', fn ($msg) => str_contains($msg, 'Stock insuficiente'));
    }

    public function test_sale_form_creates_and_confirms_sale(): void
    {
        $this->actingAs($this->userWithRole('vendedor'));
        $customer = Customer::factory()->create();
        $product = Product::factory()->withStock(10)->create(['price' => 100]);

        Livewire::test(SaleForm::class)
            ->set('customer_id', (string) $customer->id)
            ->set('items.0.product_id', (string) $product->id)
            ->assertSet('items.0.unit_price', '100.00')
            ->set('items.0.quantity', 3)
            ->call('save', true)
            ->assertHasNoErrors()
            ->assertRedirect();

        $this->assertSame(7, $product->fresh()->stock);
    }

    public function test_payment_from_sale_screen(): void
    {
        $user = $this->userWithRole('vendedor');
        $this->actingAs($user);
        $service = app(SaleService::class);
        $sale = $service->confirm($service->saveDraft(null, ['customer_id' => Customer::factory()->credit()->create()->id], [
            ['product_id' => Product::factory()->withStock(5)->create(['price' => 100])->id, 'quantity' => 1],
        ]));

        Livewire::test(SaleShow::class, ['sale' => $sale])
            ->call('openPayment')
            ->assertSet('amount', '116.00')
            ->set('amount', '16')
            ->call('registerPayment')
            ->assertHasNoErrors();

        $this->assertEquals(100.00, $sale->fresh()->balance());
    }

    public function test_pdf_and_xml_downloads(): void
    {
        $this->actingAs($this->userWithRole('vendedor'));
        $service = app(SaleService::class);
        $sale = $service->confirm($service->saveDraft(null, ['customer_id' => Customer::factory()->create()->id], [
            ['product_id' => Product::factory()->withStock(5)->create()->id, 'quantity' => 1],
        ]));

        $this->get(route('sales.xml', $sale))->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $this->get(route('sales.pdf', $sale))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_demo_one_click_login_only_when_demo_is_enabled(): void
    {
        $this->userWithRole('vendedor')->update(['email' => 'vendedor@minierp.test']);

        config(['app.demo' => false]);
        $this->post(route('demo.login', 'vendedor'))->assertNotFound();

        config(['app.demo' => true]);
        $this->post(route('demo.login', 'vendedor'))->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs(User::where('email', 'vendedor@minierp.test')->first());
    }
}
