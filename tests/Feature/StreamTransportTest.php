<?php

use Amp\Socket\ClientTlsContext;
use Amp\Socket\ConnectContext;
use Reneknox\Sip\Account\Account;
use Reneknox\Sip\Client\Client;
use Reneknox\Sip\Message\Enums\Method;
use Reneknox\Sip\Message\Headers;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Message\Uri;
use Reneknox\Sip\Message\Via;
use Reneknox\Sip\Registration\Enums\RegistrationStatus;
use Reneknox\Sip\Transport\Enums\Protocol;
use Reneknox\Sip\Transport\StreamTransport;
use Reneknox\Sip\Transport\TlsOptions;
use Tests\Support\LoopbackServer;

function clientOver(StreamTransport $transport, LoopbackServer $server): Client
{
    return new Client(new Account('127.0.0.1', '1001', 'secret', port: $server->port()), $transport, fastTimers());
}

function waitFor(Closure $condition, float $seconds = 2.0): void
{
    $deadline = microtime(true) + $seconds;
    while (! $condition() && microtime(true) < $deadline) {
        settle(0.005);
    }
}

it('registers over TCP with a TCP Via and Contact, on one connection', function () {
    $server = LoopbackServer::answeringEverything();
    $transport = StreamTransport::tcp('127.0.0.1', bindAddress: '127.0.0.1');
    $client = clientOver($transport, $server);

    $client->register();
    $client->ping();
    $register = $server->receivedMessages()[0];

    expect($client->registration()->status())->toBe(RegistrationStatus::Registered)
        ->and($register->via()->transport)->toBe('TCP')
        ->and($register->via()->port)->toBe($transport->localPort())
        ->and((string) $register->contact())->toBe("<sip:1001@127.0.0.1:{$transport->localPort()};transport=tcp>")
        ->and($server->connections)->toHaveCount(1)
        ->and($transport->protocol())->toBe(Protocol::Tcp);

    $client->close();
    $server->close();
});

it('sends each request once over TCP, without retransmissions', function () {
    $server = new LoopbackServer;
    $client = clientOver(StreamTransport::tcp('127.0.0.1', bindAddress: '127.0.0.1'), $server);

    $client->ping();

    expect($server->received)->toHaveCount(1);

    $client->close();
    $server->close();
});

it('accepts requests on its listening port and answers on the same connection', function () {
    $server = new LoopbackServer;
    $transport = StreamTransport::tcp('127.0.0.1', bindAddress: '127.0.0.1');
    $client = clientOver($transport, $server);
    $messages = [];
    $client->onMessage(function ($message) use (&$messages) {
        $messages[] = $message->body;
    });

    $socket = $server->connectTo($transport->localPort());
    $socket->write((string) (new Request('MESSAGE', new Uri('1001', '127.0.0.1'), Headers::from([
        'Via' => (string) Via::create('pbx.invalid', 5060, Via::newBranch(), 'TCP'),
        'From' => '<sip:2000@pbx.invalid>;tag=a',
        'To' => '<sip:1001@127.0.0.1>',
        'Call-ID' => 'tcp-in-1',
        'CSeq' => '1 MESSAGE',
    ])))->withBody('over tcp', 'text/plain'));

    waitFor(fn () => $server->received !== []);
    $response = $server->receivedMessages()[0];

    expect($response)->toBeInstanceOf(Response::class)
        ->and($response->status)->toBe(200)
        ->and($messages)->toBe(['over tcp']);

    $socket->close();
    $client->close();
    $server->close();
});

it('opens a new connection when the old one was closed', function () {
    $server = LoopbackServer::answeringEverything();
    $transport = StreamTransport::tcp('127.0.0.1', bindAddress: '127.0.0.1');
    $client = clientOver($transport, $server);

    $client->ping();
    $server->connections[0]->close();
    waitFor(fn () => $transport->connectionCount() === 0);

    expect($client->ping()->status)->toBe(200)->and($server->connections)->toHaveCount(2);

    $client->close();
    $server->close();
});

it('fails the request with a local 503 when nothing listens', function () {
    $server = new LoopbackServer;
    $port = $server->port();
    $server->close();
    $client = new Client(new Account('127.0.0.1', '1001', 'secret', port: $port), StreamTransport::tcp('127.0.0.1', bindAddress: '127.0.0.1'), fastTimers());

    $exchange = $client->request(Method::OPTIONS, '1002');

    expect($exchange->response->status)->toBe(503)->and($exchange->generatedLocally)->toBeTrue();

    $client->close();
});

it('registers over TLS when the certificate is trusted', function () {
    [$certificate] = selfSignedCertificate();
    $server = LoopbackServer::answeringEverything(tls: true);
    $transport = StreamTransport::tls('127.0.0.1', new TlsOptions(caFile: $certificate, peerName: 'localhost'));
    $client = clientOver($transport, $server);

    $client->register();
    $register = $server->receivedMessages()[0];

    expect($client->registration()->isRegistered())->toBeTrue()
        ->and($register->via()->transport)->toBe('TLS')
        ->and((string) $register->contact())->toContain(';transport=tls');

    $client->close();
    $server->close();
});

it('refuses a TLS server it cannot verify', function () {
    $server = LoopbackServer::answeringEverything(tls: true);
    $client = clientOver(StreamTransport::tls('127.0.0.1'), $server);

    expect($client->ping()->status)->toBe(503)->and($server->received)->toBe([]);

    $client->close();
    $server->close();
});

it('can skip TLS verification for lab PBXs with self-signed certificates', function () {
    $server = LoopbackServer::answeringEverything(tls: true);
    $client = clientOver(StreamTransport::tls('127.0.0.1', new TlsOptions(verifyPeer: false)), $server);

    expect($client->ping()->status)->toBe(200);

    $client->close();
    $server->close();
});

it('accepts incoming TLS connections when given a certificate', function () {
    [$certificate, $key] = selfSignedCertificate();
    $transport = StreamTransport::tls('127.0.0.1', new TlsOptions(verifyPeer: false, certificateFile: $certificate, privateKeyFile: $key), bindAddress: '127.0.0.1');
    $received = [];
    $transport->onReceive(function (string $data) use (&$received) {
        $received[] = $data;
    });

    $socket = Amp\Socket\connectTls(
        "tcp://127.0.0.1:{$transport->localPort()}",
        (new ConnectContext)->withTlsContext((new ClientTlsContext('localhost'))->withCaFile($certificate)),
    );
    $socket->write("OPTIONS sip:1001@127.0.0.1 SIP/2.0\r\nContent-Length: 0\r\n\r\n");
    waitFor(fn () => $received !== []);

    expect($received)->toHaveCount(1)->and($transport->localPort())->toBeGreaterThan(0);

    $socket->close();
    $transport->close();
});

it('advertises port 5061 for TLS when it does not accept connections', function () {
    expect(StreamTransport::tls('127.0.0.1')->localPort())->toBe(5061);
});

it('connects with the protocol of your choice and the matching default port', function () {
    $client = Client::connect(host: '127.0.0.1', username: '1001', password: 'secret', protocol: Protocol::Tls);

    expect($client->account()->port)->toBe(5061)
        ->and($client->userAgent()->localContact()->uri->parameter('transport'))->toBe('tls');

    $client->close();
});
