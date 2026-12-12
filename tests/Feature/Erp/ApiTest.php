<?php

namespace Tests\Feature\Erp;

use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_api_requires_token(): void
    {
        $this->getJson('/api/products')->assertUnauthorized();
    }

    public function test_lists_products(): void
    {
        Sanctum::actingAs(tap(User::factory()->create())->assignRole('almacen'));
        Product::factory()->count(3)->create();

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure(['data' => [['id', 'sku', 'price', 'price_with_tax', 'stock', 'sat']], 'meta']);
    }

    public function test_creates_and_confirms_sale(): void
    {
        Sanctum::actingAs(tap(User::factory()->create())->assignRole('vendedor'));
        $product = Product::factory()->withStock(5)->create(['price' => 10]);

        $id = $this->postJson('/api/sales', [
            'customer_id' => Customer::factory()->create()->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ])->assertCreated()->assertJsonPath('data.total', 23.2)->json('data.id');

        $this->postJson("/api/sales/{$id}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmada');
        $this->assertSame(3, $product->fresh()->stock);
    }

    public function test_business_errors_return_422(): void
    {
        Sanctum::actingAs(tap(User::factory()->create())->assignRole('vendedor'));
        $product = Product::factory()->withStock(1)->create();

        $id = $this->postJson('/api/sales', [
            'customer_id' => Customer::factory()->create()->id,
            'items' => [['product_id' => $product->id, 'quantity' => 4]],
        ])->json('data.id');

        $this->postJson("/api/sales/{$id}/confirm")
            ->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'Stock insuficiente para '.$product->sku) && str_contains($m, 'hay 1 y se requieren 4'));
    }

    public function test_warehouse_role_cannot_use_sales_api(): void
    {
        Sanctum::actingAs(tap(User::factory()->create())->assignRole('almacen'));

        $this->getJson('/api/sales')->assertForbidden();
    }
}
