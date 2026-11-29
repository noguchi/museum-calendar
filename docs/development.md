# 開発ガイド

## 起動

Linux上でDocker EngineとComposeプラグイン（sudoなしで利用可）、Node.js 22.13.0以上（26推奨）、npmを使います。
配布には `zip` と `unzip` も必要です。
WordPress、WP-CLI、MariaDBはwp-envのコンテナ内で、構文チェック、Composer、PHPUnitは `scripts/php/Dockerfile` のPHPのCLIコンテナで動かします。
ホストにPHPとComposerは入れません。

```sh
npm ci
npm run setup
npx playwright install chromium
npm run check
```

[確認ページ](http://localhost:8888/?pagename=calendar-demo)と[設定画面](http://localhost:8888/wp-admin/options-general.php?page=museum-calendar)は開発用の8888番、テストは8889番です。
開発用ログインは `admin` / `password`。
WordPressとDBのポートがホストの全インターフェースで公開されるため、信頼できるネットワークで起動してください。

開発環境は `dev/calendar-copy/calendar.ics`、テストは `tests/fixtures/museum.ics` を読みます。
どちらの環境でも `dev/calendar-stub` プラグインがGoogleカレンダーへの取得をこのファイルで返すので、Googleに接続しません。
開発環境のコピーを更新する場合は、公開リポジトリに載せられるカレンダーだけを使ってください。

## 開発コマンド

| コマンド | 用途 |
| --- | --- |
| `npm run setup` | 初期構築。再実行時も既存のページと接続を維持 |
| `npm run seed` | 確認ページの作成。再実行時も既存のページと接続を維持 |
| `npm run dev` | 開発環境の再開 |
| `npm run stop` | 開発環境とテスト環境の停止。DBは保持 |
| `npm run wp -- <引数>` | 開発環境でWP-CLIを実行 |
| `npm run check` | `check:php` と `check:wp` を順に実行 |
| `npm run check:php` | wp-envなしでPHP構文、Composer設定、PHPStanのチェックと単体テストを実行 |
| `npm run check:wp` | テスト環境で統合テストとブラウザーテストを実行 |
| `npm run check:phpstan` | PHPStanだけを実行（wp-envなし） |
| `npm run test:unit` | PHPUnitだけを実行（wp-envなし） |
| `npm run test:integration` | WordPressの統合テストだけを実行。設定の保存はここで確かめる |
| `npm run test:e2e` | Playwrightだけを実行。設定を保存しない |
| `npm run package` | 実行用vendorを含む配布ZIPを `dist/` に作成してチェック |
| `npm run check:audit` | 実行用PHP依存の脆弱性を確認（外部接続） |
| `npm run check:updates` | WordPressの最新バージョンを確認（外部接続） |
| `npm run calendar:copy -- '<URL>'` | 開発用カレンダーのコピーを更新 |
| `npm run site` | 開発環境で実サイトのトップページを再現 |
| `npm run site:package` | テーマのコピーとページ設定をZIP化 |
| `npm run site:deploy` | ステージングのテーマを上書き |

## wp-envなしのチェック

`npm run test:unit` と `npm run check:php` はwp-envを起動しません。
WordPressとMariaDBが止まっていても動き、Dockerだけを使います。
初回は `scripts/php/Dockerfile` からイメージ `museum-calendar-php` をビルドします。
2回目以降はDockerのキャッシュで済みます。

```sh
npm run test:unit
npm run test:unit -- --filter MonthTest
npm run check:phpstan
npm run check:php
```

依存は、ルート（開発用）と `plugins/museum-calendar/`（`--no-dev` の実行用）にCLIコンテナのComposerで入れます。
`composer.json` と `composer.lock` が前回の install から変わっておらず、`vendor/autoload.php` があれば省きます。
記録は `.cache/composer-installed/` にあり、消すと次の実行で入れ直します。
構文チェック、`composer validate`、PHPStan、PHPUnitはネットワークを切ったコンテナで実行します。

### PHPStan

`plugins/museum-calendar/src` をレベル9でチェックします。
設定はルートの `phpstan.neon.dist`、解析の結果のキャッシュは `.cache/phpstan/` です。
WordPressの関数と定数は `szepeviktor/phpstan-wordpress`（`php-stubs/wordpress-stubs`）で、`MUSEUM_CALENDAR_VERSION` は `museum-calendar.php` を読んで解決します。
テンプレート（`templates/`）と `museum-calendar.php` はチェックしません。
コーディングスタイルのチェックと、strict-rules などの追加のルールはありません。

予定の配列の段階ごとの形は、`@phpstan-type` で定義した型でチェックします（[AGENTS.md](../AGENTS.md) の「構成」）。
キーの打ち間違い、後の段階で足すキーの足し忘れ、存在しないキーの読み出しはPHPStanが止めます。
形に書いていないキーが余分にあっても止まりません。

レベル10（暗黙の `mixed` も禁じる）にしないのは、sabre/vobject のコンポーネントとプロパティが型のない配列と動的なプロパティで返るためです。
`Parser` の展開の処理で、`DTSTART` などを読むたびに型アサーションが要ります。
sabre/vobject の `Component` は動的なプロパティを持つクラスとして設定しています（`universalObjectCratesClasses`）。

エラーはベースラインや広い `ignoreErrors` で消さず、型を付けるか、外から来る値（`get_option()` など）の形を確かめて直します。
`@phpstan-ignore` は `Renderer::template()` の2か所だけで、テンプレートから見える変数を増やさないために引数を宣言しない関数を使うためです。
インラインの `@var` による型アサーションは、sabre/vobject の `select()` と `RECURRENCE-ID` の戻り値（`Parser`）の2か所で、理由をコメントに書いています。

## 実サイトのトップページ

Git対象外の `.local/site/theme/otani-museum2026/` にテーマのコピーを置き、`.wp-env.override.json` の `themes` に `./.local/site/theme/otani-museum2026` を指定します。
`npm run site` でテーマを有効化し、[日本語](http://localhost:8888/)と[英語](http://localhost:8888/en/)の表示を確認します。
テスト環境はこのテーマを使いません。

テーマのコピーを扱うスクリプト（`npm run site`、`site:package`、`site:deploy`）は、このリポジトリに置きます。
テーマは `museum-calendar/*.php` でプラグインのテンプレートを差し替えていて、プラグインがテンプレートに渡す変数を変えると表示が崩れます。
プラグインの変更とテーマの差し替えを同じ開発環境で突き合わせ、同じ組み合わせをステージングで確かめるために、プラグインのデプロイ（`deploy-staging.mjs`）の隣に置いています。
テーマ自体はGit対象外で、`npm run check` とCIはこれらのスクリプトを実行しません。
テーマのデプロイはmainへのpushでは動かず、手で実行します（[運用](operations.md)）。

## 更新と配布

- ローカルのWordPressとPHPの更新は、変更用ブランチで `.wp-env.json` の `core` または `phpVersion` を変更し、`npm run setup` と `npm run check` で検証します。
  開発DBの更新が必要なら `npm run wp -- core update-db` を実行します。
  本番を更新する前に旧バージョンのDBの複製で移行を検証してください。
- PHP依存はCLIコンテナのComposerで更新し、対応するlockファイルも含めます。
  ルートのComposerは開発用、`plugins/museum-calendar/` のComposerは配布用です。
  イメージは `npm run test:unit` などで一度ビルドしておきます。

  ```sh
  docker run --rm --user "$(id -u):$(id -g)" -v "$PWD:/repo" -w /repo/plugins/museum-calendar \
    -e COMPOSER_HOME=/repo/.cache/composer museum-calendar-php composer update <パッケージ>
  ```

- PHPのCLIコンテナのバージョンは `scripts/php/Dockerfile` で固定し、Renovateが更新を出します。
  本番の下限（PHP 8.5.12）より古いバージョンにしないでください。
- CIはPRとpushで、wp-envなしの `check:php` を先に実行します。
  通ると、別のジョブで `check:wp`、`check:audit`、`package` を実行します。
  mainへのpushで検証が通ると[ステージングへデプロイ](operations.md#ステージングへのデプロイ)します。
  デプロイが通り、プラグインのVersionのタグ（`v<Version>`）がまだなければ、タグを付けて配布ZIPをGitHub Releasesに公開します。
  本番は手動で切り替えます。

## バージョン番号

バージョンは `メジャー.マイナー.パッチ` で、番号はプラグインを導入しているサイトへの約束で決めます。
約束しているのは、ショートコードと属性、テンプレートに渡す変数（[仕様](specification.md)の「テンプレートの差し替え」）、CSSのクラスと変数、フック、保存するオプションの形、対応するWordPress、PHP、MariaDBの下限です。

- メジャー: テーマや設定の手直しが要る変更。
  ショートコードや属性の削除、テンプレートの変数やCSSのクラスの削除と改名、下限の引き上げ、移行の要るオプションの変更。
- マイナー: 機能の追加と、管理画面を含む見える動作の変更。
  約束の追加（変数、フック、属性を足す）。
- パッチ: 約束と見える動作を変えない修正。

リリースの手順は次のとおりです。

1. ルートの `CHANGELOG.md` に、そのバージョンの節を書く。
   読み手はサイト管理者とWebデザイナーで、節は「変わること」と、あれば「更新時にやること」。
   この節がGitHub Releasesのリリースノートになる。
   `node scripts/release-notes.mjs <バージョン>` で取り出した内容を確かめられる。
2. プラグインヘッダーの `Version` を上げる。
   定数 `MUSEUM_CALENDAR_VERSION` はヘッダーを読んで決まるので、書き換える場所はここだけ。
   `CHANGELOG.md` にそのバージョンの節があることは、単体テスト `VersionTest` がチェックする。
3. 1と2だけのコミットをmainにpushする。
   CIとステージングへのデプロイが通ると、GitHub Actionsが `v<Version>` のタグを付け、デプロイしたZIPをGitHub Releasesに公開する。
   タグは手で付けない。
4. 本番は手動で更新する（[運用](operations.md)）。

`Version` を上げるpushがそのまま公開になるので、変更そのものは先にmainへ入れ、ステージングで確かめておきます。
リリースの間、mainは直前のバージョン番号のままにします。
ステージングのバージョンの表示は、公開済みのバージョンと同じになります。
