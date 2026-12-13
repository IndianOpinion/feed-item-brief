<?php

declare(strict_types=1);

namespace IndianOpinion\FeedItemBrief\Tests\Unit;

use IndianOpinion\FeedItemBrief\Adapter\CoreFeedAdapter;
use IndianOpinion\FeedItemBrief\Plugin;
use IndianOpinion\FeedItemBrief\Tests\Support\TestCase;
use IndianOpinion\FeedItemBrief\Uninstaller;

final class DeactivateTest extends TestCase
{
    private const FILE = '/plugins/feed-item-brief/feed-item-brief.php';

    private static function scheduleAll(): void
    {
        foreach (Uninstaller::HOOKS as $hook) {
            \WpStub::$scheduled[$hook] = [time() + 60, 'daily'];
        }
    }

    public function testNetworkDeactivationClearsCronOnEverySite(): void
    {
        \WpStub::$multisite = true;
        \WpStub::$sites = [1, 2, 3];
        foreach ([2, 3, 1] as $site) {
            \WpStub::useBlog($site);
            self::scheduleAll();
        }

        Plugin::boot(self::FILE);
        do_action('deactivate_feed-item-brief/feed-item-brief.php', true);

        self::assertSame(1, get_current_blog_id(), 'the current site is restored');
        self::assertSame([], \WpStub::$scheduled, 'site 1');
        foreach ([2, 3] as $site) {
            \WpStub::useBlog($site);
            self::assertSame([], \WpStub::$scheduled, 'site ' . $site);
        }
    }

    public function testSiteDeactivationOnMultisiteClearsOnlyThatSite(): void
    {
        \WpStub::$multisite = true;
        \WpStub::$sites = [1, 2];
        \WpStub::useBlog(2);
        self::scheduleAll();
        \WpStub::useBlog(1);
        self::scheduleAll();

        Plugin::boot(self::FILE);
        do_action('deactivate_feed-item-brief/feed-item-brief.php', false);

        self::assertSame([], \WpStub::$scheduled);
        \WpStub::useBlog(2);
        self::assertArrayHasKey(Plugin::CRON_CLEANUP, \WpStub::$scheduled, 'another site keeps its events: the plugin is still active there');
    }

    public function testSingleSiteDeactivationClearsEveryHook(): void
    {
        self::scheduleAll();
        Plugin::deactivate();
        self::assertSame([], \WpStub::$scheduled);
        self::assertContains(CoreFeedAdapter::CRON, Uninstaller::HOOKS);
    }
}
