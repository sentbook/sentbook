<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http\Fixture;

/**
 * Creates a throwaway CA and server certificates in a temporary directory.
 */
final class TestCertificateAuthority
{
    private readonly \OpenSSLAsymmetricKey $key;
    private readonly \OpenSSLCertificate $certificate;
    private int $serial = 1;

    public function __construct(private readonly string $directory, string $name)
    {
        $this->key = self::newKey();
        $config = $this->config($name, "basicConstraints=critical,CA:TRUE\nkeyUsage=critical,keyCertSign");
        $this->certificate = $this->sign($this->key, $name, null, $this->key, 2, $config);

        openssl_x509_export_to_file($this->certificate, $this->caFile($name));
    }

    public function caFile(string $name): string
    {
        return $this->directory . '/' . $name . '-ca.crt';
    }

    /**
     * @return string path of a file with the certificate and its private key
     */
    public function issue(string $id, string $host, int $days = 2): string
    {
        $key = self::newKey();
        $config = $this->config($id, "subjectAltName=DNS:{$host}");
        $certificate = $this->sign($key, $host, $this->certificate, $this->key, $days, $config);

        openssl_x509_export($certificate, $certificatePem);
        openssl_pkey_export($key, $keyPem, null, ['config' => $config]);
        \assert(\is_string($certificatePem) && \is_string($keyPem));

        $file = $this->directory . '/' . $id . '-server';
        file_put_contents($file, $certificatePem . $keyPem);

        return $file;
    }

    private function sign(
        \OpenSSLAsymmetricKey $key,
        string $name,
        ?\OpenSSLCertificate $issuer,
        \OpenSSLAsymmetricKey $issuerKey,
        int $days,
        string $config,
    ): \OpenSSLCertificate {
        $options = ['digest_alg' => 'sha256', 'config' => $config, 'x509_extensions' => 'ext'];
        $request = openssl_csr_new(['commonName' => $name], $key, $options);
        if (!$request instanceof \OpenSSLCertificateSigningRequest) {
            throw new \RuntimeException('Cannot create a certificate request.');
        }

        $certificate = openssl_csr_sign($request, $issuer, $issuerKey, $days, $options, $this->serial++);
        if (false === $certificate) {
            throw new \RuntimeException('Cannot sign a certificate.');
        }

        return $certificate;
    }

    private function config(string $id, string $extensions): string
    {
        $file = $this->directory . '/' . $id . '.cnf';
        file_put_contents($file, "[req]\ndistinguished_name=dn\n[dn]\n[ext]\n{$extensions}\n");

        return $file;
    }

    private static function newKey(): \OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if (false === $key) {
            throw new \RuntimeException('Cannot create a key.');
        }

        return $key;
    }
}
