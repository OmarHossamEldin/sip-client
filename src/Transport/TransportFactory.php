<?php

namespace Reneknox\Sip\Transport;

use Reneknox\Sip\Transport\Enums\Protocol;

/**
 * Opens the transport for a protocol, bound to the local address that routes towards a server.
 */
final class TransportFactory
{
    public static function open(Protocol $protocol, string $remoteHost, int $localPort = 0, TlsOptions $tls = new TlsOptions): Transport
    {
        $localHost = LocalAddress::towards($remoteHost);

        return match ($protocol) {
            Protocol::Udp => UdpTransport::bind($localHost, $localPort),
            Protocol::Tcp => StreamTransport::tcp($localHost, $localPort),
            Protocol::Tls => StreamTransport::tls($localHost, $tls, $localPort),
        };
    }
}
