<?php

declare(strict_types=1);

namespace IndianOpinion\FeedItemBrief\Tests\Unit;

use IndianOpinion\FeedItemBrief\Admin\Pages;
use IndianOpinion\FeedItemBrief\Settings;
use IndianOpinion\FeedItemBrief\Tests\Support\TestCase;

final class SettingsCapTest extends TestCase
{
    protected function tearDown(): void
    {
        $_POST = [];
        $_REQUEST = [];
        parent::tearDown();
    }

    /**
     * Save the settings form through the real handler and return the
     * redirect it sends.
     *
     * @param array<string, mixed> $fields
     */
    private function save(array $fields): string
    {
        \WpStub::$caps = ['manage_options' => true];
        $_POST = ['feed_item_brief' => $fields + ['provider' => 'openrouter'], '_wpnonce' => 'nonce-feed_item_brief_save'];
        $_REQUEST = $_POST;
        try {
            (new Pages($this->plugin))->saveSettings();
        } catch (\WpStubRedirect $redirect) {
            return $redirect->location;
        }
        self::fail('saveSettings() did not redirect');
    }

    public function testAnOversizedCapIsClampedWithANotice(): void
    {
        $location = $this->save(['cap' => '999999999999']);

        self::assertSame(Settings::MAX_CAP, \WpStub::$options[Settings::SWITCH_OPTION]['cap']);
        self::assertSame(Settings::MAX_CAP, $this->plugin->settings->cap());
        self::assertStringContainsString('fib=cap_clamped', $location);
    }

    public function testACapInRangeIsStoredAsIs(): void
    {
        $location = $this->save(['cap' => '40']);

        self::assertSame(40, \WpStub::$options[Settings::SWITCH_OPTION]['cap']);
        self::assertStringContainsString('fib=saved', $location);

        $this->save(['cap' => (string) Settings::MAX_CAP]);
        self::assertSame(Settings::MAX_CAP, $this->plugin->settings->cap(), 'the bound itself is allowed');
        $this->save(['cap' => '-5']);
        self::assertSame(0, $this->plugin->settings->cap());
    }

    public function testAnOversizedStoredCapIsReadAsTheBound(): void
    {
        \WpStub::$options[Settings::SWITCH_OPTION] = ['enabled' => true, 'cap' => 999999999999];

        self::assertSame(Settings::MAX_CAP, $this->plugin->settings->cap());
    }
}
