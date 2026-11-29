<?php
declare(strict_types=1);

use MuseumCalendar\Ics\GoogleCalendar;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GoogleCalendarTest extends TestCase
{
    private const TOKEN = '0123456789abcdef0123456789abcdef';

    public static function privateUrls(): array
    {
        $normalized = static fn (string $token): string => 'https://calendar.google.com/calendar/ical/museum%40gmail.com/private-' . $token . '/basic.ics';
        return [
            'iCal形式の非公開URL' => ['https://calendar.google.com/calendar/ical/museum%40group.calendar.google.com/private-' . self::TOKEN . '/basic.ics', 'https://calendar.google.com/calendar/ical/museum%40group.calendar.google.com/private-' . self::TOKEN . '/basic.ics'],
            '@ をそのまま含むiCal形式の非公開URL' => ['https://calendar.google.com/calendar/ical/museum@gmail.com/private-' . self::TOKEN . '/basic.ics', $normalized(self::TOKEN)],
            '前後の空白' => ["  https://calendar.google.com/calendar/ical/museum%40gmail.com/private-" . self::TOKEN . "/basic.ics\n", $normalized(self::TOKEN)],
            'クエリ付き' => ['https://calendar.google.com/calendar/ical/museum%40gmail.com/private-' . self::TOKEN . '/basic.ics?ctz=Asia%2FTokyo', $normalized(self::TOKEN)],
            '大文字と小文字が混ざったトークン' => ['https://calendar.google.com/calendar/ical/museum%40gmail.com/private-AbC123/basic.ics', $normalized('AbC123')],
            '最長のトークン' => [$normalized(str_repeat('a', 128)), $normalized(str_repeat('a', 128))],
        ];
    }

    #[DataProvider('privateUrls')]
    public function testNormalizesAPrivateUrl(string $url, string $normalized): void
    {
        $calendar = GoogleCalendar::fromUrl($url);
        self::assertSame($normalized, $calendar->url);
        self::assertTrue($calendar->isPrivate());
        self::assertEquals($calendar, GoogleCalendar::fromUrl($calendar->url));
    }

    public static function publicUrls(): array
    {
        return [
            'iCal形式の公開URL' => ['https://calendar.google.com/calendar/ical/ja.japanese%23holiday%40group.v.calendar.google.com/public/basic.ics', 'https://calendar.google.com/calendar/ical/ja.japanese%23holiday%40group.v.calendar.google.com/public/basic.ics'],
            '@ をそのまま含むiCal形式の公開URL' => ['https://calendar.google.com/calendar/ical/museum@gmail.com/public/basic.ics', 'https://calendar.google.com/calendar/ical/museum%40gmail.com/public/basic.ics'],
            // カレンダーIDに private- を含んでも、公開・非公開の別はIDの後の部分で決まる。
            'private- で始まるカレンダーID' => ['https://calendar.google.com/calendar/ical/private-museum%40gmail.com/public/basic.ics', 'https://calendar.google.com/calendar/ical/private-museum%40gmail.com/public/basic.ics'],
        ];
    }

    #[DataProvider('publicUrls')]
    public function testNormalizesAPublicUrl(string $url, string $normalized): void
    {
        $calendar = GoogleCalendar::fromUrl($url);
        self::assertSame($normalized, $calendar->url);
        self::assertFalse($calendar->isPrivate());
        self::assertEquals($calendar, GoogleCalendar::fromUrl($calendar->url));
    }

    public static function rejectedUrls(): array
    {
        $private = static fn (string $token): string => 'https://calendar.google.com/calendar/ical/museum%40gmail.com/private-' . $token . '/basic.ics';
        return [
            '記号を含むトークン' => [$private('0123_4567')],
            'パスを含むトークン' => [$private('secret%2F..%2Fx')],
            'エンコードしたスラッシュを含むトークン' => [$private('0123%2F4567')],
            '空のトークン' => [$private('')],
            '長すぎるトークン' => [$private(str_repeat('a', 129))],
            'パスが余分な非公開URL' => ['https://calendar.google.com/calendar/ical/museum%40gmail.com/private-' . self::TOKEN . '/extra/basic.ics'],
            '別の形式の非公開URL' => ['https://calendar.google.com/calendar/ical/museum%40gmail.com/private-' . self::TOKEN . '/full.ics'],
            'HTTPの非公開URL' => ['http://calendar.google.com/calendar/ical/museum%40gmail.com/private-' . self::TOKEN . '/basic.ics'],
            '別のホストの非公開URL' => ['https://www.google.com/calendar/ical/museum%40gmail.com/private-' . self::TOKEN . '/basic.ics'],
            'カレンダーを指さない非公開URL' => ['https://calendar.google.com/calendar/ical/%2F..%2Fetc/private-' . self::TOKEN . '/basic.ics'],
            'HTTPの公開URL' => ['http://calendar.google.com/calendar/ical/museum%40gmail.com/public/basic.ics'],
            '別のホストの公開URL' => ['https://calendar.example.com/calendar/ical/museum%40gmail.com/public/basic.ics'],
            'ポート付き' => ['https://calendar.google.com:8443/calendar/ical/museum%40gmail.com/public/basic.ics'],
            'ユーザー情報付き' => ['https://user:pass@calendar.google.com/calendar/ical/museum%40gmail.com/public/basic.ics'],
            '末尾に改行のあるカレンダーID' => ['https://calendar.google.com/calendar/ical/museum%40gmail.com%0A/public/basic.ics'],
            '長すぎるカレンダーID' => ['https://calendar.google.com/calendar/ical/' . str_repeat('a', 240) . '%40group.calendar.google.com/public/basic.ics'],
            'カレンダーのページの公開URL' => ['https://calendar.google.com/calendar/embed?src=museum%40gmail.com'],
            '別のページ' => ['https://calendar.google.com/calendar/r?cid=museum%40gmail.com'],
            'URLでない' => ['museum@gmail.com'],
            '空' => [''],
        ];
    }

    #[DataProvider('rejectedUrls')]
    public function testRejectsAnythingButAGoogleCalendarUrlOfOneCalendar(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);
        GoogleCalendar::fromUrl($url);
    }
}
