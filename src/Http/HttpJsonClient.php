<?php

declare(strict_types=1);

namespace EugeneErg\DeepLIcuI18nTranslator\Http;

use Closure;
use EugeneErg\DeepLIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\DeepLIcuI18nTranslator\Exceptions\TransportException;
use JsonException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

use function is_array;
use function json_decode;
use function json_encode;
use function mb_substr;
use function usleep;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Sends JSON and decodes the JSON answer, asking again on temporary errors. Headers, and so the key,
 * never get into exceptions.
 */
final readonly class HttpJsonClient
{
    /**
     * @var Closure(float): void
     */
    private Closure $sleep;

    /**
     * @param (Closure(float): void)|null $sleep waits the given seconds; replaced in tests
     */
    public function __construct(
        private ClientInterface $client,
        private RequestFactoryInterface $requestFactory,
        private StreamFactoryInterface $streamFactory,
        private RetryPolicy $retryPolicy = new RetryPolicy(),
        Closure|null $sleep = null,
    ) {
        $this->sleep = $sleep ?? static function (float $seconds): void {
            usleep((int) ($seconds * 1_000_000));
        };
    }

    /**
     * @return array<mixed>
     *
     * @throws InvalidResponseException
     */
    private static function decode(string $content): array
    {
        try {
            $decoded = json_decode($content, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidResponseException('DeepL answered with invalid JSON.', previous: $exception);
        }

        return is_array($decoded) ? $decoded : throw new InvalidResponseException('DeepL answered with a JSON scalar.');
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     *
     * @return array<mixed>
     *
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function post(string $url, array $body, array $headers = []): array
    {
        $request = $this->requestFactory->createRequest('POST', $url)
            ->withHeader('Content-Type', 'application/json')
            ->withBody($this->streamFactory->createStream(
                json_encode($body, JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),
            ));

        return $this->send($request, $headers);
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<mixed>
     *
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function get(string $url, array $headers = []): array
    {
        return $this->send($this->requestFactory->createRequest('GET', $url), $headers);
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<mixed>
     *
     * @throws InvalidResponseException
     * @throws TransportException
     */
    private function send(RequestInterface $request, array $headers): array
    {
        $request = $request->withHeader('Accept', 'application/json');

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        for ($attempt = 1;; ++$attempt) {
            try {
                $response = $this->client->sendRequest($request);
            } catch (ClientExceptionInterface $exception) {
                throw new TransportException('The request to DeepL failed: ' . $exception->getMessage(), previous: $exception);
            }

            $status = $response->getStatusCode();
            $content = (string) $response->getBody();

            if ($status < 400) {
                return self::decode($content);
            }

            if (!$this->retryPolicy->shouldRetry($status, $attempt)) {
                throw new TransportException(
                    ($status === 456 ? 'The DeepL character quota is used up' : "DeepL answered HTTP {$status}") . ': ' . mb_substr($content, 0, 500),
                    $status,
                );
            }

            ($this->sleep)($this->retryPolicy->delay($attempt, $response->getHeaderLine('Retry-After')));
        }
    }
}
