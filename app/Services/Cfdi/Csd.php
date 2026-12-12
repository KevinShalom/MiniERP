<?php

namespace App\Services\Cfdi;

use App\Exceptions\BusinessRuleException;
use OpenSSLAsymmetricKey;

/**
 * Certificado de Sello Digital (CSD): el .cer (DER) y la .key (DER, PKCS#8 cifrada)
 * que entrega el SAT.
 */
class Csd
{
    private function __construct(
        public readonly string $certificateDer,
        private readonly OpenSSLAsymmetricKey $privateKey,
    ) {}

    public static function fromConfig(): self
    {
        $cfg = config('minierp.csd');

        return self::fromFiles($cfg['cer'], $cfg['key'], $cfg['password']);
    }

    public static function fromFiles(string $cerPath, string $keyPath, string $password): self
    {
        if (! is_readable($cerPath) || ! is_readable($keyPath)) {
            throw new BusinessRuleException('No se encontró el CSD configurado.');
        }

        $keyPem = "-----BEGIN ENCRYPTED PRIVATE KEY-----\n"
            .chunk_split(base64_encode((string) file_get_contents($keyPath)), 64, "\n")
            ."-----END ENCRYPTED PRIVATE KEY-----\n";

        $key = openssl_pkey_get_private($keyPem, $password);

        if ($key === false) {
            throw new BusinessRuleException('No se pudo abrir la llave privada del CSD (¿contraseña incorrecta?).');
        }

        return new self((string) file_get_contents($cerPath), $key);
    }

    public function certificatePem(): string
    {
        return "-----BEGIN CERTIFICATE-----\n".chunk_split($this->certificateBase64(), 64, "\n")."-----END CERTIFICATE-----\n";
    }

    /** Valor del atributo Certificado: el .cer en base64 sin saltos de línea. */
    public function certificateBase64(): string
    {
        return base64_encode($this->certificateDer);
    }

    /** NoCertificado: el número de serie del certificado (20 dígitos). */
    public function serialNumber(): string
    {
        $info = openssl_x509_parse($this->certificatePem());

        return (string) hex2bin((string) ($info['serialNumberHex'] ?? ''));
    }

    public function rfc(): string
    {
        $info = openssl_x509_parse($this->certificatePem());
        $unique = (string) ($info['subject']['x500UniqueIdentifier'] ?? '');

        return trim(explode('/', $unique)[0]);
    }

    public function validTo(): \DateTimeImmutable
    {
        $info = openssl_x509_parse($this->certificatePem());

        return (new \DateTimeImmutable)->setTimestamp((int) ($info['validTo_time_t'] ?? 0));
    }

    public function sign(string $data): string
    {
        openssl_sign($data, $signature, $this->privateKey, OPENSSL_ALGO_SHA256);

        return base64_encode($signature);
    }

    public function verify(string $data, string $signatureBase64): bool
    {
        return openssl_verify($data, (string) base64_decode($signatureBase64), $this->certificatePem(), OPENSSL_ALGO_SHA256) === 1;
    }
}
