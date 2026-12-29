<?php

namespace Perfbase\SDK\Tests\Fixtures;

use Perfbase\SDK\Http\HttpClientInterface;
use Perfbase\SDK\SubmitResult;
use RuntimeException;

/**
 * Answers each request with the next scripted status; 0 means "throw".
 */
class ScriptedHttpClient implements HttpClientInterface
{
    /** @var list<int> */
    private array $statuses;

    /** @var list<string> */
    public array $bodies = [];

    /** @param list<int> $statuses */
    public function __construct(array $statuses)
    {
        $this->statuses = $statuses;
    }

    public function post(string $uri, array $options = []): SubmitResult
    {
        $body = $options['body'] ?? '';
        $this->bodies[] = is_string($body) ? $body : '';

        $status = array_shift($this->statuses);
        if ($status === 0 || $status === null) {
            throw new RuntimeException('connection lost');
        }

        return $status < 300
            ? SubmitResult::success($status)
            : SubmitResult::retryableFailure($status, 'refused');
    }
}
