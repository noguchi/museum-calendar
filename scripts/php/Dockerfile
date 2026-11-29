# 単体テスト、構文チェック、Composer をwp-envなしで実行するためのPHPのCLI。
# 本番の下限（PHP 8.5.12）以上のバージョンを固定する。Renovateが更新を出す。
FROM php:8.5.13-cli-trixie
COPY --from=composer:2.11.3 /usr/bin/composer /usr/bin/composer
# unzip は --prefer-dist のアーカイブの展開に、git はルートのパッケージのバージョンの判定に Composer が使う。
RUN apt-get update \
  && apt-get install -y --no-install-recommends git unzip \
  && rm -rf /var/lib/apt/lists/*
