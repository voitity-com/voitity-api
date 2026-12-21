<?php

namespace Tests\Unit\Classes\LumiluCharacter;

use App\Support\Lumilu\ClientAddress;
use Illuminate\Http\Request;
use Tests\TestCase;

final class ClientAddressTest extends TestCase
{
    public function test_address_is_taken_only_from_trusted_ingress_and_rightmost_untrusted_hop(): void
    {
        config(['lumilu.trusted_proxy_cidrs' => ['172.31.80.0/20', '172.31.0.0/20']]);
        foreach ([
            ['203.0.113.5', '198.51.100.6', '203.0.113.5'],
            ['172.31.6.26', '198.51.100.6', '198.51.100.6'],
            ['172.31.6.26', '192.0.2.9, 198.51.100.6', '198.51.100.6'],
            ['172.31.6.26', '192.0.2.9, 198.51.100.6, 172.31.87.178', '198.51.100.6'],
            ['172.31.6.26', '2001:db8::9', '2001:db8::9'],
            ['172.31.6.26', 'invalid', '172.31.6.26'],
            ['172.31.6.26', '', '172.31.6.26'],
        ] as [$remote, $forwarded, $expected]) {
            $request = Request::create('/api/v1/lumilu/health', server: ['REMOTE_ADDR' => $remote, 'HTTP_X_FORWARDED_FOR' => $forwarded]);
            $this->assertSame($expected, ClientAddress::from($request));
        }
    }
}
