<?php
declare(strict_types=1);

namespace MuseumCalendar\Ics;

use RuntimeException;
use Throwable;

/** 予定のデータか取得の状態による失敗。sabre/vobject やPHPの例外はこの型にならないので、メッセージが同じでも既知のコードとして扱わない。 */
final class FeedException extends RuntimeException
{
    public function __construct(public readonly FeedError $error)
    {
        parent::__construct($error->value);
    }

    /**
     * 案内や汎用の失敗に変えた例外のうち、不具合だけを $debug のときログに残す。
     *
     * 予定のデータと取得の失敗（この型）は残さない。原因は管理画面の取得状況に出る。
     * ほかの例外は不具合なので、原因が分かるようにクラス名とメッセージを残す。
     *
     * @param '表示'|'取得' $doing 失敗した処理。
     */
    public static function report(Throwable $error, string $doing, bool $debug = WP_DEBUG): void
    {
        if ($debug && !$error instanceof self) {
            error_log("Museum Calendar: 予定を{$doing}できない予期しない例外 " . $error::class . ': ' . $error->getMessage());
        }
    }
}
