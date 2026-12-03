<?php

declare(strict_types=1);

namespace App\Tests\Unit\Community;

use App\Community\Domain\Entity\MemberGroup;
use PHPUnit\Framework\TestCase;

/** Story 51.9: an admin group's name and description. */
final class MemberGroupTest extends TestCase
{
    public function testAGroupIsTrimmedAndAnEmptyDescriptionIsNone(): void
    {
        $group = MemberGroup::create('g1', '  Bêta-testeurs ', '  ', 'admin', new \DateTimeImmutable('2026-12-03'));

        self::assertSame('Bêta-testeurs', $group->getName());
        self::assertNull($group->getDescription());
        self::assertSame('admin', $group->getCreatedBy());
    }

    public function testARevisionLeavesANullFieldAsItIs(): void
    {
        $group = MemberGroup::create('g1', 'Staff', 'Les orgas', 'admin', new \DateTimeImmutable('2026-12-03'));

        $group->revise(null, null, new \DateTimeImmutable('2026-12-04'));
        self::assertSame('Staff', $group->getName());
        self::assertSame('Les orgas', $group->getDescription());

        $group->revise('Staff ArchiLAN 4', '', new \DateTimeImmutable('2026-12-05'));
        self::assertSame('Staff ArchiLAN 4', $group->getName());
        self::assertNull($group->getDescription());
        self::assertEquals(new \DateTimeImmutable('2026-12-05'), $group->getUpdatedAt());
    }

    public function testANameOrADescriptionOutOfBoundsIsRefused(): void
    {
        $now = new \DateTimeImmutable('2026-12-03');
        foreach ([['', null, 'member_group_name_invalid'], [str_repeat('é', 61), null, 'member_group_name_invalid'], ['X', str_repeat('a', 501), 'member_group_description_invalid']] as [$name, $description, $code]) {
            try {
                MemberGroup::create('g1', $name, $description, 'admin', $now);
                self::fail('Out of bounds.');
            } catch (\DomainException $e) {
                self::assertSame($code, $e->getMessage());
            }
        }

        self::assertSame(MemberGroup::MAX_NAME, mb_strlen(MemberGroup::create('g1', str_repeat('é', 60), null, 'admin', $now)->getName()));
    }
}
