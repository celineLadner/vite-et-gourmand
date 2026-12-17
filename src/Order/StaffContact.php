<?php
declare(strict_types=1);

namespace App\Order;

use App\Http\ValidationException;
use App\Validation\Rules;

/**
 * Prise de contact obligatoire avant qu'un employé modifie ou annule une commande :
 * le mode de contact utilisé (GSM ou e-mail) et le motif.
 */
final class StaffContact
{
    public const MODES = ['phone' => 'téléphone', 'email' => 'e-mail'];
    public const REASON_MIN_LENGTH = 10;
    public const REASON_MAX_LENGTH = 500;

    private function __construct(public readonly string $mode, public readonly string $reason)
    {
    }

    /**
     * @param array<string, mixed> $data corps JSON : contactMode, reason
     * @throws ValidationException
     */
    public static function fromArray(array $data): self
    {
        $mode = Rules::text($data, 'contactMode');
        $reason = Rules::text($data, 'reason');

        $errors = array_filter([
            'contactMode' => isset(self::MODES[$mode]) ? null : 'Indiquez comment le client a été contacté.',
            'reason' => match (true) {
                mb_strlen($reason) < self::REASON_MIN_LENGTH => sprintf('Le motif doit contenir au moins %d caractères.', self::REASON_MIN_LENGTH),
                mb_strlen($reason) > self::REASON_MAX_LENGTH => sprintf('Le motif ne doit pas dépasser %d caractères.', self::REASON_MAX_LENGTH),
                default => null,
            },
        ]);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return new self($mode, $reason);
    }

    /** Note enregistrée dans l'historique, ex. « Client contacté par téléphone : … ». */
    public function note(): string
    {
        return mb_substr(sprintf('Client contacté par %s : %s', self::MODES[$this->mode], $this->reason), 0, 500);
    }
}
