<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use Symfony\Component\HttpClient\DecoratorTrait;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Story 33.35: re-cuts a streamed request body into small pieces before curl reads it.
 *
 * A multipart form built from a string (`FormDataPart::bodyToIterable()`) yields a whole apworld as one chunk. curl
 * then reads it 16 KiB at a time, and Symfony's `CurlHttpClient::readRequestBody()` keeps the rest with
 * `substr($buffer, $length)`: a fresh copy of the remaining tens of MiB on every read, which pushed an apworld import
 * past the 128 MiB of a PHP worker (Bugsink API-3, `tried to allocate 44654592 bytes`). Yielding 64 KiB pieces keeps
 * that buffer small, and the file is only held once - by the caller.
 */
final class ChunkedRequestBodyHttpClient implements HttpClientInterface
{
    use DecoratorTrait;

    public const int CHUNK_SIZE = 65536;

    /**
     * @param array<mixed> $options
     */
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        $body = $options['body'] ?? null;
        if (is_iterable($body) && !\is_array($body)) {
            $options['body'] = self::rechunk($body);
        }

        return $this->client->request($method, $url, $options);
    }

    /**
     * @param iterable<mixed> $body
     *
     * @return \Generator<int, string>
     */
    private static function rechunk(iterable $body): \Generator
    {
        foreach ($body as $chunk) {
            if ($chunk instanceof \Stringable) {
                $chunk = (string) $chunk;
            }
            // Dropping it would send a truncated body without a word (story 33.35 review).
            if (!\is_string($chunk)) {
                throw new \InvalidArgumentException(sprintf('A request body chunk must be a string, %s given.', get_debug_type($chunk)));
            }
            $length = \strlen($chunk);
            for ($offset = 0; $offset < $length; $offset += self::CHUNK_SIZE) {
                yield substr($chunk, $offset, self::CHUNK_SIZE);
            }
        }
    }
}
