<?php

namespace Perfbase\SDK\Tests;

use Perfbase\SDK\Config;
use Perfbase\SDK\Perfbase;
use Perfbase\SDK\Tests\Fixtures\InMemoryExtension;
use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass \Perfbase\SDK\Perfbase
 */
class EventsTest extends TestCase
{
    private function perfbase(): Perfbase
    {
        return new Perfbase(Config::new('abc123'), new InMemoryExtension());
    }

    /**
     * @covers ::addEvent
     * @covers ::pause
     * @covers ::resume
     */
    public function testAnExtensionWithoutEventsIsLeftAlone(): void
    {
        if (function_exists('perfbase_event')) {
            $this->markTestSkipped('The installed extension has events');
        }
        $perfbase = $this->perfbase();
        $this->assertFalse($perfbase->addEvent('order_paid', ['items' => 3]));
        $this->assertFalse($perfbase->pause());
        $this->assertFalse($perfbase->resume());
    }

    /**
     * @covers ::addEvent
     * @covers ::pause
     * @covers ::resume
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testEventsAndPausesReachTheExtension(): void
    {
        if (function_exists('perfbase_event')) {
            $this->markTestSkipped('The installed extension has events');
        }
        $GLOBALS['perfbase_calls'] = [];
        require __DIR__ . '/Fixtures/event_functions.php';
        $perfbase = $this->perfbase();
        $this->assertTrue($perfbase->addEvent('order_paid', ['items' => 3]));
        $this->assertTrue($perfbase->addEvent('seen'));
        $this->assertTrue($perfbase->pause());
        $this->assertTrue($perfbase->resume());
        $this->assertSame(
            [['event', 'order_paid', ['items' => 3]], ['event', 'seen', []], ['pause'], ['resume']],
            $GLOBALS['perfbase_calls']
        );
    }
}
