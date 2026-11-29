<?php

declare(strict_types=1);

namespace MuseumCalendar\Calendar;

/**
 * 予定の配列の最初の段階の形。後の段階は、この形にキーを足す（ClassifiedEvent、LabeledEvent）。
 *
 * `start` と `end` は、予定のうちその日に入る部分を H:i で表す。終日の予定では両方とも ''、終了時刻のない予定では `end` が ''。
 * `description` はプレーンテキストで、説明欄がなければ ''。`url` は http か https のURLで、なければ ''。
 * Days は YYYY-MM-DD ごとの予定。
 *
 * @phpstan-type Event array{title: string, time: string, all_day: bool, start: string, end: string, description: string, url: string}
 * @phpstan-type Days array<string, list<Event>>
 */
interface EventSource
{
    /** @return Days */
    public function forMonth(Month $month): array;
}
