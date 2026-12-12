<?php

namespace Tests\Feature\Erp;

use App\Exceptions\BusinessRuleException;
use App\Models\Customer;
use App\Models\Product;
use App\Services\PaymentComplementBuilder;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use SimpleXMLElement;
use Tests\TestCase;

class PaymentComplementTest extends TestCase
{
    use RefreshDatabase;

    private function creditSale(float $price = 1000)
    {
        $service = app(SaleService::class);

        return $service->confirm($service->saveDraft(null, ['customer_id' => Customer::factory()->credit(30)->create()->id], [
            ['product_id' => Product::factory()->withStock(5)->create(['price' => $price])->id, 'quantity' => 1],
        ]));
    }

    private function parse(string $xml): SimpleXMLElement
    {
        $doc = new SimpleXMLElement($xml);
        $doc->registerXPathNamespace('cfdi', 'http://www.sat.gob.mx/cfd/4');
        $doc->registerXPathNamespace('pago20', 'http://www.sat.gob.mx/Pagos20');

        return $doc;
    }

    public function test_second_installment_has_correct_balances_and_proportional_tax(): void
    {
        $service = app(SaleService::class);
        $sale = $this->creditSale(1000); // total 1160
        $service->registerPayment($sale, 580, '03', Carbon::parse('2026-01-10'));
        $second = $service->registerPayment($sale, 290, '03', Carbon::parse('2026-01-20'));

        $xml = $this->parse(app(PaymentComplementBuilder::class)->build($second));
        $docto = $xml->xpath('//pago20:DoctoRelacionado')[0];
        $traslado = $xml->xpath('//pago20:TrasladoP')[0];

        $this->assertSame('P', (string) $xml['TipoDeComprobante']);
        $this->assertSame('XXX', (string) $xml['Moneda']);
        $this->assertSame('CP01', (string) $xml->xpath('//cfdi:Receptor')[0]['UsoCFDI']);
        $this->assertSame(mb_strtoupper($sale->fresh()->uuid), (string) $docto['IdDocumento']);
        $this->assertSame('2', (string) $docto['NumParcialidad']);
        $this->assertSame('580.00', (string) $docto['ImpSaldoAnt']);
        $this->assertSame('290.00', (string) $docto['ImpPagado']);
        $this->assertSame('290.00', (string) $docto['ImpSaldoInsoluto']);
        $this->assertSame('250.00', (string) $traslado['BaseP']);
        $this->assertSame('40.00', (string) $traslado['ImporteP']);
        $this->assertSame('290.00', (string) $xml->xpath('//pago20:Totales')[0]['MontoTotalPagos']);
    }

    public function test_only_applies_to_ppd_sales(): void
    {
        $service = app(SaleService::class);
        $sale = $service->confirm($service->saveDraft(null, ['customer_id' => Customer::factory()->create()->id], [
            ['product_id' => Product::factory()->withStock(5)->create()->id, 'quantity' => 1],
        ]));
        $payment = $service->registerPayment($sale, 10, '01');

        $this->expectException(BusinessRuleException::class);
        app(PaymentComplementBuilder::class)->build($payment);
    }
}
