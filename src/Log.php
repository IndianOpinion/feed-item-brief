<?php

declare(strict_types=1);

namespace IndianOpinion\FeedItemBrief;

/**
 * Optional one line per final status in the PHP error log (section 11).
 *
 * Every line the plugin writes to the error log goes through write(), which
 * escapes control characters and Unicode line breaks. Item URLs, titles and
 * exception messages can come from a feed, so a raw newline in one must not
 * start a second, forged log line.
 */
class Log
{
    public function __construct(private readonly Settings $settings)
    {
    }

    public function final(string $status, int $recordId, string $url, string $reason = ''): void
    {
        if (!$this->settings->bool('error_log')) {
            return;
        }
        self::write(sprintf('record %d %s%s %s', $recordId, $status, $reason !== '' ? ' (' . $reason . ')' : '', $url));
    }

    public function error(string $message): void
    {
        self::write($message);
    }

    /**
     * Write one physical line to the PHP error log, with the plugin prefix.
     */
    public static function write(string $message): void
    {
        error_log('[feed-item-brief] ' . self::oneLine($message));
    }

    /**
     * Escape C0 control characters, DEL, and the Unicode line breaks NEL,
     * LINE SEPARATOR and PARAGRAPH SEPARATOR, so the text stays on one line
     * and the escape still shows what was there ("\x0A", " ").
     */
    public static function oneLine(string $text): string
    {
        $text = (string) preg_replace_callback(
            '/[\x00-\x1F\x7F]/',
            static fn (array $m): string => sprintf('\\x%02X', ord($m[0])),
            $text
        );

        return str_replace(["\u{0085}", "\u{2028}", "\u{2029}"], ['\\u0085', '\\u2028', '\\u2029'], $text);
    }
}
