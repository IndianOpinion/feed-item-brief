<?php

declare(strict_types=1);

namespace IndianOpinion\FeedItemBrief\Tests\Unit;

use IndianOpinion\FeedItemBrief\Admin\Pages;
use IndianOpinion\FeedItemBrief\Tests\Support\TestCase;

final class AdminPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \WpStub::$caps = ['manage_options' => true, 'edit_others_posts' => true];
    }

    /**
     * @return array<string, string> screen name => HTML
     */
    public static function screens(): array
    {
        return ['settings' => 'renderSettings', 'log' => 'renderLog', 'make' => 'renderMake'];
    }

    /**
     * Every visible field on each admin screen has an accessible name: a
     * label whose for matches its id, a wrapping label, or aria-label.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('screenNames')]
    public function testEveryFieldHasAnAccessibleName(string $method): void
    {
        ob_start();
        (new Pages($this->plugin))->{$method}();
        $html = (string) ob_get_clean();
        self::assertNotSame('', $html);

        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>');
        libxml_clear_errors();
        $xpath = new \DOMXPath($doc);

        $for = [];
        foreach ($xpath->query('//label[@for]') ?: [] as $label) {
            if ($label instanceof \DOMElement && trim($label->textContent) !== '') {
                $for[$label->getAttribute('for')] = true;
            }
        }

        $fields = 0;
        $unnamed = [];
        foreach ($xpath->query('//input[not(@type="hidden") and not(@type="submit")] | //select | //textarea') ?: [] as $field) {
            if (!$field instanceof \DOMElement) {
                continue;
            }
            $fields++;
            $named = ($field->getAttribute('id') !== '' && isset($for[$field->getAttribute('id')]))
                || trim($field->getAttribute('aria-label')) !== ''
                || $xpath->query('ancestor::label', $field)?->length > 0;
            if (!$named) {
                $unnamed[] = $field->getAttribute('name');
            }
        }

        self::assertGreaterThan(0, $fields);
        self::assertSame([], $unnamed, 'fields with no accessible name on ' . $method);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function screenNames(): array
    {
        return array_map(static fn (string $m): array => [$m], self::screens());
    }
}
