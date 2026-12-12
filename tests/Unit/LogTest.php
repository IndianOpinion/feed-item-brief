<?php

declare(strict_types=1);

namespace IndianOpinion\FeedItemBrief\Tests\Unit;

use IndianOpinion\FeedItemBrief\Log;
use IndianOpinion\FeedItemBrief\Status;
use IndianOpinion\FeedItemBrief\Tests\Support\TestCase;

final class LogTest extends TestCase
{
    /**
     * The lines PHP wrote to the test error log while $fn ran.
     *
     * @return list<string>
     */
    private static function captureLog(callable $fn): array
    {
        $file = (string) ini_get('error_log');
        clearstatcache(true, $file);
        $offset = is_file($file) ? (int) filesize($file) : 0;
        $fn();
        clearstatcache(true, $file);
        $written = is_file($file) ? (string) file_get_contents($file, false, null, $offset) : '';

        return array_values(array_filter(explode("\n", $written), static fn (string $l): bool => $l !== ''));
    }

    public function testARejectedUrlWithNewlinesWritesOneLogLine(): void
    {
        $this->settings(['error_log' => true]);
        $url = "https://example.test/story\r\n[12-Dec-2026 00:00:00 UTC] [feed-item-brief] record 999 published https://forged.example/\nsecond forged line";

        $lines = self::captureLog(function () use ($url): void {
            $submission = $this->plugin->intake->submit($this->item(['url' => $url, 'guid' => '']), 'core-feed');
            self::assertSame(Status::REJECTED, $submission->status());
        });

        self::assertCount(1, $lines, implode(' | ', $lines));
        self::assertStringContainsString('[feed-item-brief] record 1 rejected (bad_url) https://example.test/story\x0D\x0A[12-Dec-2026', $lines[0]);
        self::assertStringContainsString('forged.example/\x0Asecond forged line', $lines[0]);
    }

    public function testErrorMessagesAreKeptOnOneLine(): void
    {
        $lines = self::captureLog(function (): void {
            $this->plugin->log->error("cleanup failed: line one\nline two");
            Log::write("tab\there");
        });

        self::assertCount(2, $lines);
        self::assertStringEndsWith('[feed-item-brief] cleanup failed: line one\x0Aline two', $lines[0]);
        self::assertStringEndsWith('[feed-item-brief] tab\x09here', $lines[1]);
    }

    public function testOneLineEscapesControlCharactersAndUnicodeLineBreaks(): void
    {
        self::assertSame('a\x00b\x1Bc\x7Fd', Log::oneLine("a\0b\x1Bc\x7Fd"));
        self::assertSame(strtr('a#u2028b#u2029c#u0085d', ['#' => '\\']), Log::oneLine("a\u{2028}b\u{2029}c\u{0085}d"));
        self::assertSame('https://example.org/ünï/path?q=1', Log::oneLine('https://example.org/ünï/path?q=1'), 'ordinary text is unchanged');
    }
}
