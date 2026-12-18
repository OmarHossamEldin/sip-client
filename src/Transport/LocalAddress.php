<?php

namespace Reneknox\Sip\Transport;

final class LocalAddress
{
    public static function towards(string $remoteHost): string
    {
        $address = self::interfaceFacing(gethostbyname($remoteHost));

        if ($address === null || str_starts_with($address, '127.')) {
            $address = self::interfaceFacing('8.8.8.8');
        }

        return $address ?? self::hostnameAddress() ?? '127.0.0.1';
    }

    private static function interfaceFacing(string $remoteIp): ?string
    {
        if (filter_var($remoteIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return null;
        }

        $socket = socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
        if ($socket === false) {
            return null;
        }

        $address = null;
        if (@socket_connect($socket, $remoteIp, 9)) {
            socket_getsockname($socket, $address);
        }
        socket_close($socket);

        return is_string($address) && $address !== '' && $address !== '0.0.0.0' ? $address : null;
    }

    private static function hostnameAddress(): ?string
    {
        $hostname = gethostname();
        if ($hostname === false) {
            return null;
        }

        $address = gethostbyname($hostname);

        return $address === $hostname ? null : $address;
    }
}
