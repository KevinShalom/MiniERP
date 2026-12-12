<?php

namespace Tests\Feature\Erp;

use App\Models\Customer;
use App\Models\Product;
use App\Services\Cfdi\CfdiSealer;
use App\Services\Cfdi\CfdiValidator;
use App\Services\CfdiXmlBuilder;
use App\Services\PaymentComplementBuilder;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** El XML se valida contra los XSD oficiales del SAT y su sello se verifica con el CSD de pruebas. */
class CfdiComplianceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! CfdiSealer::isAvailable()) {
            $this->markTestSkipped('Se requiere la extensión XSL de PHP.');
        }
    }

    private function sale(array $customer = [], bool $credit = false)
    {
        $service = app(SaleService::class);
        $customer = Customer::factory()->create($customer + ['rfc' => 'CTB150312KJ4', 'credit_days' => $credit ? 30 : 0]);

        return $service->confirm($service->saveDraft(null, ['customer_id' => $customer->id], [
            ['product_id' => Product::factory()->withStock(10)->create(['price' => 1450])->id, 'quantity' => 2],
            ['product_id' => Product::factory()->withStock(10)->create(['price' => 55.5, 'tax_rate' => 0])->id, 'quantity' => 3],
        ]));
    }

    public function test_invoice_matches_official_xsd_and_seal_verifies(): void
    {
        $xml = app(CfdiXmlBuilder::class)->build($this->sale(['name' => 'Constructora Tapatía SA de CV'], credit: true));

        $this->assertSame([], app(CfdiValidator::class)->validate($xml));
        $this->assertTrue(app(CfdiSealer::class)->verify($xml));
        $this->assertStringContainsString('NoCertificado="30001000000500003416"', $xml);
        $this->assertStringContainsString('Nombre="CONSTRUCTORA TAPATÍA"', $xml, 'El nombre fiscal va sin régimen societario.');
    }

    public function test_tampering_with_the_xml_breaks_the_seal(): void
    {
        $xml = app(CfdiXmlBuilder::class)->build($this->sale());
        $tampered = preg_replace('/ Total="[0-9.]+"/', ' Total="1.00"', $xml, 1);

        $this->assertFalse(app(CfdiSealer::class)->verify($tampered));
    }

    public function test_public_sale_includes_informacion_global(): void
    {
        $xml = app(CfdiXmlBuilder::class)->build($this->sale(['rfc' => Customer::RFC_PUBLICO_GENERAL, 'name' => 'Público en general', 'tax_regime' => '616', 'cfdi_use' => 'S01']));

        $this->assertSame([], app(CfdiValidator::class)->validate($xml));
        $this->assertStringContainsString('<cfdi:InformacionGlobal Periodicidad="01"', $xml);
        $this->assertStringContainsString('Nombre="PUBLICO EN GENERAL"', $xml);
    }

    public function test_payment_complement_matches_official_xsd(): void
    {
        $sale = $this->sale(credit: true);
        $payment = app(SaleService::class)->registerPayment($sale, 1000, '03');
        $xml = app(PaymentComplementBuilder::class)->build($payment);

        $this->assertSame([], app(CfdiValidator::class)->validate($xml));
        $this->assertTrue(app(CfdiSealer::class)->verify($xml));
    }

    public function test_validator_reports_errors_for_invalid_xml(): void
    {
        $xml = app(CfdiXmlBuilder::class)->build($this->sale());
        $broken = str_replace('MetodoPago="PUE"', 'MetodoPago="XYZ"', $xml);

        $this->assertNotSame([], app(CfdiValidator::class)->validate($broken));
    }
}
