<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sessions;

use App\Sessions\Domain\Entity\SetAsideCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SetAsideCheckTest extends TestCase
{
    public function testCreateTrimsTheName(): void
    {
        $check = SetAsideCheck::create('s-1', 2, 77, '  Shop Item 3 ', 'user-1', new \DateTimeImmutable());

        self::assertSame('Shop Item 3', $check->getLocationName());
        self::assertSame(77, $check->getLocationId());
        self::assertSame(SetAsideCheck::ORIGIN_PLAYER, $check->getOrigin());
    }

    public function testCreateExcludedKeepsTheSameRulesAndItsOrigin(): void
    {
        $check = SetAsideCheck::createExcluded('s-1', 2, 78, ' Pit ', new \DateTimeImmutable());

        self::assertSame('Pit', $check->getLocationName());
        self::assertSame(SetAsideCheck::ORIGIN_EXCLUDED, $check->getOrigin());

        $this->expectException(\DomainException::class);
        SetAsideCheck::createExcluded('s-1', 2, -1, 'Pit', new \DateTimeImmutable());
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function invalidLocations(): iterable
    {
        yield 'negative id' => [-1, 'Chest'];
        yield 'empty name' => [5, '  '];
        yield 'name too long' => [5, str_repeat('é', SetAsideCheck::MAX_LOCATION_NAME_LENGTH + 1)];
    }

    #[DataProvider('invalidLocations')]
    public function testCreateRefusesAMalformedLocation(int $locationId, string $name): void
    {
        $this->expectException(\DomainException::class);

        SetAsideCheck::create('s-1', 2, $locationId, $name, 'user-1', new \DateTimeImmutable());
    }
}
