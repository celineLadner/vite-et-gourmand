<?php
declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Repository\ReviewRepository;
use Tests\Integration\DatabaseTestCase;

final class ReviewRepositoryTest extends DatabaseTestCase
{
    public function testReturnsOnlyApprovedReviews(): void
    {
        // Jeu de démo : 3 avis validés, 1 en attente
        $reviews = (new ReviewRepository($this->pdo))->approved();

        $this->assertCount(3, $reviews);
    }

    public function testRejectedReviewIsNotPublished(): void
    {
        $this->pdo->exec("UPDATE reviews SET status = 'rejected' WHERE order_id = 1");

        $this->assertCount(2, (new ReviewRepository($this->pdo))->approved());
    }

    public function testPublishesOnlyFirstNameAndInitial(): void
    {
        $authors = array_column((new ReviewRepository($this->pdo))->approved(), 'author');

        $this->assertContains('Marie D.', $authors);
        foreach ($authors as $author) {
            $this->assertMatchesRegularExpression('/^\S+ \S\.$/u', $author);
        }
    }

    public function testExposesNoPersonalContactData(): void
    {
        $review = (new ReviewRepository($this->pdo))->approved()[0];

        $this->assertSame(['rating', 'comment', 'author', 'menu', 'date'], array_keys($review));
    }

    public function testLimitIsRespected(): void
    {
        $this->assertCount(1, (new ReviewRepository($this->pdo))->approved(1));
    }
}
