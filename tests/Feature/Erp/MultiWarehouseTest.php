<?php

namespace Tests\Feature\Erp;

use App\Enums\TransferStatus;
use App\Exceptions\BusinessRuleException;
use App\Livewire\Products\Kardex;
use App\Livewire\Transfers\Form as TransferForm;
use App\Livewire\Warehouses\Index as Warehouses;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use App\Services\PurchaseService;
use App\Services\SaleService;
use App\Services\TransferService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MultiWarehouseTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $bodega;

    private Warehouse $sucursal;

    private InventoryService $inventory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bodega = Warehouse::default();
        $this->sucursal = Warehouse::factory()->create(['code' => 'SUC', 'name' => 'Sucursal']);
        $this->inventory = app(InventoryService::class);
    }

    private function stock(Product $product, Warehouse $warehouse): int
    {
        return $this->inventory->stockOf($product, $warehouse);
    }

    public function test_stock_is_tracked_per_warehouse_and_total_is_the_sum(): void
    {
        $product = Product::factory()->create();
        $this->inventory->entry($product, 10, warehouse: $this->bodega);
        $this->inventory->entry($product, 4, warehouse: $this->sucursal);

        $this->assertSame(10, $this->stock($product, $this->bodega));
        $this->assertSame(4, $this->stock($product, $this->sucursal));
        $this->assertSame(14, $product->fresh()->stock);
    }

    public function test_cannot_take_from_a_warehouse_without_stock_even_if_total_is_enough(): void
    {
        $product = Product::factory()->withStock(50, $this->bodega)->create();

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('en Sucursal');
        $this->inventory->exit($product, 1, warehouse: $this->sucursal);
    }

    public function test_movement_records_warehouse_and_total_balances(): void
    {
        $product = Product::factory()->withStock(8, $this->bodega)->create();
        $movement = $this->inventory->entry($product, 3, warehouse: $this->sucursal);

        $this->assertSame($this->sucursal->id, $movement->warehouse_id);
        $this->assertSame(3, $movement->stock_after);
        $this->assertSame(11, $movement->total_after);
    }

    public function test_adjustment_counts_one_warehouse(): void
    {
        $product = Product::factory()->withStock(10, $this->bodega)->create();
        $this->inventory->entry($product, 5, warehouse: $this->sucursal);

        $this->inventory->adjustTo($product, 2, warehouse: $this->sucursal);

        $this->assertSame(2, $this->stock($product, $this->sucursal));
        $this->assertSame(10, $this->stock($product, $this->bodega));
        $this->assertSame(12, $product->fresh()->stock);
    }

    public function test_transfer_flow_send_then_receive(): void
    {
        $service = app(TransferService::class);
        $product = Product::factory()->withStock(20, $this->bodega)->create();

        $transfer = $service->saveDraft(null, ['from_warehouse_id' => $this->bodega->id, 'to_warehouse_id' => $this->sucursal->id], [
            ['product_id' => $product->id, 'quantity' => 7],
        ]);
        $this->assertSame(20, $this->stock($product, $this->bodega), 'El borrador no mueve inventario.');

        $transfer = $service->send($transfer);
        $this->assertSame(TransferStatus::EnTransito, $transfer->status);
        $this->assertSame('TR-'.str_pad((string) $transfer->id, 6, '0', STR_PAD_LEFT), $transfer->folio);
        $this->assertSame(13, $this->stock($product, $this->bodega));
        $this->assertSame(0, $this->stock($product, $this->sucursal));
        $this->assertSame(13, $product->fresh()->stock, 'En tránsito no cuenta en ningún almacén.');

        $transfer = $service->receive($transfer);
        $this->assertSame(TransferStatus::Recibido, $transfer->status);
        $this->assertSame(7, $this->stock($product, $this->sucursal));
        $this->assertSame(20, $product->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', ['transfer_id' => $transfer->id, 'type' => 'traspaso_salida', 'quantity' => -7]);
        $this->assertDatabaseHas('stock_movements', ['transfer_id' => $transfer->id, 'type' => 'traspaso_entrada', 'quantity' => 7]);
    }

    public function test_cancelling_a_transfer_in_transit_returns_stock_to_origin(): void
    {
        $service = app(TransferService::class);
        $product = Product::factory()->withStock(10, $this->bodega)->create();
        $transfer = $service->send($service->saveDraft(null, ['from_warehouse_id' => $this->bodega->id, 'to_warehouse_id' => $this->sucursal->id], [
            ['product_id' => $product->id, 'quantity' => 4],
        ]));

        $service->cancel($transfer);

        $this->assertSame(10, $this->stock($product, $this->bodega));
        $this->assertSame(TransferStatus::Cancelado, $transfer->fresh()->status);
    }

    public function test_sending_without_enough_stock_rolls_back_every_line(): void
    {
        $service = app(TransferService::class);
        $ok = Product::factory()->withStock(10, $this->bodega)->create();
        $short = Product::factory()->withStock(1, $this->bodega)->create();
        $transfer = $service->saveDraft(null, ['from_warehouse_id' => $this->bodega->id, 'to_warehouse_id' => $this->sucursal->id], [
            ['product_id' => $ok->id, 'quantity' => 5],
            ['product_id' => $short->id, 'quantity' => 3],
        ]);

        try {
            $service->send($transfer);
            $this->fail('Debió fallar por stock insuficiente.');
        } catch (BusinessRuleException) {
        }

        $this->assertSame(10, $this->stock($ok, $this->bodega));
        $this->assertSame(TransferStatus::Borrador, $transfer->fresh()->status);
    }

    public function test_origin_and_destination_must_differ(): void
    {
        $this->expectException(BusinessRuleException::class);
        app(TransferService::class)->saveDraft(null, ['from_warehouse_id' => $this->bodega->id, 'to_warehouse_id' => $this->bodega->id], [
            ['product_id' => Product::factory()->create()->id, 'quantity' => 1],
        ]);
    }

    public function test_sale_ships_from_its_warehouse_and_purchase_arrives_at_its_destination(): void
    {
        $product = Product::factory()->withStock(5, $this->bodega)->create();
        $this->inventory->entry($product, 6, warehouse: $this->sucursal);

        $sales = app(SaleService::class);
        $sales->confirm($sales->saveDraft(null, ['customer_id' => Customer::factory()->create()->id, 'warehouse_id' => $this->sucursal->id], [
            ['product_id' => $product->id, 'quantity' => 4],
        ]));
        $this->assertSame(2, $this->stock($product, $this->sucursal));
        $this->assertSame(5, $this->stock($product, $this->bodega));

        $purchases = app(PurchaseService::class);
        $order = $purchases->place($purchases->saveDraft(null, ['supplier_id' => Supplier::factory()->create()->id, 'warehouse_id' => $this->sucursal->id], [
            ['product_id' => $product->id, 'quantity' => 10],
        ]));
        $purchases->receive($order, [$order->items()->first()->id => 10]);
        $this->assertSame(12, $this->stock($product, $this->sucursal));
    }

    public function test_low_stock_uses_warehouse_minimum_or_product_minimum(): void
    {
        $product = Product::factory()->withStock(30, $this->bodega)->create(['min_stock' => 10]);
        $this->inventory->entry($product, 2, warehouse: $this->sucursal);

        // En la sucursal 2 <= 10 (mínimo general): está bajo.
        $this->assertSame([$this->sucursal->id], ProductStock::query()->low()->pluck('product_stocks.warehouse_id')->all());

        // Con mínimo propio de 1, ya no.
        ProductStock::where('product_id', $product->id)->where('warehouse_id', $this->sucursal->id)->update(['min_stock' => 1]);
        $this->assertSame(0, ProductStock::query()->low()->count());
    }

    public function test_warehouse_and_transfer_screens(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(tap(User::factory()->create())->assignRole('almacen'));
        $product = Product::factory()->withStock(40, $this->bodega)->create(['min_stock' => 6]);
        $this->inventory->entry($product, 1, warehouse: $this->sucursal);

        foreach (['warehouses.index', 'transfers.index', 'transfers.create'] as $route) {
            $this->get(route($route))->assertOk();
        }

        Livewire::test(Warehouses::class)
            ->call('create')->set('code', 'mos')->set('name', 'Mostrador')->call('save')->assertHasNoErrors();
        $this->assertDatabaseHas('warehouses', ['code' => 'MOS']);

        Livewire::test(Kardex::class, ['product' => $product])
            ->call('editStock', $this->sucursal->id)->set('min_stock', '3')->set('location', 'Anaquel 2')->call('saveStock')->assertHasNoErrors();
        $this->assertDatabaseHas('product_stocks', ['product_id' => $product->id, 'warehouse_id' => $this->sucursal->id, 'min_stock' => 3, 'location' => 'Anaquel 2']);

        // Sucursal tiene 1 con mínimo 3: sugiere traspasar hasta el doble del mínimo (6) → 5 piezas.
        Livewire::test(TransferForm::class)
            ->set('to_warehouse_id', (string) $this->sucursal->id)
            ->call('fillLowStock')
            ->assertSet('items.0.quantity', 5)
            ->call('save', true)
            ->assertHasNoErrors();
        $this->assertSame(35, $this->stock($product, $this->bodega));
    }

    public function test_default_warehouse_cannot_be_unset_and_warehouse_with_stock_cannot_be_deactivated(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(tap(User::factory()->create())->assignRole('admin'));
        Product::factory()->withStock(3, $this->sucursal)->create();

        Livewire::test(Warehouses::class)->call('edit', $this->bodega->id)->set('is_default', false)->call('save')->assertHasErrors('is_default');
        Livewire::test(Warehouses::class)->call('edit', $this->sucursal->id)->set('is_active', false)->call('save')->assertHasErrors('is_active');
    }

    public function test_seller_cannot_manage_warehouses(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(tap(User::factory()->create())->assignRole('vendedor'));

        // Solo lectura: ve almacenes y traspasos, pero no los crea.
        $this->get(route('warehouses.index'))->assertOk()->assertDontSee('Nuevo almacén');
        $this->get(route('transfers.index'))->assertOk();
        $this->get(route('transfers.create'))->assertForbidden();
    }
}
