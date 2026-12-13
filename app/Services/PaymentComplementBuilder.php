<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Payment;
use App\Services\Cfdi\CfdiSealer;
use DOMDocument;
use DOMElement;

/**
 * Complemento de pago (REP) — CFDI 4.0 tipo "P" con Pagos 2.0.
 *
 * Se emite por cada abono a una factura PPD. Relaciona el pago con la factura
 * original (IdDocumento = UUID), el número de parcialidad y los saldos antes y
 * después del pago, desglosando el IVA proporcional al monto pagado.
 * Igual que la factura, se sella con el CSD configurado y le falta el timbre del PAC.
 */
class PaymentComplementBuilder
{
    private const NS_CFDI = 'http://www.sat.gob.mx/cfd/4';

    private const NS_PAGO = 'http://www.sat.gob.mx/Pagos20';

    private DOMDocument $doc;

    public function build(Payment $payment): string
    {
        $sale = $payment->sale()->with(['customer', 'items', 'payments'])->firstOrFail();

        if ($sale->payment_method !== 'PPD') {
            throw new BusinessRuleException('El complemento de pago solo aplica a ventas PPD (crédito o parcialidades).');
        }

        $emisor = config('minierp.emisor');
        $previous = $sale->payments->filter(fn (Payment $p) => $p->paid_at->lt($payment->paid_at) || ($p->paid_at->eq($payment->paid_at) && $p->id < $payment->id));
        $parcialidad = $previous->count() + 1;
        // Las notas de crédito aplicadas antes del pago también reducen el saldo del documento.
        $credited = $sale->creditNotes->filter(fn ($nc) => $nc->issued_at->lte($payment->paid_at->copy()->endOfDay()))->sum('applied_total');
        $saldoAnterior = round((float) $sale->total - (float) $previous->sum('amount') - (float) $credited, 2);
        $pagado = (float) $payment->amount;
        $saldoInsoluto = round($saldoAnterior - $pagado, 2);
        $proporcion = $pagado / (float) $sale->total;

        // IVA proporcional al pago, agrupado por tasa.
        $traslados = [];
        foreach ($sale->items as $item) {
            $rate = number_format((float) $item->tax_rate, 6, '.', '');
            $traslados[$rate]['base'] = ($traslados[$rate]['base'] ?? 0) + (float) $item->subtotal * $proporcion;
            $traslados[$rate]['importe'] = ($traslados[$rate]['importe'] ?? 0) + (float) $item->tax * $proporcion;
        }

        $this->doc = new DOMDocument('1.0', 'UTF-8');
        $this->doc->formatOutput = true;

        $comprobante = $this->cfdi('Comprobante', [
            'Version' => '4.0',
            'Serie' => 'P',
            'Folio' => str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT),
            'Fecha' => $payment->created_at->format('Y-m-d\TH:i:s'),
            'SubTotal' => '0',
            'Moneda' => 'XXX',
            'Total' => '0',
            'TipoDeComprobante' => 'P',
            'Exportacion' => '01',
            'LugarExpedicion' => $emisor['lugar_expedicion'],
        ]);
        $comprobante->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:pago20', self::NS_PAGO);
        $comprobante->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $comprobante->setAttributeNS('http://www.w3.org/2001/XMLSchema-instance', 'xsi:schemaLocation',
            self::NS_CFDI.' http://www.sat.gob.mx/sitio_internet/cfd/4/cfdv40.xsd '.self::NS_PAGO.' http://www.sat.gob.mx/sitio_internet/cfd/Pagos/Pagos20.xsd');
        $this->doc->appendChild($comprobante);

        $comprobante->appendChild($this->cfdi('Emisor', ['Rfc' => $emisor['rfc'], 'Nombre' => $emisor['nombre'], 'RegimenFiscal' => $emisor['regimen_fiscal']]));
        $comprobante->appendChild($this->cfdi('Receptor', [
            'Rfc' => $sale->customer->rfc,
            'Nombre' => CfdiXmlBuilder::fiscalName($sale->customer->name),
            'DomicilioFiscalReceptor' => $sale->customer->zip_code,
            'RegimenFiscalReceptor' => $sale->customer->tax_regime,
            'UsoCFDI' => 'CP01',
        ]));

        $conceptos = $this->cfdi('Conceptos');
        $conceptos->appendChild($this->cfdi('Concepto', [
            'ClaveProdServ' => '84111506', 'Cantidad' => '1', 'ClaveUnidad' => 'ACT', 'Descripcion' => 'Pago',
            'ValorUnitario' => '0', 'Importe' => '0', 'ObjetoImp' => '01',
        ]));
        $comprobante->appendChild($conceptos);

        $complemento = $this->cfdi('Complemento');
        $pagos = $this->pago('Pagos', ['Version' => '2.0']);

        $totales = ['MontoTotalPagos' => $this->amount($pagado)];
        if (isset($traslados['0.160000'])) {
            $totales['TotalTrasladosBaseIVA16'] = $this->amount($traslados['0.160000']['base']);
            $totales['TotalTrasladosImpuestoIVA16'] = $this->amount($traslados['0.160000']['importe']);
        }
        $pagos->appendChild($this->pago('Totales', $totales));

        $pago = $this->pago('Pago', [
            'FechaPago' => $payment->paid_at->format('Y-m-d').'T12:00:00',
            'FormaDePagoP' => $payment->payment_form,
            'MonedaP' => 'MXN',
            'TipoCambioP' => '1',
            'Monto' => $this->amount($pagado),
        ]);

        [$serie, $folio] = explode('-', (string) $sale->folio, 2) + [1 => ''];
        $docto = $this->pago('DoctoRelacionado', [
            'IdDocumento' => mb_strtoupper((string) $sale->uuid),
            'Serie' => $serie,
            'Folio' => $folio,
            'MonedaDR' => 'MXN',
            'EquivalenciaDR' => '1',
            'NumParcialidad' => (string) $parcialidad,
            'ImpSaldoAnt' => $this->amount($saldoAnterior),
            'ImpPagado' => $this->amount($pagado),
            'ImpSaldoInsoluto' => $this->amount($saldoInsoluto),
            'ObjetoImpDR' => '02',
        ]);
        $docto->appendChild($this->taxes('DR', $traslados));
        $pago->appendChild($docto);
        $pago->appendChild($this->taxes('P', $traslados));
        $pagos->appendChild($pago);

        $complemento->appendChild($pagos);
        $comprobante->appendChild($complemento);

        if (CfdiSealer::isAvailable()) {
            app(CfdiSealer::class)->seal($this->doc);
            $note = ' Complemento de pago generado por MiniERP: sellado con CSD, sin timbre fiscal (falta PAC) ';
        } else {
            $note = ' Complemento de pago generado por MiniERP: sin sello (falta la extensión XSL de PHP) ';
        }
        $this->doc->insertBefore($this->doc->createComment($note), $comprobante);

        return $this->doc->saveXML();
    }

    /** Nodo ImpuestosDR / ImpuestosP con un traslado por tasa. */
    private function taxes(string $suffix, array $traslados): DOMElement
    {
        $impuestos = $this->pago('Impuestos'.$suffix);
        $node = $this->pago('Traslados'.$suffix);

        foreach ($traslados as $rate => $t) {
            $node->appendChild($this->pago('Traslado'.$suffix, [
                'Base'.$suffix => $this->amount($t['base']),
                'Impuesto'.$suffix => '002',
                'TipoFactor'.$suffix => 'Tasa',
                'TasaOCuota'.$suffix => $rate,
                'Importe'.$suffix => $this->amount($t['importe']),
            ]));
        }

        $impuestos->appendChild($node);

        return $impuestos;
    }

    private function cfdi(string $name, array $attributes = []): DOMElement
    {
        return $this->element(self::NS_CFDI, 'cfdi:'.$name, $attributes);
    }

    private function pago(string $name, array $attributes = []): DOMElement
    {
        return $this->element(self::NS_PAGO, 'pago20:'.$name, $attributes);
    }

    private function element(string $ns, string $qualified, array $attributes): DOMElement
    {
        $element = $this->doc->createElementNS($ns, $qualified);

        foreach ($attributes as $key => $value) {
            $element->setAttribute($key, (string) $value);
        }

        return $element;
    }

    private function amount(float|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
