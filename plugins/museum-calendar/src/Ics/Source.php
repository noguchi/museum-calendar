<?php
declare(strict_types=1);

namespace MuseumCalendar\Ics;

use MuseumCalendar\Calendar\EventSource;
use MuseumCalendar\Calendar\Month;

/** @phpstan-import-type Days from EventSource */
final class Source implements EventSource
{
    /**
     * このリクエストで展開した本文と、YYYY-MM ごとの forMonth() の結果。
     * ショートコードごとに Source を作っても、同じ本文の同じ月は一度だけ展開する。
     *
     * @var array{body: string, months: array<string, Days>}
     */
    private static array $expanded = ['body' => '', 'months' => []];

    public function __construct(private string $body)
    {
    }

    public function forMonth(Month $month): array
    {
        if (self::$expanded['body'] !== $this->body) {
            self::$expanded = ['body' => $this->body, 'months' => []];
        }
        return self::$expanded['months'][$month->key()] ??= $this->forMonths($month, 1);
    }

    /**
     * $first から $months か月分の予定を、1回の展開で返す。結果を残さない。
     *
     * @return Days
     */
    public function forMonths(Month $first, int $months): array
    {
        return (new Parser())->forMonths($this->body, $first, $months);
    }
}
