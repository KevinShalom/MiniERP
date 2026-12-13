<?php

namespace Tests\Feature\Erp;

use App\Livewire\Products\Index as ProductsIndex;
use App\Livewire\Roles\Index as Roles;
use App\Livewire\Sales\Form as SaleForm;
use App\Livewire\Sales\Show as SaleShow;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SaleService;
use App\Support\Permissions;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class RolesAndPermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function as(string $role, array $warehouses = []): User
    {
        $user = tap(User::factory()->create())->assignRole($role);
        $user->warehouses()->sync(collect($warehouses)->map->id);
        $this->actingAs($user);

        return $user;
    }

    public function test_managing_a_module_implies_viewing_it(): void
    {
        $this->assertSame(['productos.ver', 'ventas.gestionar', 'ventas.ver'], Permissions::expand(['ventas.gestionar']));
        $this->assertSame([], Permissions::expand(['permiso.inventado']));

        foreach (Permissions::BASE_ROLES as $name => $definition) {
            $role = Role::findByName($name);
            foreach ($role->permissions as $permission) {
                foreach (Permissions::IMPLIES[$permission->name] ?? [] as $implied) {
                    $this->assertTrue($role->hasPermissionTo($implied), "{$name} tiene {$permission->name} pero no {$implied}");
                }
            }
        }
    }

    public function test_cashier_only_sees_dashboard_and_catalog(): void
    {
        $this->as('cajero');

        $this->get(route('dashboard'))->assertOk()->assertDontSee('Ventas de los últimos 6 meses');
        $this->get(route('products.index'))->assertOk();
        foreach (['sales.index', 'purchases.index', 'movements.index', 'receivables.index', 'reports.index', 'users.index', 'audit.index'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
    }

    public function test_read_only_role_sees_screens_without_action_buttons(): void
    {
        $this->as('consulta');

        $this->get(route('sales.index'))->assertOk()->assertDontSee('Nueva venta');
        $this->get(route('purchases.index'))->assertOk()->assertDontSee('Nueva orden');
        $this->get(route('audit.index'))->assertOk();
        $this->get(route('sales.create'))->assertForbidden();
        $this->get(route('purchases.create'))->assertForbidden();
        $this->get(route('roles.index'))->assertForbidden();
    }

    public function test_finance_can_collect_but_not_sell(): void
    {
        $this->as('finanzas');
        $sale = app(SaleService::class)->saveDraft(null, ['customer_id' => Customer::factory()->credit()->create()->id], [
            ['product_id' => Product::factory()->withStock(5)->create()->id, 'quantity' => 1],
        ]);
        app(SaleService::class)->confirm($sale);

        Livewire::test(SaleShow::class, ['sale' => $sale])
            ->assertDontSee('Cancelar venta')
            ->call('openPayment')->assertOk()
            ->call('cancel')->assertForbidden();

        $this->get(route('movements.index'))->assertForbidden();
    }

    public function test_costs_are_hidden_without_permission(): void
    {
        Product::factory()->create(['name' => 'Martillo', 'cost' => 123.45, 'price' => 250]);

        $this->as('vendedor');
        $this->get(route('products.index'))->assertOk()->assertSee('Martillo')->assertDontSee('123.45');
        $this->get(route('reports.index', ['tab' => 'productos']))->assertOk()->assertDontSee('Margen %');
        $this->get(route('reports.index', ['tab' => 'inventario']))->assertOk()->assertDontSee('Inventario valorizado');
        $this->get(route('reports.export', 'inventario'))->assertForbidden();

        $this->as('almacen');
        $this->get(route('products.index'))->assertOk()->assertSee('123.45');
    }

    public function test_excel_export_drops_cost_columns_without_permission(): void
    {
        $this->as('vendedor');
        $response = $this->get(route('reports.export', 'productos'))->assertOk();

        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $headings = $sheet->rangeToArray('A1:H1')[0];

        $this->assertContains('Venta', $headings);
        $this->assertNotContains('Costo', $headings);
        $this->assertNotContains('Margen', $headings);
    }

    public function test_seller_without_cost_permission_does_not_overwrite_cost(): void
    {
        $product = Product::factory()->create(['cost' => 80])->fresh();
        $role = Role::create(['name' => 'capturista', 'guard_name' => 'web']);
        $role->syncPermissions(Permissions::expand(['productos.gestionar']));
        $this->as('capturista');

        Livewire::test(ProductsIndex::class)->call('edit', $product)->set('cost', '1')->set('name', 'Nuevo nombre')->call('save')->assertHasNoErrors();

        $this->assertSame(80.0, (float) $product->fresh()->cost);
        $this->assertSame('Nuevo nombre', $product->fresh()->name);
    }

    public function test_only_user_admins_reach_the_role_editor(): void
    {
        $this->as('gerente');
        $this->get(route('roles.index'))->assertForbidden();
        Livewire::test(Roles::class)->assertForbidden();
    }

    public function test_restricted_user_cannot_sell_from_another_warehouse(): void
    {
        $bod = Warehouse::default();
        $suc = Warehouse::factory()->create(['code' => 'SUC']);
        $product = Product::factory()->withStock(10, $bod)->create();
        $this->as('vendedor', [$suc]);

        Livewire::test(SaleForm::class)
            ->assertSet('warehouse_id', (string) $suc->id)
            ->set('customer_id', (string) Customer::factory()->create()->id)
            ->set('warehouse_id', (string) $bod->id)
            ->set('items.0.product_id', (string) $product->id)
            ->set('items.0.quantity', 1)
            ->call('save')
            ->assertSet('flashError', fn ($m) => str_contains((string) $m, 'No tienes acceso al almacén'));

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_restricted_user_only_lists_and_opens_their_warehouse(): void
    {
        $bod = Warehouse::default();
        $suc = Warehouse::factory()->create(['code' => 'SUC']);
        $customer = Customer::factory()->create(['name' => 'Cliente Visible']);
        $other = Customer::factory()->create(['name' => 'Cliente Ajeno']);
        $product = Product::factory()->create();
        $mine = app(SaleService::class)->saveDraft(null, ['customer_id' => $customer->id, 'warehouse_id' => $suc->id], [['product_id' => $product->id, 'quantity' => 1]]);
        $theirs = app(SaleService::class)->saveDraft(null, ['customer_id' => $other->id, 'warehouse_id' => $bod->id], [['product_id' => $product->id, 'quantity' => 1]]);

        $this->as('vendedor', [$suc]);

        $this->get(route('sales.index'))->assertSee('Cliente Visible')->assertDontSee('Cliente Ajeno');
        $this->get(route('sales.show', $mine))->assertOk();
        $this->get(route('sales.show', $theirs))->assertForbidden();
    }

    public function test_api_respects_warehouse_restrictions(): void
    {
        $bod = Warehouse::default();
        $suc = Warehouse::factory()->create(['code' => 'SUC']);
        $user = $this->as('vendedor', [$suc]);
        Sanctum::actingAs($user);

        $this->postJson('/api/sales', [
            'customer_id' => Customer::factory()->create()->id,
            'warehouse_id' => $bod->id,
            'items' => [['product_id' => Product::factory()->create()->id, 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'No tienes acceso'));

        // Sin almacén explícito usa el suyo.
        $this->postJson('/api/sales', [
            'customer_id' => Customer::factory()->create()->id,
            'items' => [['product_id' => Product::factory()->create()->id, 'quantity' => 1]],
        ])->assertCreated();
        $this->assertDatabaseHas('sales', ['warehouse_id' => $suc->id]);
    }
}
