<?php

namespace Reneknox\Sip\Transport;

use Amp\Socket\Certificate;
use Amp\Socket\ClientTlsContext;
use Amp\Socket\ServerTlsContext;

final class TlsOptions
{
    public function __construct(
        public readonly bool $verifyPeer = true,
        public readonly ?string $caFile = null,
        public readonly ?string $peerName = null,
        public readonly ?string $certificateFile = null,
        public readonly ?string $privateKeyFile = null,
    ) {}

    public function clientContext(string $host): ClientTlsContext
    {
        $context = (new ClientTlsContext($this->peerName ?? $host))->withMinimumVersion(STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT);

        if ($this->caFile !== null) {
            $context = $context->withCaFile($this->caFile);
        }

        return $this->verifyPeer ? $context : $context->withoutPeerVerification()->withoutPeerNameVerification();
    }

    public function acceptsConnections(): bool
    {
        return $this->certificateFile !== null;
    }

    public function serverContext(): ?ServerTlsContext
    {
        if ($this->certificateFile === null) {
            return null;
        }

        return (new ServerTlsContext)
            ->withMinimumVersion(STREAM_CRYPTO_METHOD_TLSv1_2_SERVER)
            ->withDefaultCertificate(new Certificate($this->certificateFile, $this->privateKeyFile));
    }
}
