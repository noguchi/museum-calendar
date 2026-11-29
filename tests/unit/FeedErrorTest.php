<?php
declare(strict_types=1);

use MuseumCalendar\Ics\FeedError;
use MuseumCalendar\Ics\FeedException;
use PHPUnit\Framework\TestCase;

final class FeedErrorTest extends TestCase
{
    public function testEveryCodeHasItsOwnJapaneseDescription(): void
    {
        $descriptions = array_map(static fn (FeedError $error): string => $error->description(), FeedError::cases());
        self::assertSame($descriptions, array_unique($descriptions), 'コードごとに説明が異なる。');
        foreach (FeedError::cases() as $error) {
            self::assertMatchesRegularExpression('/\p{Han}|\p{Hiragana}|\p{Katakana}/u', $error->description(), "{$error->value} の説明は日本語。");
            self::assertDoesNotMatchRegularExpression('#https?:|@|calendar\.google\.com|private-#', $error->description(), "{$error->value} の説明にURLもカレンダーIDも入らない。");
        }
    }

    public function testTheIssueCodesAreKnown(): void
    {
        foreach (['fetch_failed', 'invalid_feed', 'invalid_event', 'unsupported_recurrence', 'unsupported_date', 'invalid_duration', 'too_many_events', 'too_many_occurrences'] as $code) {
            self::assertNotNull(FeedError::tryFrom($code), "{$code} は既知のコード。");
        }
    }

    public function testTheExceptionMessageIsOnlyTheCode(): void
    {
        $error = new FeedException(FeedError::TooManyEvents);
        self::assertInstanceOf(RuntimeException::class, $error);
        self::assertSame('too_many_events', $error->getMessage());
        self::assertSame(FeedError::TooManyEvents, $error->error);
    }
}
