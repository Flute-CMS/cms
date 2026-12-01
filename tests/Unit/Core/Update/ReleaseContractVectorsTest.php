<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update;

use Flute\Core\Update\Package\PackageManifest;
use Flute\Core\Update\Package\ReleaseManifest;
use Flute\Core\Update\Security\ReleaseSignature;
use Flute\Tests\Support\FluteTestCase;

final class ReleaseContractVectorsTest extends FluteTestCase
{
    public function test_the_engine_reproduces_the_shared_vectors_byte_for_byte(): void
    {
        $vectors = json_decode(
            (string) file_get_contents(self::projectPath('tests/Fixtures/release-contract-vectors.json')),
            true,
            16,
            JSON_THROW_ON_ERROR,
        );
        $signing = $vectors['signing'];
        $manifest = ReleaseManifest::fromJson($vectors['manifest_json']);
        $pair = sodium_crypto_sign_seed_keypair((string) hex2bin($signing['seed_hex']));
        $canonical = ReleaseSignature::canonical(
            $signing['slug'],
            $signing['version'],
            $signing['channel'],
            $signing['archive_sha256'],
            $signing['size'],
            $manifest->sha256(),
        );

        self::assertSame($vectors['canonical_manifest'], $manifest->canonicalJson());
        self::assertSame($vectors['manifest_sha256'], $manifest->sha256());
        self::assertSame($signing['canonical_string'], $canonical);
        self::assertSame($signing['public_key'], base64_encode(sodium_crypto_sign_publickey($pair)));
        self::assertSame($signing['signature'], ReleaseSignature::sign(
            $canonical,
            base64_encode(sodium_crypto_sign_secretkey($pair)),
        ));
        self::assertTrue(ReleaseSignature::verify($canonical, $signing['signature'], $signing['public_key']));
    }

    public function test_the_engine_reproduces_the_shared_package_vectors_byte_for_byte(): void
    {
        $vectors = json_decode(
            (string) file_get_contents(self::projectPath('tests/Fixtures/release-contract-vectors.json')),
            true,
            16,
            JSON_THROW_ON_ERROR,
        )['package'];
        $manifest = PackageManifest::fromJson($vectors['manifest_json']);

        self::assertSame($vectors['canonical_manifest'], $manifest->canonicalJson());
        self::assertSame($vectors['manifest_sha256'], $manifest->sha256());
    }
}
