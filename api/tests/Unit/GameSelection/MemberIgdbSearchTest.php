<?php

declare(strict_types=1);

namespace App\Tests\Unit\GameSelection;

use App\GameSelection\Application\Port\IgdbHttpClientInterface;
use App\GameSelection\Application\Port\IgdbSearchQuotaInterface;
use App\GameSelection\Application\Query\MemberIgdbSearch;
use App\GameSelection\Application\Query\MemberIgdbSearchStatus;
use App\GameSelection\Application\Support\IgdbGameCard;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/** Story 57.2: a member's IGDB search, cached and limited. */
final class MemberIgdbSearchTest extends TestCase
{
    public function testTheQueryIsNormalisedBeforeAnything(): void
    {
        self::assertSame('lockdown protocol', MemberIgdbSearch::normalise("  Lockdown \t  PROTOCOL "));
        self::assertSame(MemberIgdbSearch::MAX_QUERY_LENGTH, mb_strlen(MemberIgdbSearch::normalise(str_repeat('é', 150))));
    }

    public function testATooShortQueryNeverReachesIgdb(): void
    {
        $igdb = $this->createMock(IgdbHttpClientInterface::class);
        $igdb->expects(self::never())->method('searchGameCards');

        $result = $this->search($igdb, true)->search(' a ', 'u1');

        self::assertSame(MemberIgdbSearchStatus::QueryTooShort, $result['status']);
    }

    public function testTheSameSearchIsServedFromTheCache(): void
    {
        $igdb = $this->createMock(IgdbHttpClientInterface::class);
        $igdb->expects(self::once())->method('searchGameCards')->with('lockdown', MemberIgdbSearch::LIMIT)
            ->willReturn([new IgdbGameCard(250616, 'Lockdown Protocol', 'lockdown-protocol', null, ['PC'], 8, null)]);
        $search = $this->search($igdb, true);

        $first = $search->search('Lockdown', 'u1');
        $second = $search->search('  lockdown ', 'u2');

        self::assertSame(MemberIgdbSearchStatus::Found, $first['status']);
        self::assertSame($first, $second);
        self::assertSame(8, $second['games'][0]['maxPlayersOnline']);
    }

    public function testASpentAllowanceIsLimitedAndNotCached(): void
    {
        $igdb = $this->createMock(IgdbHttpClientInterface::class);
        $igdb->expects(self::never())->method('searchGameCards');

        $result = $this->search($igdb, false)->search('lockdown', 'u1');

        self::assertSame(MemberIgdbSearchStatus::Limited, $result['status']);
        self::assertSame([], $result['games']);
    }

    public function testAnIgdbFailureIsUnavailable(): void
    {
        $igdb = self::createStub(IgdbHttpClientInterface::class);
        $igdb->method('searchGameCards')->willThrowException(new \RuntimeException('down'));

        $result = $this->search($igdb, true)->search('lockdown', 'u1');

        self::assertSame(MemberIgdbSearchStatus::Unavailable, $result['status']);
    }

    private function search(IgdbHttpClientInterface $igdb, bool $allowed): MemberIgdbSearch
    {
        $quota = self::createStub(IgdbSearchQuotaInterface::class);
        $quota->method('consume')->willReturn($allowed);

        return new MemberIgdbSearch($igdb, $quota, new ArrayAdapter(), new NullLogger());
    }
}
