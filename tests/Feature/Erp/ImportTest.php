<?php

namespace Tests\Feature\Erp;

use App\Livewire\Imports\Index as Imports;
use App\Models\Category;
use App\Models\Customer;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    /** Crea un .xlsx temporal con encabezados y filas. */
    private function xlsx(array $headings, array $rows): UploadedFile
    {
        $sheet = new Spreadsheet;
        $sheet->getActiveSheet()->fromArray([$headings, ...$rows]);
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($sheet))->save($path);

        return UploadedFile::fake()->createWithContent('datos.xlsx', file_get_contents($path));
    }

    private function as(string $role): User
    {
        $user = tap(User::factory()->create())->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    public function test_products_preview_then_import_creating_and_updating(): void
    {
        $this->as('almacen');
        Product::factory()->create(['sku' => 'TOR-010', 'name' => 'Viejo', 'price' => 50]);

        $file = $this->xlsx(['SKU', 'Nombre', 'Categoría', 'Precio', 'Costo', 'IVA', 'Stock mínimo', 'Clave SAT', 'Unidad SAT'], [
            ['tor-010', 'Tornillo madera 1 1/2"', 'Tornillería', '$89.50', 52, 16, 10, '31161500', 'H87'],
            ['PIN-020', 'Pintura blanca 19 L', 'Pinturas', 1250, 840, '', 4, '', ''],
        ]);

        Livewire::test(Imports::class)
            ->set('type', 'productos')
            ->set('file', $file)
            ->assertSet('preview.0.action', 'actualizar')
            ->assertSet('preview.1.action', 'crear')
            ->assertSee('Se actualiza')
            ->call('import')
            ->assertSet('flashSuccess', fn ($m) => str_contains($m, '1 nuevos') && str_contains($m, '1 actualizados'));

        $this->assertSame('Tornillo madera 1 1/2"', Product::where('sku', 'TOR-010')->value('name'));
        $this->assertSame(89.5, (float) Product::where('sku', 'TOR-010')->value('price'));
        $new = Product::where('sku', 'PIN-020')->firstOrFail();
        $this->assertSame(0.16, (float) $new->tax_rate);
        $this->assertSame('01010101', $new->sat_product_key);
        $this->assertTrue(Category::where('name', 'Pinturas')->exists());
        $this->assertDatabaseHas('activity_log', ['log_name' => 'importaciones']);
    }

    public function test_rows_with_errors_block_the_import(): void
    {
        $this->as('almacen');

        $file = $this->xlsx(['SKU', 'Nombre', 'Precio', 'IVA', 'Unidad SAT'], [
            ['OK-1', 'Bueno', 10, 16, 'H87'],
            ['', 'Sin SKU', 0, 21, 'XYZ'],
            ['OK-1', 'Repetido', 10, 16, 'H87'],
        ]);

        Livewire::test(Imports::class)
            ->set('type', 'productos')->set('file', $file)
            ->assertSet('preview.1.action', 'error')
            ->assertSee('SKU obligatorio')
            ->assertSee('IVA debe ser 16, 8 o 0')
            ->assertSee('Repetido en la fila 2')
            ->assertViewHas('importable', false)
            ->call('import')
            ->assertSet('flashError', fn ($m) => str_contains((string) $m, 'Corrige las filas'));

        $this->assertDatabaseCount('products', 0);
    }

    public function test_missing_required_columns_are_reported(): void
    {
        $this->as('almacen');

        Livewire::test(Imports::class)
            ->set('type', 'productos')
            ->set('file', $this->xlsx(['Nombre', 'Precio'], [['Algo', 10]]))
            ->assertSet('flashError', fn ($m) => str_contains((string) $m, 'Faltan columnas obligatorias: sku'));
    }

    public function test_customers_import_validates_sat_keys_and_price_lists(): void
    {
        $this->as('vendedor');
        PriceList::create(['name' => 'Constructoras', 'discount_percent' => 8]);

        $file = $this->xlsx(['Nombre', 'RFC', 'Régimen', 'Uso CFDI', 'Código postal', 'Correo', 'Teléfono', 'Días de crédito', 'Lista de precios'], [
            ['Constructora Ejemplo SA de CV', 'cej190305ab1', '601', 'G03', '44600', 'compras@ejemplo.com', '', 30, 'Constructoras'],
            ['Mal RFC', 'XXX', '999', 'ZZZ', '123', 'no-es-correo', '', 0, 'Inexistente'],
            ['Con CP corto', 'PELJ800101AB2', '612', 'G03', '1000', '', '', 0, ''],
        ]);

        $component = Livewire::test(Imports::class)
            ->assertSet('type', 'clientes')
            ->set('file', $file)
            ->assertSet('preview.1.action', 'error')
            ->assertSee('formato inválido')
            ->assertSee('No existe la lista de precios');

        $this->assertSame('01000', $component->get('preview.2.data.zip_code'));
    }

    public function test_customers_import_saves_valid_rows(): void
    {
        $this->as('vendedor');
        $list = PriceList::create(['name' => 'Mayoreo']);

        Livewire::test(Imports::class)
            ->set('file', $this->xlsx(['Nombre', 'RFC', 'Régimen', 'Uso CFDI', 'Código postal', 'Días de crédito', 'Lista de precios'], [
                ['Ferretería Norte SA de CV', 'FNO100101AB1', '601', 'G01', '44100', 15, 'Mayoreo'],
            ]))
            ->call('import')->assertHasNoErrors();

        $customer = Customer::where('rfc', 'FNO100101AB1')->firstOrFail();
        $this->assertSame(15, $customer->credit_days);
        $this->assertSame($list->id, $customer->price_list_id);
    }

    public function test_stock_import_sets_counts_per_warehouse(): void
    {
        $this->as('almacen');
        $bod = Warehouse::default();
        $mos = Warehouse::factory()->create(['code' => 'MOS']);
        $product = Product::factory()->withStock(5, $mos)->create(['sku' => 'TOR-010', 'cost' => 50])->fresh();

        Livewire::test(Imports::class)
            ->set('type', 'existencias')
            ->set('file', $this->xlsx(['SKU', 'Almacén', 'Cantidad', 'Costo unitario'], [
                ['TOR-010', $bod->code, 120, 48],
                ['TOR-010', 'MOS', 5, ''],
                ['NOEXISTE', 'MOS', 3, ''],
            ]))
            ->assertSet('preview.0.action', 'ajustar')
            ->assertSet('preview.2.action', 'error')
            ->assertSee('No existe el SKU');

        Livewire::test(Imports::class)
            ->set('type', 'existencias')
            ->set('file', $this->xlsx(['SKU', 'Almacén', 'Cantidad', 'Costo unitario'], [
                ['TOR-010', $bod->code, 120, 48],
                ['TOR-010', 'MOS', 2, ''],
            ]))
            ->call('import')
            ->assertSet('flashSuccess', fn ($m) => str_contains($m, '2 existencias ajustadas'));

        $product->refresh();
        $this->assertSame(120, $product->stockIn($bod));
        $this->assertSame(2, $product->stockIn($mos));
        $this->assertSame(122, $product->stock);
    }

    public function test_restricted_user_cannot_import_stock_into_another_warehouse(): void
    {
        $user = $this->as('almacen');
        $suc = Warehouse::factory()->create(['code' => 'SUC']);
        $user->warehouses()->attach($suc);
        Product::factory()->create(['sku' => 'A-1']);

        Livewire::test(Imports::class)
            ->set('type', 'existencias')
            ->set('file', $this->xlsx(['SKU', 'Almacén', 'Cantidad'], [['A-1', Warehouse::default()->code, 10]]))
            ->assertSee('No tienes acceso al almacén');
    }

    public function test_each_role_only_sees_its_import_types_and_templates(): void
    {
        $this->as('vendedor');
        Livewire::test(Imports::class)->assertViewHas('types', fn ($t) => array_keys($t) === ['clientes']);
        $this->get(route('imports.template', 'clientes'))->assertOk();
        $this->get(route('imports.template', 'productos'))->assertForbidden();

        $this->as('cajero');
        $this->get(route('imports.index'))->assertForbidden();
    }
}
