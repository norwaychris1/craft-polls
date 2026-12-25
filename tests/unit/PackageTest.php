<?php

namespace urgesta\polls\tests\unit;

use PHPUnit\Framework\TestCase;

/** Checks the files the Craft Plugin Store reads. */
class PackageTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 2);
    }

    public function testComposerJsonFitsThePluginStore(): void
    {
        $c = json_decode(file_get_contents($this->root() . '/composer.json'), true);
        $this->assertSame('craft-plugin', $c['type']);
        $this->assertSame('proprietary', $c['license'], 'The Craft License is "proprietary" in composer.json');
        $this->assertArrayNotHasKey('version', $c, 'The version comes from the git tag');
        $this->assertArrayHasKey('craftcms/cms', $c['require']);
        $this->assertSame('urgesta-polls', $c['extra']['handle']);
        $this->assertArrayHasKey('changelogUrl', $c['extra']);
    }

    public function testLicenseIsTheCraftLicense(): void
    {
        $l = file_get_contents($this->root() . '/LICENSE.md');
        $this->assertStringStartsWith('# The Craft License', $l);
        $this->assertStringContainsString('Copyright © Urgesta AS', $l);
        $this->assertStringNotContainsString('YOUR_NAME_HERE', $l);
    }

    public function testChangelogHeadingsUseCraftsFormat(): void
    {
        preg_match_all('/^## (.+)$/m', file_get_contents($this->root() . '/CHANGELOG.md'), $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $h) {
            $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+(\.\d+)? - (\d{4}-\d{2}-\d{2}|Unreleased)$/', $h);
        }
    }

    public function testBuyerTextHasNoEmDashOrEmailAddress(): void
    {
        foreach (['README.md', 'CHANGELOG.md'] as $f) {
            $t = file_get_contents($this->root() . '/' . $f);
            $this->assertStringNotContainsString("\u{2014}", $t, $f);
            $this->assertDoesNotMatchRegularExpression('/[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}/i', $t, $f);
        }
    }

    public function testIconIsASquareSvg(): void
    {
        $svg = simplexml_load_file($this->root() . '/src/icon.svg');
        $this->assertNotFalse($svg);
        $box = array_map('floatval', preg_split('/\s+/', trim((string)$svg['viewBox'])));
        $this->assertSame($box[2], $box[3]);
    }

    public function testStoreFileAndScreenshots(): void
    {
        $store = file_get_contents($this->root() . '/STORE.md');
        $this->assertStringContainsString('urgesta-polls', $store);
        $this->assertStringContainsString('15 USD', $store);
        $this->assertStringContainsString('5 USD', $store);
        $this->assertStringNotContainsString("\u{2014}", $store);
        $this->assertDoesNotMatchRegularExpression('/[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}/i', $store);
        preg_match_all('#`(screenshots/[a-z-]+\.png)`#', $store, $m);
        $this->assertCount(3, $m[1]);
        foreach ($m[1] as $f) {
            $this->assertFileExists($this->root() . '/' . $f);
        }
    }

    public function testReadmeTellsNonAdminsAboutBothPermissions(): void
    {
        // Craft also asks for "Access Polls" before it opens any page under the plugin's menu item.
        $readme = file_get_contents(dirname(__DIR__, 2) . '/README.md');
        $this->assertStringContainsString('Access Polls', $readme);
        $this->assertStringContainsString('urgesta-polls:manage', $readme);
    }
}
