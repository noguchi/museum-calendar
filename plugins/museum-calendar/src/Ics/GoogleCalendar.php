<?php
declare(strict_types=1);

namespace MuseumCalendar\Ics;

use InvalidArgumentException;

/**
 * Googleカレンダー1つの、正規化したiCal形式のURL。
 *
 * 非公開URL（private- に続くトークン）なら、カレンダーを一般公開しなくても読める。
 */
final readonly class GoogleCalendar
{
    private const HOST = 'https://calendar.google.com/calendar/';
    /** Googleが発行するのは16進数32桁。英字と数字なら何でも受け付け、桁数が多い値や大文字の混じる値も使えるようにする。 */
    private const SECRET = '/^[A-Za-z0-9]{1,128}\z/';

    /** @param string $url プラグインが取得するURL。設定画面の入力欄にもこのURLを出す。 */
    private function __construct(public string $url, private bool $private)
    {
    }

    /** カレンダーのiCal形式の非公開URLか公開URLを受け付け、同じカレンダーと公開・非公開の別なら同じURLにそろえる。 */
    public static function fromUrl(string $url): self
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') !== 'calendar.google.com'
            || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('not_google_calendar');
        }
        if (!preg_match('#^/calendar/ical/([^/]+)/(public|private-([^/]*))/basic\.ics$#', $parts['path'] ?? '', $match)) {
            throw new InvalidArgumentException('not_calendar_url');
        }
        $id = rawurldecode($match[1]);
        if (strlen($id) > 254 || !preg_match('/^[A-Za-z0-9._+#-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+\z/', $id)) {
            throw new InvalidArgumentException('invalid_calendar_id');
        }
        $private = $match[2] !== 'public';
        if ($private && !preg_match(self::SECRET, $match[3] ?? '')) {
            throw new InvalidArgumentException('invalid_secret');
        }
        return new self(self::HOST . 'ical/' . rawurlencode($id) . '/' . $match[2] . '/basic.ics', $private);
    }

    public function isPrivate(): bool
    {
        return $this->private;
    }
}
