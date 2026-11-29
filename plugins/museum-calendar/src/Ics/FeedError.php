<?php
declare(strict_types=1);

namespace MuseumCalendar\Ics;

/**
 * プラグインが予定の取得と展開で投げる失敗のコード。
 *
 * 管理画面には、取得の失敗の原因としてコードと説明を出す。説明は固定の文で、予定の本文を含めない。
 */
enum FeedError: string
{
    case FetchFailed = 'fetch_failed';
    case InvalidFeed = 'invalid_feed';
    case InvalidEvent = 'invalid_event';
    case UnsupportedRecurrence = 'unsupported_recurrence';
    case UnsupportedDate = 'unsupported_date';
    case InvalidDuration = 'invalid_duration';
    case TooManyEvents = 'too_many_events';
    case TooManyOccurrences = 'too_many_occurrences';
    case NotConfigured = 'not_configured';
    case FeedUnavailable = 'feed_unavailable';
    case ConfigurationChanged = 'configuration_changed';

    public function description(): string
    {
        return match ($this) {
            self::FetchFailed => 'Googleカレンダーに接続できなかったか、Googleが予定を返しませんでした。URLのリセット、カレンダーの削除、公開設定の変更、通信の失敗で起こります。',
            self::InvalidFeed => 'Googleの応答がiCal形式のカレンダーでないか、2 MiBを超えています。',
            self::InvalidEvent => 'UIDか開始日時のない予定があります。',
            self::UnsupportedRecurrence => '毎日・毎週・毎月・毎年のどれでもない繰り返しの予定があります。',
            self::UnsupportedDate => '読み取れない形式の日時を持つ予定があります。',
            self::InvalidDuration => '終了が開始より前の予定があります。',
            self::TooManyEvents => '予定が2,000件を超えています。',
            self::TooManyOccurrences => '繰り返しを含めた1か月の予定が5,000回を超えています。',
            self::NotConfigured => 'カレンダーが登録されていません。',
            self::FeedUnavailable => '取得できた予定がまだありません。',
            self::ConfigurationChanged => '取得中にカレンダーの設定が変わりました。',
        };
    }
}
