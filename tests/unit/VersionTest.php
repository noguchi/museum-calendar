<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class VersionTest extends TestCase
{
    private const PLUGIN = __DIR__ . '/../../plugins/museum-calendar/museum-calendar.php';
    private const CHANGELOG = __DIR__ . '/../../CHANGELOG.md';

    public function testConstantMatchesPluginHeaderVersion(): void
    {
        preg_match("/define\('MUSEUM_CALENDAR_VERSION', '([^']*)'\);/", self::source(), $constant);

        self::assertSame(self::headerVersion(), $constant[1] ?? null, 'プラグインヘッダーのVersionと定数 MUSEUM_CALENDAR_VERSION のバージョンが一致する');
    }

    public function testChangelogHasSectionForPluginHeaderVersion(): void
    {
        $version = preg_quote(self::headerVersion(), '/');

        self::assertMatchesRegularExpression('/^## ' . $version . ' - \d{4}-\d{2}-\d{2}$/m', (string) file_get_contents(self::CHANGELOG), 'CHANGELOG.md にプラグインヘッダーのVersionの節がある');
    }

    private static function source(): string
    {
        return (string) file_get_contents(self::PLUGIN);
    }

    private static function headerVersion(): string
    {
        preg_match('/^ \* Version: (\d+\.\d+\.\d+)$/m', self::source(), $header);
        self::assertArrayHasKey(1, $header, 'プラグインヘッダーに x.y.z の形の Version がある');

        return $header[1];
    }
}
