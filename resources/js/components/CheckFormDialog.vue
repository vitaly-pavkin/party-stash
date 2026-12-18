<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { centsToInput, headcountLabel } from '@/lib/money';

type Member = {
    id: number;
    name: string;
};

type CurrencyOption = {
    code: string;
    label: string;
};

export type CheckFormSource = {
    id: number;
    title: string;
    description: string | null;
    amount: number;
    currency: string;
    payer: { id: number; name: string };
    participants: { id: number; name: string; headcount?: number }[];
};

const props = defineProps<{
    open: boolean;
    eventId: number;
    members: Member[];
    currencies: CurrencyOption[];
    currentUserId: number;
    check: CheckFormSource | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const form = useForm({
    title: '',
    description: '',
    amount: '',
    currency: 'RUB',
    payer_id: props.currentUserId,
    participants: [] as { id: number; headcount: number }[],
});

const editing = computed(() => props.check !== null);

function fillForm(): void {
    if (props.check) {
        form.defaults({
            title: props.check.title,
            description: props.check.description ?? '',
            amount: centsToInput(props.check.amount),
            currency: props.check.currency,
            payer_id: props.check.payer.id,
            participants: props.check.participants.map((member) => ({
                id: member.id,
                headcount: member.headcount ?? 1,
            })),
        });
    } else {
        form.defaults({
            title: '',
            description: '',
            amount: '',
            currency: 'RUB',
            payer_id: props.currentUserId,
            participants: props.members.map((member) => ({
                id: member.id,
                headcount: 1,
            })),
        });
    }

    form.reset();
    form.clearErrors();
}

watch(
    () => [props.open, props.check?.id ?? null] as const,
    ([open]) => {
        if (open) {
            fillForm();
        }
    },
);

function headcountOf(id: number): number {
    return form.participants.find((person) => person.id === id)?.headcount ?? 1;
}

function isSelected(id: number): boolean {
    return form.participants.some((person) => person.id === id);
}

function toggleParticipant(id: number, checked: boolean): void {
    if (checked) {
        if (!isSelected(id)) {
            form.participants = [...form.participants, { id, headcount: 1 }];
        }

        return;
    }

    form.participants = form.participants.filter((person) => person.id !== id);
}

function setHeadcount(id: number, headcount: number): void {
    const next = Math.min(10, Math.max(1, headcount));

    form.participants = form.participants.map((person) => (person.id === id ? { ...person, headcount: next } : person));
}

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => emit('update:open', false),
    };

    if (props.check) {
        form.patch(`/events/${props.eventId}/checks/${props.check.id}`, options);

        return;
    }

    form.post(`/events/${props.eventId}/checks`, options);
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>{{ editing ? 'Изменить чек' : 'Новый чек' }}</DialogTitle>
                <DialogDescription>
                    Сумма делится по числу людей, а не по числу аккаунтов. Друг с девушкой на этом чеке — за двоих.
                </DialogDescription>
            </DialogHeader>

            <form class="grid gap-4" @submit.prevent="submit">
                <div class="grid gap-2">
                    <Label for="check-title">Название</Label>
                    <Input id="check-title" v-model="form.title" required placeholder="Ужин, такси, жильё" />
                    <InputError :message="form.errors.title" />
                </div>

                <div class="grid gap-2">
                    <Label for="check-description">Описание</Label>
                    <textarea
                        id="check-description"
                        v-model="form.description"
                        rows="3"
                        placeholder="Необязательно"
                        class="border-input placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/50 min-h-20 w-full rounded-md border bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:ring-[3px] md:text-sm"
                    />
                    <InputError :message="form.errors.description" />
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div class="grid gap-2">
                        <Label for="check-amount">Сумма</Label>
                        <Input id="check-amount" v-model="form.amount" inputmode="decimal" required placeholder="1500.00" />
                        <InputError :message="form.errors.amount" />
                    </div>
                    <div class="grid gap-2">
                        <Label>Валюта</Label>
                        <Select :model-value="form.currency" @update:model-value="form.currency = String($event)">
                            <SelectTrigger class="w-full">
                                <SelectValue placeholder="Валюта" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem v-for="currency in currencies" :key="currency.code" :value="currency.code">
                                    {{ currency.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="form.errors.currency" />
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label>Кто заплатил</Label>
                    <Select :model-value="String(form.payer_id)" @update:model-value="form.payer_id = Number($event)">
                        <SelectTrigger class="w-full">
                            <SelectValue placeholder="Плательщик" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem v-for="member in members" :key="member.id" :value="String(member.id)">
                                {{ member.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError :message="form.errors.payer_id" />
                </div>

                <fieldset class="grid gap-2">
                    <legend class="text-sm font-medium">На кого делить</legend>
                    <div
                        v-for="member in members"
                        :key="member.id"
                        class="flex items-center gap-3 rounded-md border px-3 py-2 text-sm"
                    >
                        <Checkbox
                            :model-value="isSelected(member.id)"
                            @update:model-value="toggleParticipant(member.id, $event === true)"
                        />
                        <span
                            class="min-w-0 flex-1 cursor-pointer"
                            @click="toggleParticipant(member.id, !isSelected(member.id))"
                        >{{ member.name }}</span>
                        <div v-if="isSelected(member.id)" class="flex items-center gap-1" @click.stop>
                            <span class="text-muted-foreground w-16 text-right text-xs">
                                {{ headcountLabel(headcountOf(member.id)) }}
                            </span>
                            <Button
                                type="button"
                                size="icon-sm"
                                variant="outline"
                                :disabled="headcountOf(member.id) <= 1"
                                :aria-label="`Меньше людей: ${member.name}`"
                                @click="setHeadcount(member.id, headcountOf(member.id) - 1)"
                            >
                                −
                            </Button>
                            <span class="w-6 text-center text-sm tabular-nums">{{ headcountOf(member.id) }}</span>
                            <Button
                                type="button"
                                size="icon-sm"
                                variant="outline"
                                :disabled="headcountOf(member.id) >= 10"
                                :aria-label="`Больше людей: ${member.name}`"
                                @click="setHeadcount(member.id, headcountOf(member.id) + 1)"
                            >
                                +
                            </Button>
                        </div>
                    </div>
                    <InputError :message="form.errors.participants" />
                </fieldset>

                <DialogFooter>
                    <Button type="button" variant="outline" @click="emit('update:open', false)">Отмена</Button>
                    <Button type="submit" :disabled="form.processing">
                        {{ editing ? 'Сохранить' : 'Добавить' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
