<?php

declare(strict_types=1);

namespace MuseumCalendar\Frontend;

use DateTimeImmutable;
use DateTimeZone;
use MuseumCalendar\Calendar\KindTable;

/**
 * ショートコード1つ分の言語と、言語で変わる文言と規則。
 *
 * 月名、曜日名、日付の書式もこの言語で持ち、サイトのロケールと一般設定の日付形式は読まない。
 *
 * LabeledEvent はテンプレートに渡る予定の形。ClassifiedEvent に `label` と `label_lang` を足したもの。
 *
 * @phpstan-import-type ClassifiedEvent from \MuseumCalendar\Calendar\EventList
 * @phpstan-type LabeledEvent array{title: string, time: string, all_day: bool, start: string, end: string, description: string, url: string, kind: string, color: string, label: string, label_lang: string}
 */
enum Language: string
{
    case Japanese = 'ja';
    case English = 'en';

    /** 引数は sprintf() で埋め込むので、パーセント記号そのものは %% と書く。 */
    private const TEXT = [
        'month_label' => ['ja' => '月間カレンダー', 'en' => 'Monthly calendar'],
        'today_label' => ['ja' => '本日の予定', 'en' => "Today's schedule"],
        'nav_label' => ['ja' => '前の月と次の月', 'en' => 'Previous and next months'],
        'scroll_label' => ['ja' => '月間予定表（横にスクロールできます）', 'en' => 'Monthly schedule (scrolls sideways)'],
        'empty_month' => ['ja' => 'この月の予定はありません。', 'en' => 'No events this month.'],
        'empty_today' => ['ja' => '本日の開館情報はありません。', 'en' => 'No opening information today.'],
        'stale' => [
            'ja' => '更新を確認できていないため、前回取得した予定を表示しています。最終取得：%s（日本時間）',
            'en' => 'Updates could not be confirmed, so the previously fetched schedule is shown. Last fetched: %s (Japan time)',
        ],
        'unavailable' => ['ja' => '現在、予定を取得できません。時間をおいてご確認ください。', 'en' => 'The schedule is currently unavailable. Please check again later.'],
        'not_connected' => ['ja' => 'カレンダーの接続が設定されていません。', 'en' => 'The calendar connection is not set up.'],
        'invalid_month' => ['ja' => '年月の指定が正しくありません。', 'en' => 'The month is not valid.'],
        'future_month' => ['ja' => 'この月の予定はまだ表示できません。', 'en' => 'This month cannot be shown yet.'],
        'invalid_language' => ['ja' => '言語の指定が正しくありません。', 'en' => 'The language is not valid.'],
        'month_failed' => ['ja' => 'この月の予定を表示できません。', 'en' => 'The schedule for this month cannot be shown.'],
        'today_failed' => ['ja' => '本日の予定を表示できません。', 'en' => "Today's schedule cannot be shown."],
        'all_day' => ['ja' => '終日', 'en' => 'All day'],
        'untitled' => ['ja' => '（無題）', 'en' => '(Untitled)'],
    ];

    /** 英語の月名と曜日名は、ロケールに依らない DateTimeImmutable::format() の名前。 */
    private const DATE_FORMATS = [
        'month' => ['ja' => 'Y年n月', 'en' => 'F Y'],
        'month_name' => ['ja' => 'n月', 'en' => 'F'],
        'date' => ['ja' => 'Y年n月j日', 'en' => 'D, M j'],
    ];

    /** ISO 8601 の曜日番号 => 曜日の略称 */
    private const WEEKDAYS = [
        'ja' => [1 => '月', 2 => '火', 3 => '水', 4 => '木', 5 => '金', 6 => '土', 7 => '日'],
        'en' => [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'],
    ];

    /** @param string $value ショートコードの `lang` 属性。省略したときは ''。 */
    public static function fromAttribute(string $value): ?self
    {
        return match ($value) {
            '' => self::Japanese,
            'en' => self::English,
            default => null,
        };
    }

    public function text(string $key, string ...$arguments): string
    {
        return sprintf(self::TEXT[$key][$this->value], ...$arguments);
    }

    /** 登録したタイトルに対して表示する文言。この言語での文言がなければ null。 */
    public function title(string $title, KindTable $kinds): ?string
    {
        if ($this === self::Japanese) {
            return $title;
        }
        if (KindTable::trimmed($title) === self::TEXT['untitled'][self::Japanese->value]) {
            return $this->text('untitled');
        }
        return $kinds->english($title);
    }

    /**
     * 予定に `label` と `label_lang` を付け、終日の表示をこの言語にする。
     *
     * `title` は登録したまま残す。テーマのセレクターがこの値に一致させるため。
     *
     * @param ClassifiedEvent $event
     * @return LabeledEvent
     */
    public function event(array $event, KindTable $kinds): array
    {
        $label = $this->title($event['title'], $kinds);
        $event['label'] = $label ?? $event['title'];
        $event['label_lang'] = $label === null ? self::Japanese->value : '';
        if ($event['time'] === self::Japanese->text('all_day')) {
            $event['time'] = $this->text('all_day');
        }
        return $event;
    }

    /**
     * Asia/Tokyo での日付をこの言語の書式で表す。
     *
     * @param 'month'|'month_name'|'date' $form 月の見出し、月送りの月名、本日の日付
     */
    public function date(string $form, DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('Asia/Tokyo'))->format(self::DATE_FORMATS[$form][$this->value]);
    }

    /** @param int<1, 7> $weekday ISO 8601 の曜日番号 */
    public function weekday(int $weekday): string
    {
        return self::WEEKDAYS[$this->value][$weekday];
    }

    /** 出力を囲む要素の `lang` 属性。Japanese では付けず、ページの値を継承する。 */
    public function attribute(): string
    {
        return $this === self::Japanese ? '' : ' lang="' . $this->value . '"';
    }
}
