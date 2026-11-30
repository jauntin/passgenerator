<?php

namespace Thenextweb\Tests;

use Illuminate\Support\Facades\Storage;
use Orchestra\Testbench\TestCase as Orchestra;
use Thenextweb\PassGeneratorServiceProvider;

abstract class TestCase extends Orchestra
{
    protected const CERT_PASSWORD = 'secret';

    protected string $certDir;

    protected function getPackageProviders($app): array
    {
        return [PassGeneratorServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $this->certDir = sys_get_temp_dir() . '/passgenerator-certs-' . getmypid();
        $this->makeCertificates($this->certDir);

        // Same disk shape as basicare-plus config/filesystems.php.
        $app['config']->set('filesystems.disks.passgenerator', [
            'driver' => 'local',
            'root' => storage_path('passgenerator'),
            'throw' => true,
        ]);
        $app['config']->set('passgenerator.certificate_store_path', $this->certDir . '/pass.p12');
        $app['config']->set('passgenerator.certificate_store_password', self::CERT_PASSWORD);
        $app['config']->set('passgenerator.wwdr_certificate_path', $this->certDir . '/wwdr.pem');
        $app['config']->set('passgenerator.pass_type_identifier', 'pass.com.example.test');
        $app['config']->set('passgenerator.organization_name', 'Example Org');
        $app['config']->set('passgenerator.team_identifier', 'TEAM123456');
    }

    protected function tearDown(): void
    {
        Storage::disk('passgenerator')->deleteDirectory('');
        parent::tearDown();
    }

    /**
     * Self-signed CA as WWDR stand-in, plus a pass certificate signed by it, exported as PKCS#12.
     */
    private function makeCertificates(string $dir): void
    {
        if (is_file($dir . '/pass.p12')) {
            return;
        }
        @mkdir($dir, 0700, true);

        $keyOptions = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];

        $caKey = openssl_pkey_new($keyOptions);
        $caCsr = openssl_csr_new(['commonName' => 'Test WWDR'], $caKey);
        $caCert = openssl_csr_sign($caCsr, null, $caKey, 3650, ['x509_extensions' => 'v3_ca']);
        openssl_x509_export_to_file($caCert, $dir . '/wwdr.pem');

        $passKey = openssl_pkey_new($keyOptions);
        $passCsr = openssl_csr_new(['commonName' => 'Pass Type ID: pass.com.example.test'], $passKey);
        $passCert = openssl_csr_sign($passCsr, $caCert, $caKey, 3650);
        openssl_pkcs12_export_to_file($passCert, $dir . '/pass.p12', $passKey, self::CERT_PASSWORD);
    }

    /**
     * Compare against tests/fixtures/golden/<name>. Run with UPDATE_GOLDEN=1 to rewrite.
     */
    protected function assertGolden(string $name, string $actual): void
    {
        $path = __DIR__ . '/fixtures/golden/' . $name;

        if (getenv('UPDATE_GOLDEN')) {
            @mkdir(dirname($path), 0755, true);
            file_put_contents($path, $actual);
        }

        $this->assertFileExists($path, 'Golden file missing. Run with UPDATE_GOLDEN=1 to create it.');
        $this->assertSame(file_get_contents($path), $actual, "Output differs from golden $name");
    }
}
