<?php

namespace Perfbase\SDK\Tests;

use Perfbase\SDK\Config;
use Perfbase\SDK\Http\ApiClient;
use Perfbase\SDK\Perfbase;
use Perfbase\SDK\Tests\Fixtures\InMemoryExtension;
use Perfbase\SDK\Tests\Fixtures\ScriptedHttpClient;
use RuntimeException;

/**
 * A trace that could not be sent must not leak into the next one.
 *
 * @coversDefaultClass \Perfbase\SDK\Perfbase
 */
class TraceClearingTest extends BaseTest
{
    /**
     * @covers ::submitTrace
     */
    public function testRefusedUploadIsNotPartOfTheNextTrace(): void
    {
        $this->assertSecondTraceHoldsOnlyItsOwn(new ScriptedHttpClient([429, 202]));
    }

    /**
     * @covers ::submitTrace
     */
    public function testThrowingUploadIsNotPartOfTheNextTrace(): void
    {
        $this->assertSecondTraceHoldsOnlyItsOwn(new ScriptedHttpClient([0, 202]));
    }

    private function assertSecondTraceHoldsOnlyItsOwn(ScriptedHttpClient $http): void
    {
        $config = Config::new('test-api-key');
        $perfbase = new Perfbase($config, new InMemoryExtension(), new ApiClient($config, $http));

        $perfbase->startTraceSpan('first-job', ['owner' => 'markerA1@example.test']);
        $perfbase->stopTraceSpan('first-job');
        try {
            $this->assertFalse($perfbase->submitTrace()->isSuccess());
        } catch (RuntimeException $e) {
            $this->assertSame('connection lost', $e->getMessage());
        }

        $perfbase->startTraceSpan('second-job');
        $perfbase->stopTraceSpan('second-job');
        $this->assertTrue($perfbase->submitTrace()->isSuccess());

        $this->assertSame(
            '{"calls":["second-job"],"attributes":{"feature_flags":"0"}}',
            $http->bodies[1]
        );
    }
}
