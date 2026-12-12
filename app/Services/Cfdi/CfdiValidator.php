<?php

namespace App\Services\Cfdi;

use DOMDocument;
use DOMXPath;

/**
 * Valida un CFDI contra los esquemas XSD oficiales del SAT (estructura, tipos de dato
 * y catálogos), incluido el complemento de pagos 2.0 cuando existe.
 */
class CfdiValidator
{
    /** @return array<int, string> errores; vacío si el XML es válido */
    public function validate(string $xml): array
    {
        $doc = new DOMDocument;
        $doc->loadXML($xml);

        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('pago20', 'http://www.sat.gob.mx/Pagos20');
        $nodes = $xpath->query('//pago20:Pagos');
        $hasPayments = $nodes !== false && $nodes->length > 0;

        return $this->schemaErrors($doc, resource_path($hasPayments ? 'sat/xsd/cfdi40-pagos20.xsd' : 'sat/xsd/cfdv40.xsd'));
    }

    public function isValid(string $xml): bool
    {
        return $this->validate($xml) === [];
    }

    /** @return array<int, string> */
    private function schemaErrors(DOMDocument $doc, string $xsd): array
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $doc->schemaValidate($xsd);

        $errors = array_map(fn ($e) => trim($e->message).' (línea '.$e->line.')', libxml_get_errors());

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $errors;
    }
}
