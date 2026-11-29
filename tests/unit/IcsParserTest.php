<?php
declare(strict_types=1);

use MuseumCalendar\Calendar\Month;
use MuseumCalendar\Ics\FeedError;
use MuseumCalendar\Ics\FeedException;
use MuseumCalendar\Ics\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\ParseException;
use Sabre\VObject\Recur\MaxInstancesExceededException;

final class IcsParserTest extends TestCase
{
    private function fixture(string $month = '2026-11'): array
    {
        return (new Parser())->forMonth(file_get_contents(dirname(__DIR__) . '/fixtures/museum.ics'), new Month($month));
    }

    private function titles(array $events, string $date): array
    {
        return array_column($events[$date] ?? [], 'title');
    }

    private function allDay(string $title): array
    {
        return ['title' => $title, 'time' => '終日', 'all_day' => true, 'start' => '', 'end' => '', 'description' => '', 'url' => ''];
    }

    private function timed(string $title, string $start, string $end = ''): array
    {
        return ['title' => $title, 'time' => $end === '' ? $start : "{$start}–{$end}", 'all_day' => false, 'start' => $start, 'end' => $end, 'description' => '', 'url' => ''];
    }

    private function parse(string $events, string $month = '2026-11', string $zone = 'Asia/Tokyo'): array
    {
        return (new Parser())->forMonth("BEGIN:VCALENDAR\nVERSION:2.0\nX-WR-TIMEZONE:$zone\n$events\nEND:VCALENDAR", new Month($month));
    }

    public function testWeeklyExceptionsAndCancelledInstances(): void
    {
        $events = $this->fixture();
        self::assertContains('週替わりガイド', $this->titles($events, '2026-11-02'));
        self::assertNotContains('週替わりガイド', $this->titles($events, '2026-11-09'));
        self::assertNotContains('週替わりガイド', $this->titles($events, '2026-11-16'));
        self::assertSame([$this->timed('日時変更ガイド', '14:00', '15:00')], $events['2026-11-17']);
        self::assertNotContains('週替わりガイド', $this->titles($events, '2026-11-23'));
        self::assertContains('週替わりガイド', $this->titles($events, '2026-11-30'));
    }

    public function testAllDayEndIsExclusiveAndMissingEndMeansOneDay(): void
    {
        $events = $this->fixture();
        foreach (['05', '06', '07'] as $day) {
            self::assertContains($this->allDay('終日展示'), $events['2026-11-' . $day]);
        }
        self::assertNotContains('終日展示', $this->titles($events, '2026-11-08'));
        self::assertContains($this->allDay('一日休館'), $events['2026-11-10']);
        self::assertNotContains('一日休館', $this->titles($events, '2026-11-11'));
    }

    public function testRecurringAllDayCountAndMonthBoundary(): void
    {
        $events = $this->fixture();
        foreach (['06', '13', '20'] as $day) {
            self::assertContains($this->allDay('終日繰り返し'), $events['2026-11-' . $day]);
        }
        self::assertNotContains('終日繰り返し', $this->titles($events, '2026-11-27'));
        self::assertContains('連日開催', $this->titles($events, '2026-11-01'));
        self::assertContains('連日開催', $this->titles($events, '2026-11-02'));
        self::assertNotContains('連日開催', $this->titles($events, '2026-11-03'));
    }

    public function testMonthlyRuleDurationAndAdditionalDates(): void
    {
        $events = $this->fixture();
        self::assertContains($this->timed('第2火曜講座', '13:00', '15:00'), $events['2026-11-10']);
        foreach (['04', '12', '19'] as $day) {
            self::assertContains($this->timed('追加開催', '12:00', '13:00'), $events['2026-11-' . $day]);
        }
    }

    public function testUtcAndMidnightEndArePlacedOnCorrectTokyoDates(): void
    {
        $november = $this->fixture();
        $december = $this->fixture('2026-12');
        self::assertContains($this->timed('月初深夜', '00:00', '01:00'), $november['2026-11-01']);
        self::assertNotContains('翌月の予定', $this->titles($november, '2026-11-30'));
        self::assertContains($this->timed('翌月の予定', '00:30', '01:30'), $december['2026-12-01']);
        self::assertContains($this->timed('月末夜間', '23:00', '24:00'), $november['2026-11-30']);
        self::assertNotContains('月末夜間', $this->titles($december, '2026-12-01'));
    }

    public function testCancelledSeriesDoesNotAppear(): void
    {
        foreach ($this->fixture() as $events) {
            self::assertNotContains('中止した連日開催', array_column($events, 'title'));
        }
    }

    public function testFloatingTimesRespectCalendarTimezoneAndDst(): void
    {
        $events = $this->parse("BEGIN:VEVENT\nUID:dst\nDTSTART:20261026T100000\nDTEND:20261026T110000\nRRULE:FREQ=WEEKLY;COUNT=3\nSUMMARY:DST\nEND:VEVENT", '2026-11', 'America/New_York');
        self::assertSame([$this->timed('DST', '00:00', '01:00')], $events['2026-11-03']);
        self::assertSame([$this->timed('DST', '00:00', '01:00')], $events['2026-11-10']);
        self::assertArrayNotHasKey('2026-11-02', $events);
    }

    public function testAllDayDateDoesNotShiftWithCalendarTimezone(): void
    {
        $events = $this->parse("BEGIN:VEVENT\nUID:allday\nDTSTART;VALUE=DATE:20261101\nSUMMARY:日付\nEND:VEVENT", '2026-11', 'America/New_York');
        self::assertSame(['2026-11-01' => [$this->allDay('日付')]], $events);
    }

    public function testStartOnlyEventAtMonthBoundaryIsIncluded(): void
    {
        $events = $this->parse("BEGIN:VEVENT\nUID:point\nDTSTART:20261031T150000Z\nSUMMARY:開始のみ\nEND:VEVENT");
        self::assertSame(['2026-11-01' => [$this->timed('開始のみ', '00:00')]], $events);
    }

    public function testMultidayEventsAreClippedToRequestedMonth(): void
    {
        $events = $this->parse("BEGIN:VEVENT\nUID:span\nDTSTART;VALUE=DATE:20261029\nDTEND;VALUE=DATE:20261103\nSUMMARY:月またぎ\nEND:VEVENT");
        self::assertSame(['2026-11-01', '2026-11-02'], array_keys($events));
    }

    public function testRangeIsTheMonthsItCovers(): void
    {
        $ics = file_get_contents(dirname(__DIR__) . '/fixtures/museum.ics');
        $months = [];
        for ($month = new Month('2026-10'), $count = 0; $count < 12; $month = new Month($month->adjacent(1)), $count++) {
            $months[] = (new Parser())->forMonth($ics, $month);
        }
        self::assertNotSame([], $months[1]);
        self::assertSame(array_merge(...$months), (new Parser())->forMonths($ics, new Month('2026-10'), 12));
    }

    public function testRangeStopsAtTheRecurrenceLimitWhereItsLastMonthWould(): void
    {
        // 1日24回の繰り返しは、2026-11-01 から数えて 2027-12 の途中で1万回を超える。
        $hourly = "BEGIN:VEVENT\nUID:hourly\nDTSTART:20261101T000000\nDTEND:20261101T000100\nRRULE:FREQ=DAILY;BYHOUR="
            . implode(',', range(0, 23)) . "\nSUMMARY:毎時\nEND:VEVENT";
        $ics = "BEGIN:VCALENDAR\nVERSION:2.0\nX-WR-TIMEZONE:Asia/Tokyo\n{$hourly}\nEND:VCALENDAR";
        self::assertCount(365, (new Parser())->forMonths($ics, new Month('2026-11'), 12));
        self::assertCount(30, (new Parser())->forMonth($ics, new Month('2027-11')));
        foreach ([[new Month('2027-12'), 1], [new Month('2027-01'), 12]] as [$first, $months]) {
            try {
                (new Parser())->forMonths($ics, $first, $months);
                self::fail("{$first->key()} から {$months} か月の展開は、繰り返しの上限で止まる。");
            } catch (MaxInstancesExceededException $error) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testEachDayCarriesItsOwnPartOfTheEvent(): void
    {
        $events = $this->parse(implode("\n", [
            "BEGIN:VEVENT\nUID:overnight\nDTSTART:20261110T130000Z\nDTEND:20261111T170000Z\nSUMMARY:夜間作業\nEND:VEVENT",
            "BEGIN:VEVENT\nUID:exhibition\nDTSTART;VALUE=DATE:20261120\nDTEND;VALUE=DATE:20261122\nSUMMARY:特別展\nEND:VEVENT",
            "BEGIN:VEVENT\nUID:deadline\nDTSTART:20261125T080000Z\nSUMMARY:締切\nEND:VEVENT",
            "BEGIN:VEVENT\nUID:talk\nDTSTART:20261125T010000Z\nDTEND:20261125T023000Z\nSUMMARY:講演\nEND:VEVENT",
        ]));
        $exhibition = $this->allDay('特別展');
        self::assertSame([
            '2026-11-10' => [$this->timed('夜間作業', '22:00', '24:00')],
            '2026-11-11' => [$this->timed('夜間作業', '00:00', '24:00')],
            '2026-11-12' => [$this->timed('夜間作業', '00:00', '02:00')],
            '2026-11-20' => [$exhibition],
            '2026-11-21' => [$exhibition],
            '2026-11-25' => [$this->timed('講演', '10:00', '11:30'), $this->timed('締切', '17:00')],
        ], $events);
    }

    public function testDescriptionIsPlainTextWithoutMarkup(): void
    {
        $events = $this->fixture();
        self::assertSame(
            "午後の演奏会\n曲目：A\nB\nC\nD\n雨天決行 & 予約不要\n定員20名",
            $events['2026-11-26'][0]['description'],
        );
        self::assertSame('https://example.com/concert', $events['2026-11-26'][0]['url']);
        self::assertSame("受付で名前をお伝えください。\n持ち物：筆記用具, 上履き; 飲み物", $events['2026-11-24'][0]['description']);
        self::assertSame(str_repeat('あいうえおかきくけこ', 50) . '…', $events['2026-11-28'][0]['description']);
        self::assertSame('', $events['2026-11-20'][0]['description']);
        self::assertSame(['', '', ''], [$events['2026-11-24'][0]['url'], $events['2026-11-28'][0]['url'], $events['2026-11-20'][0]['url']]);
    }

    public function testEventCarriesNoLocationAttendeeOrganizerOrAttachment(): void
    {
        $event = $this->fixture()['2026-11-24'][0];
        self::assertSame(['title', 'time', 'all_day', 'start', 'end', 'description', 'url'], array_keys($event));
        self::assertDoesNotMatchRegularExpression('/location-7f3a|attendee-91c2|organizer-5d8e|attachment-3b6f/', implode("\n", array_map('strval', $event)));
    }

    public function testEachOccurrenceAndDayCarriesTheDescription(): void
    {
        $events = $this->parse(implode("\n", [
            "BEGIN:VEVENT\nUID:series\nDTSTART;VALUE=DATE:20261102\nDTEND;VALUE=DATE:20261104\nRRULE:FREQ=WEEKLY;COUNT=2\nSUMMARY:展示\nDESCRIPTION:本館2階\nEND:VEVENT",
            "BEGIN:VEVENT\nUID:series\nRECURRENCE-ID;VALUE=DATE:20261109\nDTSTART;VALUE=DATE:20261109\nSUMMARY:展示\nDESCRIPTION:<b>別館</b>\nEND:VEVENT",
        ]));
        self::assertSame(
            ['2026-11-02' => ['本館2階'], '2026-11-03' => ['本館2階'], '2026-11-09' => ['別館']],
            array_map(static fn (array $day): array => array_column($day, 'description'), $events),
        );
    }

    public function testEachOccurrenceCarriesTheUrlOfItsSeriesOrItsOwn(): void
    {
        $events = $this->parse(implode("\n", [
            "BEGIN:VEVENT\nUID:series\nDTSTART;VALUE=DATE:20261102\nRRULE:FREQ=WEEKLY;COUNT=3\nSUMMARY:展示\nDESCRIPTION:本館2階\\nhttps://example.com/exhibition\nEND:VEVENT",
            "BEGIN:VEVENT\nUID:series\nRECURRENCE-ID;VALUE=DATE:20261109\nDTSTART;VALUE=DATE:20261109\nSUMMARY:展示\nDESCRIPTION:別館\\nhttps://example.com/annex\nEND:VEVENT",
        ]));
        self::assertSame(
            [
                '2026-11-02' => [['本館2階', 'https://example.com/exhibition']],
                '2026-11-09' => [['別館', 'https://example.com/annex']],
                '2026-11-16' => [['本館2階', 'https://example.com/exhibition']],
            ],
            array_map(static fn (array $day): array => array_map(static fn (array $event): array => [$event['description'], $event['url']], $day), $events),
        );
    }

    #[DataProvider('descriptions')]
    public function testDescriptionConversion(string $html, string $text): void
    {
        self::assertSame(['description' => $text, 'url' => ''], Parser::description($html));
    }

    #[DataProvider('links')]
    public function testLineWithOnlyAUrlBecomesTheUrl(string $html, string $text, string $url): void
    {
        self::assertSame(['description' => $text, 'url' => $url], Parser::description($html));
    }

    public static function links(): array
    {
        return [
            'URLだけの行' => ["演奏会\nhttps://example.com/concert\n予約不要", "演奏会\n予約不要", 'https://example.com/concert'],
            'Googleが保存する形のリンク' => ['演奏会<br><a href="https://example.com/concert">https://example.com/concert</a><br>予約不要', "演奏会\n予約不要", 'https://example.com/concert'],
            'クエリとフラグメント' => ['https://example.com/a?b=1&amp;c=2#d', '', 'https://example.com/a?b=1&c=2#d'],
            'httpと行の前後の空白' => ["演奏会\n \u{3000}http://example.com/ \t", '演奏会', 'http://example.com/'],
            '両端に残った空行は除く' => ["https://example.com/\n\n演奏会\n\n", '演奏会', 'https://example.com/'],
            '内側の空行は残る' => ["演奏会\n\nhttps://example.com/\n\n予約不要", "演奏会\n\n\n予約不要", 'https://example.com/'],
            'URLだけ' => ['https://example.com/', '', 'https://example.com/'],
            '2つのうち最初が勝ち、2つ目は残る' => ["https://example.com/1\n演奏会\nhttps://example.com/2", "演奏会\nhttps://example.com/2", 'https://example.com/1'],
            '文中のURLは残る' => ["詳細は https://example.com/ へ", '詳細は https://example.com/ へ', ''],
            '切り詰める位置より後のURLも数える' => [str_repeat('あ', 600) . "\nhttps://example.com/", str_repeat('あ', 500) . '…', 'https://example.com/'],
            'javascript は文字のまま' => ["javascript:alert(1)\n演奏会", "javascript:alert(1)\n演奏会", ''],
            'ftp は文字のまま' => ['ftp://example.com/file', 'ftp://example.com/file', ''],
            'ホストのないものは文字のまま' => ["https://\nhttps:///path\nhttp:example.com", "https://\nhttps:///path\nhttp:example.com", ''],
            '不正な候補は残り、後の正しい候補が勝つ' => ["https:///path\nhttps://example.com/", 'https:///path', 'https://example.com/'],
        ];
    }

    public static function descriptions(): array
    {
        return [
            '空' => ['', ''],
            'プレーンテキスト' => ['ガイドツアー', 'ガイドツアー'],
            '内側の改行は残る' => ["1行目\n\n2行目", "1行目\n\n2行目"],
            'CRLF と CR は LF になる' => ["a\r\nb\rc", "a\nb\nc"],
            '前後の空白は全角とノーブレークスペースも除く' => ["　 \n説明 文\t\u{00A0}\n", '説明 文'],
            'どの形の br も改行になる' => ['a<br>b<br/>c<br />d<BR>e<br class="x">f', "a\nb\nc\nd\ne\nf"],
            '段落、div、リスト項目の終わり' => ['<p>a</p><P>b</P ><div>c</div><ul><li>d</li><li>e</li></ul>', "a\nb\nc\nd\ne"],
            'ほかのタグは除き、中の文字は残す' => ['<b>太字</b>と<a href="https://example.com/">リンク</a>', '太字とリンク'],
            'URLは文字のまま残る' => ['詳細 https://example.com/a?b=1&amp;c=2', '詳細 https://example.com/a?b=1&c=2'],
            'script と style は中身ごと除く' => ['a<script type="text/javascript">alert(1)</script>b<STYLE>p{}</STYLE>c', 'abc'],
            'エスケープした script はデコードしてから除く' => ['a&lt;script&gt;alert(1)&lt;/script&gt;b', 'ab'],
            'エスケープしたタグはデコードしてから除く' => ['&lt;b&gt;太字&lt;/b&gt;', '太字'],
            '文字参照は1回だけデコードする' => ['&amp;amp; &quot;引用&quot; &#39;a&#39; &hellip; &#x3042;', '&amp; "引用" \'a\' … あ'],
            'タグに見える文字は消える' => ['a<b', 'a'],
            '単独の < は残る' => ['1 &lt; 2', '1 < 2'],
            '500文字はそのまま残る' => [str_repeat('あ', 500), str_repeat('あ', 500)],
            '501文字は500文字と省略記号に切り詰める' => [str_repeat('あ', 501), str_repeat('あ', 500) . '…'],
            '上限は変換後の文字数で数える' => ['<p>' . str_repeat('a', 500) . '</p>', str_repeat('a', 500)],
        ];
    }

    public function testEventWithoutSummaryIsUntitled(): void
    {
        $events = $this->parse("BEGIN:VEVENT\nUID:untitled\nDTSTART;VALUE=DATE:20261110\nEND:VEVENT");
        self::assertSame(['2026-11-10' => [$this->allDay('（無題）')]], $events);
    }

    public function testEmptyCalendarIsValid(): void
    {
        self::assertSame([], $this->parse(''));
    }

    #[DataProvider('rejected')]
    public function testRejectsWithTheCodeOfTheCause(string $ics, FeedError $code): void
    {
        try {
            (new Parser())->forMonth($ics, new Month('2026-11'));
            self::fail("{$code->value} で拒否する。");
        } catch (FeedException $error) {
            self::assertSame($code, $error->error);
            self::assertSame($code->value, $error->getMessage());
        }
    }

    public static function rejected(): array
    {
        $calendar = static fn (string ...$events): string => implode("\n", ['BEGIN:VCALENDAR', 'VERSION:2.0', ...$events, 'END:VCALENDAR']);
        $daily = static fn (int $number): string => "BEGIN:VEVENT\nUID:daily-{$number}\nDTSTART;VALUE=DATE:20261101\nRRULE:FREQ=DAILY\nEND:VEVENT";
        return [
            'ログイン画面のHTML' => ['<html>Login required</html>', FeedError::InvalidFeed],
            '途中で切れたカレンダー' => ["BEGIN:VCALENDAR\nVERSION:2.0", FeedError::InvalidFeed],
            '上限を超える大きさ' => [$calendar(str_repeat('X', Parser::MAX_BYTES)), FeedError::InvalidFeed],
            'UIDのない予定' => [$calendar("BEGIN:VEVENT\nDTSTART;VALUE=DATE:20261110\nEND:VEVENT"), FeedError::InvalidEvent],
            '毎秒の繰り返し' => [$calendar("BEGIN:VEVENT\nUID:rapid\nDTSTART:20261101T000000Z\nRRULE:FREQ=SECONDLY\nEND:VEVENT"), FeedError::UnsupportedRecurrence],
            '期間で書いた追加の日' => [$calendar("BEGIN:VEVENT\nUID:period\nDTSTART:20261101T000000Z\nRDATE;VALUE=PERIOD:20261110T000000Z/20261110T010000Z\nEND:VEVENT"), FeedError::UnsupportedDate],
            '開始より前の終了' => [$calendar("BEGIN:VEVENT\nUID:backwards\nDTSTART:20261110T100000Z\nDTEND:20261110T090000Z\nEND:VEVENT"), FeedError::InvalidDuration],
            '2,001件の予定' => [$calendar(...array_map(static fn (int $number): string => "BEGIN:VEVENT\nUID:many-{$number}\nDTSTART;VALUE=DATE:20261110\nEND:VEVENT", range(1, 2001))), FeedError::TooManyEvents],
            '1か月に5,000回を超える予定' => [$calendar(...array_map($daily, range(1, 200))), FeedError::TooManyOccurrences],
        ];
    }

    public function testErrorsOfOtherLibrariesAreNotFeedErrors(): void
    {
        $this->expectException(ParseException::class);
        (new Parser())->forMonth("BEGIN:VCALENDAR\nVERSION:2.0\nBEGIN:VEVENT\nEND:VCALENDAR", new Month('2026-11'));
    }
}
