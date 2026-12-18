<?php

namespace App\Services;

use App\Models\Event;
use InvalidArgumentException;

class SettlementCalculator
{
    /**
     * @param  array<int, int>  $headcounts  user id => how many people that account represents
     * @return array<int, int>
     */
    public function shares(int $amount, array $headcounts): array
    {
        $weights = [];

        foreach ($headcounts as $userId => $headcount) {
            $count = (int) $headcount;

            if ($count < 1) {
                throw new InvalidArgumentException('Нужен хотя бы один человек.');
            }

            $weights[(int) $userId] = $count;
        }

        if ($weights === []) {
            throw new InvalidArgumentException('Нужен хотя бы один участник деления.');
        }

        ksort($weights, SORT_NUMERIC);

        $seats = [];

        foreach ($weights as $userId => $count) {
            for ($seat = 0; $seat < $count; $seat++) {
                $seats[] = $userId;
            }
        }

        $seatCount = count($seats);
        $base = intdiv($amount, $seatCount);
        $remainder = $amount % $seatCount;
        $shares = [];

        foreach ($seats as $index => $userId) {
            $shares[$userId] = ($shares[$userId] ?? 0) + $base + ($index < $remainder ? 1 : 0);
        }

        return $shares;
    }

    /**
     * @return array{
     *     balances: list<array{user_id: int, name: string, currency: string, amount: int}>,
     *     transfers: list<array{from_id: int, from_name: string, to_id: int, to_name: string, currency: string, amount: int}>
     * }
     */
    public function forEvent(Event $event): array
    {
        $event->loadMissing(['checks.participants', 'checks.payer', 'members']);

        $names = [];

        foreach ($event->members as $member) {
            $names[$member->id] = $member->name;
        }

        $checks = [];

        foreach ($event->checks as $check) {
            $names[$check->payer_id] = $names[$check->payer_id] ?? $check->payer->name;

            foreach ($check->participants as $participant) {
                $names[$participant->id] = $participant->name;
            }

            $headcounts = [];

            foreach ($check->participants as $participant) {
                $headcounts[$participant->id] = max(1, (int) ($participant->pivot->headcount ?? 1));
            }

            $checks[] = [
                'payer_id' => $check->payer_id,
                'amount' => $check->amount,
                'currency' => $check->currency,
                'headcounts' => $headcounts,
            ];
        }

        return $this->calculate($checks, $names);
    }

    /**
     * @param  list<array{payer_id: int, amount: int, currency: string, headcounts?: array<int, int>, participant_ids?: list<int>}>  $checks
     * @param  array<int, string>  $names
     * @return array{
     *     balances: list<array{user_id: int, name: string, currency: string, amount: int}>,
     *     transfers: list<array{from_id: int, from_name: string, to_id: int, to_name: string, currency: string, amount: int}>
     * }
     */
    public function calculate(array $checks, array $names): array
    {
        /** @var array<string, array<int, int>> $balances */
        $balances = [];

        foreach ($checks as $check) {
            $currency = $check['currency'];
            $headcounts = $check['headcounts'] ?? array_fill_keys(array_map(intval(...), $check['participant_ids'] ?? []), 1);
            $shares = $this->shares($check['amount'], $headcounts);

            $balances[$currency][$check['payer_id']] = ($balances[$currency][$check['payer_id']] ?? 0) + $check['amount'];

            foreach ($shares as $userId => $share) {
                $balances[$currency][$userId] = ($balances[$currency][$userId] ?? 0) - $share;
            }
        }

        ksort($balances);

        $balanceRows = [];
        $transfers = [];

        foreach ($balances as $currency => $amounts) {
            ksort($amounts);

            foreach ($amounts as $userId => $amount) {
                if ($amount === 0) {
                    continue;
                }

                $balanceRows[] = [
                    'user_id' => $userId,
                    'name' => $names[$userId] ?? 'Участник',
                    'currency' => $currency,
                    'amount' => $amount,
                ];
            }

            array_push($transfers, ...$this->transfersForCurrency($currency, $amounts, $names));
        }

        return [
            'balances' => $balanceRows,
            'transfers' => $transfers,
        ];
    }

    /**
     * @param  array<int, int>  $amounts
     * @param  array<int, string>  $names
     * @return list<array{from_id: int, from_name: string, to_id: int, to_name: string, currency: string, amount: int}>
     */
    private function transfersForCurrency(string $currency, array $amounts, array $names): array
    {
        $debtors = [];
        $creditors = [];

        foreach ($amounts as $userId => $amount) {
            if ($amount < 0) {
                $debtors[] = ['id' => $userId, 'amount' => -$amount];
            } elseif ($amount > 0) {
                $creditors[] = ['id' => $userId, 'amount' => $amount];
            }
        }

        $byAmount = function (array $left, array $right): int {
            return $right['amount'] <=> $left['amount'] ?: $left['id'] <=> $right['id'];
        };

        usort($debtors, $byAmount);
        usort($creditors, $byAmount);

        $transfers = [];
        $debtorIndex = 0;
        $creditorIndex = 0;

        while ($debtorIndex < count($debtors) && $creditorIndex < count($creditors)) {
            $pay = min($debtors[$debtorIndex]['amount'], $creditors[$creditorIndex]['amount']);

            if ($pay > 0) {
                $fromId = $debtors[$debtorIndex]['id'];
                $toId = $creditors[$creditorIndex]['id'];

                $transfers[] = [
                    'from_id' => $fromId,
                    'from_name' => $names[$fromId] ?? 'Участник',
                    'to_id' => $toId,
                    'to_name' => $names[$toId] ?? 'Участник',
                    'currency' => $currency,
                    'amount' => $pay,
                ];
            }

            $debtors[$debtorIndex]['amount'] -= $pay;
            $creditors[$creditorIndex]['amount'] -= $pay;

            if ($debtors[$debtorIndex]['amount'] === 0) {
                $debtorIndex++;
            }

            if ($creditors[$creditorIndex]['amount'] === 0) {
                $creditorIndex++;
            }
        }

        return $transfers;
    }
}
