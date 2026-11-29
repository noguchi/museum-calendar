<?php
/** 手元の環境に確認用のページと設定を作る。WP-CLIから実行し、何度実行しても同じ結果になる。 */
if (!defined('WP_CLI') || !WP_CLI) {
    exit(1);
}
if (!in_array(wp_get_environment_type(), ['local', 'development'], true)) {
    WP_CLI::error('サンプルデータは開発環境にのみ作成できます。');
}
update_option('timezone_string', 'Asia/Tokyo');
if (defined('MUSEUM_CALENDAR_TEST_FIXTURES') && MUSEUM_CALENDAR_TEST_FIXTURES) {
    // ブラウザーテストは月曜始まりを前提にする。開発環境では管理者が選んだ週の始まりを変えない。
    update_option('start_of_week', 1);
    update_option(\MuseumCalendar\Admin\Settings::OPTION, 'https://calendar.google.com/calendar/ical/museum-fixture%40group.calendar.google.com/public/basic.ics', false);
    // 種類の表を書き換えるテストが途中で落ちても、次の実行の表示テストを既定の表から始める。
    delete_option(\MuseumCalendar\Admin\Settings::KINDS_OPTION);
    // 前回の実行の予定を残さない。
    \MuseumCalendar\Ics\FeedRepository::clear();
    \MuseumCalendar\Ics\FeedRepository::refresh(true);
} elseif (\MuseumCalendar\Admin\Settings::calendar() === null) {
    // dev/calendar-stub が、このカレンダーの取得に対してコミット済みのサンプルカレンダーのコピーを返す。
    update_option(\MuseumCalendar\Admin\Settings::OPTION, 'https://calendar.google.com/calendar/ical/museum-dev-copy%40group.calendar.google.com/public/basic.ics', false);
    \MuseumCalendar\Ics\FeedRepository::refresh(true);
    WP_CLI::log('サンプルカレンダーのコピー（dev/calendar-copy/calendar.ics）を登録しました。');
}

$page = get_page_by_path('calendar-demo', OBJECT, 'page');
if (!$page) {
    $id = wp_insert_post([
        'post_type' => 'page',
        'post_status' => 'publish',
        'post_name' => 'calendar-demo',
        'post_title' => 'カレンダー動作確認',
        'post_content' => '<!-- wp:shortcode -->[museum_calendar]<!-- /wp:shortcode -->',
    ], true);
    if (is_wp_error($id)) {
        WP_CLI::error($id->get_error_message());
    }
}
if (defined('MUSEUM_CALENDAR_TEST_FIXTURES') && MUSEUM_CALENDAR_TEST_FIXTURES && !get_page_by_path('calendar-today', OBJECT, 'page')) {
    $id = wp_insert_post([
        'post_type' => 'page',
        'post_status' => 'publish',
        'post_name' => 'calendar-today',
        'post_title' => '本日の予定の動作確認',
        'post_content' => '<!-- wp:shortcode -->[museum_calendar_today]<!-- /wp:shortcode --><!-- wp:shortcode -->[museum_calendar_today lang="en"]<!-- /wp:shortcode -->',
    ], true);
    if (is_wp_error($id)) {
        WP_CLI::error($id->get_error_message());
    }
}
WP_CLI::success('確認ページを準備しました。既存ページの内容と設定済みのカレンダーは維持しています。');
