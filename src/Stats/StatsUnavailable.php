<?php
declare(strict_types=1);

namespace App\Stats;

/** Le service de statistiques est injoignable ou a renvoyé une erreur. */
final class StatsUnavailable extends \RuntimeException
{
}
