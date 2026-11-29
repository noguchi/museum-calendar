<?php
declare(strict_types=1);

namespace MuseumCalendar\Ics;

use MuseumCalendar\Admin\Settings;
use MuseumCalendar\Calendar\Month;
use Throwable;

/**
 * オプション museum_calendar_feed に保存する取得状況。
 * code は失敗したときの FeedError の値で、プラグインのほかの例外なら ''。
 * hash は接続先の正規化したURLの SHA-256 で、別の接続先の予定を使わないためにある。
 *
 * @phpstan-type FeedState array{body: string, fetched_at: int, attempted_at: int, error: string, code: string, hash: string}
 * @phpstan-type LoadedFeed array{body: string, fetched_at: int, attempted_at: int, error: string, code: string, hash: string, stale: bool}
 */
final class FeedRepository
{
    public const CACHE = 'museum_calendar_feed';
    public const LOCK = 'museum_calendar_feed_lock';
    public const INTERVAL = 900;
    /** 取得に失敗したときの唯一のメッセージ。 */
    public const FAILURE = '更新に失敗しました。Googleカレンダーで非公開URLをリセットした場合やカレンダーを削除した場合は、新しい「iCal形式の非公開URL」を登録し直してください。公開URLで登録している場合は、一般公開と「すべての予定の詳細を表示」の設定を確認してください。';

    /**
     * 保存済みの予定を読む。取得しないので、表示と設定画面のリクエストはGoogleの応答を待たない。
     * 最後に取得に成功した本文は、どれだけ古くても使う。stale は直近の取得が失敗したこと。
     *
     * @return LoadedFeed
     */
    public function load(): array
    {
        $state = $this->stored()[1];
        if ($state['body'] === '') {
            throw new FeedException(FeedError::FeedUnavailable);
        }
        $state['stale'] = $state['error'] !== '';
        return $state;
    }

    /**
     * 保存した取得状況。ないか、形が正しくなければ null。
     *
     * @return FeedState|null
     */
    public static function saved(): ?array
    {
        $state = get_option(self::CACHE, null);
        return is_array($state) && isset($state['body'], $state['fetched_at'], $state['attempted_at'], $state['error'], $state['code'], $state['hash'])
            && is_string($state['body']) && is_int($state['fetched_at']) && is_int($state['attempted_at'])
            && is_string($state['error']) && is_string($state['code']) && is_string($state['hash'])
            ? $state : null;
    }

    /** @return array{0: string, 1: FeedState} */
    private function stored(): array
    {
        $url = Settings::calendar()?->url;
        if ($url === null) {
            throw new FeedException(FeedError::NotConfigured);
        }
        $hash = hash('sha256', $url);
        $state = self::saved();
        if ($state === null || $state['hash'] !== $hash) {
            $state = ['body' => '', 'fetched_at' => 0, 'attempted_at' => 0, 'error' => '', 'code' => '', 'hash' => $hash];
        }
        return [$url, $state];
    }

    /**
     * @param FeedState $state
     * @return FeedState
     */
    private function fetch(string $url, array $state, bool $force): array
    {
        if (!$force && $state['attempted_at'] + self::INTERVAL > time()) {
            return $state;
        }
        $lock = get_option(self::LOCK, 0);
        if ((is_numeric($lock) ? (int) $lock : 0) < time() - 60) {
            delete_option(self::LOCK);
        }
        if (!add_option(self::LOCK, time(), '', false)) {
            return $state;
        }
        try {
            $state['attempted_at'] = time();
            try {
                $response = wp_safe_remote_get($url, [
                    'timeout' => 10,
                    'redirection' => 0,
                    'limit_response_size' => Parser::MAX_BYTES + 1,
                    'headers' => ['Accept' => 'text/calendar'],
                    'cookies' => [],
                ]);
                if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
                    throw new FeedException(FeedError::FetchFailed);
                }
                $body = wp_remote_retrieve_body($response);
                // 最後に取得できた正常なデータを置き換える前に、当月を展開して検証する。
                (new Parser())->forMonth($body, new Month((string) wp_date('Y-m', null, new \DateTimeZone('Asia/Tokyo'))));
                $state['body'] = $body;
                $state['fetched_at'] = time();
                $state['error'] = '';
                $state['code'] = '';
            } catch (Throwable $error) {
                // 例外のメッセージには予定のデータが含まれることがある。
                // 保存するのはプラグインが投げたコードだけで、ほかの例外はメッセージがどうであれ空にする。
                $state['error'] = self::FAILURE;
                $state['code'] = $error instanceof FeedException ? $error->error->value : '';
                // 表示に届くのは FeedUnavailable だけなので、不具合はここで残す。
                FeedException::report($error, '取得');
            }
            // 取得中に設定が変わったら、古いカレンダーのデータを保存し直さない。
            if (hash('sha256', Settings::calendar()->url ?? '') !== $state['hash']) {
                throw new FeedException(FeedError::ConfigurationChanged);
            }
            update_option(self::CACHE, $state, false);
        } finally {
            delete_option(self::LOCK);
        }
        return $state;
    }

    public static function clear(): void
    {
        delete_option(self::CACHE);
    }

    /** WP-Cron、「今すぐ更新」、接続の保存から取得する。$force がなければ更新の間隔を守る。 */
    public static function refresh(bool $force = false): void
    {
        try {
            $repository = new self();
            $repository->fetch(...$repository->stored(), force: $force);
        } catch (Throwable $error) {
            // 取得状況は fetch() が保存する。例外には予定のデータが含まれることがあるので捨てる。
        }
    }
}
