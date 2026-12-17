<?php
declare(strict_types=1);

namespace App\Review;

use App\Http\HttpException;
use App\Http\ValidationException;
use App\Order\OrderStatus;
use PDO;
use PDOException;

/**
 * Avis d'un client sur une commande terminée : une note de 1 à 5 et un commentaire.
 * L'avis est publié sur la page d'accueil seulement après validation par un employé.
 */
final class ReviewService
{
    public const COMMENT_MIN_LENGTH = 10;
    public const COMMENT_MAX_LENGTH = 1000;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed> $data corps JSON : orderId, rating, comment
     * @throws ValidationException si la note ou le commentaire sont invalides
     * @throws HttpException 404 (commande introuvable) ou 409 (commande non terminée ou déjà évaluée)
     */
    public function submit(int $userId, array $data): void
    {
        $orderId = filter_var($data['orderId'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $rating = filter_var($data['rating'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
        $comment = is_string($data['comment'] ?? null) ? trim($data['comment']) : '';

        $errors = array_filter([
            'rating' => $rating === false ? 'Choisissez une note entre 1 et 5 étoiles.' : null,
            'comment' => match (true) {
                mb_strlen($comment) < self::COMMENT_MIN_LENGTH => sprintf('Votre commentaire doit contenir au moins %d caractères.', self::COMMENT_MIN_LENGTH),
                mb_strlen($comment) > self::COMMENT_MAX_LENGTH => sprintf('Votre commentaire ne doit pas dépasser %d caractères.', self::COMMENT_MAX_LENGTH),
                default => null,
            },
        ]);
        if ($orderId === false) {
            throw new HttpException('Cette commande est introuvable.', 404);
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $statement = $this->pdo->prepare('SELECT status FROM orders WHERE id = :id AND user_id = :user_id');
        $statement->execute(['id' => $orderId, 'user_id' => $userId]);
        $status = $statement->fetchColumn();

        if ($status === false) {
            throw new HttpException('Cette commande est introuvable.', 404);
        }
        if (!OrderStatus::from($status)->allowsReview()) {
            throw new HttpException('Vous pourrez donner votre avis une fois la commande terminée.', 409);
        }

        try {
            $this->pdo->prepare(
                "INSERT INTO reviews (order_id, user_id, rating, comment, status) VALUES (:order_id, :user_id, :rating, :comment, 'pending')"
            )->execute(['order_id' => $orderId, 'user_id' => $userId, 'rating' => $rating, 'comment' => $comment]);
        } catch (PDOException $exception) {
            // Clé unique sur reviews.order_id : un seul avis par commande
            if ($exception->errorInfo[1] === 1062) {
                throw new HttpException('Vous avez déjà donné votre avis sur cette commande. Merci !', 409);
            }
            throw $exception;
        }
    }

    /**
     * Validation ou refus d'un avis par un employé. Seuls les avis validés sont publiés.
     * Une décision peut être revue (par exemple, retirer de la page d'accueil un avis déjà publié).
     *
     * @param array<string, mixed> $data corps JSON : reviewId, decision (approve|reject)
     * @return 'approved'|'rejected'
     * @throws HttpException 404 (avis introuvable) ou 422 (décision inconnue)
     */
    public function moderate(int $staffId, array $data): string
    {
        $status = match ($data['decision'] ?? null) {
            'approve' => 'approved',
            'reject' => 'rejected',
            default => throw new HttpException('Choisissez de valider ou de refuser l\'avis.', 422),
        };
        $reviewId = filter_var($data['reviewId'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        $exists = $this->pdo->prepare('SELECT 1 FROM reviews WHERE id = :id');
        $exists->execute(['id' => $reviewId === false ? 0 : $reviewId]);
        if ($exists->fetchColumn() === false) {
            throw new HttpException('Cet avis est introuvable.', 404);
        }

        $this->pdo->prepare(
            'UPDATE reviews SET status = :status, moderated_by = :staff_id, moderated_at = NOW() WHERE id = :id'
        )->execute(['status' => $status, 'staff_id' => $staffId, 'id' => $reviewId]);

        return $status;
    }
}
