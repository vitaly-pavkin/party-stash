<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowRight, MoreHorizontal } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import CheckFormDialog, { type CheckFormSource } from '@/components/CheckFormDialog.vue';
import InputError from '@/components/InputError.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { equalShares, formatMoney, headcountLabel } from '@/lib/money';
import { dashboard } from '@/routes';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Мероприятия',
                href: dashboard(),
            },
        ],
    },
});

type Member = {
    id: number;
    name: string;
    is_owner: boolean;
    can_remove: boolean;
};

type PartyCheck = CheckFormSource & {
    can_update: boolean;
    can_delete: boolean;
    created_at: string | null;
};

type Balance = {
    user_id: number;
    name: string;
    currency: string;
    amount: number;
};

type Transfer = {
    from_id: number;
    from_name: string;
    to_id: number;
    to_name: string;
    currency: string;
    amount: number;
};

type ShareRow = {
    id: number;
    name: string;
    amount: number;
    headcount: number;
};

type LedgerPerson = {
    userId: number;
    name: string;
    paid: number;
    share: number;
    net: number;
};

type CurrencyGroup = {
    currency: string;
    total: number;
    checkCount: number;
    transfers: Transfer[];
    people: LedgerPerson[];
};

const props = defineProps<{
    event: {
        id: number;
        name: string;
        description: string | null;
        invite_url: string;
        is_owner: boolean;
        members: Member[];
    };
    checks: PartyCheck[];
    settlement: {
        balances: Balance[];
        transfers: Transfer[];
    };
    currencies: { code: string; label: string }[];
}>();

const page = usePage();
const currentUserId = computed(() => page.props.auth.user.id);

const checkDialogOpen = ref(false);
const editingCheck = ref<PartyCheck | null>(null);
const editEventOpen = ref(false);
const inviteOpen = ref(false);

const eventForm = useForm({
    name: props.event.name,
    description: props.event.description ?? '',
});

const checkDate = new Intl.DateTimeFormat('ru-RU', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
});

const myBalances = computed(() => props.settlement.balances.filter((balance) => balance.user_id === currentUserId.value));

const myTransfers = computed(() => props.settlement.transfers.filter((transfer) => transfer.from_id === currentUserId.value || transfer.to_id === currentUserId.value));

const myHeadline = computed(() => {
    if (props.checks.length === 0) {
        return 'Чеков ещё нет';
    }

    const owed = myBalances.value.some((balance) => balance.amount > 0);
    const owing = myBalances.value.some((balance) => balance.amount < 0);

    if (owed && owing) {
        return 'По валютам итог разный';
    }

    if (owed) {
        return 'Вам должны';
    }

    if (owing) {
        return 'Нужно вернуть';
    }

    return 'Вы в расчёте';
});

const myHint = computed(() => {
    if (props.checks.length === 0) {
        return 'Добавьте чек: кто заплатил, на кого делится сумма и в какой валюте. Здесь появится, кому что вернуть.';
    }

    if (myTransfers.value.length === 0) {
        return 'Ваши доли совпали с тем, что вы заплатили. Ниже видно общий расход и итог остальных.';
    }

    return myTransfers.value.length === 1
        ? 'Один перевод закрывает ваш итог.'
        : 'Этих переводов достаточно, чтобы закрыть ваш итог.';
});

const currencyGroups = computed<CurrencyGroup[]>(() => {
    const order: string[] = [];
    const totals = new Map<string, number>();
    const counts = new Map<string, number>();
    const paid = new Map<string, Map<number, number>>();
    const share = new Map<string, Map<number, number>>();
    const names = new Map<number, string>(props.event.members.map((member) => [member.id, member.name]));

    for (const check of props.checks) {
        names.set(check.payer.id, check.payer.name);

        if (!totals.has(check.currency)) {
            order.push(check.currency);
        }

        totals.set(check.currency, (totals.get(check.currency) ?? 0) + check.amount);
        counts.set(check.currency, (counts.get(check.currency) ?? 0) + 1);

        const paidByCurrency = paid.get(check.currency) ?? new Map<number, number>();
        paidByCurrency.set(check.payer.id, (paidByCurrency.get(check.payer.id) ?? 0) + check.amount);
        paid.set(check.currency, paidByCurrency);

        const shares = equalShares(check.amount, check.participants);
        const shareByCurrency = share.get(check.currency) ?? new Map<number, number>();

        for (const [userId, part] of shares) {
            const person = check.participants.find((participant) => participant.id === userId);

            if (person) {
                names.set(userId, person.name);
            }

            shareByCurrency.set(userId, (shareByCurrency.get(userId) ?? 0) + part);
        }

        share.set(check.currency, shareByCurrency);
    }

    return order.map((currency) => {
        const ids = new Set<number>([
            ...(paid.get(currency)?.keys() ?? []),
            ...(share.get(currency)?.keys() ?? []),
        ]);

        const people = [...ids].map((userId) => {
            const paidAmount = paid.get(currency)?.get(userId) ?? 0;
            const shareAmount = share.get(currency)?.get(userId) ?? 0;

            return {
                userId,
                name: names.get(userId) ?? 'Участник',
                paid: paidAmount,
                share: shareAmount,
                net: paidAmount - shareAmount,
            };
        }).sort((left, right) => {
            if (left.userId === currentUserId.value) {
                return -1;
            }

            if (right.userId === currentUserId.value) {
                return 1;
            }

            return Math.abs(right.net) - Math.abs(left.net) || left.name.localeCompare(right.name, 'ru');
        });

        return {
            currency,
            total: totals.get(currency) ?? 0,
            checkCount: counts.get(currency) ?? 0,
            transfers: props.settlement.transfers.filter((transfer) => transfer.currency === currency),
            people,
        };
    });
});

function openCreateCheck(): void {
    editingCheck.value = null;
    checkDialogOpen.value = true;
}

function openEditCheck(check: PartyCheck): void {
    editingCheck.value = check;
    checkDialogOpen.value = true;
}

function openEditEvent(): void {
    eventForm.name = props.event.name;
    eventForm.description = props.event.description ?? '';
    eventForm.clearErrors();
    editEventOpen.value = true;
}

function saveEvent(): void {
    eventForm.patch(`/events/${props.event.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            editEventOpen.value = false;
        },
    });
}

async function copyInvite(): Promise<void> {
    try {
        await navigator.clipboard.writeText(props.event.invite_url);
        toast.success('Ссылка скопирована');
    } catch {
        toast.error('Не удалось скопировать. Выделите ссылку вручную.');
    }
}

function rotateInvite(): void {
    if (!confirm('Старая ссылка перестанет работать. Создать новую?')) {
        return;
    }

    router.post(`/events/${props.event.id}/invite`, {}, { preserveScroll: true });
}

function removeMember(member: Member): void {
    const message = member.id === currentUserId.value
        ? 'Выйти из мероприятия?'
        : `Убрать ${member.name} из мероприятия?`;

    if (!confirm(message)) {
        return;
    }

    router.delete(`/events/${props.event.id}/members/${member.id}`, { preserveScroll: true });
}

function deleteCheck(check: PartyCheck): void {
    if (!confirm(`Удалить чек «${check.title}»?`)) {
        return;
    }

    router.delete(`/events/${props.event.id}/checks/${check.id}`, { preserveScroll: true });
}

function deleteEvent(): void {
    if (!confirm('Удалить мероприятие и все чеки?')) {
        return;
    }

    router.delete(`/events/${props.event.id}`);
}

function plural(count: number, one: string, few: string, many: string): string {
    const mod10 = count % 10;
    const mod100 = count % 100;

    if (mod10 === 1 && mod100 !== 11) {
        return `${count} ${one}`;
    }

    if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) {
        return `${count} ${few}`;
    }

    return `${count} ${many}`;
}

function moneyTone(amount: number): string {
    if (amount > 0) {
        return 'text-emerald-600 dark:text-emerald-400';
    }

    if (amount < 0) {
        return 'text-amber-700 dark:text-amber-400';
    }

    return 'text-muted-foreground';
}

const summaryAccent = computed(() => {
    const owed = myBalances.value.some((balance) => balance.amount > 0);
    const owing = myBalances.value.some((balance) => balance.amount < 0);

    if (owed && owing) {
        return 'bg-sky-400';
    }

    if (owed) {
        return 'bg-emerald-400';
    }

    if (owing) {
        return 'bg-amber-400';
    }

    return 'bg-border';
});

function currencyTint(currency: string): string {
    const tints: Record<string, string> = {
        RUB: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
        USD: 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
        EUR: 'bg-indigo-500/15 text-indigo-700 dark:text-indigo-300',
        GBP: 'bg-violet-500/15 text-violet-700 dark:text-violet-300',
        KZT: 'bg-cyan-500/15 text-cyan-800 dark:text-cyan-300',
        THB: 'bg-orange-500/15 text-orange-800 dark:text-orange-300',
        TRY: 'bg-rose-500/15 text-rose-700 dark:text-rose-300',
        GEL: 'bg-lime-500/15 text-lime-800 dark:text-lime-300',
    };

    return tints[currency] ?? 'bg-muted text-muted-foreground';
}

function signedMoney(amount: number, currency: string): string {
    const formatted = formatMoney(amount, currency);

    return amount > 0 ? `+${formatted}` : formatted;
}

function labelFor(id: number, name: string): string {
    return id === currentUserId.value ? 'Вы' : name;
}

function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

function balancesFor(userId: number): Balance[] {
    return props.settlement.balances.filter((balance) => balance.user_id === userId);
}

function involvesMe(transfer: Transfer): boolean {
    return transfer.from_id === currentUserId.value || transfer.to_id === currentUserId.value;
}

function formatWhen(iso: string | null): string {
    if (!iso) {
        return '';
    }

    return checkDate.format(new Date(iso));
}

function shareRows(check: PartyCheck): ShareRow[] {
    const shares = equalShares(check.amount, check.participants);

    return [...shares.entries()].map(([id, amount]) => {
        const person = check.participants.find((participant) => participant.id === id);

        return {
            id,
            name: person?.name ?? 'Участник',
            amount,
            headcount: person?.headcount ?? 1,
        };
    });
}

function countsAsOne(check: PartyCheck): boolean {
    return check.participants.every((person) => (person.headcount ?? 1) === 1);
}

function sharesAreEqual(rows: ShareRow[]): boolean {
    return rows.length > 0 && rows.every((row) => row.amount === rows[0]?.amount);
}

function myShare(check: PartyCheck): number | null {
    const row = shareRows(check).find((person) => person.id === currentUserId.value);

    return row ? row.amount : null;
}
</script>

<template>
    <Head :title="event.name" />

    <div class="flex flex-col gap-6 p-4 pb-12">
        <header class="flex flex-col gap-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0">
                    <h1 class="text-2xl font-semibold tracking-tight">{{ event.name }}</h1>
                    <p v-if="event.description" class="text-muted-foreground mt-1 text-sm">{{ event.description }}</p>
                    <p class="text-muted-foreground mt-2 text-sm">
                        {{ plural(event.members.length, 'участник', 'участника', 'участников') }}
                        · {{ plural(checks.length, 'чек', 'чека', 'чеков') }}
                        <span v-if="event.is_owner"> · вы владелец</span>
                    </p>
                </div>
                <div class="flex shrink-0 gap-2">
                    <Button @click="openCreateCheck">Добавить чек</Button>
                    <DropdownMenu v-if="event.is_owner">
                        <DropdownMenuTrigger as-child>
                            <Button variant="outline" size="icon" aria-label="Действия с мероприятием">
                                <MoreHorizontal />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem @click="openEditEvent">Изменить</DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem variant="destructive" @click="deleteEvent">Удалить</DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>
        </header>

        <section class="bg-card relative overflow-hidden rounded-xl border shadow-sm">
            <div class="absolute inset-y-0 left-0 w-1" :class="summaryAccent" />
            <div class="p-4 pl-5">
            <p class="text-muted-foreground text-xs font-medium tracking-wide uppercase">Ваш итог</p>
            <h2 class="mt-1 text-xl font-semibold tracking-tight">{{ myHeadline }}</h2>
            <div v-if="myBalances.length > 0" class="mt-3 flex flex-wrap gap-x-6 gap-y-3">
                <p
                    v-for="balance in myBalances"
                    :key="`${balance.currency}-${balance.amount}`"
                    class="text-2xl font-semibold tabular-nums"
                    :class="moneyTone(balance.amount)"
                >
                    {{ signedMoney(balance.amount, balance.currency) }}
                </p>
            </div>
            <p class="text-muted-foreground mt-2 max-w-prose text-sm">{{ myHint }}</p>
            <ul v-if="myTransfers.length > 0" class="mt-4 grid gap-2">
                <li
                    v-for="(transfer, index) in myTransfers"
                    :key="`me-${transfer.currency}-${transfer.from_id}-${transfer.to_id}-${index}`"
                    class="bg-background/50 flex items-center justify-between gap-3 rounded-lg px-3 py-2 text-sm"
                >
                    <span class="flex min-w-0 items-center gap-2">
                        <span class="truncate font-medium">{{ labelFor(transfer.from_id, transfer.from_name) }}</span>
                        <ArrowRight class="text-muted-foreground size-3.5 shrink-0" />
                        <span class="truncate font-medium">{{ labelFor(transfer.to_id, transfer.to_name) }}</span>
                    </span>
                    <span class="shrink-0 font-medium tabular-nums">{{ formatMoney(transfer.amount, transfer.currency) }}</span>
                </li>
            </ul>
            </div>
        </section>

        <section v-if="currencyGroups.length > 0" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <div v-for="group in currencyGroups" :key="`total-${group.currency}`" class="bg-card rounded-xl border px-4 py-3 shadow-sm">
                <div class="flex items-center justify-between gap-2">
                    <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="currencyTint(group.currency)">{{ group.currency }}</span>
                    <span class="text-muted-foreground text-xs">потрачено</span>
                </div>
                <p class="mt-2 text-lg font-semibold tabular-nums">{{ formatMoney(group.total, group.currency) }}</p>
                <p class="text-muted-foreground text-xs">{{ plural(group.checkCount, 'чек', 'чека', 'чеков') }}</p>
            </div>
        </section>

        <section v-if="currencyGroups.length > 0" class="grid gap-4">
            <div>
                <h2 class="text-lg font-semibold tracking-tight">Как закрыть долги</h2>
                <p class="text-muted-foreground mt-1 text-sm">Валюты не складываются. Плюс — человеку должны, минус — он должен.</p>
            </div>

            <Card v-for="group in currencyGroups" :key="group.currency">
                <CardHeader>
                    <CardTitle>{{ group.currency }}</CardTitle>
                    <CardDescription>
                        {{ formatMoney(group.total, group.currency) }} · {{ plural(group.checkCount, 'чек', 'чека', 'чеков') }}
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid gap-4">
                    <div class="grid gap-2">
                        <p class="text-muted-foreground text-xs font-medium tracking-wide uppercase">Переводы</p>
                        <p v-if="group.transfers.length === 0" class="text-sm">В этой валюте все уже в расчёте.</p>
                        <ul v-else class="grid gap-2">
                            <li
                                v-for="(transfer, index) in group.transfers"
                                :key="`${group.currency}-${transfer.from_id}-${transfer.to_id}-${index}`"
                                class="flex items-center justify-between gap-3 rounded-lg px-3 py-2 text-sm"
                                :class="involvesMe(transfer) ? 'bg-primary/10' : 'bg-background/50'"
                            >
                                <span class="flex min-w-0 items-center gap-2">
                                    <span class="truncate font-medium">{{ labelFor(transfer.from_id, transfer.from_name) }}</span>
                                    <ArrowRight class="text-muted-foreground size-3.5 shrink-0" />
                                    <span class="truncate font-medium">{{ labelFor(transfer.to_id, transfer.to_name) }}</span>
                                </span>
                                <span class="shrink-0 tabular-nums">{{ formatMoney(transfer.amount, transfer.currency) }}</span>
                            </li>
                        </ul>
                    </div>

                    <div class="grid gap-2">
                        <p class="text-muted-foreground text-xs font-medium tracking-wide uppercase">Кто сколько внёс</p>
                        <div
                            v-for="(person, index) in group.people"
                            :key="`${group.currency}-${person.userId}`"
                            class="flex items-start justify-between gap-3 text-sm"
                            :class="index > 0 ? 'border-t pt-2' : ''"
                        >
                            <div class="min-w-0">
                                <p class="truncate font-medium">{{ labelFor(person.userId, person.name) }}</p>
                                <p class="text-muted-foreground text-xs">
                                    оплата {{ formatMoney(person.paid, group.currency) }}
                                    · доля {{ formatMoney(person.share, group.currency) }}
                                </p>
                            </div>
                            <p class="shrink-0 font-medium tabular-nums" :class="moneyTone(person.net)">
                                {{ person.net === 0 ? 'в расчёте' : signedMoney(person.net, group.currency) }}
                            </p>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </section>

        <section class="grid gap-3">
            <h2 class="text-lg font-semibold tracking-tight">Чеки</h2>

            <div v-if="checks.length === 0" class="text-muted-foreground rounded-xl border border-dashed p-6 text-sm">
                Чеков пока нет. Запишите первый расход, даже если платили не вы.
            </div>

            <Card v-for="check in checks" :key="check.id">
                <CardHeader>
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <CardTitle class="text-base">{{ check.title }}</CardTitle>
                            <CardDescription>
                                <span v-if="check.created_at">{{ formatWhen(check.created_at) }} · </span>
                                <span v-if="check.payer.id === currentUserId">платили вы</span>
                                <span v-else>оплата — {{ check.payer.name }}</span>
                            </CardDescription>
                        </div>
                        <Badge variant="secondary">{{ formatMoney(check.amount, check.currency) }}</Badge>
                    </div>
                </CardHeader>
                <CardContent class="grid gap-3 text-sm">
                    <p v-if="check.description">{{ check.description }}</p>
                    <p v-if="countsAsOne(check) && sharesAreEqual(shareRows(check))" class="text-muted-foreground">
                        По {{ formatMoney(shareRows(check)[0]?.amount ?? 0, check.currency) }}
                        на человека · {{ plural(check.participants.length, 'участник', 'участника', 'участников') }}
                    </p>
                    <ul v-else class="text-muted-foreground grid gap-1">
                        <li v-for="person in shareRows(check)" :key="`${check.id}-${person.id}`">
                            {{ labelFor(person.id, person.name) }}<template v-if="person.headcount > 1">, {{ headcountLabel(person.headcount) }}</template>
                            — {{ formatMoney(person.amount, check.currency) }}
                        </li>
                    </ul>
                    <p v-if="myShare(check) !== null" class="text-sm">
                        Ваша доля {{ formatMoney(myShare(check) ?? 0, check.currency) }}
                        <span v-if="check.payer.id === currentUserId"> · платили вы</span>
                    </p>
                    <p v-else class="text-muted-foreground text-xs">Вас в этом чеке нет.</p>
                    <div class="flex flex-wrap gap-1.5">
                        <Badge
                            v-for="person in check.participants"
                            :key="`${check.id}-person-${person.id}`"
                            variant="outline"
                        >
                            {{ labelFor(person.id, person.name) }}<template v-if="(person.headcount ?? 1) > 1"> · {{ headcountLabel(person.headcount ?? 1) }}</template>
                        </Badge>
                    </div>
                    <div v-if="check.can_update || check.can_delete" class="flex gap-2">
                        <Button v-if="check.can_update" variant="outline" size="sm" @click="openEditCheck(check)">Изменить</Button>
                        <Button v-if="check.can_delete" variant="ghost" size="sm" @click="deleteCheck(check)">Удалить</Button>
                    </div>
                </CardContent>
            </Card>
        </section>

        <section class="grid gap-3">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-lg font-semibold tracking-tight">Участники</h2>
                <Button variant="ghost" size="sm" @click="inviteOpen = !inviteOpen">
                    {{ inviteOpen ? 'Скрыть ссылку' : 'Пригласить' }}
                </Button>
            </div>
            <div v-if="inviteOpen" class="bg-card grid gap-2 rounded-xl border p-3 shadow-sm">
                <Input
                    :model-value="event.invite_url"
                    readonly
                    aria-label="Ссылка-приглашение"
                    @focus="($event.target as HTMLInputElement).select()"
                />
                <div class="flex flex-wrap gap-2">
                    <Button type="button" size="sm" variant="outline" @click="copyInvite">Скопировать</Button>
                    <Button v-if="event.is_owner" type="button" size="sm" variant="ghost" @click="rotateInvite">Новая ссылка</Button>
                </div>
                <p class="text-muted-foreground text-xs">Ссылку может отправить любой участник. Новую выпускает только владелец.</p>
            </div>
            <div
                v-for="member in event.members"
                :key="member.id"
                class="bg-card flex items-center gap-3 rounded-xl border px-3 py-2.5 shadow-sm"
            >
                <Avatar>
                    <AvatarFallback>{{ initials(member.name) }}</AvatarFallback>
                </Avatar>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="truncate text-sm font-medium">{{ labelFor(member.id, member.name) }}</p>
                        <Badge v-if="member.is_owner" variant="secondary">владелец</Badge>
                    </div>
                    <p v-if="balancesFor(member.id).length === 0" class="text-muted-foreground text-xs">В расчёте</p>
                    <p v-else class="text-xs tabular-nums">
                        <span
                            v-for="(balance, index) in balancesFor(member.id)"
                            :key="`${member.id}-${balance.currency}`"
                            :class="moneyTone(balance.amount)"
                        >
                            <span v-if="index > 0" class="text-muted-foreground"> · </span>
                            {{ signedMoney(balance.amount, balance.currency) }}
                        </span>
                    </p>
                </div>
                <Button
                    v-if="member.can_remove"
                    variant="ghost"
                    size="sm"
                    @click="removeMember(member)"
                >
                    {{ member.id === currentUserId ? 'Выйти' : 'Убрать' }}
                </Button>
            </div>
        </section>

        <CheckFormDialog
            :open="checkDialogOpen"
            :event-id="event.id"
            :members="event.members"
            :currencies="currencies"
            :current-user-id="currentUserId"
            :check="editingCheck"
            @update:open="checkDialogOpen = $event"
        />

        <Dialog v-model:open="editEventOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Изменить мероприятие</DialogTitle>
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="saveEvent">
                    <div class="grid gap-2">
                        <Label for="edit-event-name">Название</Label>
                        <Input id="edit-event-name" v-model="eventForm.name" required />
                        <InputError :message="eventForm.errors.name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="edit-event-description">Описание</Label>
                        <textarea
                            id="edit-event-description"
                            v-model="eventForm.description"
                            rows="3"
                            class="border-input placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/50 min-h-20 w-full rounded-md border bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:ring-[3px] md:text-sm"
                        />
                        <InputError :message="eventForm.errors.description" />
                    </div>
                    <DialogFooter>
                        <Button type="submit" :disabled="eventForm.processing">Сохранить</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
