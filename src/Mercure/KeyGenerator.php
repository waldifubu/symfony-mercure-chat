<?php

namespace App\Mercure;

use Symfony\Component\Filesystem\Filesystem;

/**
 * Generates an RSA key pair (<name>.pem and <name>.pub) in PEM format.
 */
final class KeyGenerator
{
    public function __construct(
        private readonly Filesystem $filesystem = new Filesystem(),
    ) {
    }

    public function generate(string $privateKeyFile, string $passphrase = '', int $bits = 2048): void
    {
        $options = ['private_key_bits' => $bits, 'private_key_type' => \OPENSSL_KEYTYPE_RSA];
        $configFile = null;

        $key = openssl_pkey_new($options);
        if (false === $key) {
            // On Windows PHP often lacks an openssl.cnf; a minimal one is enough.
            $configFile = $this->filesystem->tempnam(sys_get_temp_dir(), 'openssl');
            $this->filesystem->dumpFile($configFile, "[req]\ndistinguished_name = req_distinguished_name\n[req_distinguished_name]\n");
            $options['config'] = $configFile;
            $key = openssl_pkey_new($options);
        }

        try {
            if (false === $key || !openssl_pkey_export($key, $privatePem, '' === $passphrase ? null : $passphrase, $options)) {
                throw new \RuntimeException('RSA-Schlüssel konnte nicht erzeugt werden: '.openssl_error_string());
            }

            $publicPem = openssl_pkey_get_details($key)['key'];
        } finally {
            if (null !== $configFile) {
                $this->filesystem->remove($configFile);
            }
        }

        $this->filesystem->dumpFile($privateKeyFile, $privatePem);
        $this->filesystem->chmod($privateKeyFile, 0600);

        $publicKeyFile = self::publicKeyFile($privateKeyFile);
        $this->filesystem->dumpFile($publicKeyFile, $publicPem);
        $this->filesystem->chmod($publicKeyFile, 0644);
    }

    public static function publicKeyFile(string $privateKeyFile): string
    {
        return preg_replace('/\.pem$/', '', $privateKeyFile).'.pub';
    }
}
