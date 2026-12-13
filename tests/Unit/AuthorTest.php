<?php

declare(strict_types=1);

namespace IndianOpinion\FeedItemBrief\Tests\Unit;

use IndianOpinion\FeedItemBrief\Adapter\CoreFeedAdapter;
use IndianOpinion\FeedItemBrief\Settings;
use IndianOpinion\FeedItemBrief\Tests\Support\TestCase;

final class AuthorTest extends TestCase
{
    private function draftAuthor(): int
    {
        $this->model->queue(self::goodAnswer());
        $submission = $this->plugin->intake->submit($this->item(), 'core-feed');
        $this->plugin->processor->run();

        return \WpStub::$posts[(int) $this->record((int) $submission->recordId())->postId]->post_author;
    }

    public function testADeletedAuthorIsNeverUsedForANewDraft(): void
    {
        unset(\WpStub::$users[7]);

        self::assertSame(0, $this->draftAuthor());
    }

    public function testAnAuthorWhoCannotEditPostsIsSkipped(): void
    {
        \WpStub::$users[7] = ['edit_posts' => false];

        self::assertSame(0, $this->draftAuthor());
    }

    public function testADeletedFeedAuthorFallsBackToTheAuthorSetting(): void
    {
        $record = $this->plugin->intake->submit($this->item(), 'core-feed');
        $this->plugin->repository->update((int) $record->recordId(), ['meta' => ['author' => 99]]);
        $this->model->queue(self::goodAnswer());
        $this->plugin->processor->run();

        self::assertSame(7, \WpStub::$posts[(int) $this->record((int) $record->recordId())->postId]->post_author);
    }

    public function testDeletingTheUserReassignsTheSettingAndFeedAuthors(): void
    {
        \WpStub::$users[8] = ['edit_posts' => true];
        CoreFeedAdapter::saveFeeds([
            ['url' => 'https://a.example/feed', 'author' => 7],
            ['url' => 'https://b.example/feed', 'author' => 3],
        ]);
        $this->plugin->init();

        unset(\WpStub::$users[7]);
        do_action('deleted_user', 7, 8, null);

        self::assertSame(8, (new Settings())->int('author'));
        $authors = array_column(CoreFeedAdapter::feeds(), 'author', 'url');
        self::assertSame(8, $authors['https://a.example/feed']);
        self::assertSame(3, $authors['https://b.example/feed'], 'other feeds are untouched');
        self::assertSame(8, $this->draftAuthor());
    }

    public function testDeletingTheUserWithoutReassignClearsTheSetting(): void
    {
        $this->plugin->init();
        unset(\WpStub::$users[7]);
        do_action('deleted_user', 7, null, null);

        self::assertSame(0, (new Settings())->int('author'));
    }
}
