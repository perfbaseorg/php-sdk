<?php

namespace Perfbase\SDK\Tests\Fixtures;

use Perfbase\SDK\Extension\ExtensionInterface;

/**
 * Behaves like the real extension: everything is collected until reset().
 * The "trace" is the JSON of what it holds.
 */
class InMemoryExtension implements ExtensionInterface
{
    /** @var list<string> */
    private array $calls = [];

    /** @var array<string, string> */
    private array $attributes = [];

    public function isAvailable(): bool
    {
        return true;
    }

    public function startSpan(string $spanName, int $flags, array $attributes = []): void
    {
        $this->calls[] = $spanName;
        foreach ($attributes as $key => $value) {
            $this->attributes[$key] = $value;
        }
    }

    public function stopSpan(string $spanName): void
    {
    }

    public function getSpanData(string $spanName = ''): string
    {
        return (string) json_encode(['calls' => $this->calls, 'attributes' => $this->attributes]);
    }

    public function getVersion(): string
    {
        return '0.1.0';
    }

    public function getWireVersion(): int
    {
        return 1;
    }

    public function getFlags(): int
    {
        return 0;
    }

    public function setAttribute(string $key, string $value): void
    {
        $this->attributes[$key] = $value;
    }

    public function reset(): void
    {
        $this->calls = [];
        $this->attributes = [];
    }
}
