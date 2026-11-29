<?php
/**
 * 設定画面の入口（admin-post.php）の統合テスト。
 * テスト環境のWordPressに、ログインした管理者としてHTTPで画面を開き、フォームを送る。
 * 取得は dev/calendar-stub が tests/fixtures/museum.ics で返す。
 */
use MuseumCalendar\Admin\Settings;
use MuseumCalendar\Ics\FeedRepository;

if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'development' || !defined('MUSEUM_CALENDAR_TEST_FIXTURES')) {
    exit(1);
}
$check = require __DIR__ . '/checks.php';
// 画面のリクエストは別のプロセスでオプションを書く。このプロセスのオプションのキャッシュを捨ててから読み書きする。
$option = static function (string $name): mixed {
    wp_cache_flush();
    return get_option($name, null);
};
$saved = [];
foreach ([Settings::OPTION, Settings::KINDS_OPTION, FeedRepository::CACHE, FeedRepository::LOCK] as $name) {
    $saved[$name] = $option($name);
    delete_option($name);
}
FeedRepository::clear();

// wp-env の cli コンテナからは、同じ環境のWordPressに wordpress というホスト名で届く。
$origin = 'http://wordpress';
$admin = 1;
$expiration = time() + HOUR_IN_SECONDS;
$sessions = WP_Session_Tokens::get_instance($admin);
$token = $sessions->create($expiration);
$cookies = [
    AUTH_COOKIE => wp_generate_auth_cookie($admin, $expiration, 'auth', $token),
    LOGGED_IN_COOKIE => wp_generate_auth_cookie($admin, $expiration, 'logged_in', $token),
];
$request = static function (string $path, ?array $form = null) use ($origin, $cookies): array {
    $response = wp_remote_request($origin . $path, [
        'method' => $form === null ? 'GET' : 'POST',
        'body' => $form,
        'cookies' => $cookies,
        'redirection' => 0,
        'timeout' => 30,
    ]);
    if (is_wp_error($response)) {
        throw new RuntimeException('The test site did not respond: ' . $response->get_error_message());
    }
    $location = wp_remote_retrieve_header($response, 'location');
    return [
        'status' => wp_remote_retrieve_response_code($response),
        // 転送先は localhost:8889 のURLなので、パスとクエリとフラグメントだけを残す。
        'location' => is_string($location) ? preg_replace('#^https?://[^/]+#', '', $location) : '',
        'body' => wp_remote_retrieve_body($response),
    ];
};
$settingsPath = '/wp-admin/options-general.php?page=museum-calendar';
$parse = static fn (string $html): \Dom\HTMLDocument => \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
$open = static fn (string $path = '') => $parse($request($path === '' ? $settingsPath : $path)['body']);
// ブラウザーと同じく、画面のフォームにある値（hidden と nonce を含む）を集め、変えた欄だけを差し替えて送る。
$submit = static function (string $action, array $changes = []) use ($open, $request): array {
    $form = $open()->querySelector('form:has(input[name="action"][value="' . $action . '"])');
    if ($form === null) {
        throw new RuntimeException("The settings page has no form for {$action}.");
    }
    $fields = [];
    foreach ($form->querySelectorAll('input[name]') as $input) {
        $type = $input->getAttribute('type');
        if ($type === 'submit' || ($type === 'checkbox' && !$input->hasAttribute('checked'))) {
            continue;
        }
        $fields[$input->getAttribute('name')] = $input->getAttribute('value') ?? '';
    }
    return $request('/wp-admin/admin-post.php', array_replace($fields, $changes));
};
$text = static fn (\Dom\HTMLDocument $page, string $selector): ?string => $page->querySelector($selector)?->textContent;
$value = static fn (\Dom\HTMLDocument $page, string $selector): ?string => $page->querySelector($selector)?->getAttribute('value');
$fetchedLine = static fn (\Dom\HTMLDocument $page): bool => preg_match('#<p>最終取得：\d{4}/\d{2}/\d{2} \d{2}:\d{2}</p>#', $page->saveHtml()) === 1;

try {
    $page = $open();
    $check($text($page, 'h1') === 'Museum Calendar', 'テストのHTTPリクエストは、管理者として設定画面を開ける。');

    $publicUrl = 'https://calendar.google.com/calendar/ical/museum-fixture%40group.calendar.google.com/public/basic.ics';
    // 作ったトークン。Googleが発行するのは16進数32桁。
    $privateUrl = 'https://calendar.google.com/calendar/ical/museum-fixture%40group.calendar.google.com/private-0123456789abcdef0123456789abcdef/basic.ics';
    $connection = static fn (\Dom\HTMLDocument $page): array => [
        'status' => $text($page, '#museum-calendar-connection'),
        'url' => $value($page, '#museum-calendar-url'),
    ];
    $success = static fn (\Dom\HTMLDocument $page): bool => $text($page, '.wrap > .notice-success') === '設定を保存しました。';

    // 非公開URLで接続し、取得済みの予定があるサイト。
    add_option(Settings::OPTION, $privateUrl, '', false);
    $fetchedAt = time() - 600;
    add_option(FeedRepository::CACHE, ['body' => (string) file_get_contents(dirname(__DIR__) . '/fixtures/museum.ics'), 'fetched_at' => $fetchedAt, 'attempted_at' => $fetchedAt, 'error' => '', 'code' => '', 'hash' => hash('sha256', $privateUrl)], '', false);
    $page = $open();
    $check($connection($page) === ['status' => '登録状況：非公開URLを登録済み', 'url' => $privateUrl], '設定画面は、保存済みの非公開URLを登録状況と入力欄に出す。');
    $check($option(FeedRepository::CACHE)['fetched_at'] === $fetchedAt && $fetchedLine($page) && $page->querySelector('#wpbody-content p[role="alert"]') === null, '設定画面を開いても取得し直さず、取得済みの予定と最終取得の時刻を保つ。');

    $response = $submit('museum_calendar_save', ['url' => $publicUrl]);
    $check($response['status'] === 302 && $response['location'] === $settingsPath . '&result=saved', '公開URLを保存すると、保存したことを示して設定画面に戻る。');
    $page = $open($response['location']);
    $check($success($page) && $connection($page) === ['status' => '登録状況：公開URLを登録済み', 'url' => $publicUrl], '公開URLを保存すると、登録状況と入力欄に公開URLを出す。');

    // CSRF。ログインした管理者のクッキーがあっても、nonce のない送信と違う nonce の送信は拒否する。
    // 拒否した「今すぐ更新」が取得していないことを、取得の時刻を古い印に変えて確かめる。
    $state = $option(FeedRepository::CACHE);
    $check(is_array($state), '公開URLを保存すると、取得した予定を保存する。');
    $fetchedAt = 1000000000;
    update_option(FeedRepository::CACHE, ['fetched_at' => $fetchedAt] + $state, false);
    foreach (['museum_calendar_save' => ['url' => ''], 'museum_calendar_refresh' => []] as $action => $form) {
        foreach (['nonce なし' => [], '違う nonce' => ['_wpnonce' => '0123456789']] as $case => $nonce) {
            $forged = $request('/wp-admin/admin-post.php', ['action' => $action, ...$form, ...$nonce]);
            $check($forged['status'] === 403, "{$action} は {$case} の送信を 403 で拒否する。");
        }
    }
    $check($connection($open()) === ['status' => '登録状況：公開URLを登録済み', 'url' => $publicUrl], '拒否した送信は接続を変えない。');
    $check(($option(FeedRepository::CACHE)['fetched_at'] ?? null) === $fetchedAt, '拒否した「今すぐ更新」は取得しない。');

    $response = $submit('museum_calendar_save', ['url' => 'https://calendar.google.com/calendar/ical/museum-fixture%40group.calendar.google.com/private-not_a_token/basic.ics']);
    $check($response['location'] === $settingsPath . '&result=invalid', '不正なURLは、保存できなかったことを示して設定画面に戻る。');
    $page = $open($response['location']);
    $check(str_starts_with((string) $text($page, '.wrap > .notice-error'), 'URLを保存できませんでした。Googleカレンダーの「iCal形式の非公開URL」か「iCal形式の公開URL」を'), '不正なURLでは、保存できなかったと案内する。');
    $check($connection($page) === ['status' => '登録状況：公開URLを登録済み', 'url' => $publicUrl], '不正なURLは接続を変えず、入力欄に保存済みのURLを出す。');

    $response = $submit('museum_calendar_save', ['url' => $privateUrl]);
    $page = $open($response['location']);
    $check($success($page) && $connection($page) === ['status' => '登録状況：非公開URLを登録済み', 'url' => $privateUrl], '非公開URLを保存すると、登録状況と入力欄に非公開URLを出す。');
    $check($fetchedLine($page) && $page->querySelector('#wpbody-content p[role="alert"]') === null, '非公開URLを保存すると、すぐに取得し、失敗を出さない。');
    // 表示されたURLのまま送ると、接続を変えずに取得し直す。
    $response = $submit('museum_calendar_save');
    $page = $open($response['location']);
    $check($success($page) && $connection($page) === ['status' => '登録状況：非公開URLを登録済み', 'url' => $privateUrl], '入力欄のまま保存しても、非公開URLの接続を保つ。');
    $response = $submit('museum_calendar_refresh');
    $check($response['status'] === 302 && $response['location'] === $settingsPath, '「今すぐ更新」は設定画面に戻る。');
    $page = $open($response['location']);
    $check($fetchedLine($page) && str_contains($page->saveHtml(), '<h2>種類が未定義の予定名</h2>'), '「今すぐ更新」の後の設定画面は、最終取得と種類が未定義の予定名を出す。');

    $response = $submit('museum_calendar_save', ['url' => '']);
    $page = $open($response['location']);
    $check($success($page) && $connection($page) === ['status' => '登録状況：未登録', 'url' => ''], '入力欄を空にして保存すると、未登録と表示し、入力欄を空にする。');
    $check(str_contains($page->saveHtml(), '<p>まだ取得していません。</p>') && !str_contains($page->saveHtml(), '今すぐ更新'), '接続を解除すると、取得済みの予定を消し、「今すぐ更新」を出さない。');

    $response = $submit('museum_calendar_save', ['url' => $publicUrl]);
    $check($connection($open($response['location']))['status'] === '登録状況：公開URLを登録済み', '解除の後に公開URLを登録し直せる。');

    // 予定の種類の表。
    $field = static fn (int $row, string $column): string => "kinds[{$row}][{$column}]";
    $rowValue = static fn (\Dom\HTMLDocument $page, int $row, string $label): ?string => $value($page, 'input[aria-label="' . ($row + 1) . '行目の' . $label . '"]');
    $column = static fn (\Dom\HTMLDocument $page, string $key): array => array_map(
        static fn ($input): string => (string) $input->getAttribute('value'),
        iterator_to_array($page->querySelectorAll('input[name$="[' . $key . ']"]')),
    );
    $kindsSaved = $settingsPath . '&result=kinds_saved#museum-calendar-kinds';
    // 通知は表の見出しのすぐ後に置き、inline を付けてWordPressにページの先頭へ移させない。転送先が見出しなので、通知は画面内に見える。
    $kindsNotice = static fn (\Dom\HTMLDocument $page, string $type): ?string => $text($page, "#museum-calendar-kinds + .notice.notice-{$type}.inline");

    $response = $submit('museum_calendar_save_kinds', ['reset' => '1']);
    $check($response['location'] === $kindsSaved, '「既定の表に戻す」で保存すると、表の見出しに戻る。');
    $page = $open($response['location']);
    $check($kindsNotice($page, 'success') === '予定の種類を保存しました。' && $text($page, '#museum-calendar-kinds') === '予定の種類と英語での表示', '種類の表を保存すると、表の見出しの下に保存したと出す。');
    $check(count($column($page, 'title')) === 11 && $rowValue($page, 8, 'タイトル') === '', '既定の表は8行と追加用の空欄3行。');

    $response = $submit('museum_calendar_save_kinds', [$field(8, 'title') => 'ワークショップ', $field(8, 'kind') => 'workshop', $field(8, 'english') => 'Workshop']);
    $check($response['location'] === $kindsSaved, '行を足して保存できる。');
    $page = $open($response['location']);
    $check(count($column($page, 'title')) === 12 && [$rowValue($page, 8, 'タイトル'), $rowValue($page, 8, '種類'), $rowValue($page, 8, '英語での表示')] === ['ワークショップ', 'workshop', 'Workshop'], '足した行を表に出し、その後に空欄3行を置く。');

    $forged = $request('/wp-admin/admin-post.php', ['action' => 'museum_calendar_save_kinds', 'reset' => '1']);
    $check($forged['status'] === 403 && count($column($open(), 'title')) === 12, '予定の種類の保存は nonce のない送信を 403 で拒否し、表を変えない。');

    // 色の選択は画面のスクリプトが文字の入力欄にコピーする。送るのは文字の入力欄の値。
    $response = $submit('museum_calendar_save_kinds', [$field(3, 'color') => '#1f3a93', $field(0, 'color') => '', $field(9, 'title') => '説明付きの催し', $field(9, 'kind') => 'event', $field(9, 'color') => ' #2F6F4F ']);
    $page = $open($response['location']);
    $check($kindsNotice($page, 'success') === '予定の種類を保存しました。', '色を変えた表を保存できる。');
    $check($rowValue($page, 3, '色') === '#1f3a93' && $rowValue($page, 3, '色を選ぶ') === '#1f3a93' && !$page->querySelector('input[aria-label="4行目の色を選ぶ"]')->hasAttribute('data-empty'), '保存した色を、文字の入力欄と色の選択の両方に出す。');
    $check($rowValue($page, 9, '色') === '#2f6f4f', '大文字と前後の空白のある色は、小文字にして保存する。');
    $check($rowValue($page, 0, '色') === '' && $rowValue($page, 0, '色を選ぶ') === '#ffffff' && $page->querySelector('input[aria-label="1行目の色を選ぶ"]')->hasAttribute('data-empty'), '色を消した行は、文字の入力欄を空にし、色の選択を白の空の印にする。');

    // 保存した表は公開ページの予定に届く。
    wp_cache_flush();
    $month = $parse(do_shortcode('[museum_calendar month="2026-11"]'));
    $style = static fn (\Dom\HTMLDocument $page, string $selector): ?string => $page->querySelector($selector)?->getAttribute('style');
    $check($style($month, 'li[data-title="ガイドツアー開催日"]') === '--museum-calendar-kind-color: #1f3a93', '色を変えた行の予定は、その色を付ける。');
    $check($style($month, 'li[data-title="説明付きの催し"]') === '--museum-calendar-kind-color: #2f6f4f' && $month->querySelector('li[data-title="説明付きの催し"]')->getAttribute('data-kind') === 'event', '足した行の予定は、その種類と色を付ける。');
    $check($month->querySelector('li[data-title="日時変更ガイド"]')->getAttribute('data-kind') === 'other' && $style($month, 'li[data-title="日時変更ガイド"]') === null, '表にない予定には色を付けない。');
    $_GET['museum_fixture_today'] = 'open';
    try {
        $today = $parse(do_shortcode('[museum_calendar_today]'));
    } finally {
        unset($_GET['museum_fixture_today']);
    }
    $check($today->querySelector('.museum-calendar-today__status')?->getAttribute('data-kind') === 'open' && $style($today, '.museum-calendar-today__status') === null, '色を消した行の開館状況には色を付けない。');

    $response = $submit('museum_calendar_save_kinds', [$field(3, 'color') => 'red']);
    $check($response['location'] === $settingsPath . '&result=kinds_invalid_color#museum-calendar-kinds', '不正な色は、その理由を示して表の見出しに戻る。');
    $page = $open($response['location']);
    $check(str_starts_with((string) $kindsNotice($page, 'error'), '予定の種類を保存できませんでした。色は') && $rowValue($page, 3, '色') === '#1f3a93', '不正な色では保存できなかったと出し、保存済みの色を保つ。');

    $response = $submit('museum_calendar_save_kinds', [$field(8, 'kind') => 'other']);
    $page = $open($response['location']);
    $check(str_starts_with((string) $kindsNotice($page, 'error'), '予定の種類を保存できませんでした。種類は英小文字') && $rowValue($page, 8, '種類') === 'workshop', '種類 other は表の見出しの下で拒否し、保存済みの種類を保つ。');

    $response = $submit('museum_calendar_save_kinds', ['reset' => '1']);
    $page = $open($response['location']);
    $check($kindsNotice($page, 'success') === '予定の種類を保存しました。' && count($column($page, 'title')) === 11, '「既定の表に戻す」で既定の表に戻る。');
    $check($column($page, 'title') === ['開館日', '休館日', 'お茶室営業日', 'ガイドツアー開催日', '結婚式', '夜間特別開館', 'コンサート', 'イベント', '', '', ''], '戻した表のタイトルは既定の行と空欄3行。');
    $check($column($page, 'kind') === ['open', 'closed', 'tea', 'tour', 'wedding', 'evening', 'concert', 'event', '', '', ''], '戻した表の種類は既定の行と空欄3行。');
    $check($column($page, 'color') === ['#ffebee', '#f5f5f5', '#e8f5e9', '#e3f2fd', '#fff0fc', '#fff9f4', '#f5f5f5', '#f5f5f5', '', '', ''], '戻した表の色は既定の行と空欄3行。');
} catch (Throwable $error) {
    throw $check->interrupted($error);
} finally {
    $sessions->destroy($token);
    wp_cache_flush();
    FeedRepository::clear();
    foreach ($saved as $name => $previous) {
        if ($previous === null) {
            delete_option($name);
        } else {
            update_option($name, $previous, false);
        }
    }
}
$check->finish('設定画面の入口の統合テスト');
