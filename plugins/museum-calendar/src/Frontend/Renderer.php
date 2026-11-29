<?php

declare(strict_types=1);

namespace MuseumCalendar\Frontend;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use MuseumCalendar\Calendar\EventList;
use MuseumCalendar\Calendar\EventSource;
use MuseumCalendar\Calendar\KindTable;
use MuseumCalendar\Calendar\Month;
use Throwable;

/**
 * テンプレートに渡す値の形。キーは仕様の「テンプレートの差し替え」の表と同じ。
 *
 * @phpstan-import-type LabeledEvent from Language
 * @phpstan-import-type Status from EventList
 * @phpstan-type Cell array{date: string, day: int, weekday: int, today: bool, events: list<LabeledEvent>}
 * @phpstan-type MonthLink array{month: string, url: string, label: string}
 * @phpstan-type MonthVariables array{month: string, label: string, weekdays: array<int, string>, weeks: list<list<Cell|null>>, previous: MonthLink|null, next: MonthLink|null, empty: bool, lang: string, text: array{nav_label: string, scroll_label: string, empty: string}}
 * @phpstan-type TodayVariables array{today: DateTimeImmutable, date: string, weekday: string, status: Status|null, lang: string, text: array{empty: string}}
 */
final class Renderer
{
    /** @param string $notice このRendererの言語で書いた案内。なければ空文字。 */
    public function __construct(
        private EventSource $source,
        private KindTable $kinds,
        private string $notice = '',
        private Language $language = Language::Japanese,
    ) {
    }

    /** @param int $firstWeekday 最初の列の曜日。ISO 8601 の曜日番号 */
    public function render(Month $month, DateTimeImmutable $today, bool $showNavigation = true, int $firstWeekday = 1): string
    {
        $events = $this->events($month);
        $todayDate = $today->setTimezone(new DateTimeZone('Asia/Tokyo'))->format('Y-m-d');
        $empty = true;
        $order = Month::weekdayOrder($firstWeekday);
        $weekdays = [];
        foreach ($order as $weekday) {
            $weekdays[$weekday] = $this->language->weekday($weekday);
        }
        $weeks = [];
        foreach ($month->weeks($firstWeekday) as $days) {
            $week = [];
            foreach ($days as $column => $day) {
                if ($day === null) {
                    $week[] = null;
                    continue;
                }
                $date = sprintf('%s-%02d', $month->key(), $day);
                $week[] = [
                    'date' => $date,
                    'day' => $day,
                    'weekday' => $order[$column],
                    'today' => $date === $todayDate,
                    'events' => $events[$date] ?? [],
                ];
                $empty = $empty && !isset($events[$date]);
            }
            $weeks[] = $week;
        }
        /** @return MonthLink|null */
        $link = function (int $direction) use ($month, $showNavigation): ?array {
            $adjacent = $showNavigation ? $month->adjacent($direction) : null;
            return $adjacent === null ? null : [
                'month' => $adjacent,
                'url' => add_query_arg('museum_month', $adjacent) . '#museum-calendar',
                'label' => $this->monthText('month_name', $adjacent),
            ];
        };
        return $this->frame('museum-calendar', ' id="museum-calendar"', 'month_label', self::template('month', [
            'month' => $month->key(),
            'label' => $this->monthText('month', $month->key()),
            'weekdays' => $weekdays,
            'weeks' => $weeks,
            'previous' => $link(-1),
            'next' => Month::lastNavigable($today)->isAfter($month) ? $link(1) : null,
            'empty' => $empty,
            'lang' => $this->language->value,
            'text' => [
                'nav_label' => $this->language->text('nav_label'),
                'scroll_label' => $this->language->text('scroll_label'),
                'empty' => $this->language->text('empty_month'),
            ],
        ]));
    }

    public function renderToday(DateTimeImmutable $today): string
    {
        $tokyo = new DateTimeZone('Asia/Tokyo');
        $today = $today->setTimezone($tokyo);
        $events = $this->events(new Month($today->format('Y-m')))[$today->format('Y-m-d')] ?? [];
        return $this->frame('museum-calendar-today', '', 'today_label', self::template('today', [
            'today' => $today,
            'date' => $this->language->date('date', $today),
            'weekday' => $this->language->weekday((int) $today->format('N')),
            'status' => EventList::status($events),
            'lang' => $this->language->value,
            'text' => ['empty' => $this->language->text('empty_today')],
        ]));
    }

    /**
     * @param 'month'|'month_name' $form
     * @param string $month YYYY-MM
     */
    private function monthText(string $form, string $month): string
    {
        return $this->language->date($form, new DateTimeImmutable($month . '-01', new DateTimeZone('Asia/Tokyo')));
    }

    /** @return array<string, list<LabeledEvent>> */
    private function events(Month $month): array
    {
        return array_map(
            fn (array $events): array => array_map(fn (array $event): array => $this->language->event($event, $this->kinds), $events),
            EventList::forDisplay($this->source, $month, $this->kinds),
        );
    }

    /** section 要素と案内はテンプレートの外で出力し、テーマのテンプレートが落とせないようにする。 */
    private function frame(string $class, string $attributes, string $label, string $content): string
    {
        $html = '<section class="' . $class . '"' . $attributes . ' aria-label="' . esc_attr($this->language->text($label)) . '"'
            . $this->language->attribute() . ">\n";
        if ($this->notice !== '') {
            $html .= '<p class="' . $class . '__notice" role="status">' . esc_html($this->notice) . '</p>' . "\n";
        }
        return $html . $content . "</section>\n";
    }

    /**
     * テーマに `museum-calendar/{name}.php` があれば、プラグインのテンプレートに代えて使う。
     *
     * @param 'month'|'today' $name
     * @param MonthVariables|TodayVariables $variables
     */
    private static function template(string $name, array $variables): string
    {
        $file = locate_template('museum-calendar/' . $name . '.php') ?: dirname(__DIR__, 2) . '/templates/' . $name . '.php';
        $level = ob_get_level();
        ob_start();
        try {
            // 引数、オブジェクト、クラスのスコープを持たない関数にし、テンプレートからは extract() した変数だけが見えるようにする。
            Closure::bind(static function (): void { // @phpstan-ignore arguments.count (引数は func_get_arg() で読む)
                extract(func_get_arg(1)); // @phpstan-ignore argument.type (func_get_arg() は mixed を返す。渡すのは下の $variables)
                require func_get_arg(0);
            }, null, null)($file, $variables);
            return (string) ob_get_clean();
        } catch (Throwable $error) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            throw $error;
        }
    }
}
