<?php
declare(strict_types=1);

namespace Tests\Integration\Review;

use App\Http\HttpException;
use App\Http\ValidationException;
use App\Review\ReviewService;
use Tests\Integration\DatabaseTestCase;

final class ReviewServiceTest extends DatabaseTestCase
{
    private const THOMAS = 4;
    private const COMPLETED_WITHOUT_REVIEW = 10;

    public function testReviewIsStoredPendingModeration(): void
    {
        (new ReviewService($this->pdo))->submit(self::THOMAS, [
            'orderId' => self::COMPLETED_WITHOUT_REVIEW, 'rating' => '4', 'comment' => '  Brunch très réussi, merci !  ',
        ]);

        $review = $this->pdo->query('SELECT user_id, rating, comment, status FROM reviews WHERE order_id = 10')->fetch();
        self::assertSame(['user_id' => self::THOMAS, 'rating' => 4, 'comment' => 'Brunch très réussi, merci !', 'status' => 'pending'], $review);
    }

    public function testRatingMustBeBetweenOneAndFive(): void
    {
        foreach ([0, 6, 'cinq', 3.5] as $rating) {
            try {
                (new ReviewService($this->pdo))->submit(self::THOMAS, ['orderId' => 10, 'rating' => $rating, 'comment' => 'Un commentaire valable.']);
                self::fail('Note refusée attendue : ' . var_export($rating, true));
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('rating', $exception->errors);
            }
        }
    }

    public function testCommentIsRequired(): void
    {
        $this->expectException(ValidationException::class);
        (new ReviewService($this->pdo))->submit(self::THOMAS, ['orderId' => 10, 'rating' => 5, 'comment' => 'Bien']);
    }

    /** @return iterable<string, array{int, int}> */
    public static function refusedOrders(): iterable
    {
        yield 'commande non terminée' => [8, 409];
        yield 'avis déjà donné' => [1, 409];
        yield 'commande d\'un autre client' => [2, 404];
        yield 'commande inexistante' => [999, 404];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('refusedOrders')]
    public function testReviewIsRefused(int $orderId, int $expectedStatus): void
    {
        try {
            (new ReviewService($this->pdo))->submit(self::THOMAS, ['orderId' => $orderId, 'rating' => 5, 'comment' => 'Un commentaire valable.']);
            self::fail('Avis refusé attendu.');
        } catch (HttpException $exception) {
            self::assertSame($expectedStatus, $exception->status);
        }
    }
}
