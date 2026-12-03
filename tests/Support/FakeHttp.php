<?php

declare(strict_types=1);

namespace Tests\Support;

use LogicException;
use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

use function array_shift;
use function json_decode;
use function json_encode;

use const JSON_THROW_ON_ERROR;

/**
 * A PSR-18 client answering from a queue and keeping what it was sent.
 */
final class FakeHttp implements ClientInterface
{
    /**
     * @var list<RequestInterface>
     */
    public array $requests = [];

    /**
     * @var list<(callable(RequestInterface): ResponseInterface)|ResponseInterface|Throwable>
     */
    private array $answers = [];

    /**
     * @param array<mixed> $body
     * @param array<string, string> $headers
     */
    public function json(array $body, int $status = 200, array $headers = []): self
    {
        $this->answers[] = new Response($status, $headers, json_encode($body, JSON_THROW_ON_ERROR));

        return $this;
    }

    /**
     * @param array<string, string> $headers
     */
    public function raw(string $body, int $status = 200, array $headers = []): self
    {
        $this->answers[] = new Response($status, $headers, $body);

        return $this;
    }

    public function fail(Throwable $exception): self
    {
        $this->answers[] = $exception;

        return $this;
    }

    /**
     * Answers with the texts sent, through $translate.
     *
     * @param callable(string): string $translate
     */
    public function echo(callable $translate, string $detected = 'EN'): self
    {
        $this->answers[] = static function (RequestInterface $request) use ($translate, $detected): ResponseInterface {
            /** @var array{text: list<string>} $body */
            $body = json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR);
            $translations = [];

            foreach ($body['text'] as $text) {
                $translations[] = ['detected_source_language' => $detected, 'text' => $translate($text)];
            }

            return new Response(200, [], json_encode(['translations' => $translations], JSON_THROW_ON_ERROR));
        };

        return $this;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $answer = array_shift($this->answers) ?? throw new LogicException('No answer left for ' . $request->getUri());

        if ($answer instanceof Throwable) {
            throw $answer;
        }

        return $answer instanceof ResponseInterface ? $answer : $answer($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function body(int $index): array
    {
        /** @var array<string, mixed> */
        return json_decode((string) $this->requests[$index]->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }
}
