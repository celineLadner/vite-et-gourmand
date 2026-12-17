<?php
declare(strict_types=1);

namespace Tests\Integration\Company;

use App\Company\OpeningHoursService;
use App\Http\ValidationException;
use App\Repository\OpeningHoursRepository;
use Tests\Integration\DatabaseTestCase;

final class OpeningHoursServiceTest extends DatabaseTestCase
{
    /** @return list<array<string, mixed>> */
    private function week(array $overrides = []): array
    {
        $week = [];
        for ($day = 1; $day <= 7; $day++) {
            $week[] = ($overrides[$day] ?? []) + ['day' => $day, 'closed' => false, 'opensAt' => '09:00', 'closesAt' => '18:00'];
        }
        return $week;
    }

    public function testHoursAreReplaced(): void
    {
        (new OpeningHoursService($this->pdo))->update(['hours' => $this->week([6 => ['opensAt' => '10:00', 'closesAt' => '12:30'], 7 => ['closed' => true]])]);

        $hours = (new OpeningHoursRepository($this->pdo))->all();
        self::assertSame(['10:00', '12:30', false], [$hours[5]['opensAt'], $hours[5]['closesAt'], $hours[5]['closed']]);
        self::assertSame([null, null, true], [$hours[6]['opensAt'], $hours[6]['closesAt'], $hours[6]['closed']]);
    }

    public function testInconsistentHoursAreRefusedDayByDay(): void
    {
        try {
            (new OpeningHoursService($this->pdo))->update(['hours' => $this->week([2 => ['opensAt' => '18:00', 'closesAt' => '09:00'], 3 => ['opensAt' => '9h']])]);
            self::fail('ValidationException attendue.');
        } catch (ValidationException $exception) {
            self::assertSame(['closesAt-2', 'opensAt-3'], array_keys($exception->errors));
        }
    }

    public function testTheWholeWeekIsRequired(): void
    {
        $this->expectException(ValidationException::class);
        (new OpeningHoursService($this->pdo))->update(['hours' => array_slice($this->week(), 0, 6)]);
    }
}
