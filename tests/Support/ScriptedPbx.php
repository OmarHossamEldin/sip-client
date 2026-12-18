<?php

namespace Tests\Support;

use Closure;
use Reneknox\Sip\Message\Headers;
use Reneknox\Sip\Message\Parser;
use Reneknox\Sip\Message\Request;
use Reneknox\Sip\Message\Response;
use Reneknox\Sip\Message\Uri;
use Reneknox\Sip\Message\Via;
use Revolt\EventLoop;

final class ScriptedPbx
{
    public const HOST = '10.0.0.1';

    public const PORT = 5060;

    public const REALM = 'asterisk';

    public const CALLEE_CONTACT = 'sip:1002@10.0.0.20:5060';

    public const RECORD_ROUTE = '<sip:10.0.0.1;lr>';

    public bool $challenges = true;

    public int $registerExpires = 300;

    public ?int $minimumExpires = null;

    /** @var list<int> */
    public array $provisionals = [100, 180];

    public ?int $finalStatus = 200;

    public float $answerAfter = 0.0;

    public bool $reliableRinging = false;

    public bool $retransmitSuccess = false;

    public bool $acknowledges = true;

    /** @var list<Request> */
    public array $received = [];

    /** @var list<Response> */
    public array $responsesFromAgent = [];

    /** @var array<string, Closure(Request, self): void> */
    private array $handlers = [];

    /** @var array<string, string> */
    private array $toTags = [];

    /** @var array<string, Request> */
    private array $pendingInvites = [];

    /** @var array<string, Request> */
    private array $outgoingRequests = [];

    private int $sequence = 100;

    private int $nonce = 0;

    public function __construct(public readonly FakeTransport $transport)
    {
        $transport->connectTo(function (string $data): void {
            $message = Parser::parse($data);
            if ($message instanceof Request) {
                $this->receive($message);
            } elseif ($message instanceof Response) {
                $this->receiveResponse($message);
            }
        });
    }

    /** @param Closure(Request, self): void $handler */
    public function on(string $method, Closure $handler): self
    {
        $this->handlers[$method] = $handler;

        return $this;
    }

    /** @return list<Request> */
    public function receivedRequests(?string $method = null): array
    {
        return array_values(array_filter($this->received, fn (Request $request) => $method === null || $request->method === $method));
    }

    /** @return list<string> */
    public function receivedMethods(): array
    {
        return array_map(fn (Request $request) => $request->method, $this->received);
    }

    public function respond(Request $request, int $status, array $headers = [], string $body = '', ?string $contentType = null): Response
    {
        $response = Response::for($request, $status, $status > 100 ? $this->toTagFor($request) : null);
        foreach ($headers as $name => $value) {
            $response = is_array($value) ? $response->withHeaderValues($name, $value) : $response->withHeader($name, $value);
        }
        if ($body !== '') {
            $response = $response->withBody($body, $contentType);
        }

        $this->transport->deliver($response);

        return $response;
    }

    public function respondLater(float $seconds, Request $request, int $status, array $headers = [], string $body = '', ?string $contentType = null): void
    {
        EventLoop::delay($seconds, function () use ($request, $status, $headers, $body, $contentType): void {
            $this->respond($request, $status, $headers, $body, $contentType);
        });
    }

    public function sendInDialog(Request $original, string $method, array $headers = [], string $body = '', ?string $contentType = null): Request
    {
        $target = $original->contact()?->uri ?? new Uri($original->from()->uri->user, FakeTransport::LOCAL_HOST, FakeTransport::LOCAL_PORT);
        $request = new Request($method, $target, Headers::from([
            'Via' => (string) Via::create(self::HOST, self::PORT, Via::newBranch()),
            'Max-Forwards' => '70',
            'From' => (string) $original->to()->withoutParameters()->withTag($this->toTagFor($original)),
            'To' => (string) $original->from(),
            'Call-ID' => $original->callId(),
            'CSeq' => (++$this->sequence)." {$method}",
            'Contact' => '<'.self::CALLEE_CONTACT.'>',
        ]));

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        $request = $body === '' ? $request : $request->withBody($body, $contentType);
        $this->outgoingRequests[$request->branch().'|'.$method] = $request;
        $this->transport->deliver($request);

        return $request;
    }

    public function call(string $user = '1001', string $from = '2000', array $headers = []): Request
    {
        $request = new Request('INVITE', new Uri($user, FakeTransport::LOCAL_HOST, FakeTransport::LOCAL_PORT), Headers::from([
            'Via' => (string) Via::create(self::HOST, self::PORT, Via::newBranch()),
            'Max-Forwards' => '70',
            'From' => "\"Caller\" <sip:{$from}@".self::HOST.'>;tag='.bin2hex(random_bytes(4)),
            'To' => "<sip:{$user}@".self::HOST.'>',
            'Call-ID' => bin2hex(random_bytes(8)).'@'.self::HOST,
            'CSeq' => '1 INVITE',
            'Contact' => "<sip:{$from}@".self::HOST.':'.self::PORT.'>',
        ]));

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        $request = $request->withBody("v=0\r\no=- 1 1 IN IP4 10.0.0.1\r\ns=-\r\nc=IN IP4 10.0.0.1\r\nt=0 0\r\nm=audio 4000 RTP/AVP 0\r\n", 'application/sdp');
        $this->outgoingRequests[$request->branch().'|INVITE'] = $request;
        $this->transport->deliver($request);

        return $request;
    }

    public function cancel(Request $invite): Request
    {
        $cancel = new Request('CANCEL', $invite->uri, Headers::from([
            'Via' => (string) $invite->via(),
            'Max-Forwards' => '70',
            'From' => (string) $invite->from(),
            'To' => (string) $invite->to(),
            'Call-ID' => $invite->callId(),
            'CSeq' => "{$invite->cseq()->number} CANCEL",
        ]));
        $this->transport->deliver($cancel);

        return $cancel;
    }

    public function hangUp(Request $invite, Response $answer): Request
    {
        $bye = new Request('BYE', $invite->contact()?->uri ?? $invite->uri, Headers::from([
            'Via' => (string) Via::create(self::HOST, self::PORT, Via::newBranch()),
            'Max-Forwards' => '70',
            'From' => (string) $invite->from(),
            'To' => (string) $answer->to(),
            'Call-ID' => $invite->callId(),
            'CSeq' => ($invite->cseq()->number + 1).' BYE',
        ]));
        $this->outgoingRequests[$bye->branch().'|BYE'] = $bye;
        $this->transport->deliver($bye);

        return $bye;
    }

    public function sendRequest(Request $request): void
    {
        $this->outgoingRequests[$request->branch().'|'.$request->method] = $request;
        $this->transport->deliver($request);
    }

    public function toTagFor(Request $request): string
    {
        return $this->toTags[$request->callId()] ??= 'pbx'.bin2hex(random_bytes(4));
    }

    private function receive(Request $request): void
    {
        $this->received[] = $request;

        if (isset($this->handlers[$request->method])) {
            ($this->handlers[$request->method])($request, $this);

            return;
        }

        if ($this->challenges && ! in_array($request->method, ['ACK', 'CANCEL'], true) && $request->to()->tag() === null && ! $this->isAuthorized($request)) {
            $this->respond($request, 401, ['WWW-Authenticate' => 'Digest realm="'.self::REALM.'", nonce="nonce'.(++$this->nonce).'", algorithm=MD5, qop="auth"']);

            return;
        }

        match ($request->method) {
            'REGISTER' => $this->register($request),
            'INVITE' => $request->to()->tag() === null ? $this->invite($request) : $this->respond($request, 200, ['Contact' => '<'.self::CALLEE_CONTACT.'>'], $request->body, 'application/sdp'),
            'CANCEL' => $this->cancelled($request),
            'ACK' => null,
            'MESSAGE', 'REFER' => $this->respond($request, 202),
            'SUBSCRIBE' => $this->subscribe($request),
            'PUBLISH' => $this->respond($request, 200, ['SIP-ETag' => 'etag'.(++$this->nonce), 'Expires' => (string) ($request->header('Expires') ?? '3600')]),
            default => $this->respond($request, 200),
        };
    }

    private function isAuthorized(Request $request): bool
    {
        return $request->hasHeader('Authorization') && str_contains((string) $request->header('Authorization'), 'realm="'.self::REALM.'"');
    }

    private function register(Request $request): void
    {
        $expires = (int) ($request->header('Expires') ?? $this->registerExpires);
        if ($this->minimumExpires !== null && $expires > 0 && $expires < $this->minimumExpires) {
            $this->respond($request, 423, ['Min-Expires' => (string) $this->minimumExpires]);

            return;
        }

        $contact = $request->header('Contact');
        $headers = [];
        if ($contact !== null && $contact !== '*' && $expires > 0) {
            $headers['Contact'] = $contact.';expires='.min($expires, $this->registerExpires);
        }

        $this->respond($request, 200, $headers);
    }

    private function invite(Request $request): void
    {
        $this->pendingInvites[$request->callId()] = $request;

        foreach ($this->provisionals as $status) {
            $headers = $status > 100 ? ['Contact' => '<'.self::CALLEE_CONTACT.'>', 'Record-Route' => self::RECORD_ROUTE] : [];
            if ($status > 100 && $this->reliableRinging) {
                $headers += ['Require' => '100rel', 'RSeq' => '1'];
            }
            $this->respond($request, $status, $headers);
        }

        if ($this->finalStatus === null) {
            return;
        }

        $answer = function () use ($request): void {
            if (! isset($this->pendingInvites[$request->callId()])) {
                return;
            }
            unset($this->pendingInvites[$request->callId()]);

            $status = $this->finalStatus ?? 200;
            if ($status !== 200) {
                $this->respond($request, $status);

                return;
            }

            $ok = $this->respond($request, 200, ['Contact' => '<'.self::CALLEE_CONTACT.'>', 'Record-Route' => self::RECORD_ROUTE], $request->body, 'application/sdp');
            if ($this->retransmitSuccess) {
                EventLoop::delay(0.02, fn () => $this->transport->deliver($ok));
            }
        };

        $this->answerAfter > 0 ? EventLoop::delay($this->answerAfter, $answer) : $answer();
    }

    private function cancelled(Request $cancel): void
    {
        $this->respond($cancel, 200);
        $invite = $this->pendingInvites[$cancel->callId()] ?? null;
        if ($invite !== null) {
            unset($this->pendingInvites[$cancel->callId()]);
            $this->respond($invite, 487);
        }
    }

    private function subscribe(Request $request): void
    {
        $expires = (string) ($request->header('Expires') ?? '3600');
        $this->respond($request, 200, ['Expires' => $expires, 'Contact' => '<'.self::CALLEE_CONTACT.'>']);
        $state = $expires === '0' ? 'terminated;reason=timeout' : "active;expires={$expires}";
        $this->sendInDialog($request, 'NOTIFY', ['Event' => (string) $request->header('Event'), 'Subscription-State' => $state], '<status/>', 'application/pidf+xml');
    }

    private function receiveResponse(Response $response): void
    {
        $this->responsesFromAgent[] = $response;
        $original = $this->outgoingRequests[$response->via()->branch().'|'.$response->cseq()->method] ?? null;
        if (! $this->acknowledges || $original === null || $original->method !== 'INVITE' || $response->isProvisional()) {
            return;
        }

        if ($response->isSuccess()) {
            $ack = new Request('ACK', $response->contact()?->uri ?? $original->uri, Headers::from([
                'Via' => (string) Via::create(self::HOST, self::PORT, Via::newBranch()),
                'Max-Forwards' => '70',
                'From' => (string) $original->from(),
                'To' => (string) $response->to(),
                'Call-ID' => $original->callId(),
                'CSeq' => "{$original->cseq()->number} ACK",
            ]));
        } else {
            $ack = new Request('ACK', $original->uri, Headers::from([
                'Via' => (string) $original->via(),
                'Max-Forwards' => '70',
                'From' => (string) $original->from(),
                'To' => (string) $response->to(),
                'Call-ID' => $original->callId(),
                'CSeq' => "{$original->cseq()->number} ACK",
            ]));
        }

        $this->transport->deliver($ack);
    }

    public function outOfDialog(string $method, array $headers = [], string $body = '', ?string $contentType = null): Request
    {
        $request = new Request($method, new Uri('1001', FakeTransport::LOCAL_HOST, FakeTransport::LOCAL_PORT), Headers::from([
            'Via' => (string) Via::create(self::HOST, self::PORT, Via::newBranch()),
            'Max-Forwards' => '70',
            'From' => '<sip:2000@'.self::HOST.'>;tag='.bin2hex(random_bytes(4)),
            'To' => '<sip:1001@'.self::HOST.'>',
            'Call-ID' => bin2hex(random_bytes(8)).'@'.self::HOST,
            'CSeq' => "1 {$method}",
        ]));

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        $request = $body === '' ? $request : $request->withBody($body, $contentType);
        $this->sendRequest($request);

        return $request;
    }
}
