<?php

namespace Tests\Feature\Erp;

use App\Livewire\Inventory\Movements;
use App\Livewire\Purchases\Show as PurchaseShow;
use App\Livewire\Users\Index as Users;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchaseService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function as(string $role, array $attributes = []): User
    {
        $user = tap(User::factory()->create($attributes))->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    public function test_responses_include_security_headers(): void
    {
        $this->get('/login')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_livewire_actions_check_permissions_not_only_the_page(): void
    {
        $this->as('vendedor');
        $target = tap(User::factory()->create())->assignRole('almacen');

        // Aunque alguien lograra invocar la acción, el componente vuelve a validar el permiso.
        Livewire::test(Users::class)->assertForbidden();
        // Abre la pantalla de movimientos en modo lectura, pero guardar exige inventario.gestionar.
        Livewire::test(Movements::class)->call('save')->assertForbidden();

        $this->assertTrue($target->fresh()->hasRole('almacen'));
    }

    public function test_seller_cannot_receive_purchase_orders(): void
    {
        $this->as('vendedor');
        $service = app(PurchaseService::class);
        $order = $service->place($service->saveDraft(null, ['supplier_id' => Supplier::factory()->create()->id], [
            ['product_id' => Product::factory()->create()->id, 'quantity' => 1],
        ]));

        Livewire::test(PurchaseShow::class, ['order' => $order])->assertForbidden();
    }

    public function test_demo_accounts_cannot_be_modified(): void
    {
        $demo = $this->as('vendedor', ['email' => 'vendedor@minierp.test']);

        Volt::test('settings.profile')
            ->set('name', 'Otro nombre')
            ->set('email', 'hacker@example.com')
            ->call('updateProfileInformation')
            ->assertHasErrors('email');

        $this->assertSame('vendedor@minierp.test', $demo->fresh()->email);
    }

    public function test_demo_account_credentials_cannot_be_changed_by_admin(): void
    {
        $this->as('admin');
        $demo = tap(User::factory()->create(['email' => 'almacen@minierp.test']))->assignRole('almacen');

        Livewire::test(Users::class)->call('edit', $demo->id)->set('email', 'otro@example.com')->call('save')
            ->assertSet('flashError', fn ($m) => str_contains((string) $m, 'cuentas demo'));

        $this->assertSame('almacen@minierp.test', $demo->fresh()->email);
    }

    public function test_api_is_rate_limited(): void
    {
        Sanctum::actingAs(tap(User::factory()->create())->assignRole('almacen'));

        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/me')->assertOk();
        }

        $this->getJson('/api/me')->assertStatus(429);
    }

    public function test_guests_cannot_reach_documents(): void
    {
        $this->get('/ventas/1/pdf')->assertRedirect('/login');
        $this->get('/reportes/exportar/ventas')->assertRedirect('/login');
        $this->getJson('/api/products')->assertUnauthorized();
    }
}
