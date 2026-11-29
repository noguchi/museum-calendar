<?php
/** 統合テストの $check。失敗しても先へ進み、最後に失敗の件数とメッセージをまとめて出す。 */
return new class {
    private int $passed = 0;
    /** @var list<string> */
    private array $failures = [];

    public function __invoke(bool $condition, string $message): void
    {
        if ($condition) {
            $this->passed++;
            return;
        }
        $line = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['line'] ?? '?';
        $this->failures[] = "{$line}行目: {$message}";
    }

    /** チェック以外の例外で止まったとき、それまでの失敗を出す。例外は呼び出し元が投げ直し、PHPの表示をそのまま残す。 */
    public function interrupted(Throwable $error): Throwable
    {
        if ($this->failures !== []) {
            $this->listFailures();
            WP_CLI::log(sprintf('%d 件のチェックに失敗した後、例外で止まりました。', count($this->failures)));
        }
        return $error;
    }

    public function finish(string $name): void
    {
        if ($this->failures === []) {
            WP_CLI::success("{$name}: {$this->passed} 件のチェックに合格しました。");
            return;
        }
        $this->listFailures();
        WP_CLI::error(sprintf('%s: %d 件のチェックに失敗しました（合格 %d 件）。', $name, count($this->failures), $this->passed));
    }

    private function listFailures(): void
    {
        foreach ($this->failures as $failure) {
            WP_CLI::log("失敗 {$failure}");
        }
    }
};
