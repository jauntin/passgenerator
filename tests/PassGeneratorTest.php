<?php

namespace Thenextweb\Tests;

use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Spatie\Snapshots\MatchesSnapshots;
use Thenextweb\Definitions\BoardingPass;
use Thenextweb\Definitions\Coupon;
use Thenextweb\Definitions\Dictionary\Barcode;
use Thenextweb\Definitions\Dictionary\Beacon;
use Thenextweb\Definitions\Dictionary\Date;
use Thenextweb\Definitions\Dictionary\Field;
use Thenextweb\Definitions\Dictionary\Location;
use Thenextweb\Definitions\Dictionary\Nfc;
use Thenextweb\Definitions\Dictionary\Number;
use Thenextweb\Definitions\EventTicket;
use Thenextweb\Definitions\Generic;
use Thenextweb\Definitions\StoreCard;
use Thenextweb\PassGenerator;
use ZipArchive;

class PassGeneratorTest extends TestCase
{
    use MatchesSnapshots;

    private const FIXTURES = __DIR__ . '/fixtures';

    /** Same shape as basicare-plus ApplePassGenerator::getDefinition(). */
    private function memberCard(): Generic
    {
        $definition = new Generic([
            'formatVersion' => 1,
            'organizationName' => config('passgenerator.organization_name'),
            'passTypeIdentifier' => config('passgenerator.pass_type_identifier'),
            'serialNumber' => 'BCP-000123',
            'teamIdentifier' => config('passgenerator.team_identifier'),
            'backgroundColor' => 'rgb(255,255,255)',
            'foregroundColor' => 'rgb(16,23,32)',
            'labelColor' => 'rgb(16,23,32)',
            'webServiceURL' => 'https://example.test',
            'authenticationToken' => 'token-abcdefghijklmnop',
        ]);

        return $definition
            ->setDescription('Membership card')
            ->addAuxiliaryField(new Field('rxHelpDesk', '1-800-555-0100', ['label' => 'Help desk', 'textAlignment' => Field::TEXT_ALIGNMENT_LEFT]))
            ->addAuxiliaryField(new Field('bin', '610014', ['label' => 'BIN']))
            ->addHeaderField(new Field('memberId', 'M-42', ['label' => 'Member ID']))
            ->addPrimaryField(new Field('memberName', 'Jane Doe', ['label' => 'Member']))
            ->addSecondaryField(new Field('group', 'G-7', ['label' => 'Group']))
            ->addSecondaryField(new Field('pcn', 'PCN1', ['label' => 'PCN']))
            ->addBackField(new Field('services', 'Services', ['label' => 'Services', 'attributedValue' => "<a href='https://example.test'>Services</a>"]))
            ->addBackField(new Field('disclaimer', 'Not insurance. ü € 漢字'));
    }

    /** Every setter and dictionary type, to pin serialization. */
    private function boardingPass(): BoardingPass
    {
        $definition = new BoardingPass(['transitType' => BoardingPass::TRANSIT_TYPE_AIR]);

        $date = new Date('departs', '2026-12-18T10:30:00+00:00', ['label' => 'Departs']);
        $date->setDateStyle(Date::STYLE_SHORT);
        $date->setTimeStyle(Date::STYLE_SHORT);
        $date->setIsRelative(true);
        $date->setIgnoresTimeZone(false);

        $price = (new Number('price', '42.5', ['label' => 'Price']))
            ->setCurrencyCode('USD')
            ->setNumberStyle(Number::STYLE_DECIMAL);

        $definition
            ->setTransitType(BoardingPass::TRANSIT_TYPE_AIR)
            ->setGroupingIdentifier('trip-1')
            ->setDescription('Boarding pass')
            ->setSerialNumber('BP-1')
            ->setAppLaunchURL('example://open', [123456789])
            ->setUserInfo(['seat' => '12A', 'meal' => 'veg'])
            ->setExpirationDate(Carbon::parse('2026-12-31T23:59:59+00:00'))
            ->setRelevantDate(Carbon::parse('2026-12-18T09:00:00+00:00'))
            ->setVoided(false)
            ->addBeacon(new Beacon('E2C56DB5-DFFB-48D2-B060-D0F5A71096E0', 1, 2, 'Near gate'))
            ->addLocation(new Location(51.5, -0.12, 10.0, 'Airport'))
            ->setMaxDistance(100)
            ->setBarcode(new Barcode('LEGACY', Barcode::FORMAT_PDF417))
            ->addBarcode((new Barcode('BP-1-QR', Barcode::FORMAT_QR, 'utf-8'))->setAltText('BP-1'))
            ->setBackgroundColor('rgb(0,0,0)')
            ->setForegroundColor('rgb(255,255,255)')
            ->setLabelColor('rgb(200,200,200)')
            ->setLogoText('Example Air')
            ->setSuppressStripShine(true)
            ->setWebService('https://example.test/passes', 'token-abcdefghijklmnop')
            ->setNfc(new Nfc('nfc-message', 'public-key'))
            ->addHeaderField(new Field('gate', 'B7', ['label' => 'Gate', 'changeMessage' => 'Gate now %@']))
            ->addPrimaryField(new Field('from', 'LHR'))
            ->addPrimaryField(new Field('to', 'JFK'))
            ->addSecondaryField($date)
            ->addAuxiliaryField($price)
            ->addBackField(new Field('phone', '+1 800 555 0100', ['dataDetectorTypes' => [Field::DETECTOR_TYPE_PHONE]]));

        return $definition;
    }

    public static function definitionProvider(): array
    {
        return [
            'generic member card' => ['memberCard'],
            'boarding pass' => ['boardingPass'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('definitionProvider')]
    public function test_definition_serialization_matches_snapshot(string $factory): void
    {
        // Text, not JSON snapshot: pass.json bytes feed manifest SHA-1, JSON snapshot ignore key order.
        $this->assertMatchesTextSnapshot(json_encode($this->{$factory}()->toArray()));
    }

    public function test_other_styles_serialize_under_their_key(): void
    {
        $field = new Field('k', 'v');
        $this->assertSame([['key' => 'k', 'value' => 'v']], (new Coupon())->setDescription('d')->setSerialNumber('1')->addPrimaryField($field)->getPassDefinition()['coupon']['primaryFields']);
        $this->assertSame([['key' => 'k', 'value' => 'v']], (new StoreCard())->setDescription('d')->setSerialNumber('1')->addPrimaryField($field)->getPassDefinition()['storeCard']['primaryFields']);
        $this->assertSame([['key' => 'k', 'value' => 'v']], (new EventTicket())->setDescription('d')->setSerialNumber('1')->addPrimaryField($field)->getPassDefinition()['eventTicket']['primaryFields']);
    }

    public function test_definition_validation_rejects_missing_required_keys(): void
    {
        $this->expectException(ValidationException::class);

        (new Generic())->getPassDefinition();
    }

    public function test_invalid_field_alignment_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Field('k', 'v', ['textAlignment' => 'center']);
    }

    public function test_create_builds_signed_pkpass_matching_snapshot(): void
    {
        $generator = new PassGenerator('member-card');
        $generator->setPassDefinition($this->memberCard());
        $generator->addAsset(self::FIXTURES . '/icon.png');
        $generator->addAsset(self::FIXTURES . '/logo.png', 'logo@2x.png');

        $contents = $generator->create();

        $zipPath = tempnam(sys_get_temp_dir(), 'pkpass');
        file_put_contents($zipPath, $contents);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath));

        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entries[] = $zip->getNameIndex($i);
        }
        $this->assertSame(['manifest.json', 'signature', 'pass.json', 'icon.png', 'logo@2x.png'], $entries);

        $this->assertSame(json_encode($this->memberCard()->toArray()), $zip->getFromName('pass.json'));
        $this->assertMatchesTextSnapshot($manifest = $zip->getFromName('manifest.json'));
        $this->assertSame(file_get_contents(self::FIXTURES . '/logo.png'), $zip->getFromName('logo@2x.png'));

        $this->assertSignatureValid($zip->getFromName('signature'), $manifest);
        $zip->close();
        unlink($zipPath);

        // Stored for later download, temp folder cleaned up.
        $this->assertSame($contents, PassGenerator::getPass('member-card'));
        $this->assertSame(['member-card.pkpass'], Storage::disk('passgenerator')->allFiles());
        $this->assertFalse(PassGenerator::getPass('missing'));
        $this->assertSame('application/vnd.apple.pkpass', PassGenerator::getPassMimeType());
    }

    public function test_set_pass_definition_json_is_stored_verbatim(): void
    {
        $json = '{"formatVersion":1,"description":"raw"}';
        $generator = new PassGenerator('raw');
        $generator->setPassDefinitionJson($json);
        $generator->create();

        $zip = new ZipArchive();
        $zip->open(Storage::disk('passgenerator')->path('raw.pkpass'));
        $this->assertSame($json, $zip->getFromName('pass.json'));
        $this->assertSame('{"pass.json":"' . sha1($json) . '"}', $zip->getFromName('manifest.json'));
    }

    public function test_invalid_json_definition_is_rejected(): void
    {
        $this->expectException(\Safe\Exceptions\JsonException::class);

        (new PassGenerator('bad-json'))->setPassDefinitionJson('{nope');
    }

    public function test_existing_pass_requires_replace_flag(): void
    {
        Storage::disk('passgenerator')->put('dup.pkpass', 'old');

        try {
            new PassGenerator('dup');
            $this->fail('Expected RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('dup.pkpass already exists', $e->getMessage());
        }

        new PassGenerator('dup', true);
        $this->assertFalse(Storage::disk('passgenerator')->exists('dup.pkpass'));
    }

    public function test_missing_certificate_is_rejected(): void
    {
        config(['passgenerator.certificate_store_path' => '/nope.p12']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('No certificate found on /nope.p12');

        new PassGenerator('x');
    }

    public function test_invalid_wwdr_certificate_is_rejected(): void
    {
        config(['passgenerator.wwdr_certificate_path' => self::FIXTURES . '/icon.png']);

        // Laravel turns the openssl warning into ErrorException before the package's own InvalidArgumentException.
        $this->expectException(\Exception::class);

        new PassGenerator('x');
    }

    public function test_missing_asset_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new PassGenerator('x'))->addAsset('/nope.png');
    }

    /**
     * DER detached PKCS#7 over the manifest, carrying signer and WWDR certificates.
     */
    private function assertSignatureValid(string $der, string $manifest): void
    {
        $dir = sys_get_temp_dir() . '/pkpass-sig-' . getmypid();
        @mkdir($dir);
        file_put_contents("$dir/manifest.json", $manifest);
        file_put_contents("$dir/signature", $der);

        $this->assertTrue(
            openssl_cms_verify("$dir/manifest.json", OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY | OPENSSL_CMS_NOVERIFY, "$dir/signers.pem", [], null, null, null, "$dir/signature", OPENSSL_ENCODING_DER),
            'Signature does not verify: ' . openssl_error_string()
        );
        $this->assertStringContainsString('Pass Type ID: pass.com.example.test', openssl_x509_parse(file_get_contents("$dir/signers.pem"))['name']);
        $pem = "-----BEGIN PKCS7-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PKCS7-----\n";
        $this->assertTrue(openssl_pkcs7_read($pem, $certs));
        $this->assertCount(2, $certs, 'Expected signer + WWDR certificates');

        array_map('unlink', glob("$dir/*"));
        rmdir($dir);
    }
}
