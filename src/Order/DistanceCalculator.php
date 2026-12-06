<?php
declare(strict_types=1);

namespace App\Order;

/**
 * Localise une adresse de livraison et calcule la distance à parcourir.
 * L'interface permet de remplacer le service réel par un service simulé dans les tests.
 */
interface DistanceCalculator
{
    /**
     * @throws \App\Http\ValidationException si l'adresse est introuvable
     * @throws \App\Http\HttpException 503 si le service est indisponible
     */
    public function locate(string $address, string $postalCode, string $city): DeliveryLocation;
}
