<?php

namespace Tests\Feature\Erp;

use App\Models\Customer;
use App\Models\Product;
use App\Services\CfdiXmlBuilder;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use SimpleXMLElement;
use Tests\TestCase;

class CfdiXmlTest extends TestCase
{
    use RefreshDatabase;

    public function test_builds_cfdi_40_xml_with_matching_totals(): void
    {
        $service = app(SaleService::class);
        $customer = Customer::factory()->create(['rfc' => 'ABC010203XY1', 'cfdi_use' => 'G01']);
        $a = Product::factory()->withStock(10)->create(['sku' => 'A-1', 'price' => 100]);
        $b = Product::factory()->withStock(10)->create(['sku' => 'B-1', 'price' => 50.5]);

        $sale = $service->confirm($service->saveDraft(null, ['customer_id' => $customer->id], [
            ['product_id' => $a->id, 'quantity' => 2],
            ['product_id' => $b->id, 'quantity' => 3],
        ]));

        $xml = new SimpleXMLElement(app(CfdiXmlBuilder::class)->build($sale));
        $xml->registerXPathNamespace('cfdi', 'http://www.sat.gob.mx/cfd/4');

        $this->assertSame('4.0', (string) $xml['Version']);
        $this->assertSame('I', (string) $xml['TipoDeComprobante']);
        $this->assertSame('351.50', (string) $xml['SubTotal']);
        $this->assertSame('407.74', (string) $xml['Total']);
        $this->assertSame('ABC010203XY1', (string) $xml->xpath('//cfdi:Receptor')[0]['Rfc']);
        $this->assertCount(2, $xml->xpath('//cfdi:Concepto'));
        $this->assertSame('56.24', (string) $xml->xpath('/cfdi:Comprobante/cfdi:Impuestos')[0]['TotalImpuestosTrasladados']);
    }
}
