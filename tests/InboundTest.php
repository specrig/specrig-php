<?php

declare(strict_types=1);

namespace Specrig\Tests;

use PHPUnit\Framework\TestCase;
use Specrig\Http\Inbound;
use Specrig\Http\Request;
use Specrig\Http\Response;
use Specrig\Trace;

final class InboundTest extends TestCase
{
    public function testAnAnswerIsNamedByItsStatus(): void
    {
        $trace = new Trace();
        Inbound::exchange($trace, new Request('DELETE', 'http://testserver/orders/8'), fn () => [new Response(204), '/orders/{id}']);

        $record = $trace->records()[0];
        $this->assertSame(['HTTP 204', null], [$record->answered, $record->error]);
    }

    public function testARefusalCarriesNoAnswer(): void
    {
        $trace = new Trace();
        Inbound::exchange($trace, new Request('GET', 'http://testserver/orders/8'), fn () => [new Response(404, [], '{"type":"order_not_found"}'), '/orders/{id}']);

        $record = $trace->records()[0];
        $this->assertSame([null, 'HTTP 404 order_not_found'], [$record->answered, $record->error]);
    }
}
