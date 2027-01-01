<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sessions;

use App\Sessions\Application\Command\PruneDoneSetAsideChecks;
use App\Sessions\Domain\Entity\SetAsideCheck;
use App\Sessions\Domain\Repository\SetAsideCheckRepositoryInterface;
use PHPUnit\Framework\TestCase;

final class PruneDoneSetAsideChecksTest extends TestCase
{
    public function testOnlyTheDoneChecksAreRemoved(): void
    {
        $chest = $this->check(5);
        $shop = $this->check(6);
        $hidden = $this->check(7);
        $removed = [];
        $repository = $this->createMock(SetAsideCheckRepositoryInterface::class);
        $repository->expects(self::once())->method('findBySlot')->with('s-1', 2)->willReturn([$chest, $shop, $hidden]);
        $repository->method('remove')->willReturnCallback(static function (SetAsideCheck $check) use (&$removed): void {
            $removed[] = $check->getLocationId();
        });

        new PruneDoneSetAsideChecks($repository)->prune('s-1', 2, [
            'reachable_unchecked' => [['id' => 6]],
            'reachable_checked' => [['id' => 5]],
            'checked_unreachable' => [['id' => 7], 'not an entry'],
        ]);

        self::assertSame([5, 7], $removed);
    }

    public function testAResultWithoutDoneChecksReadsNothing(): void
    {
        $repository = $this->createMock(SetAsideCheckRepositoryInterface::class);
        $repository->expects(self::never())->method('findBySlot');

        new PruneDoneSetAsideChecks($repository)->prune('s-1', 2, ['reachable_unchecked' => [['id' => 6]], 'reachable_checked' => 'garbage']);
    }

    private function check(int $locationId): SetAsideCheck
    {
        return SetAsideCheck::create('s-1', 2, $locationId, 'Location '.$locationId, 'user-1', new \DateTimeImmutable());
    }
}
