<?php

use Reneknox\Sip\Message\Parameters;

it('parses parameters with lowercase names and keeps flags as null', function () {
    expect(Parameters::parse(';Transport=UDP;lr;Branch=z9hG4bK1'))
        ->toBe(['transport' => 'UDP', 'lr' => null, 'branch' => 'z9hG4bK1']);
});

it('ignores empty segments and surrounding whitespace', function () {
    expect(Parameters::parse(' ; tag = abc ;; '))->toBe(['tag' => 'abc']);
});

it('renders parameters back to their wire form', function () {
    expect(Parameters::render(['rport' => null, 'branch' => 'z9hG4bKx']))->toBe(';rport;branch=z9hG4bKx');
});
