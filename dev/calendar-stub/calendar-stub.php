<?php
/** Plugin Name: Museum Calendar Stub Calendar (development and tests only) */
if (!defined('ABSPATH') || !defined('MUSEUM_CALENDAR_STUB_ICS') || wp_get_environment_type() !== 'development') {
    return;
}
// 開発環境とテスト環境はGoogleに接続しない。GoogleカレンダーのiCal形式のURLへの取得には、どのカレンダーでも、環境の設定が指すリポジトリ内のICSを返す。
add_filter('pre_http_request', static function ($pre, $args, $url) {
    if (!str_starts_with($url, 'https://calendar.google.com/calendar/ical/')) {
        return $pre;
    }
    return [
        'response' => ['code' => 200],
        'headers' => ['content-type' => 'text/calendar'],
        'body' => file_get_contents(ABSPATH . 'workspace/' . MUSEUM_CALENDAR_STUB_ICS),
    ];
}, 10, 3);

if (!defined('MUSEUM_CALENDAR_TEST_FIXTURES') || !MUSEUM_CALENDAR_TEST_FIXTURES) {
    return;
}

// ブラウザーテストは日付を選べないので、クエリの引数で本日の予定を選ぶ。
// 保存した取得済みのデータを、このリクエストの間だけ置き換える。取得に成功した状態にするので、前回データの案内は出ない。取得状況のオプションは書き換えない。
add_filter('option_museum_calendar_feed', static function ($state) {
    $fixture = $_GET['museum_fixture_today'] ?? '';
    $day = new DateTimeImmutable('today', new DateTimeZone('Asia/Tokyo'));
    $today = $day->format('Ymd');
    $event = static fn (string $uid, string $title, string $start, string $end): string
        => "BEGIN:VEVENT\r\nUID:{$uid}@museum-fixture-today\r\n{$start}\r\n{$end}\r\nSUMMARY:{$title}\r\nEND:VEVENT\r\n";
    $open = $event('open', '開館日', "DTSTART:{$today}T103000", "DTEND:{$today}T163000");
    $tour = $event('tour', 'ガイドツアー開催日', "DTSTART:{$today}T110000", "DTEND:{$today}T120000");
    $events = match ($fixture) {
        'open' => $open . $tour,
        'closed' => $open . $event('closed', '休館日', "DTSTART;VALUE=DATE:{$today}", 'DTEND;VALUE=DATE:' . $day->modify('+1 day')->format('Ymd')),
        'none' => $tour,
        default => null,
    };
    if ($events === null || !is_array($state)) {
        return $state;
    }
    $body = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//museum-calendar//fixture//JA\r\nX-WR-TIMEZONE:Asia/Tokyo\r\n{$events}END:VCALENDAR\r\n";
    return ['body' => $body, 'error' => ''] + $state;
});

