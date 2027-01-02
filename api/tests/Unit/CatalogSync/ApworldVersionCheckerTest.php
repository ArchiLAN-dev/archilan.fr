<?php

declare(strict_types=1);

namespace App\Tests\Unit\CatalogSync;

use App\CatalogSync\Application\Exception\ApworldTooLargeException;
use App\CatalogSync\Application\Exception\GithubRateLimitException;
use App\CatalogSync\Application\Service\ApworldVersionChecker;
use App\CatalogSync\Application\Support\ApworldVersionInfo;
use App\GameSelection\Domain\Entity\Game;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ApworldVersionCheckerTest extends TestCase
{
    public function testDownloadAssetReturnsTheFile(): void
    {
        $checker = new ApworldVersionChecker(new MockHttpClient(new MockResponse('PK-apworld')), new NullLogger(), 'ghp_test_token');

        self::assertSame('PK-apworld', $checker->downloadAsset('https://github.com/o/r/releases/download/v1/game.apworld'));
    }

    /** Story 33.35: an asset too big for a PHP worker stops with a message, before an OutOfMemoryError. */
    public function testDownloadAssetRefusesAnOversizedFile(): void
    {
        $announced = (string) (ApworldVersionChecker::MAX_ASSET_BYTES + 1);
        $response = new MockResponse('PK', ['response_headers' => ['content-length' => $announced]]);
        $checker = new ApworldVersionChecker(new MockHttpClient($response), new NullLogger(), 'ghp_test_token');

        // Story 33.35 review: the refusal comes back as itself, so callers log it as the source's doing.
        $this->expectException(ApworldTooLargeException::class);
        $this->expectExceptionMessage('fichier trop lourd (plus de 80 Mo)');

        $checker->downloadAsset('https://github.com/o/r/releases/download/v1/game.apworld');
    }

    private function makeGame(?string $sourceUrl, ?string $deployedVersion = null): Game
    {
        $game = Game::create(
            'Hollow Knight',
            'hollow-knight',
            'A platformer.',
            null,
            'Hollow Knight cover',
            '',
            Game::AVAILABILITY_AVAILABLE,
            new \DateTimeImmutable(),
        );
        $game->updateCatalogueMetadata(sourceUrl: $sourceUrl, deployedVersion: $deployedVersion);

        return $game;
    }

    /**
     * @param array<mixed> $assets
     *
     * @return list<MockResponse>
     */
    private function releaseResponse(string $tag, string $publishedAt, array $assets = [], int $rateLimitRemaining = 50): array
    {
        return [
            new MockResponse(
                (string) json_encode([[
                    'tag_name' => $tag,
                    'published_at' => $publishedAt,
                    'html_url' => 'https://github.com/nicholasb/hollow-knight/releases/tag/'.$tag,
                    'assets' => $assets,
                    'draft' => false,
                    'prerelease' => false,
                ]]),
                ['response_headers' => ['x-ratelimit-remaining' => [(string) $rateLimitRemaining]]],
            ),
        ];
    }

    public function testCheckReturnsVersionInfoWhenTagHasVPrefix(): void
    {
        $game = $this->makeGame('https://github.com/nicholasb/hollow-knight');
        $mock = new MockHttpClient($this->releaseResponse('v1.2.0', '2026-01-01T00:00:00Z', [
            ['name' => 'hollow-knight.apworld', 'browser_download_url' => 'https://example.com/hk.apworld'],
            ['name' => 'source.tar.gz', 'browser_download_url' => 'https://example.com/src.tar.gz'],
        ]));

        $checker = new ApworldVersionChecker($mock, new NullLogger(), 'ghp_test_token');
        $info = $checker->check($game);

        self::assertInstanceOf(ApworldVersionInfo::class, $info);
        self::assertSame('1.2.0', $info->latestTag);
        self::assertSame('hollow-knight.apworld', $info->assetName);
        self::assertSame(Game::UPDATE_STATUS_UNKNOWN, $info->updateStatus);
        self::assertFalse($info->isNewer);
        self::assertSame('1.2.0', $game->getApworldLatestVersion());
    }

    public function testCheckReturnsVersionInfoWhenTagHasNoPrefix(): void
    {
        $game = $this->makeGame('https://github.com/nicholasb/hollow-knight', '1.2.0');
        $mock = new MockHttpClient($this->releaseResponse('1.2.0', '2026-01-01T00:00:00Z', [
            ['name' => 'hollow-knight.apworld', 'browser_download_url' => 'https://example.com/hk.apworld'],
        ]));

        $checker = new ApworldVersionChecker($mock, new NullLogger(), 'ghp_test_token');
        $info = $checker->check($game);

        self::assertInstanceOf(ApworldVersionInfo::class, $info);
        self::assertSame('1.2.0', $info->latestTag);
        self::assertSame('hollow-knight.apworld', $info->assetName);
        self::assertSame(Game::UPDATE_STATUS_UP_TO_DATE, $info->updateStatus);
        self::assertFalse($info->isNewer);
    }

    public function testCheckReturnsNullWhenNoRelease(): void
    {
        $game = $this->makeGame('https://github.com/nicholasb/hollow-knight');
        $mock = new MockHttpClient([
            new MockResponse('{"message":"Not Found"}', ['http_code' => 404]),
        ]);

        $checker = new ApworldVersionChecker($mock, new NullLogger(), 'ghp_test_token');

        self::assertNull($checker->check($game));
    }

    public function testCheckReturnsNullWhenNonGithubUrl(): void
    {
        $game = $this->makeGame('https://example.com/some-repo');
        $mock = new MockHttpClient();

        $checker = new ApworldVersionChecker($mock, new NullLogger(), 'ghp_test_token');

        self::assertNull($checker->check($game));
        self::assertSame(0, $mock->getRequestsCount());
    }

    public function testCheckReturnsNullAndLogsWarningWhenTokenMissing(): void
    {
        $game = $this->makeGame('https://github.com/nicholasb/hollow-knight');
        $mock = new MockHttpClient();

        $logger = new ApworldSpyLogger();
        $checker = new ApworldVersionChecker($mock, $logger, '');

        self::assertNull($checker->check($game));
        self::assertCount(1, $logger->warnings);
        self::assertSame(0, $mock->getRequestsCount());
    }

    public function testCheckThrowsGithubRateLimitExceptionWhenRateLimitLow(): void
    {
        $game = $this->makeGame('https://github.com/nicholasb/hollow-knight');
        $mock = new MockHttpClient($this->releaseResponse('v1.0.0', '2026-01-01T00:00:00Z', [
            ['name' => 'hollow-knight.apworld', 'browser_download_url' => 'https://example.com/hk.apworld'],
        ], 5));

        $checker = new ApworldVersionChecker($mock, new NullLogger(), 'ghp_test_token');

        try {
            $checker->check($game);
            self::fail('Expected GithubRateLimitException');
        } catch (GithubRateLimitException) {
            self::assertSame('1.0.0', $game->getApworldLatestVersion());
        }
    }

    public function testListAssetsCarriesNormalizedReleaseTag(): void
    {
        $game = $this->makeGame('https://github.com/nicholasb/hollow-knight');
        $mock = new MockHttpClient($this->releaseResponse('v2.3.4', '2026-01-01T00:00:00Z', [
            ['name' => 'hollow-knight.apworld', 'browser_download_url' => 'https://example.com/hk.apworld', 'size' => 1024],
            ['name' => 'source.tar.gz', 'browser_download_url' => 'https://example.com/src.tar.gz', 'size' => 2048],
        ]));

        $checker = new ApworldVersionChecker($mock, new NullLogger(), 'ghp_test_token');
        $assets = $checker->listAssets($game);

        self::assertNotNull($assets);
        self::assertCount(1, $assets);
        self::assertSame('hollow-knight.apworld', $assets[0]['name']);
        self::assertSame('2.3.4', $assets[0]['tag']);
    }

    public function testListAssetsForDirectUrlHasNullTag(): void
    {
        $game = $this->makeGame('https://example.com/worlds/foo.apworld');

        $checker = new ApworldVersionChecker(new MockHttpClient(), new NullLogger(), 'ghp_test_token');
        $assets = $checker->listAssets($game);

        self::assertNotNull($assets);
        self::assertCount(1, $assets);
        self::assertNull($assets[0]['tag']);
    }

    public function testMapApworldAssetHashesByTagCoversEveryRelease(): void
    {
        $game = $this->makeGame('https://github.com/nicholasb/hollow-knight');

        $newBytes = 'HK-APWORLD-BYTES-v2';
        $oldBytes = 'HK-APWORLD-BYTES-v1';

        $releasesPage = new MockResponse(
            (string) json_encode([
                [
                    'tag_name' => 'v2.0.0',
                    'name' => 'Release 2',
                    'draft' => false,
                    'assets' => [
                        ['name' => 'hollow-knight.apworld', 'browser_download_url' => 'https://example.com/hk-2.apworld'],
                        ['name' => 'source.tar.gz', 'browser_download_url' => 'https://example.com/src.tar.gz'],
                    ],
                ],
                [
                    'tag_name' => '1.0.0',
                    'name' => 'Release 1',
                    'draft' => false,
                    'assets' => [
                        ['name' => 'hollow-knight.apworld', 'browser_download_url' => 'https://example.com/hk-1.apworld'],
                    ],
                ],
            ]),
            ['response_headers' => ['x-ratelimit-remaining' => ['50']]],
        );

        $mock = new MockHttpClient([
            $releasesPage,
            new MockResponse($newBytes),
            new MockResponse($oldBytes),
        ]);

        $checker = new ApworldVersionChecker($mock, new NullLogger(), 'ghp_test_token');
        $map = $checker->mapApworldAssetHashesByTag($game);

        // The OLD release is mapped too: the scan does not stop at the latest, which is the
        // whole point of matching a possibly-outdated deployed apworld by content.
        self::assertCount(2, $map);
        self::assertSame('2.0.0', $map[hash('sha256', $newBytes)]);
        self::assertSame('1.0.0', $map[hash('sha256', $oldBytes)]);
    }

    public function testMapApworldAssetHashesByTagIsEmptyForDirectUrl(): void
    {
        $game = $this->makeGame('https://example.com/worlds/foo.apworld');

        $checker = new ApworldVersionChecker(new MockHttpClient(), new NullLogger(), 'ghp_test_token');

        self::assertSame([], $checker->mapApworldAssetHashesByTag($game));
    }

    public function testCheckSkipsPreReleases(): void
    {
        // Story 38.5: a pre-release must never become "the latest version", or the daily update would
        // ship a beta to every player.
        $game = $this->makeGame('https://github.com/owner/repo', '1.8.0');
        $checker = new ApworldVersionChecker(new MockHttpClient($this->releasesResponse([
            $this->release('v2.0.0-beta.1', prerelease: true),
            $this->release('v1.9.0'),
        ])), new NullLogger(), 'ghp_test_token');

        $info = $checker->check($game);

        self::assertSame('1.9.0', $info?->latestTag);
        self::assertSame(Game::UPDATE_STATUS_UPDATE_AVAILABLE, $info->updateStatus);
    }

    public function testCheckStillSkipsDrafts(): void
    {
        $game = $this->makeGame('https://github.com/owner/repo', '1.8.0');
        $checker = new ApworldVersionChecker(new MockHttpClient($this->releasesResponse([
            $this->release('v2.0.0', draft: true),
            $this->release('v1.9.0'),
        ])), new NullLogger(), 'ghp_test_token');

        self::assertSame('1.9.0', $checker->check($game)?->latestTag);
    }

    public function testListAssetsSkipsPreReleases(): void
    {
        $game = $this->makeGame('https://github.com/owner/repo');
        $checker = new ApworldVersionChecker(new MockHttpClient($this->releasesResponse([
            $this->release('v2.0.0-rc.1', prerelease: true),
            $this->release('v1.9.0'),
        ])), new NullLogger(), 'ghp_test_token');

        self::assertSame(['1.9.0'], array_column($checker->listAssets($game) ?? [], 'tag'));
    }

    public function testAnOlderLatestReleaseIsNotAnUpdate(): void
    {
        $game = $this->makeGame('https://github.com/owner/repo', 'CrystalProject-v0.17.0');
        $checker = new ApworldVersionChecker(new MockHttpClient($this->releasesResponse([
            $this->release('CrystalProject-v0.16.0'),
        ])), new NullLogger(), 'ghp_test_token');

        $info = $checker->check($game);

        self::assertSame(Game::UPDATE_STATUS_UP_TO_DATE, $info?->updateStatus);
        self::assertFalse($info->isNewer);
    }

    public function testAPrefixedTagIsComparedByItsNumber(): void
    {
        $game = $this->makeGame('https://github.com/owner/repo', 'CrystalProject-v0.17.0');
        $checker = new ApworldVersionChecker(new MockHttpClient($this->releasesResponse([
            $this->release('CrystalProject-v0.18.2'),
        ])), new NullLogger(), 'ghp_test_token');

        $info = $checker->check($game);

        self::assertSame(Game::UPDATE_STATUS_UPDATE_AVAILABLE, $info?->updateStatus);
        self::assertTrue($info->isNewer);
    }

    /**
     * @return array<string, mixed>
     */
    private function release(string $tag, bool $draft = false, bool $prerelease = false): array
    {
        return [
            'tag_name' => $tag,
            'name' => $tag,
            'published_at' => '2026-09-11T22:15:28Z',
            'html_url' => 'https://github.com/owner/repo/releases/tag/'.$tag,
            'draft' => $draft,
            'prerelease' => $prerelease,
            'assets' => [[
                'name' => 'world.apworld',
                'browser_download_url' => 'https://github.com/owner/repo/releases/download/'.$tag.'/world.apworld',
                'size' => 1024,
            ]],
        ];
    }

    /**
     * @param list<array<string, mixed>> $releases
     */
    private function releasesResponse(array $releases): MockResponse
    {
        return new MockResponse((string) json_encode($releases), ['response_headers' => ['x-ratelimit-remaining' => ['50']]]);
    }
}

final class ApworldSpyLogger extends AbstractLogger
{
    /** @var list<string> */
    public array $warnings = [];

    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        if ('warning' === $level) {
            $this->warnings[] = (string) $message;
        }
    }
}
