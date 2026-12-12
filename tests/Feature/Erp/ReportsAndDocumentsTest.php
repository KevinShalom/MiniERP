<?php

namespace Tests\Feature\Erp;

use App\Livewire\ProductPicker;
use App\Livewire\Purchases\Show as PurchaseShow;
use App\Livewire\Reports\Index as Reports;
use App\Livewire\Sales\Show as SaleShow;
use App\Mail\SaleDocumentMail;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchaseService;
use App\Services\SaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class ReportsAndDocumentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function as(string $role): User
    {
        $user = tap(User::factory()->create())->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    private function sale(int $qty = 2, float $price = 100, float $cost = 60)
    {
        $service = app(SaleService::class);

        return $service->confirm($service->saveDraft(null, ['customer_id' => Customer::factory()->create(['email' => 'cliente@example.com'])->id], [
            ['product_id' => Product::factory()->withStock(10)->create(['price' => $price, 'cost' => $cost])->id, 'quantity' => $qty],
        ]));
    }

    public function test_confirmed_sale_stores_cost_for_margin_report(): void
    {
        $this->as('admin');
        $this->sale(2, 100, 60);

        Livewire::test(Reports::class)
            ->set('tab', 'productos')
            ->assertViewHas('rows', fn ($rows) => $rows->first()['margin'] == 80.0 && round($rows->first()['margin_pct']) == 40.0);
    }

    public function test_each_role_sees_only_its_reports(): void
    {
        $this->as('almacen');
        Livewire::test(Reports::class)->assertSet('tab', 'productos')->set('tab', 'ventas')->assertForbidden();

        $this->get(route('reports.export', 'ventas'))->assertForbidden();
        $this->get(route('reports.export', 'inventario'))->assertOk();
    }

    public function test_excel_export_downloads_xlsx(): void
    {
        Excel::fake();
        $this->as('admin');
        $this->sale();

        $this->get(route('reports.export', ['report' => 'ventas', 'from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]));

        Excel::assertDownloaded('minierp-ventas-'.now()->startOfMonth()->format('Ymd').'-'.now()->format('Ymd').'.xlsx',
            fn ($export) => count($export->array()) === 1 && $export->headings()[0] === 'Mes');
    }

    public function test_quote_pdf_for_draft_and_email_with_attachment(): void
    {
        Mail::fake();
        $this->as('vendedor');
        $draft = app(SaleService::class)->saveDraft(null, ['customer_id' => Customer::factory()->create(['email' => 'compras@cliente.mx'])->id], [
            ['product_id' => Product::factory()->create()->id, 'quantity' => 1],
        ]);

        $this->get(route('sales.pdf', $draft))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        Livewire::test(SaleShow::class, ['sale' => $draft])->call('sendByEmail')->assertSet('flashError', null);

        Mail::assertSent(SaleDocumentMail::class, fn ($mail) => $mail->hasTo('compras@cliente.mx')
            && str_starts_with($mail->documentName(), 'Cotización'));
    }

    public function test_rep_xml_download_for_ppd_payment(): void
    {
        $this->as('vendedor');
        $service = app(SaleService::class);
        $sale = $service->confirm($service->saveDraft(null, ['customer_id' => Customer::factory()->credit()->create()->id], [
            ['product_id' => Product::factory()->withStock(5)->create()->id, 'quantity' => 1],
        ]));
        $payment = $service->registerPayment($sale, 10, '03');

        $this->get(route('sales.rep', [$sale, $payment]))->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function test_purchase_screens_and_receiving_from_ui(): void
    {
        $this->as('almacen');
        $product = Product::factory()->withStock(1)->create();
        $service = app(PurchaseService::class);
        $order = $service->place($service->saveDraft(null, ['supplier_id' => Supplier::factory()->create()->id], [
            ['product_id' => $product->id, 'quantity' => 9],
        ]));

        foreach (['purchases.index', 'suppliers.index', 'purchases.create'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('purchases.pdf', $order))->assertOk();

        Livewire::test(PurchaseShow::class, ['order' => $order])
            ->call('openReceive')
            ->assertSet('receive.'.$order->items()->first()->id, 9)
            ->call('confirmReceive')
            ->assertSet('flashError', null);

        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_seller_cannot_access_purchases(): void
    {
        $this->as('vendedor');
        $this->get(route('purchases.index'))->assertForbidden();
    }

    public function test_product_picker_searches_and_selects(): void
    {
        $this->as('vendedor');
        $hammer = Product::factory()->create(['name' => 'Martillo de uña', 'sku' => 'HER-001']);
        Product::factory()->create(['name' => 'Brocha', 'sku' => 'PIN-003']);

        Livewire::test(ProductPicker::class)
            ->set('search', 'marti')
            ->assertSee('Martillo de uña')
            ->assertDontSee('Brocha')
            ->call('selectFirst')
            ->assertSet('value', (string) $hammer->id);
    }

    public function test_audit_log_screen_shows_product_changes(): void
    {
        $this->as('admin');
        $product = Product::factory()->create(['price' => 100]);
        $product->update(['price' => 120]);

        $this->get(route('audit.index'))->assertOk()->assertSee($product->name);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'productos', 'event' => 'updated', 'subject_id' => $product->id]);
    }
}
