<?php

use Reneknox\Sip\Message\CSeq;

it('parses and renders a CSeq', function () {
    $cseq = CSeq::parse(' 314159   INVITE ');

    expect($cseq->number)->toBe(314159)
        ->and($cseq->method)->toBe('INVITE')
        ->and((string) $cseq)->toBe('314159 INVITE');
});

it('rejects a CSeq without a number', function () {
    CSeq::parse('INVITE');
})->throws(InvalidArgumentException::class);
