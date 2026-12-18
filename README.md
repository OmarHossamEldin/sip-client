# reneknox/sip

[![Tests](https://github.com/OmarHossamEldin/sip/actions/workflows/tests.yml/badge.svg)](https://github.com/OmarHossamEldin/sip/actions/workflows/tests.yml)
[![Latest version](https://img.shields.io/packagist/v/reneknox/sip.svg)](https://packagist.org/packages/reneknox/sip)
[![License](https://img.shields.io/packagist/l/reneknox/sip.svg)](LICENSE)

**A SIP phone you control from PHP.**

Connect to your PBX (Asterisk, FreePBX, FreeSWITCH, or any SIP server) and do from code what
a desk phone does: register, call people, answer calls, press keys, put calls on hold, transfer
them, send messages and watch who is online.

```php
$client = Client::connect(host: 'pbx.example.com', username: '1001', password: 'secret');

$outcome = $client->call('1002')->waitUntilEnded();
```

---

## Contents

- [What it can do](#what-it-can-do)
- [Installation](#installation)
- [Getting started](#getting-started)
- [Guide](#guide)
  - [Connecting](#connecting)
  - [UDP, TCP or TLS](#udp-tcp-or-tls)
  - [Registering](#registering)
  - [Making calls](#making-calls)
  - [Receiving calls](#receiving-calls)
  - [During a call](#during-a-call)
  - [Text messages](#text-messages)
  - [Presence and other events](#presence-and-other-events)
  - [Keeping the client running](#keeping-the-client-running)
  - [Seeing what happens](#seeing-what-happens)
- [Testing your SIP server](#testing-your-sip-server)
  - [Measuring](#measuring)
  - [Load testing](#load-testing)
  - [Many accounts at once](#many-accounts-at-once)
  - [Hand-written and broken messages](#hand-written-and-broken-messages)
- [Cheat sheet](#cheat-sheet)
- [Good to know](#good-to-know)
- [Development](#development)
- [License](#license)

---

## What it can do

| | |
|---|---|
|  **Register** | Sign in to the PBX, stay signed in automatically, sign out, list or remove devices on the account |
|  **Call** | Ring someone for as long as you want and find out how it went: answered, busy, no answer, declined... |
|  **Answer** | Get told about incoming calls, then ring, answer or reject them |
|  **Control a call** | Press keys, hold, resume, transfer and hang up |
|  **Message** | Send and receive text messages |
|  **Presence** | Watch someone's status or voicemail, and publish your own |
|  **Log in safely** | Your password is never sent over the network |
|  **UDP, TCP or TLS** | Talk to the PBX the way it expects, encrypted if you like |
|  **Test your SIP server** | Measure response times, run load tests, use many accounts at once, send hand-written or broken messages |
|  **Survive bad networks** | Lost messages are sent again, duplicates are ignored, and nothing hangs forever |

It handles the **call signalling only**: it sets calls up, controls them and ends them, but it does not
play or record audio.

## Installation

```bash
composer require reneknox/sip
```

You need **PHP 8.4 or newer**.

## Getting started

This script signs in, calls extension 1002, presses some keys once they answer, and hangs up:

```php
<?php

require 'vendor/autoload.php';

use Reneknox\Sip\Call\Call;
use Reneknox\Sip\Client;

$client = Client::connect(host: 'pbx.example.com', username: '1001', password: 'secret');
$client->register();

$call = $client->call('1002',
    ringFor: 30,
    onRinging: fn (Call $call) => print("It's ringing...\n"),
    onAnswered: function (Call $call) {
        print("Answered!\n");
        $call->sendDtmf('1234#');
        $call->hangUp();
    },
);

$outcome = $call->waitUntilEnded();
print("The call ended: {$outcome->value}\n");

$client->close();
```

The code reads top to bottom, but nothing blocks: while you wait for a call, the library keeps your
registration fresh and answers whatever the PBX sends.

## Guide

### Connecting

```php
$client = Client::connect(
    host: 'pbx.example.com',   // where your PBX is
    username: '1001',           // your extension
    password: 'secret',
    protocol: Protocol::Udp,    // optional: Udp (default), Tcp or Tls
    port: 5060,                 // optional, 5060 for UDP and TCP, 5061 for TLS
    domain: 'example.com',      // optional, when the SIP domain differs from the host
    displayName: 'Front Desk',  // optional, the name people see when you call
    authUsername: 'auth-1001',  // optional, when the login name differs from the extension
);
```

### UDP, TCP or TLS

UDP works with every PBX and is the default. Use TCP when messages get too big for UDP or a
firewall drops UDP, and TLS to encrypt everything between you and the PBX:

```php
use Reneknox\Sip\Transport\Protocol;
use Reneknox\Sip\Transport\TlsOptions;

$client = Client::connect(host: 'pbx.example.com', username: '1001', password: 'secret', protocol: Protocol::Tcp);

$client = Client::connect(host: 'pbx.example.com', username: '1001', password: 'secret', protocol: Protocol::Tls);
```

TLS checks the PBX certificate the way your browser does. If your PBX uses its own certificate,
point to it, or, only on a test lab, switch the check off:

```php
tls: new TlsOptions(caFile: '/path/to/pbx-ca.pem')
tls: new TlsOptions(verifyPeer: false)
```

Over TCP and TLS one connection is opened to the PBX and reused for everything, and the PBX can send
calls back over that same connection. To also accept new TLS connections from the PBX, give your own
certificate with `certificateFile:` and `privateKeyFile:`.

### Registering

Registering tells the PBX where to find you, so people can call you. Calling out usually works without it.

```php
$registration = $client->register(expires: 3600);

$registration->isRegistered();  // true
$registration->expires();       // the time the PBX actually granted, in seconds

$client->bindings();            // every device signed in to this account
$client->unregister();          // sign out this device
$client->unregisterAll();       // sign out every device on the account
```

The registration renews itself before it runs out, so you can leave it alone.

### Making calls

```php
$call = $client->call('1002', ringFor: 30);
```

You can dial an extension (`'1002'`), a feature code (`'*43'`), a user at another host
(`'alice@example.com'`) or a full SIP address (`'sip:alice@example.com:5070'`).

`call()` returns right away, while the phone starts ringing. Then you can either listen for events:

```php
$call->onRinging(fn (Call $call) => print("Ringing\n"))
     ->onAnswered(fn (Call $call) => print("Answered\n"))
     ->onEnded(fn (Call $call, CallOutcome $outcome) => print("Ended: {$outcome->value}\n"));
```

or just wait:

```php
$answered = $call->waitForAnswer();   // true or false
$outcome  = $call->waitUntilEnded();  // how it went
```

If nobody answers within `ringFor` seconds, the call is cancelled. This is how a call can end:

| Outcome | What happened |
|---|---|
| `completed` | They answered and the call finished normally |
| `busy` | They were on another call |
| `no-answer` | Nobody picked up in time |
| `declined` | They rejected the call |
| `not-found` | The number doesn't exist |
| `unavailable` | Their phone is offline or unreachable |
| `cancelled` | You hung up before they answered |
| `rejected` | The PBX refused the call for another reason |
| `unreachable` | Your PBX didn't respond at all |
| `failed` | Something else went wrong |

To make a phone ring for a moment and stop, for example to wake up or alert someone, use `ring()`:

```php
$client->ring('1002', for: 5);   // rings up to 5 seconds and hangs up if answered
```

### Receiving calls

Register, say what should happen when a call comes in, and keep the client running:

```php
$client->register();

$client->onIncomingCall(function (Call $call) {
    print("Call from {$call->remoteParty()}\n");

    $call->ring();     // optional: let the caller hear it ringing
    $call->answer();   // or $call->reject(), or $call->hangUp()
});

$client->listen();
```

If you don't set `onIncomingCall`, incoming calls are politely refused.

### During a call

When the call is answered, you can:

```php
$call->sendDtmf('1234#');      // press keys
$call->hold();                 // put on hold
$call->resume();               // take off hold
$call->transferTo('1003');     // send the call to someone else
$call->hangUp();               // end it
```

You can also hear the keys the other side presses, and follow how a transfer is going:

```php
$call->onDtmf(fn (Call $call, string $digit) => print("They pressed {$digit}\n"));
$call->onTransferProgress(fn (Call $call, int $status) => print("Transfer status: {$status}\n"));
```

Hanging up is always safe: before the call is answered it cancels the call, after it ends the call,
and on an incoming call it declines.

### Text messages

```php
$client->sendMessage('1002', 'Hello from PHP!');

$client->onMessage(function (IncomingMessage $message) {
    print("{$message->sender()} says: {$message->body}\n");
});
```

### Presence and other events

Watch someone's status, or any other event your PBX offers, such as voicemail:

```php
$subscription = $client->subscribe('1002', event: 'presence',
    onNotify: fn (Subscription $subscription, Request $notify) => print($notify->body),
);

$subscription->unsubscribe();
```

Publish your own status:

```php
$publication = $client->publish('presence', $pidfXml, 'application/pidf+xml');

$publication->modify($newXml);
$publication->remove();
```

Both renew themselves automatically until you stop them.

### Keeping the client running

A script that only places a call ends on its own when the call is over. A script that should wait for
calls or messages needs to keep running:

```php
$client->listen();   // runs until $client->close() is called
```

`close()` cleans up after you: it hangs up open calls, ends subscriptions and publications, signs out,
and stops listening.

### Seeing what happens

```php
$client->ping();   // ask the PBX if it's alive; returns its response

$client->onTrace(fn (string $direction, string $data) => print("[{$direction}]\n{$data}\n"));

$client->onError(fn (Throwable $error) => error_log($error->getMessage()));
```

`onTrace` shows every message sent and received, which helps a lot when a PBX behaves differently than
you expect. `onError` catches exceptions thrown inside your own callbacks, so one broken listener can't
take the client down.

If you need a request the client doesn't wrap, send it yourself:

```php
$exchange = $client->request(Method::OPTIONS, '1002', headers: ['Accept' => 'application/sdp']);
$exchange->response->status;
```

## Testing your SIP server

The same client doubles as a test tool for your PBX: check that it behaves correctly, see how fast it
answers, and see how it copes with load or with messages it should reject.

### Measuring

Watch one or more clients and every request and call they make is timed:

```php
use Reneknox\Sip\Testing\Statistics;

$statistics = Statistics::watching($client);

$client->register();
$client->ring('1002', for: 5);

echo $statistics->report();
```

```
Requests     Sent  Responses                         min      avg      p50      p95      max  (ms)
INVITE          1  1x200 1x401                       3.5      3.9      3.5      4.4      4.4
REGISTER        2  1x200 1x401                       1.6      1.8      1.6      2.0      2.0

Calls: 1 made, 1 answered (100.0%), 0.20 per second
Outcomes: completed 1
                      min      avg      p50      p95      max  (ms)
Time to ringing       2.1      2.1      2.1      2.1      2.1
Time to answer        4.8      4.8      4.8      4.8      4.8
Talk time            12.3     12.3     12.3     12.3     12.3
```

Everything in the report is also available on its own, for your own checks or dashboards:

```php
$statistics->statuses('REGISTER');                 // [200 => 1, 401 => 1]
$statistics->responseTime('INVITE')->percentile(95); // in seconds
$statistics->outcomes();                            // ['completed' => 1]
$statistics->timeToAnswer()->average();
$statistics->calls();                               // one sample per call, with all its timings
$statistics->saveCsv('results.csv');                // one row per request and call
```

### Load testing

A load test runs the same thing many times, at the rate you choose, with a limit on how many run at once.
It returns the statistics:

```php
use Reneknox\Sip\Testing\LoadTest;

$test = new LoadTest($client, total: 100, rate: 10, concurrency: 20);  // 10 new per second, at most 20 at once

echo $test->calls('1002', holdFor: 5);       // call, talk 5 seconds, hang up
echo $test->pings();                          // OPTIONS to the PBX
echo $test->messages('1002', 'hello');       // MESSAGE
```

The target can also be a list (used in turn) or a function of the run number:

```php
$test->calls(['1002', '1003', '1004']);
$test->calls(fn (int $number) => (string) (2000 + $number));
```

Or run anything you like. Exceptions are counted as failures and the test carries on:

```php
$statistics = $test->run(function (Client $client, int $number) {
    $call = $client->call('*43');
    $call->waitForAnswer();
    $call->sendDtmf('123');
    $call->hangUp();
});

$statistics->errors();
```

Leave `rate` out to go as fast as `concurrency` allows. Pass an `Amp\Cancellation` to `run()` or any of
the shortcuts to stop early; what is already running is allowed to finish.

This is made for checking a PBX under realistic load: tens or hundreds of calls, not tens of thousands
per second.

### Many accounts at once

Load accounts from a CSV file, or make a numbered range, and connect a client for each:

```php
use Reneknox\Sip\AccountList;
use Reneknox\Sip\ClientPool;

$accounts = AccountList::fromCsv('accounts.csv', host: 'pbx.example.com');
$accounts = AccountList::range('pbx.example.com', from: 2000, to: 2099, password: 'secret');
$accounts = AccountList::range('pbx.example.com', 2000, 2099, password: fn (string $extension) => "pw{$extension}");

$pool = ClientPool::connect($accounts);

$pool->registerAll(concurrency: 20);    // ['2000' => true, '2001' => false, ...]
$pool->registered();                    // the clients that made it
$pool->client('2005')->call('1002');
$pool->close();                         // hangs up, unregisters and closes them all
```

The CSV file needs a header row with at least a `username` column. It may also have `host`, `password`,
`port`, `domain`, `display_name` and `auth_username`. Lines starting with `#` are skipped:

```csv
username,password,display_name
2000,secret,Front Desk
2001,secret,Sales
```

Give a pool to a load test and the work is spread over every account:

```php
echo (new LoadTest($pool, total: 500, rate: 25, concurrency: 50))->calls('1002', holdFor: 10);
```

### Hand-written and broken messages

`sendRaw()` sends exactly the message you write, without the client fixing anything, and collects what
comes back. Use it to check how your PBX handles odd, wrong or broken requests:

```php
$exchange = $client->sendRaw(<<<'SIP'
    OPTIONS sip:[remote_ip] SIP/2.0
    Via: SIP/2.0/[transport] [local_ip]:[local_port];rport;branch=[branch]
    Max-Forwards: 0
    From: <sip:[username]@[domain]>;tag=[tag]
    To: <sip:[remote_ip]>
    Call-ID: [call_id]
    CSeq: 1 OPTIONS
    Content-Length: [len]
    SIP);

$exchange->status();          // e.g. 483 Too Many Hops
$exchange->responses();       // every response, provisional ones too
$exchange->received;          // the raw text of everything that came back
```

The placeholders are filled in for you: `[local_ip]`, `[local_port]`, `[remote_ip]`, `[remote_port]`,
`[transport]`, `[username]`, `[domain]`, `[branch]`, `[call_id]`, `[tag]`, and `[len]` for the body length.
Line endings are turned into the `\r\n` SIP needs, and the empty line after the headers is added if
missing. To send bytes exactly as given, broken or not, turn that off:

```php
$exchange = $client->sendRaw("INVITE garbage\x00\r\n", waitFor: 1.0, tidy: false);
$exchange->gotReply();        // did the PBX answer at all?
```

By default it waits up to two seconds and stops at the first final response. Only replies with the same
`Call-ID` are collected. Nothing is resent and nothing is answered for you, so if you send an `INVITE`
that gets answered, send the `ACK` and `BYE` yourself the same way.

## Cheat sheet

| To do this | Use |
|---|---|
| Connect | `Client::connect(host: ..., username: ..., password: ...)` |
| Connect over TCP or TLS | `Client::connect(..., protocol: Protocol::Tls)` |
| Sign in / out | `$client->register()`, `$client->unregister()` |
| Sign out every device | `$client->unregisterAll()` |
| List signed-in devices | `$client->bindings()` |
| Call | `$client->call('1002')` |
| Ring briefly | `$client->ring('1002', for: 5)` |
| Wait for the call | `$call->waitForAnswer()`, `$call->waitUntilEnded()` |
| Answer / reject | `$call->answer()`, `$call->reject()` |
| Hang up | `$call->hangUp()` |
| Press keys | `$call->sendDtmf('12#')` |
| Hold / resume | `$call->hold()`, `$call->resume()` |
| Transfer | `$call->transferTo('1003')` |
| Send / receive a message | `$client->sendMessage(...)`, `$client->onMessage(...)` |
| Watch a status | `$client->subscribe('1002', event: 'presence')` |
| Publish your status | `$client->publish('presence', $xml, 'application/pidf+xml')` |
| Check the PBX | `$client->ping()` |
| Debug | `$client->onTrace(...)`, `$client->onError(...)` |
| Measure | `Statistics::watching($client)->report()` |
| Load test | `(new LoadTest($client, total: 100, rate: 10))->calls('1002')` |
| Many accounts | `ClientPool::connect(AccountList::fromCsv(...))->registerAll()` |
| Hand-written message | `$client->sendRaw("OPTIONS ...")` |
| Keep running / stop | `$client->listen()`, `$client->close()` |

## Good to know

- **Audio:** calls are set up and controlled, but no audio is sent or received, so audio quality can
  not be tested.
- **Network:** UDP, TCP and TLS are supported. Your PBX must have the transport you choose turned on.
- **Routing:** everything goes through the PBX you connect to, which is how most PBX setups work.
- **NAT:** it works behind routers and Docker networks, because replies are sent back to the address
  each message actually came from.

## Development

```bash
composer install

composer test        # run the tests (no network needed, about 10 seconds)
composer lint        # format the code
composer analyse     # check the code for mistakes
composer check       # all of the above
```

The tests use a pretend PBX that behaves like Asterisk, so they need no network. To also run the
tests against a real PBX, give it your details:

```bash
SIP_TEST_HOST=127.0.0.1 SIP_TEST_USERNAME=1001 SIP_TEST_PASSWORD=secret vendor/bin/pest
```

The live tests use UDP. Add `SIP_TEST_PROTOCOLS=udp,tcp,tls` to also test TCP and TLS, and
`SIP_TEST_TLS_VERIFY=0` if your PBX uses a self-signed certificate.

Every push is checked on GitHub Actions. Pushing a version tag such as `v1.2.0` runs the checks, creates a
GitHub release, and publishes the new version to Packagist.

## License

MIT. See [LICENSE](LICENSE).