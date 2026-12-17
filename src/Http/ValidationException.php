<?php
declare(strict_types=1);

namespace App\Http;

/**
 * Données envoyées invalides : renvoyée au client en HTTP 422 avec le détail par champ.
 */
final class ValidationException extends \RuntimeException
{
    /** @param array<string, string> $errors message d'erreur par nom de champ */
    public function __construct(public readonly array $errors, string $message = 'Certaines informations sont invalides.')
    {
        parent::__construct($message);
    }
}
