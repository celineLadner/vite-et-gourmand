<?php
declare(strict_types=1);

namespace Tests\Integration\Review;

use App\Http\HttpException;
use App\Repository\ReviewRepository;
use App\Review\ReviewService;
use Tests\Integration\DatabaseTestCase;

final class ReviewModerationTest extends DatabaseTestCase
{
    private const JULIE = 2;

    public function testPendingReviewsAreListedWithTheCustomersFullName(): void
    {
        $reviews = (new ReviewRepository($this->pdo))->forModeration('pending');

        self::assertCount(1, $reviews);
        self::assertSame('Marie Dupont', $reviews[0]['customer']);
        self::assertSame('Marie D.', $reviews[0]['publicAuthor']);
        self::assertSame('VG-2026-0004', $reviews[0]['order']['orderNumber']);
        self::assertSame(['pending' => 1, 'approved' => 3, 'rejected' => 0], (new ReviewRepository($this->pdo))->countByStatus());
    }

    public function testApprovedReviewIsPublishedOnTheHomePage(): void
    {
        $reviewId = (new ReviewRepository($this->pdo))->forModeration('pending')[0]['id'];

        self::assertSame('approved', (new ReviewService($this->pdo))->moderate(self::JULIE, ['reviewId' => $reviewId, 'decision' => 'approve']));

        $published = (new ReviewRepository($this->pdo))->approved(10);
        self::assertContains('Menu vegan bluffant, même les plus sceptiques de la famille se sont resservis.', array_column($published, 'comment'));
        $moderation = (new ReviewRepository($this->pdo))->forModeration('approved');
        self::assertSame('Julie Bernard', end($moderation)['moderator']);
    }

    public function testPublishedReviewCanBeWithdrawn(): void
    {
        (new ReviewService($this->pdo))->moderate(self::JULIE, ['reviewId' => 1, 'decision' => 'reject']);

        self::assertNotContains(1, array_column((new ReviewRepository($this->pdo))->forModeration('approved'), 'id'));
        self::assertCount(2, (new ReviewRepository($this->pdo))->approved(10));
    }

    public function testUnknownReviewOrDecisionIsRefused(): void
    {
        foreach ([[['reviewId' => 999, 'decision' => 'approve'], 404], [['reviewId' => 1, 'decision' => 'publish'], 422]] as [$data, $status]) {
            try {
                (new ReviewService($this->pdo))->moderate(self::JULIE, $data);
                self::fail("HttpException $status attendue.");
            } catch (HttpException $exception) {
                self::assertSame($status, $exception->status);
            }
        }
    }
}
