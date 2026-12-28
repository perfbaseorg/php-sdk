<?php

namespace Perfbase\SDK\Tests\Utils;

use Composer\InstalledVersions;
use Perfbase\SDK\Tests\BaseTest;
use Perfbase\SDK\Utils\PackageUtils;

/**
 * @coversDefaultClass \Perfbase\SDK\Utils\PackageUtils
 */
class PackageUtilsTest extends BaseTest
{
    /** @var array<mixed> */
    private array $installed;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installed = InstalledVersions::getRawData();
    }

    protected function tearDown(): void
    {
        // @phpstan-ignore-next-line
        InstalledVersions::reload($this->installed);
        parent::tearDown();
    }

    private function install(?string $version): void
    {
        $package = ['dev_requirement' => false];
        if ($version !== null) {
            $package['pretty_version'] = $version;
        }
        $installed = $this->installed;
        $installed['versions'] = ['perfbase/example' => $package];
        // @phpstan-ignore-next-line
        InstalledVersions::reload($installed);
    }

    /**
     * @covers ::getInstalledVersion
     */
    public function testReportsTheReleaseThatComposerInstalled(): void
    {
        $versions = ['v1.10.0' => '1.10.0', '1.10.0' => '1.10.0', 'v2.0.0-beta.1' => '2.0.0-beta.1', 'dev-main' => 'dev-main'];
        foreach ($versions as $installed => $expected) {
            $this->install((string) $installed);
            $this->assertSame($expected, PackageUtils::getInstalledVersion('perfbase/example'));
        }
    }

    /**
     * @covers ::getInstalledVersion
     */
    public function testNeverThrowsAndNeverReportsWhatDoesNotFitIntoAHeader(): void
    {
        foreach (["dev-a\r\nX-Other: 1", "1.0.0\n", 'dev-two words', '', str_repeat('1', 100), null] as $installed) {
            $this->install($installed);
            $this->assertSame('unknown', PackageUtils::getInstalledVersion('perfbase/example'));
        }
        $this->assertSame('unknown', PackageUtils::getInstalledVersion('perfbase/not-installed'));
    }
}
