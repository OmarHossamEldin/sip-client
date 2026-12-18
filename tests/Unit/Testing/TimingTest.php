<?php

use Reneknox\Sip\Testing\Timing;

it('summarises durations with nearest-rank percentiles', function () {
    $timing = Timing::of([0.5, 0.1, 0.4, 0.2, 0.3, 0.6, 0.7, 0.8, 0.9, 1.0]);

    expect($timing->count())->toBe(10)
        ->and($timing->min())->toBe(0.1)
        ->and($timing->max())->toBe(1.0)
        ->and($timing->average())->toEqualWithDelta(0.55, 1e-9)
        ->and($timing->median())->toBe(0.5)
        ->and($timing->percentile(95))->toBe(1.0)
        ->and($timing->percentile(0))->toBe(0.1);
});

it('has nothing to say about no durations', function () {
    $timing = Timing::of([]);

    expect($timing->count())->toBe(0)
        ->and($timing->min())->toBeNull()
        ->and($timing->average())->toBeNull()
        ->and($timing->percentile(95))->toBeNull();
});
