<?php

namespace Perfbase\SDK;

use Perfbase\SDK\Exception\PerfbaseExtensionException;
use Perfbase\SDK\Exception\PerfbaseException;
use Perfbase\SDK\Exception\PerfbaseInvalidConfigException;
use Perfbase\SDK\Exception\PerfbaseInvalidSpanException;
use Perfbase\SDK\Extension\ExtensionInterface;
use Perfbase\SDK\Extension\PerfbaseExtension;
use Perfbase\SDK\Http\ApiClient;
use Perfbase\SDK\SubmitResult;
use Perfbase\SDK\Utils\PackageUtils;

/**
 * Main client class for the Perfbase SDK
 *
 * This class provides the primary interface for interacting with the Perfbase
 * profiling system. It handles starting and stopping profiling sessions and
 * sending the collected data to the Perfbase API.
 *
 * @package Perfbase\SDK
 */
class Perfbase
{
    /**
     * @deprecated It has the number of an old release. Use version()
     */
    public const VERSION = '1.9.0';

    /**
     * The name of this package
     */
    private const PACKAGE = 'perfbase/php-sdk';

    /**
     * The default span name used when starting a profiling session
     */
    private const DEFAULT_SPAN_NAME = 'default';

    /**
     * The extension interface for profiling operations
     * @var ExtensionInterface
     */
    private ExtensionInterface $extension;

    /**
     * Manages the connection to the Perfbase API
     * @var ApiClient $apiClient
     */
    private ApiClient $apiClient;

    /**
     * The configuration object for the Perfbase SDK
     * @var Config $config
     */
    private Config $config;

    /**
     * Currently active span names
     * @var array<string>
     */
    private array $activeSpanNames = [];

    /**
     * The version of the Perfbase SDK that is installed, such as `1.10.0`
     * @return string
     */
    public static function version(): string
    {
        return PackageUtils::getInstalledVersion(self::PACKAGE);
    }

    /**
     * Initialises the Perfbase SDK with the provided configuration
     * @param Config $config
     * @param ExtensionInterface|null $extension
     * @param ApiClient|null $apiClient
     * @throws PerfbaseExtensionException
     * @throws PerfbaseInvalidConfigException
     */
    public function __construct(Config $config, ?ExtensionInterface $extension = null, ?ApiClient $apiClient = null)
    {
        // Use provided extension or create default
        $this->extension = $extension ?? new PerfbaseExtension();
        
        // Check if the Perfbase extension is available
        $this->ensureIsAvailable();

        // Validate the configuration
        $config->validate();

        // Set the configuration
        $this->config = $config;

        // Create or use provided API client
        $this->apiClient = $apiClient ?? new ApiClient($config);
    }

    /**
     * Ensures that the Perfbase extension is available
     *
     * @return void
     * @throws PerfbaseExtensionException
     */
    private function ensureIsAvailable(): void
    {
        if (!$this->extension->isAvailable()) {
            throw new PerfbaseExtensionException('Perfbase extension is not available.');
        }
    }

    /**
     * Starts a profiling span with optional attributes
     *
     * @param string $spanName The name of the span to start profiling
     * @param array<string, string> $attributes Initial attributes for the span
     * @throws PerfbaseInvalidSpanException
     */
    public function startTraceSpan(string $spanName, array $attributes = []): void
    {
        $spanName = $this->validateSpanName($spanName);

        // Check to see if span is already active
        if (in_array($spanName, $this->activeSpanNames, true)) {
            trigger_error(sprintf('Perfbase: Attempted to start span "%s" which is already active.', $spanName), E_USER_WARNING);
            return;
        }

        // Set the state to active
        $this->activeSpanNames[] = $spanName;
        $this->extension->startSpan($spanName, $this->config->getFlags(), $attributes);
    }

    /**
     * Stops the profiling session
     *
     * @param string $spanName The name of the span to stop profiling
     * @return bool Will equal true if the span was successfully stopped, false if it was not active.
     * @throws PerfbaseInvalidSpanException
     */
    public function stopTraceSpan(string $spanName): bool
    {
        $spanName = $this->validateSpanName($spanName);

        // Check to see if span is active
        if (!$this->isSpanActive($spanName)) {
            return false;
        }

        // Remove from active spans
        $this->activeSpanNames = array_values(array_filter($this->activeSpanNames, fn($name) => $name !== $spanName));
        $this->extension->stopSpan($spanName);

        return true;
    }

    /**
     * Checks if the span is active
     *
     * @param string $spanName
     * @return bool
     */
    private function isSpanActive(string $spanName): bool
    {
        return in_array($spanName, $this->activeSpanNames, true);
    }

    /**
     * Sets the flags for the Perfbase profiler
     */
    public function setFlags(int $flags): void
    {
        $this->config = $this->config->withFlags($flags);
    }

    /**
     * Sends collected profiling data to the API.
     *
     * The trace is cleared in every case: success, refusal, or an exception.
     * A failed trace is not kept in the extension, so it can never end up in
     * the next one.
     *
     * @return SubmitResult
     * @throws PerfbaseException When the extension returns no trace data or an invalid version.
     */
    public function submitTrace(): SubmitResult
    {
        try {
            // Snapshot the combined feature flags before reading the trace
            // data — the UI uses this to explain missing columns (zero CPU
            // times, coarse-clock quantized wall times, etc). Attached as a
            // regular trace attribute so it rides along in the MessagePack
            // payload's `a` block; the receiver parses it back to an int.
            $this->extension->setAttribute('feature_flags', (string) $this->extension->getFlags());

            $traceData = $this->getTraceData();

            if ($traceData === '') {
                throw new PerfbaseException('Extension returned empty trace data');
            }

            $wireVersion = $this->extension->getWireVersion();
            if ($wireVersion <= 0) {
                throw new PerfbaseException('Extension returned invalid wire version');
            }

            $extensionVersion = $this->extension->getVersion();
            if ($extensionVersion === '') {
                throw new PerfbaseException('Extension returned invalid release version');
            }

            return $this->apiClient->submitTrace(
                $traceData,
                $extensionVersion,
                $wireVersion,
                gmdate('Y-m-d\TH:i:s\Z')
            );
        } finally {
            $this->reset();
        }
    }

    /**
     * Retrieves the trace data collected during the profiling session.
     *
     * The current extension only supports whole-trace retrieval.
     *
     * @param string $spanName Optional span name to get data for specific span.
     * @deprecated Non-empty span names are not supported and will throw.
     * @return string
     */
    public function getTraceData(string $spanName = ''): string
    {
        if ($spanName !== '') {
            throw new PerfbaseException('Span-specific trace data retrieval is not supported by the current extension');
        }

        return $this->extension->getSpanData($spanName);
    }

    /**
     * Resets the trace session
     * @return void
     */
    public function reset(): void
    {
        $this->activeSpanNames = [];
        $this->extension->reset();
    }

    /**
     * Cleans up the trace session before destruction
     */
    public function __destruct()
    {
        try {
            $this->reset();
        } catch (\Throwable $e) {
            // Destructors must not throw during shutdown.
        }
    }

    /**
     * Check if the extension is available
     * @return bool
     */
    public function isExtensionAvailable(): bool
    {
        return $this->extension->isAvailable();
    }

    /**
     * Static method to check if Perfbase is available
     * This is for backward compatibility with older versions
     * @return bool
     */
    public static function isAvailable(): bool
    {
        try {
            $extension = new PerfbaseExtension();
            return $extension->isAvailable();
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Sets an attribute for the current trace
     * @param string $key
     * @param string $value
     * @return void
     */
    public function setAttribute(string $key, string $value): void
    {
        $this->extension->setAttribute($key, $value);
    }

    /**
     * Marks a moment in the trace, such as an order that was paid.
     *
     * @param string $name
     * @param array<array-key, mixed> $data Texts, numbers and booleans to keep with it
     * @return bool False when nothing is being recorded or the extension is too old
     */
    public function addEvent(string $name, array $data = []): bool
    {
        return function_exists('perfbase_event') && perfbase_event($name, $data);
    }

    /**
     * Stops recording until resume(), for example around code that is not of
     * interest. Functions that are running are not billed for the time.
     *
     * @return bool False when nothing is being recorded or the extension is too old
     */
    public function pause(): bool
    {
        return function_exists('perfbase_pause') && perfbase_pause();
    }

    /**
     * Records again after pause().
     *
     * @return bool False when the trace was not paused or the extension is too old
     */
    public function resume(): bool
    {
        return function_exists('perfbase_resume') && perfbase_resume();
    }

    /**
     * @throws PerfbaseInvalidSpanException
     */
    private function validateSpanName(string $spanName): string
    {
        $normalizedSpanName = trim($spanName);

        if ($normalizedSpanName === '') {
            return self::DEFAULT_SPAN_NAME;
        }

        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $normalizedSpanName)) {
            throw new PerfbaseInvalidSpanException(
                'Span name must be 1-64 characters and contain only letters, numbers, hyphens, and underscores'
            );
        }

        return $normalizedSpanName;
    }

}
