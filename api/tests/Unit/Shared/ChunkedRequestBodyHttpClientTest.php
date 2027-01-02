<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Infrastructure\Http\ChunkedRequestBodyHttpClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;

/**
 * Story 33.35: a multipart body built from a string reaches curl as one huge chunk, which its read buffer copies
 * on every read. The decorator hands it over in small pieces, byte for byte.
 */
final class ChunkedRequestBodyHttpClientTest extends TestCase
{
    public function testAStreamedBodyReachesTheClientInSmallPiecesAndIntact(): void
    {
        $file = str_repeat('apworld!', 100_000); // 800 kB, a single chunk once in the form
        $form = new FormDataPart(['file' => new DataPart($file, 'game.apworld', 'application/octet-stream')]);

        $sent = $this->send($form->bodyToIterable());

        self::assertGreaterThan(1, \count($sent));
        foreach ($sent as $piece) {
            self::assertLessThanOrEqual(ChunkedRequestBodyHttpClient::CHUNK_SIZE, \strlen($piece));
        }
        self::assertSame($form->bodyToString(), implode('', $sent));
    }

    public function testAStringOrAFormArrayBodyIsLeftAlone(): void
    {
        $received = [];
        $client = new ChunkedRequestBodyHttpClient(new MockHttpClient(static function (string $method, string $url, array $options) use (&$received): MockResponse {
            $received[] = $options['body'];

            return new MockResponse('{}');
        }));

        $client->request('POST', 'http://runner/a', ['body' => 'plain']);
        $client->request('POST', 'http://runner/b', ['body' => ['field' => 'value']]);

        self::assertSame(['plain', 'field=value'], $received);
    }

    public function testAStringableChunkIsSentAndAnyOtherValueStopsTheRequest(): void
    {
        $stringable = new class implements \Stringable {
            public function __toString(): string
            {
                return 'world';
            }
        };
        self::assertSame('hello world', implode('', $this->send(self::stream(['hello ', $stringable]))));

        // Story 33.35 review: it used to be dropped, and the upload went out truncated.
        $messages = [];
        try {
            $this->send(self::stream(['hello', 42]));
        } catch (\Throwable $e) {
            for ($cause = $e; null !== $cause; $cause = $cause->getPrevious()) {
                $messages[] = $cause->getMessage();
            }
        }
        self::assertStringContainsString('must be a string, int given', implode(' | ', $messages));
    }

    /**
     * An array body is form fields to Symfony: a streamed one is a generator.
     *
     * @param list<mixed> $chunks
     *
     * @return \Generator<int, mixed>
     */
    private static function stream(array $chunks): \Generator
    {
        yield from $chunks;
    }

    /**
     * @param iterable<mixed> $body
     *
     * @return list<string> the pieces the inner client read
     */
    private function send(iterable $body): array
    {
        $pieces = [];
        $client = new ChunkedRequestBodyHttpClient(new MockHttpClient(static function (string $method, string $url, array $options) use (&$pieces): MockResponse {
            // Symfony turns an iterable body into a reader closure: call it the way curl does until it runs dry.
            $read = $options['body'];
            self::assertInstanceOf(\Closure::class, $read);
            while ('' !== ($piece = $read(16384))) {
                self::assertIsString($piece);
                $pieces[] = $piece;
            }

            return new MockResponse('{}');
        }));

        $client->request('POST', 'http://runner/apworlds', ['body' => $body])->getStatusCode();

        return $pieces;
    }
}
