<?php
declare(strict_types=1);

namespace Tests\Unit\Order;

use App\Http\ValidationException;
use App\Order\OrderRequest;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class OrderRequestTest extends TestCase
{
    private DateTimeImmutable $today;

    protected function setUp(): void
    {
        $this->today = new DateTimeImmutable('2026-12-06');
    }

    private function valid(array $overrides = []): array
    {
        return $overrides + [
            'menuId' => '3',
            'firstName' => 'Marie',
            'lastName' => 'Dupont',
            'email' => 'Marie.Dupont@Exemple.test',
            'phone' => '06 12 34 56 78',
            'deliveryAddress' => '8 rue Sainte-Catherine',
            'deliveryPostalCode' => '33000',
            'deliveryCity' => 'Bordeaux',
            'deliveryDate' => '2026-12-20',
            'deliveryTime' => '12:30',
            'peopleCount' => 8,
            'notes' => '  Code portail 1234  ',
        ];
    }

    public function testNormalizesValidData(): void
    {
        $request = OrderRequest::fromArray($this->valid(), $this->today);

        self::assertSame(3, $request->menuId);
        self::assertSame('marie.dupont@exemple.test', $request->email);
        self::assertSame('0612345678', $request->phone);
        self::assertSame('2026-12-20', $request->deliveryDate->format('Y-m-d'));
        self::assertSame(8, $request->peopleCount);
        self::assertSame('Code portail 1234', $request->notes);
    }

    public function testEmptyNotesBecomeNull(): void
    {
        self::assertNull(OrderRequest::fromArray($this->valid(['notes' => '   ']), $this->today)->notes);
    }

    public function testReportsEveryMissingField(): void
    {
        $errors = $this->errorsFor([]);

        self::assertEqualsCanonicalizing(
            ['menuId', 'firstName', 'lastName', 'email', 'phone', 'deliveryAddress', 'deliveryPostalCode',
                'deliveryCity', 'deliveryDate', 'deliveryTime', 'peopleCount'],
            array_keys($errors)
        );
    }

    public function testDeliveryDateMustBeInTheFutureAndValid(): void
    {
        self::assertArrayHasKey('deliveryDate', $this->errorsFor($this->valid(['deliveryDate' => '2026-12-06'])));
        self::assertArrayHasKey('deliveryDate', $this->errorsFor($this->valid(['deliveryDate' => '2026-02-30'])));
        self::assertArrayHasKey('deliveryDate', $this->errorsFor($this->valid(['deliveryDate' => '2028-01-01'])));
    }

    public function testDeliveryTimeMustBeBetween8And21(): void
    {
        self::assertArrayHasKey('deliveryTime', $this->errorsFor($this->valid(['deliveryTime' => '07:59'])));
        self::assertArrayHasKey('deliveryTime', $this->errorsFor($this->valid(['deliveryTime' => '21:30'])));
        self::assertArrayHasKey('deliveryTime', $this->errorsFor($this->valid(['deliveryTime' => '12h30'])));
        self::assertSame('21:00', OrderRequest::fromArray($this->valid(['deliveryTime' => '21:00']), $this->today)->deliveryTime);
    }

    public function testPeopleCountMustBeAPositiveInteger(): void
    {
        foreach ([0, -3, 2.5, 'dix', OrderRequest::MAX_PEOPLE + 1] as $value) {
            self::assertArrayHasKey('peopleCount', $this->errorsFor($this->valid(['peopleCount' => $value])), var_export($value, true));
        }
    }

    /** @return array<string, string> */
    private function errorsFor(array $data): array
    {
        try {
            OrderRequest::fromArray($data, $this->today);
        } catch (ValidationException $exception) {
            return $exception->errors;
        }
        self::fail('Une ValidationException était attendue.');
    }
}
