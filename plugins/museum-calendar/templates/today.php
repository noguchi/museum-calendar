<?php
/**
 * 本日の予定のテンプレート。テーマに museum-calendar/today.php を置くと、このファイルの代わりに使う。
 * 外側の section 要素と案内（前回取得した予定を表示している旨など）はプラグインが出力するので、ここには書かない。
 * 日付と曜日名はショートコードの言語（既定は日本語、lang="en" では英語）で、サイトの言語と一般設定の日付形式には従わない。
 *
 * @var \DateTimeImmutable $today 今日。Asia/Tokyo
 * @var string $date 表示用の今日。日本語は 2026年11月29日、英語は Sun, Nov 29
 * @var string $weekday 曜日の略称（日、Sun など）。このテンプレートは出力しない。テーマのテンプレートで使うために渡している
 * @var array{kind: string, color: string, label: string, label_lang: string, hours: string}|null $status
 *      本日の開館状況。最初の closed の予定、なければ最初の open の予定から作る。どちらもなければ null。
 *      kind: 'open' か 'closed'。
 *      color: その予定の色（#rrggbb）。なければ ''。このテンプレートは --museum-calendar-kind-color に入れる。
 *      label: 表示する文言。label_lang: 英語のページで label が日本語のとき 'ja'、それ以外は ''。
 *      hours: 時刻付きの open の予定ならその時刻、それ以外は ''。
 * @var string $lang ショートコードの言語。'ja' か 'en'
 * @var array{empty: string} $text その言語でのプラグイン自身の文言。エスケープしていない
 */
if (!defined('ABSPATH')) {
    exit;
}
?>
<p class="museum-calendar-today__date"><time datetime="<?php echo esc_attr($today->format('Y-m-d')); ?>"><?php echo esc_html($date); ?></time></p>
<?php if ($status !== null) : ?>
<p class="museum-calendar-today__status" data-kind="<?php echo esc_attr($status['kind']); ?>"<?php if ($status['color'] !== '') : ?> style="--museum-calendar-kind-color: <?php echo esc_attr($status['color']); ?>"<?php endif; ?>><strong<?php if ($status['label_lang'] !== '') : ?> lang="<?php echo esc_attr($status['label_lang']); ?>"<?php endif; ?>><?php echo esc_html($status['label']); ?></strong><?php if ($status['hours'] !== '') : ?><span><?php echo esc_html($status['hours']); ?></span><?php endif; ?></p>
<?php else : ?>
<p class="museum-calendar-today__empty"><?php echo esc_html($text['empty']); ?></p>
<?php endif; ?>
