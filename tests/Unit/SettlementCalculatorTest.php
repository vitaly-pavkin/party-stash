<?php

use App\Services\SettlementCalculator;

test('1000 minor units split across three people become 334, 333 and 333', function () {
    $shares = app(SettlementCalculator::class)->shares(1000, [
        3 => 1,
        1 => 1,
        2 => 1,
    ]);

    expect($shares)->toBe([
        1 => 334,
        2 => 333,
        3 => 333,
    ]);
    expect(array_sum($shares))->toBe(1000);
});

test('a person counted as two takes two equal seats', function () {
    $shares = app(SettlementCalculator::class)->shares(300000, [
        1 => 1,
        2 => 2,
    ]);

    expect($shares)->toBe([
        1 => 100000,
        2 => 200000,
    ]);
    expect(array_sum($shares))->toBe(300000);
});

test('the remainder is assigned to the first seats in user id order', function () {
    $shares = app(SettlementCalculator::class)->shares(1000, [
        2 => 2,
        1 => 1,
    ]);

    expect($shares)->toBe([
        1 => 334,
        2 => 666,
    ]);
    expect(array_sum($shares))->toBe(1000);
});

test('mutual checks in one currency leave no transfers', function () {
    $result = app(SettlementCalculator::class)->calculate([
        [
            'payer_id' => 1,
            'amount' => 300,
            'currency' => 'RUB',
            'participant_ids' => [1, 2],
        ],
        [
            'payer_id' => 2,
            'amount' => 300,
            'currency' => 'RUB',
            'participant_ids' => [1, 2],
        ],
    ], [
        1 => 'Алиса',
        2 => 'Боб',
    ]);

    expect($result['transfers'])->toBe([]);
    expect($result['balances'])->toBe([]);
});

test('rubles and dollars stay in separate transfers', function () {
    $result = app(SettlementCalculator::class)->calculate([
        [
            'payer_id' => 1,
            'amount' => 4000,
            'currency' => 'RUB',
            'participant_ids' => [1, 2],
        ],
        [
            'payer_id' => 2,
            'amount' => 6000,
            'currency' => 'USD',
            'participant_ids' => [1, 2],
        ],
    ], [
        1 => 'Алиса',
        2 => 'Боб',
    ]);

    expect($result['transfers'])->toHaveCount(2);
    expect(collect($result['transfers'])->pluck('currency')->all())->toBe(['RUB', 'USD']);

    $rubles = $result['transfers'][0];
    expect($rubles['from_id'])->toBe(2)
        ->and($rubles['to_id'])->toBe(1)
        ->and($rubles['amount'])->toBe(2000);

    $dollars = $result['transfers'][1];
    expect($dollars['from_id'])->toBe(1)
        ->and($dollars['to_id'])->toBe(2)
        ->and($dollars['amount'])->toBe(3000);
});
