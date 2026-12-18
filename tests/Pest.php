<?php

use Reneknox\Sip\Account\Account;
use Reneknox\Sip\Client\Client;
use Reneknox\Sip\Transaction\Timers;
use Reneknox\Sip\UserAgent\UserAgent;
use Revolt\EventLoop;
use Tests\Support\FakeTransport;
use Tests\Support\ScriptedPbx;

pest()->afterEach(function () {
    foreach (EventLoop::getIdentifiers() as $identifier) {
        EventLoop::cancel($identifier);
    }
})->in('Unit', 'Feature');

function fastTimers(): Timers
{
    return new Timers(t1: 0.01, t2: 0.04, t4: 0.05, d: 0.05);
}

function testAccount(): Account
{
    return new Account(ScriptedPbx::HOST, '1001', 'secret');
}

function testAgent(?FakeTransport $transport = null): UserAgent
{
    return new UserAgent(testAccount(), $transport ?? new FakeTransport, fastTimers());
}

/** @return array{Client, ScriptedPbx, FakeTransport} */
function clientWithPbx(?Closure $configure = null): array
{
    $transport = new FakeTransport;
    $pbx = new ScriptedPbx($transport);
    if ($configure !== null) {
        $configure($pbx);
    }

    return [new Client(testAccount(), $transport, fastTimers()), $pbx, $transport];
}

function settle(float $seconds = 0.0): void
{
    Amp\delay($seconds);
}

/** @return array{string, string} */
function selfSignedCertificate(): array
{
    static $files = null;
    if ($files !== null) {
        return $files;
    }

    $directory = sys_get_temp_dir().'/reneknox-sip-tls-'.getmypid();
    if (! is_dir($directory)) {
        mkdir($directory);
    }

    $config = "{$directory}/openssl.cnf";
    file_put_contents($config, "[req]\ndistinguished_name = dn\nprompt = no\n[dn]\nCN = localhost\n[san]\nsubjectAltName = DNS:localhost,IP:127.0.0.1\nbasicConstraints = CA:TRUE\n");
    $options = ['config' => $config, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'x509_extensions' => 'san', 'digest_alg' => 'sha256'];

    $key = openssl_pkey_new($options) ?: throw new RuntimeException('Cannot create a test key: '.openssl_error_string());
    $request = openssl_csr_new(['commonName' => 'localhost'], $key, $options);
    $certificate = openssl_csr_sign($request, null, $key, 1, $options);
    openssl_x509_export($certificate, $certificatePem);
    openssl_pkey_export($key, $keyPem, null, $options);

    file_put_contents("{$directory}/certificate.pem", $certificatePem);
    file_put_contents("{$directory}/key.pem", $keyPem);

    return $files = ["{$directory}/certificate.pem", "{$directory}/key.pem"];
}
