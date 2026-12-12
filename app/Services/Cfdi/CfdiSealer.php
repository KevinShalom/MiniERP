<?php

namespace App\Services\Cfdi;

use DOMDocument;
use DOMElement;
use XSLTProcessor;

/**
 * Sella un CFDI 4.0 como lo pide el Anexo 20:
 *  1. Agrega NoCertificado y Certificado del CSD.
 *  2. Genera la cadena original con el XSLT oficial del SAT.
 *  3. Firma la cadena con la llave privada (RSA-SHA256) y guarda el resultado en Sello.
 *
 * El XML queda sellado, pero no timbrado: el timbre fiscal (UUID) solo lo asigna un PAC.
 */
class CfdiSealer
{
    public function __construct(private ?Csd $csd = null) {}

    public static function isAvailable(): bool
    {
        return extension_loaded('xsl') && extension_loaded('openssl');
    }

    public function seal(DOMDocument $doc): void
    {
        $csd = $this->csd ??= Csd::fromConfig();

        /** @var DOMElement $comprobante */
        $comprobante = $doc->documentElement;
        $comprobante->setAttribute('NoCertificado', $csd->serialNumber());
        $comprobante->setAttribute('Certificado', $csd->certificateBase64());
        $comprobante->setAttribute('Sello', $csd->sign($this->originalString($doc)));
    }

    /** Cadena original: los datos del comprobante en el orden y formato que define el SAT. */
    public function originalString(DOMDocument $doc): string
    {
        $xslt = new DOMDocument;
        $xslt->load(resource_path('sat/xslt/cadenaoriginal_4_0.xslt'));

        $processor = new XSLTProcessor;
        $processor->importStylesheet($xslt);

        // Se transforma una copia limpia para no depender del formato del documento original.
        $copy = new DOMDocument;
        $copy->loadXML((string) $doc->saveXML());

        return (string) $processor->transformToXml($copy);
    }

    public function verify(string $xml): bool
    {
        $doc = new DOMDocument;
        $doc->loadXML($xml);
        $sello = $doc->documentElement?->getAttribute('Sello') ?? '';

        return $sello !== '' && ($this->csd ??= Csd::fromConfig())->verify($this->originalString($doc), $sello);
    }
}
