<?php

namespace App\Support\Lumilu;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

final class ClientAddress
{
    public static function from(Request $request): string
    {
        $address = (string) $request->server('REMOTE_ADDR', '');
        $trusted = config('lumilu.trusted_proxy_cidrs', []);
        $chain = explode(',', (string) $request->header('X-Forwarded-For', ''));
        // ALB appends the real source to the right. Ignore any untrusted prefix.
        while ($chain && $trusted && IpUtils::checkIp($address, $trusted)) {
            $next = trim(array_pop($chain));
            if (! filter_var($next, FILTER_VALIDATE_IP)) {
                break;
            }
            $address = $next;
        }

        return $address;
    }
}
