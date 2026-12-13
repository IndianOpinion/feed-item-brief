<?php

declare(strict_types=1);

namespace IndianOpinion\FeedItemBrief\Tests\Unit;

use IndianOpinion\FeedItemBrief\Tests\Support\TestCase;

final class SiteDeleteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        global $wpdb;
        $wpdb = new \wpdb();
        $this->plugin->init();
    }

    protected function tearDown(): void
    {
        global $wpdb;
        $wpdb = null;
        parent::tearDown();
    }

    public function testDeletingASiteDropsItsPluginTables(): void
    {
        $tables = apply_filters('wpmu_drop_tables', ['wp_3_posts', 'wp_3_options'], 3);

        self::assertSame(['wp_3_posts', 'wp_3_options', 'wp_3_feed_item_brief_items', 'wp_3_feed_item_brief_daily'], $tables);
    }

    public function testOnlyTheDeletedSitesTablesAreListed(): void
    {
        $tables = apply_filters('wpmu_drop_tables', ['wp_2_posts'], 2);

        self::assertNotContains('wp_feed_item_brief_items', $tables, 'the main site keeps its tables');
        self::assertNotContains('wp_3_feed_item_brief_items', $tables, 'another site keeps its tables');
        self::assertContains('wp_2_feed_item_brief_items', $tables);
    }

    public function testTablesAlreadyListedAreNotRepeatedAndOddInputIsLeftAlone(): void
    {
        $tables = apply_filters('wpmu_drop_tables', ['wp_4_feed_item_brief_daily'], 4);
        self::assertSame(['wp_4_feed_item_brief_daily', 'wp_4_feed_item_brief_items'], $tables);

        self::assertSame('x', $this->plugin->siteTables('x', 4));
        self::assertSame([], $this->plugin->siteTables([], 0));
    }
}
