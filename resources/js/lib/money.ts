export function formatMoney(amount: number, currency: string): string {
    const negative = amount < 0;
    const absolute = Math.abs(amount);
    const major = Math.trunc(absolute / 100);
    const minor = (absolute % 100).toString().padStart(2, '0');

    return `${negative ? '−' : ''}${major.toLocaleString('ru-RU')},${minor} ${currency}`;
}

export function equalShares(
    amount: number,
    participants: ReadonlyArray<{ id: number; headcount?: number }>,
): Map<number, number> {
    const weights = new Map<number, number>();

    for (const person of participants) {
        weights.set(person.id, Math.min(10, Math.max(1, person.headcount ?? 1)));
    }

    const seats: number[] = [...weights.keys()]
        .sort((left, right) => left - right)
        .flatMap((id) => Array.from({ length: weights.get(id) ?? 1 }, () => id));

    if (seats.length === 0) {
        return new Map();
    }

    const base = Math.trunc(amount / seats.length);
    const remainder = amount % seats.length;
    const shares = new Map<number, number>();

    seats.forEach((id, index) => {
        shares.set(id, (shares.get(id) ?? 0) + base + (index < remainder ? 1 : 0));
    });

    return shares;
}

export function headcountLabel(count: number): string {
    if (count === 2) {
        return 'за двоих';
    }

    if (count > 2) {
        return `за ${count}`;
    }

    return '';
}

export function centsToInput(amount: number): string {
    const major = Math.trunc(amount / 100);
    const minor = (amount % 100).toString().padStart(2, '0');

    return `${major}.${minor}`;
}
