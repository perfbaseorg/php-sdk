<?php

namespace Perfbase\SDK\Tests;

use Mockery;
use Mockery\MockInterface;
use Perfbase\SDK\Config;
use Perfbase\SDK\Exception\PerfbaseException;
use Perfbase\SDK\Exception\PerfbaseExtensionException;
use Perfbase\SDK\Exception\PerfbaseInvalidSpanException;
use Perfbase\SDK\Extension\ExtensionInterface;
use Perfbase\SDK\Http\ApiClient;
use Perfbase\SDK\Perfbase;
use Perfbase\SDK\SubmitResult;

/**
 * @coversDefaultClass \Perfbase\SDK\Perfbase
 */
class PerfbaseTest extends BaseTest
{
    private MockInterface $mockExtension;
    private MockInterface $mockApiClient;
    private Config $config;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mockExtension = Mockery::mock(ExtensionInterface::class);
        $this->mockApiClient = Mockery::mock(ApiClient::class);
        $this->config = Config::fromArray([
            'api_key' => 'test-api-key',
            'api_url' => 'https://test.example.com'
        ]);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * @covers ::__construct
     * @covers ::ensureIsAvailable
     */
    public function testConstructorWithAvailableExtension(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('reset')->once(); // Called by destructor

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);

        $this->assertInstanceOf(Perfbase::class, $perfbase);
    }

    /**
     * @covers ::__construct
     * @covers ::ensureIsAvailable
     */
    public function testConstructorThrowsExceptionWhenExtensionUnavailable(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(false);

        $this->expectException(PerfbaseExtensionException::class);
        $this->expectExceptionMessage('Perfbase extension is not available.');

        new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);
    }

    /**
     * @covers ::startTraceSpan
     * @covers ::validateSpanName
     */
    public function testStartTraceSpanWithValidName(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('startSpan')->once()->with('test-span', $this->config->getFlags(), []);
        $this->mockExtension->shouldReceive('reset')->once(); // Called by destructor

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);

        $perfbase->startTraceSpan('test-span');

        // Verify span is active using reflection
        $activeSpanNames = $this->getPrivateFieldValue($perfbase, 'activeSpanNames');
        $this->assertContains('test-span', $activeSpanNames);
    }

    /**
     * @covers ::startTraceSpan
     * @covers ::validateSpanName
     */
    public function testStartTraceSpanWithEmptyNameUsesDefault(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('startSpan')->once()->with('default', $this->config->getFlags(), []);
        $this->mockExtension->shouldReceive('reset')->once(); // Called by destructor

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);

        $perfbase->startTraceSpan('  ');

        $activeSpanNames = $this->getPrivateFieldValue($perfbase, 'activeSpanNames');
        $this->assertContains('default', $activeSpanNames);
    }

    /**
     * @covers ::startTraceSpan
     */
    public function testStartTraceSpanWarnsWhenSpanAlreadyActive(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('startSpan')->once()->with('test-span', $this->config->getFlags(), []);
        $this->mockExtension->shouldReceive('reset')->once(); // Called by destructor

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);

        // Start span first time
        $perfbase->startTraceSpan('test-span');

        // Capture warnings using a custom error handler
        $warningTriggered = false;
        $warningMessage = '';

        set_error_handler(function ($errno, $errstr) use (&$warningTriggered, &$warningMessage) {
            if ($errno === E_USER_WARNING) {
                $warningTriggered = true;
                $warningMessage = $errstr;
            }
            return true; // Suppress the warning
        });

        // Attempt to start same span again should trigger warning
        $perfbase->startTraceSpan('test-span');

        // Restore original error handler
        restore_error_handler();

        // Assert that warning was triggered with correct message
        $this->assertTrue($warningTriggered, 'Expected warning was not triggered');
        $this->assertStringContainsString('Perfbase: Attempted to start span "test-span" which is already active.', $warningMessage);
    }

    /**
     * @covers ::stopTraceSpan
     * @covers ::isSpanActive
     * @covers ::validateSpanName
     */
    public function testStopTraceSpanWhenActive(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('startSpan')->once()->with('test-span', $this->config->getFlags(), []);
        $this->mockExtension->shouldReceive('stopSpan')->once()->with('test-span');
        $this->mockExtension->shouldReceive('reset')->once(); // Called by destructor

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);

        $perfbase->startTraceSpan('test-span');
        $result = $perfbase->stopTraceSpan('test-span');

        $this->assertTrue($result);

        // Verify span is no longer active
        $activeSpanNames = $this->getPrivateFieldValue($perfbase, 'activeSpanNames');
        $this->assertNotContains('test-span', $activeSpanNames);
    }

    /**
     * @covers ::stopTraceSpan
     * @covers ::isSpanActive
     */
    public function testStopTraceSpanWhenNotActive(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('reset')->once(); // Called by destructor

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);

        $result = $perfbase->stopTraceSpan('non-existent-span');

        $this->assertFalse($result);
    }

    /**
     * @covers ::setFlags
     */
    public function testSetFlags(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('reset')->once(); // Called by destructor

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);

        $perfbase->setFlags(1024);

        $config = $this->getPrivateFieldValue($perfbase, 'config');
        $this->assertEquals(1024, $config->getFlags());
    }

    /**
     * @covers ::setFlags
     */
    public function testSetFlagsThrowsWhenFlagsInvalid(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('reset')->once();

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);

        $this->expectException(\Perfbase\SDK\Exception\PerfbaseInvalidConfigException::class);
        $perfbase->setFlags(-1);
    }

    /**
     * @covers ::getTraceData
     */
    public function testGetTraceData(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('getSpanData')->once()->andReturn('trace-data');
        $this->mockExtension->shouldReceive('reset')->once(); // Called by destructor

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);

        $result = $perfbase->getTraceData();

        $this->assertEquals('trace-data', $result);
    }

    /**
     * @covers ::getTraceData
     */
    public function testGetTraceDataThrowsWhenSpanSpecificDataRequested(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('getSpanData')->never();
        $this->mockExtension->shouldReceive('reset')->once();

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);

        $this->expectException(PerfbaseException::class);
        $this->expectExceptionMessage('Span-specific trace data retrieval is not supported');
        $perfbase->getTraceData('some-span');
    }

    /**
     * @covers ::submitTrace
     * @covers ::reset
     */
    public function testSubmitTraceResetsOnSuccess(): void
    {
        $extensionData = 'test-binary-data';
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('getFlags')->once()->andReturn(0);
        $this->mockExtension->shouldReceive('setAttribute')->once()->with('feature_flags', '0');
        $this->mockExtension->shouldReceive('getSpanData')->once()->andReturn($extensionData);
        $this->mockExtension->shouldReceive('getWireVersion')->once()->andReturn(1);
        $this->mockExtension->shouldReceive('getVersion')->once()->andReturn('0.1.0');
        $this->mockExtension->shouldReceive('reset')->twice(); // Called by submitTrace and destructor
        $this->mockApiClient->shouldReceive('submitTrace')
            ->once()
            ->with($extensionData, '0.1.0', 1, Mockery::pattern('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/'))
            ->andReturn(SubmitResult::success(202));

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);
        $result = $perfbase->submitTrace();

        $this->assertTrue($result->isSuccess());
    }

    /**
     * @covers ::submitTrace
     */
    public function testSubmitTraceResetsOnFailure(): void
    {
        $extensionData = 'test-binary-data';
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('startSpan')->once();
        $this->mockExtension->shouldReceive('getFlags')->once()->andReturn(0);
        $this->mockExtension->shouldReceive('setAttribute')->once()->with('feature_flags', '0');
        $this->mockExtension->shouldReceive('getSpanData')->once()->andReturn($extensionData);
        $this->mockExtension->shouldReceive('getWireVersion')->once()->andReturn(1);
        $this->mockExtension->shouldReceive('getVersion')->once()->andReturn('0.1.0');
        $this->mockExtension->shouldReceive('reset')->twice(); // Called by submitTrace and destructor
        $this->mockApiClient->shouldReceive('submitTrace')
            ->once()
            ->with($extensionData, '0.1.0', 1, Mockery::pattern('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/'))
            ->andReturn(SubmitResult::retryableFailure(503, 'Service Unavailable'));

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);
        $perfbase->startTraceSpan('test-span');
        $result = $perfbase->submitTrace();

        $this->assertTrue($result->isRetryable());

        // Verify nothing of the failed trace is kept
        $activeSpanNames = $this->getPrivateFieldValue($perfbase, 'activeSpanNames');
        $this->assertSame([], $activeSpanNames);
    }

    /**
     * @covers ::reset
     */
    public function testReset(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('startSpan')->once()->with('test-span', $this->config->getFlags(), []);
        $this->mockExtension->shouldReceive('reset')->twice(); // Called manually and by destructor

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);

        $perfbase->startTraceSpan('test-span');
        $perfbase->reset();

        // Verify active spans are cleared
        $activeSpanNames = $this->getPrivateFieldValue($perfbase, 'activeSpanNames');
        $this->assertEmpty($activeSpanNames);
    }

    /**
     * @covers ::isExtensionAvailable
     */
    public function testIsExtensionAvailable(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->twice()->andReturn(true);
        $this->mockExtension->shouldReceive('reset')->once(); // Called by destructor

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);

        $this->assertTrue($perfbase->isExtensionAvailable());
    }

    /**
     * @covers ::__destruct
     */
    public function testDestructorCallsReset(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('reset')->once();

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);

        // Trigger destructor
        unset($perfbase);

        $this->assertTrue(true); // Verify destructor was called without issues
    }

    /**
     * @covers ::submitTrace
     */
    public function testSubmitTraceThrowsWhenExtensionReturnsInvalidWireVersion(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('getFlags')->once()->andReturn(0);
        $this->mockExtension->shouldReceive('setAttribute')->once()->with('feature_flags', '0');
        $this->mockExtension->shouldReceive('getSpanData')->once()->andReturn('binary-data');
        $this->mockExtension->shouldReceive('getWireVersion')->once()->andReturn(0);
        $this->mockExtension->shouldReceive('reset')->twice(); // submitTrace and destructor

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);

        $this->expectException(PerfbaseException::class);
        $this->expectExceptionMessage('invalid wire version');
        $perfbase->submitTrace();
    }

    /**
     * @covers ::submitTrace
     */
    public function testSubmitTraceThrowsWhenExtensionReturnsInvalidReleaseVersion(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('getFlags')->once()->andReturn(0);
        $this->mockExtension->shouldReceive('setAttribute')->once()->with('feature_flags', '0');
        $this->mockExtension->shouldReceive('getSpanData')->once()->andReturn('binary-data');
        $this->mockExtension->shouldReceive('getWireVersion')->once()->andReturn(1);
        $this->mockExtension->shouldReceive('getVersion')->once()->andReturn('');
        $this->mockExtension->shouldReceive('reset')->twice(); // submitTrace and destructor

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);

        $this->expectException(PerfbaseException::class);
        $this->expectExceptionMessage('invalid release version');
        $perfbase->submitTrace();
    }

    /**
     * @covers ::submitTrace
     */
    public function testSubmitTraceThrowsWhenExtensionReturnsEmpty(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('getFlags')->once()->andReturn(0);
        $this->mockExtension->shouldReceive('setAttribute')->once()->with('feature_flags', '0');
        $this->mockExtension->shouldReceive('getSpanData')->once()->andReturn('');
        $this->mockExtension->shouldReceive('getVersion')->never();
        $this->mockExtension->shouldReceive('getWireVersion')->never();
        $this->mockExtension->shouldReceive('reset')->twice(); // submitTrace and destructor

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);

        $this->expectException(PerfbaseException::class);
        $this->expectExceptionMessage('empty trace data');
        $perfbase->submitTrace();
    }

    /**
     * @covers ::setAttribute
     */
    public function testSetAttribute(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('setAttribute')->once()->with('test_key', 'test_value');
        $this->mockExtension->shouldReceive('reset')->once(); // destructor

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);
        $perfbase->setAttribute('test_key', 'test_value');

        // Mockery will verify setAttribute was called with the correct arguments
        $this->assertTrue(true);
    }

    /**
     * @covers ::startTraceSpan
     */
    public function testStartTraceSpanWithAttributes(): void
    {
        $attrs = ['key1' => 'val1', 'key2' => 'val2'];
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('startSpan')->once()->with('my-span', $this->config->getFlags(), $attrs);
        $this->mockExtension->shouldReceive('reset')->once();

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);
        $perfbase->startTraceSpan('my-span', $attrs);

        $activeSpanNames = $this->getPrivateFieldValue($perfbase, 'activeSpanNames');
        $this->assertContains('my-span', $activeSpanNames);
    }

    /**
     * @covers ::stopTraceSpan
     */
    public function testStopTraceSpanWithEmptyNameUsesDefault(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('startSpan')->once()->with('default', $this->config->getFlags(), []);
        $this->mockExtension->shouldReceive('stopSpan')->once()->with('default');
        $this->mockExtension->shouldReceive('reset')->once();

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);
        $perfbase->startTraceSpan('');
        $result = $perfbase->stopTraceSpan('');

        $this->assertTrue($result);
    }

    /**
     * @covers ::isAvailable
     */
    public function testIsAvailableStaticReturnsTrueWhenExtensionLoaded(): void
    {
        $result = Perfbase::isAvailable();

        if (\extension_loaded('perfbase')) {
            $this->assertTrue($result);
        } else {
            $this->assertFalse($result);
        }
    }

    /**
     * @covers ::isExtensionAvailable
     */
    public function testIsExtensionAvailableReturnsFalse(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')
            ->once()->andReturn(true)  // constructor
            ->shouldReceive('isAvailable')
            ->once()->andReturn(false); // isExtensionAvailable call
        $this->mockExtension->shouldReceive('reset')->once();

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);
        $this->assertFalse($perfbase->isExtensionAvailable());
    }

    /**
     * @covers ::startTraceSpan
     */
    public function testStartTraceSpanThrowsWhenSpanNameInvalid(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('startSpan')->never();
        $this->mockExtension->shouldReceive('reset')->once();

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);

        $this->expectException(PerfbaseInvalidSpanException::class);
        $perfbase->startTraceSpan('bad/span');
    }

    /**
     * @covers ::stopTraceSpan
     */
    public function testStopTraceSpanThrowsWhenSpanNameInvalid(): void
    {
        $this->mockExtension->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->mockExtension->shouldReceive('reset')->once();

        $perfbase = new Perfbase($this->config, $this->mockExtension, $this->mockApiClient);

        $this->expectException(PerfbaseInvalidSpanException::class);
        $perfbase->stopTraceSpan('bad/span');
    }
}
