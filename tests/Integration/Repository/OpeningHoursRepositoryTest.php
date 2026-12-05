<?php
declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Repository\OpeningHoursRepository;
use Tests\Integration\DatabaseTestCase;

final class OpeningHoursRepositoryTest extends DatabaseTestCase
{
    public function testReturnsSevenDaysFromMondayToSunday(): void
    {
        $hours = (new OpeningHoursRepository($this->pdo))->all();

        $this->assertCount(7, $hours);
        $this->assertSame('Lundi', $hours[0]['label']);
        $this->assertSame('Dimanche', $hours[6]['label']);
    }

    public function testFormatsOpeningTimesAsHoursAndMinutes(): void
    {
        $monday = (new OpeningHoursRepository($this->pdo))->all()[0];

        $this->assertSame('09:00', $monday['opensAt']);
        $this->assertSame('18:00', $monday['closesAt']);
        $this->assertFalse($monday['closed']);
    }

    public function testClosedDayHasNoTimes(): void
    {
        $sunday = (new OpeningHoursRepository($this->pdo))->all()[6];

        $this->assertTrue($sunday['closed']);
        $this->assertNull($sunday['opensAt']);
        $this->assertNull($sunday['closesAt']);
    }
}
