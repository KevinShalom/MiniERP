<?php

namespace Tests\Feature\Erp;

use App\Livewire\Roles\Index as Roles;
use App\Livewire\Users\Index as Users;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Permissions;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Roles como en Discord: varios por persona, colores, jerarquía y @todos. */
class DiscordStyleRolesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function as(string ...$roles): User
    {
        $user = User::factory()->create();
        $user->assignRole($roles);
        $this->actingAs($user);

        return $user;
    }

    /** Rol personalizado "Recursos Humanos" que administra usuarios, entre gerente y finanzas. */
    private function hrManager(): User
    {
        $hr = Role::create(['name' => 'rh', 'guard_name' => 'web', 'label' => 'Recursos Humanos', 'color' => 'pink', 'position' => 6]);
        Role::where('name', 'gerente')->update(['position' => 7]);
        Role::where('name', 'admin')->update(['position' => 9]);
        Role::whereIn('name', ['finanzas', 'almacen', 'vendedor', 'cajero', 'consulta'])->decrement('position');
        $hr->syncPermissions(Permissions::expand(['usuarios.gestionar', 'ventas.gestionar']));

        return $this->as('rh');
    }

    public function test_every_user_gets_the_everyone_role_automatically(): void
    {
        $user = User::factory()->create();

        $this->assertTrue($user->hasRole(Permissions::EVERYONE));
        $this->get('/')->assertOk();
    }

    public function test_permissions_from_several_roles_add_up(): void
    {
        $user = $this->as('cajero', 'almacen');

        $this->assertTrue($user->can('pos.usar'));
        $this->assertTrue($user->can('compras.gestionar'));
        $this->assertFalse($user->can('ventas.gestionar'));
        $this->get(route('pos.index'))->assertOk();
        $this->get(route('purchases.index'))->assertOk();
    }

    public function test_everyone_role_permissions_apply_to_all_users(): void
    {
        $user = $this->as();
        $this->get(route('products.index'))->assertForbidden();
        $this->get(route('dashboard'))->assertSee('Aún no tienes roles asignados');

        Role::findByName(Permissions::EVERYONE)->givePermissionTo('productos.ver');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->get(route('products.index'))->assertOk();
    }

    public function test_admin_creates_a_role_instantly_above_everyone_and_edits_it(): void
    {
        $this->as('admin');

        $component = Livewire::test(Roles::class)->call('createRole');
        $role = Role::where('label', 'nuevo rol')->firstOrFail();
        $this->assertSame(1, $role->position);
        $this->assertSame(0, Role::findByName(Permissions::EVERYONE)->position);

        $component->assertSet('roleId', $role->id)
            ->set('label', 'Supervisor de sucursal')
            ->set('color', 'pink')
            ->set('selected', ['ventas.gestionar', 'inventario.gestionar'])
            ->assertViewHas('dirty', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertViewHas('dirty', false);

        $role->refresh();
        $this->assertSame('Supervisor de sucursal', $role->label);
        $this->assertSame('pink', $role->color);
        $this->assertTrue($role->hasPermissionTo('ventas.ver'));
        $this->assertFalse($role->hasPermissionTo('costos.ver'));
    }

    public function test_duplicate_copies_permissions_and_roles_can_be_reordered(): void
    {
        $this->as('admin');

        Livewire::test(Roles::class)->call('duplicate', Role::findByName('vendedor')->id);
        $copy = Role::where('label', 'Vendedor (copia)')->firstOrFail();
        $this->assertTrue($copy->hasPermissionTo('ventas.gestionar'));

        $consulta = Role::findByName('consulta');
        $this->assertTrue($consulta->position > $copy->position);

        // En la demo los roles base no se mueven; lo comprobamos fuera de la demo.
        config(['app.demo' => false]);
        Livewire::test(Roles::class)->call('move', $copy->id, 'up');
        $this->assertTrue($copy->fresh()->position > $consulta->fresh()->position);
    }

    public function test_deleting_a_custom_role_removes_it_from_members_but_base_roles_stay(): void
    {
        $this->as('admin');
        $temp = Role::create(['name' => 'temporal', 'guard_name' => 'web', 'label' => 'Temporal', 'position' => 1]);
        $member = User::factory()->create();
        $member->assignRole(['temporal', 'vendedor']);

        Livewire::test(Roles::class)
            ->call('delete', Role::findByName('vendedor')->id)->assertSet('flashError', 'Los roles base no se pueden borrar.')
            ->call('delete', $temp->id)->assertHasNoErrors();

        $this->assertNull(Role::where('name', 'temporal')->first());
        $this->assertTrue($member->fresh()->hasRole('vendedor'));
    }

    public function test_nobody_can_manage_roles_at_or_above_their_highest_role(): void
    {
        $hr = $this->hrManager();
        $gerente = Role::findByName('gerente');
        $vendedor = Role::findByName('vendedor');

        $this->assertTrue($hr->canManageRole($vendedor));
        $this->assertFalse($hr->canManageRole($gerente));
        $this->assertFalse($hr->canManageRole(Role::findByName('rh')));
        $this->assertFalse($hr->canManageRole(Role::findByName('admin')));

        $boss = User::factory()->create();
        $boss->assignRole('gerente');
        $clerk = User::factory()->create();
        $clerk->assignRole('cajero');

        Livewire::test(Users::class)
            ->call('addRole', $clerk->id, $vendedor->id)
            ->call('addRole', $clerk->id, $gerente->id)
            ->call('removeRole', $boss->id, $gerente->id);

        $this->assertTrue($clerk->fresh()->hasRole('vendedor'));
        $this->assertFalse($clerk->fresh()->hasRole('gerente'));
        $this->assertTrue($boss->fresh()->hasRole('gerente'));
    }

    public function test_cannot_grant_permissions_you_do_not_have(): void
    {
        config(['app.demo' => false]);
        $this->hrManager();

        Livewire::test(Roles::class)
            ->call('select', Role::findByName('cajero')->id)
            ->set('selected', ['pos.usar', 'costos.ver'])
            ->call('save')
            ->assertSet('flashError', fn ($m) => str_contains((string) $m, 'No puedes dar permisos que tú no tienes'));

        $this->assertFalse(Role::findByName('cajero')->hasPermissionTo('costos.ver'));
    }

    public function test_cannot_edit_your_own_roles(): void
    {
        $me = $this->as('admin');

        Livewire::test(Users::class)->call('removeRole', $me->id, Role::findByName('admin')->id);

        $this->assertTrue($me->fresh()->hasRole('admin'));
    }

    public function test_admin_creates_a_user_with_several_roles_and_warehouses(): void
    {
        $this->as('admin');
        $suc = Warehouse::factory()->create(['code' => 'SUC']);

        Livewire::test(Users::class)
            ->call('create')
            ->set('name', 'Lucía Mostrador')
            ->set('email', 'lucia@example.com')
            ->set('password', 'Contrasena123')
            ->set('roleIds', [(string) Role::findByName('vendedor')->id, (string) Role::findByName('cajero')->id])
            ->set('warehouseIds', [(string) $suc->id])
            ->call('save')
            ->assertHasNoErrors();

        $lucia = User::where('email', 'lucia@example.com')->firstOrFail();
        $this->assertTrue($lucia->hasAllRoles(['vendedor', 'cajero', Permissions::EVERYONE]));
        $this->assertSame([$suc->id], $lucia->allowedWarehouseIds());
        $this->assertSame('vendedor', $lucia->topRole()?->name);

        // Y entra con su correo y contraseña.
        auth()->logout();
        Volt::test('auth.login')->set('email', 'lucia@example.com')->set('password', 'Contrasena123')->call('login')->assertHasNoErrors();
        $this->assertAuthenticatedAs($lucia);
    }

    public function test_users_page_shows_role_pills_and_role_page_shows_members(): void
    {
        $this->as('admin');
        $member = User::factory()->create(['name' => 'Marta Ventas']);
        $member->assignRole(['vendedor', 'cajero']);

        $this->get(route('users.index'))->assertOk()->assertSee('Marta Ventas')->assertSee('Vendedor')->assertSee('Cajero');

        Livewire::test(Roles::class)
            ->call('select', Role::findByName('vendedor')->id)
            ->set('tab', 'miembros')
            ->assertSee('Marta Ventas')
            ->call('removeMember', $member->id);

        $this->assertFalse($member->fresh()->hasRole('vendedor'));
        $this->assertTrue($member->fresh()->hasRole('cajero'));
    }

    public function test_registered_users_only_get_everyone_until_an_admin_assigns_roles(): void
    {
        Volt::test('auth.register')
            ->set('name', 'Nuevo')->set('email', 'nuevo@example.com')
            ->set('password', 'Contrasena123')->set('password_confirmation', 'Contrasena123')
            ->call('register');

        $user = User::where('email', 'nuevo@example.com')->firstOrFail();
        $this->assertSame([Permissions::EVERYONE], $user->getRoleNames()->all());
        $this->assertFalse($user->can('ventas.ver'));
    }
}
