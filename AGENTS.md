# このリポジトリでの作業

GoogleカレンダーのiCal形式のURL（通常は組織内で共有した非公開カレンダーの「iCal形式の非公開URL」）から予定を読み、月間カレンダーと本日の予定を表示するWordPressプラグイン。
本体は `plugins/museum-calendar`、名前空間は `MuseumCalendar\`。

## 守ること

カレンダー:

- 受け付けるのはGoogleカレンダーの「iCal形式の非公開URL」と「iCal形式の公開URL」だけ。
- カレンダーはサイトで広く公開する情報なので、URL、カレンダーID、非公開URLのトークン（`private-` の後）を秘密として扱わない。
  設定画面は保存したURLを入力欄に表示する。
  ログに出てもよい。
  テストで使うのは作った値だけ。
- APIキー、本番DB、ユーザー情報をGitに含めない。
  上位フォルダーの資料は対象外。
- サンプル予定を本番の開館情報として表示しない。

実装:

- ICS解析はsabre/vobjectを使う。
  繰り返しやタイムゾーンの処理を独自実装しない。
- 日付判定はAsia/Tokyoを明示し、PHPやホストOSのデフォルトに依存しない。
- 対応するWordPress、PHP、MariaDBは本番環境の現行バージョン以上。
  古いバージョンへの互換コードを足さない。
  下限を変えるときは、プラグインヘッダー、2つの `composer.json`（`require` と `platform`）、両方の `composer.lock`、README、仕様をそろえる。
- WordPress本体、node_modules、vendorを直接改変しない。
- DB更新を追加するときは、既存データからの更新テストと復旧手順を追加する。

環境:

- 開発とテストはLinux上のDockerが前提。
  WordPressとDBはwp-env、構文チェック、Composer、PHPUnitは `scripts/php/Dockerfile` のPHPのCLIコンテナで動かす。
  PHP、Composer、WP-CLI、DBはホストに導入せず、`scripts/tasks.mjs` 経由でコンテナ内で実行する。
- 開発環境（8888）もテストも外部に接続しない。
- `setup` と `seed` の再実行で既存のページとDBを削除しない。
- 外部へのデプロイや本番の変更は、ローカル検証とは別の作業として扱う。

配布ZIP:

- テストや開発環境を含めない。
- プラグインの実行用vendor（`plugins/museum-calendar/vendor`）は含める。
  ルートの開発用vendorは含めない。

進め方:

- コード変更後は変更に応じたテスト、完成前には `npm run check` を実行する。
- 動作の基準は `docs/specification.md`。
  動作を変えたら仕様とREADMEを合わせて直す。
- READMEは、プラグインを導入してデザインを合わせる人（サイト管理者、Webデザイナー）向けの最低限の手順だけにする。
  開発者向けの内容は `docs/development.md`、運用とデプロイは `docs/operations.md` に書く。
- 文書、画面のメッセージ、開発用スクリプトのメッセージ、テストのチェックメッセージ（PHPUnitとPlaywrightのアサーション、データプロバイダーのケース名、統合テストの `$check`、デプロイスクリプトの `ok:` の行）、コード内のコメント、コミットメッセージは日本語。
  識別子、テスト名、画面に出さない例外のメッセージ（`invalid_feed` などのコードを含む）は英語のまま。

## コマンド

全コマンドの表は `docs/development.md` にある。

| コマンド | 内容 |
| --- | --- |
| `npm run setup` | 開発環境を起動し、依存を導入して確認ページを作る |
| `npm run stop` | 開発環境とテスト環境のコンテナを停止（DBのボリュームは残る） |
| `npm run check` | `check:php` に続けて `check:wp` を実行する |
| `npm run check:php` | wp-envを起動せず、PHPのCLIコンテナで構文チェック、`composer validate --strict`×2、PHPStan、PHPUnit。構文チェックは `scripts/lint.php` の `php -l`。PHPStanは `plugins/museum-calendar/src` の型をレベル9でチェックする（設定は `phpstan.neon.dist`）。スタイルのチェックはない |
| `npm run check:phpstan` | PHPStanだけを実行する。`--` の後の引数はPHPStanに渡る |
| `npm run check:wp` | テスト環境（8889）で統合とPlaywright |
| `npm run test:unit` | PHPUnit（`tests/unit`）。wp-envを起動せず、WordPressを読み込まない。`--` の後の引数はPHPUnitに渡る |
| `npm run test:integration` | `wp eval-file` で `tests/integration/plugin.php`、`ics.php`、`admin.php` を実行。1つが失敗しても残りを実行する |
| `npm run test:e2e` | Playwright。1プロジェクト（Desktop Chrome）、workers 1。設定を保存しない |
| `npm run wp -- <args>` | 開発環境でWP-CLI |
| `npm run check:audit` | 実行用の依存の `composer audit`。Packagistに接続するので `check` には含めず、CIが別に実行する |
| `npm run package` | `dist/` に配布ZIP。バージョンはプラグインヘッダーから読む。ZIPの中身（実行用の依存、開発用のファイルの混入）もチェックする |
| `npm run calendar:copy -- '<URL>'` | 開発環境が読むカレンダーのコピーを更新。ホストのNode.jsだけで動く |

テストを1件だけ流すときは次を使う。
Playwrightは、テスト環境を起動した後（`npm run test:e2e` を一度実行するなど）に使う。

```sh
npm run test:unit -- --filter MonthTest
npx playwright test -g '<テスト名>'
```

- `.wp-env.test.json` は `tasks.mjs` が `.wp-env.json` から毎回生成する。
  直接編集しない。
- ポート8888と8889は固定。
  別のwp-envプロジェクトが同じポートを使っていると起動に失敗する。

## 構成

表示までのデータの流れ:

1. `Admin\Settings` が、`Ics\GoogleCalendar::fromUrl()` で検証して正規化したURL（`url`）をオプション `museum_calendar_url`（`Settings::OPTION`、autoloadしない）に保存する。
   URLの形と、公開か非公開かの別（`isPrivate()`）はこのクラスだけが決める。
   このURLが取得先で、設定画面の入力欄にも出す。
   設定画面の保存は `Settings::saveAndRefresh()` で、`save()` に続けて「今すぐ更新」と同じ取得を行う。
   同じURLの保存では予定を捨てない。
   入力欄を空にして保存すると接続を解除し、オプションと取得済みの予定を削除する。
2. `Ics\FeedRepository` がICSを取得してオプション `museum_calendar_feed` にキャッシュする。
   状態の `hash` は正規化したURLのSHA-256で、接続中のURLと違えば保存した予定を使わない。
   取得は `refresh()`（WP-Cron、「今すぐ更新」、接続の保存）だけで、`$force` のないWP-Cronは前回の取得から15分間隔、同時の取得はロックで防ぐ。
   表示と設定画面は `load()` で保存済みの予定を読むだけで、予定がなくても取得しない（`FeedUnavailable`）。
   失敗時は最後に成功した古いデータを期限なく返す（`stale` は直近の取得が失敗したこと）。
   保存前に `Ics\Parser::forMonth()` で当月を展開して検証し、壊れたデータで正常なキャッシュを上書きしない。
   失敗の原因は `Ics\FeedException`（コードは `Ics\FeedError`）のときだけ、状態の `code` に保存し、設定画面が説明とともに出す。
   `Parser` と `FeedRepository` は素の `RuntimeException` でなく、この例外を投げる。
3. `Ics\Source`（`Calendar\EventSource` の実装）が `Parser::forMonths()` で月ごとに展開する。
   展開結果は保存せず、1リクエストの中だけ `Source` の static（`$expanded`）が本文と月ごとの結果を持ち、ショートコードごとの `Source` で共有する。
   本文が変われば捨てる。
   統合テストは、展開の回数をこの static を `ReflectionProperty` で読み書きして確かめる。
   設定画面の「種類が未定義の予定名」は `Source::forMonths()` で12か月を1回で展開し、保存しない。
   `Parser::description()` が説明欄をプレーンテキストにし、URLだけの最初の行を `url` として取り出す。
4. `Calendar\EventList::forDisplay()` が `classify()` でタイトルから `kind` と `color` を付け、`closed` のある日の `open` を除く。
   本日の開館状況（`$status`）は `EventList::status()`。
5. `Frontend\Renderer` が `templates/month.php` と `today.php` を描画する。
   テーマの `museum-calendar/*.php` があればそちらを使う（`locate_template`）。
6. `Frontend\Language` が日本語と英語の文言、月名、曜日名、日付の書式を持つ。
   サイトのロケールと一般設定の日付形式は読まない（週の始まりの `start_of_week` だけは読む）。
   予定のタイトルから種類（`kind`）と英語を決める表は `Calendar\KindTable`。
   管理画面で編集でき、保存した表は `Settings::kinds()` がオプション `museum_calendar_kinds` から読む（ないか読めなければ `KindTable::DEFAULTS`）。
   表は `museum-calendar.php` が `Renderer` に渡し、`EventList::forDisplay()`/`classify()` と `Language::event()` に引数で届く。
   既定の行を変えるときは `DEFAULTS`。
   `Language::event()` が付けるのは `label` と `label_lang` だけ。

予定の形は全段階で共通で、日付（`YYYY-MM-DD`）をキーにした配列の中に `title`、`time`、`all_day`、`start`、`end`、`description`、`url` を持つ。
`kind` と `color`（表の行の背景色、なければ空文字）は4で、`label` と `label_lang` は6で加わる。
段階ごとの形はPHPStanの型として1か所ずつ定義し（`@phpstan-type`）、使う側は `@phpstan-import-type` で読む。
`Calendar\EventSource` の `Event` と `Days`、`Calendar\EventList` の `ClassifiedEvent` と `Status`、`Frontend\Language` の `LabeledEvent`、`Frontend\Renderer` のテンプレートに渡す値（`MonthVariables`、`TodayVariables`）。
取得状況は `Ics\FeedRepository` の `FeedState`、種類の表の行は `Calendar\KindTable` の `Row`。
キーを足すときは、足す段階とそれより後の段階の型、仕様の「テンプレートの差し替え」をそろえる。
PHPStanは配列の形に書いていないキーを許すので、後の段階の型に書き忘れてもチェックは通る。

`plugins/museum-calendar/samples/*.css` は、利用者が追加CSSにコピーして使うデザインのサンプルで、プラグインは読み込まない。
既定のテンプレートのマークアップ、`assets/calendar.css`、CSS変数、予定の種類を変えたら、サンプルも合わせる。
`default.css` の値と `calendar.css` の既定値の一致は `SampleStylesTest` がチェックする。

ショートコードの登録、Cronの設定、エラー時の案内文の出し分けは `museum-calendar.php` にまとまっている。
ショートコードが案内に切り替えた例外と、`FeedRepository::fetch()` が汎用の失敗に変えた例外は `Ics\FeedException::report()` に渡す。
`report()` は、`FeedException` 以外の例外のクラス名とメッセージを、`WP_DEBUG` のときだけログに残す。
プラグインの削除時は `uninstall.php` が全オプションとCronの予定を消す。
プラグインを読み込まずに動くので、オプション名は定数でなく文字列で書く。
オプションを足したら `uninstall.php` にも足す（統合テストが `Settings` と `FeedRepository` の定数をオプションとして突き合わせる）。
訪問者が `?museum_month=` で開ける月は翌々月まで（`Calendar\Month::lastNavigable()`）。
ショートコードの `month` 属性はこの制限を受けない。
カレンダー未設定なら、ショートコードは接続が設定されていないことだけを表示する。

## 開発環境の仕組み

- Googleへの取得を差し替えるのは `dev/calendar-stub` プラグインだけで、開発環境とテスト環境の両方に入る。
  `pre_http_request` で `https://calendar.google.com/calendar/ical/` への取得を、カレンダーにかかわらず、定数 `MUSEUM_CALENDAR_STUB_ICS` が指すリポジトリ内のICSで返す。
  開発環境は `.wp-env.json` で `dev/calendar-copy/calendar.ics`、テスト環境は `tasks.mjs` が `tests/fixtures/museum.ics` を指定する。
- 開発環境は、ステージングのサンプルカレンダーのコピー（`dev/calendar-copy/calendar.ics`）を読む。
  `seed` はカレンダーが未登録のときだけ仮のカレンダー `museum-dev-copy@group.calendar.google.com` を（公開カレンダーとして）登録する。
- コピーは公開リポジトリに入る。
  `npm run calendar:copy` は非公開URLも公開URLも受け付けるが、コピーするのは公開してよい内容のカレンダーだけ。
  カレンダーIDと非公開URLのトークンがコピーに含まれていれば書き込まない。
- Git対象外の `.wp-env.override.json` があると、開発環境は `.local/site/` にある実サイトのテーマのコピーを使う（`npm run site`）。
  このテーマは `museum-calendar/*.php` でテンプレートを差し替えるので、8888の表示はプラグインの既定のテンプレートと異なることがある。
  テスト環境はこの指定を読まない。

## テスト環境の仕組み

- テスト環境は `tests/fixtures/museum.ics` を読む。
  `tasks.mjs` は定数 `MUSEUM_CALENDAR_TEST_FIXTURES` も設定し、`dev/calendar-stub` のテスト用の動作（`?museum_fixture_today=`）を有効にする。
  `seed` はカレンダー `museum-fixture@group.calendar.google.com` を公開カレンダーとして登録し、予定の種類の表（`museum_calendar_kinds`）を消して既定の表に戻す。
- Playwrightは設定を保存しない。
  月間と本日の表示、月送りの上限、設定画面の幅と色の選択の同期だけを確かめる。
  画面の幅と溢れは、テストの中でビューポートをDesktop ChromeとPixel 7の幅に切り替えて確かめる。
  種類の色からCSSが決める色は、保存せずに `style` 属性を書き換えて確かめる。
- 接続の保存と解除、「今すぐ更新」、予定の種類の表、CSRFの拒否は `tests/integration/admin.php` が確かめる。
  cliコンテナから同じ環境のWordPress（ホスト名 `wordpress`）へ、管理者のログインのクッキーを付けてHTTPで設定画面を開き、画面のフォームの値（nonceを含む）を `admin-post.php` に送る。
- テーマは `tests/support/override-theme`。
  テンプレート差し替えの確認に使う。
- `dev/calendar-stub` はテスト環境で `?museum_fixture_today=open|closed|none` のとき、そのリクエストだけ保存済みの予定（`option_museum_calendar_feed` フィルター）を本日の予定だけのICSに差し替える。
  取得し直さず、取得状況のオプションも書き換えない。
  Playwrightは日付を選べないため、`seed` がテスト環境だけに作る `calendar-today` ページと組み合わせて開館状況を確認する。
- PHPのCLIコンテナは `tasks.mjs` が `scripts/php/Dockerfile` から `museum-calendar-php` としてビルドし、ホストのuid/gidでリポジトリをマウントして動かす。
  外部に接続するのは `composer install` と `composer audit` だけで、構文チェック、`composer validate`、PHPUnitは `--network none`。
  Composerのホームは `.cache/composer`。
- `composer install` を実行するのはCLIコンテナの `installDependencies()` だけ（ルートは開発用、プラグインは `--no-dev`）。
  `composer.json` と `composer.lock` のハッシュを `.cache/composer-installed/` に記録し、同じで `vendor/autoload.php` があれば省く。
  wp-envはこのvendorをマウントして読む。
  入れ直すときは記録を消す。
- 単体テストの `tests/bootstrap.php` はプラグインのvendorを読むだけで、WordPressの関数は使えない。
  `apply_filters` やオプションを通る動作は統合テストに書く。
- 統合テストはPHPUnitではない。
  `$check(条件, メッセージ)` を並べたスクリプトで、`$check` は `tests/integration/checks.php` が作る。
  失敗しても止まらずに先へ進み、最後に失敗の件数と各メッセージ（行番号付き）を出して非零で終わる。
  `$check` 以外の例外で止まったときは、それまでの失敗を出してから例外を投げ直す。
  どれもオプションを退避して終了時に復元する。
  `plugin.php` と `ics.php` は `pre_http_request` を自前でモックする。
  `admin.php` の取得は別のプロセス（画面のリクエスト）で動くので、`dev/calendar-stub` が返す。

## バージョンとデプロイ

- バージョンを書くのはプラグインヘッダーの `Version` だけ。
  定数 `MUSEUM_CALENDAR_VERSION` は、`museum-calendar.php` がヘッダーを読んで定義する。
  上げるときは `CHANGELOG.md` にそのバージョンの節も書く。
  番号の規則とリリースの手順は `docs/development.md` の「バージョン番号」。
- mainへのpushで「Calendar checks」が通ると、GitHub Actionsがプラグインをステージングに自動でデプロイする。
  mainへのpushはステージングの変更を伴う。
- ステージングへのデプロイが通ると、同じワークフローが `v<Version>` のタグを探す。
  なければ、そのコミットにタグを付け、デプロイしたZIPをGitHub Releasesに公開する。
  タグは手で付けない。
  mainで `Version` を上げるpushは、リリースの公開を伴う。
  リリースノートは `CHANGELOG.md` のそのバージョンの節（`scripts/release-notes.mjs`）。
  本番への自動デプロイはない。
- デプロイ、予定の登録、復旧の手順は `docs/operations.md`。
