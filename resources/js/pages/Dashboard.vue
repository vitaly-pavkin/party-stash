<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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

type EventCard = {
    id: number;
    name: string;
    description: string | null;
    is_owner: boolean;
    members_count: number;
    checks_count: number;
};

defineProps<{
    events: EventCard[];
}>();

const open = ref(false);

const form = useForm({
    name: '',
    description: '',
});

function submit(): void {
    form.post('/events', {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.reset();
        },
    });
}

function peopleLabel(count: number): string {
    const mod10 = count % 10;
    const mod100 = count % 100;

    if (mod10 === 1 && mod100 !== 11) {
        return `${count} участник`;
    }

    if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) {
        return `${count} участника`;
    }

    return `${count} участников`;
}
</script>

<template>
    <Head title="Мероприятия" />

    <div class="flex flex-col gap-4 p-4">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">Мероприятия</h1>
                <p class="text-muted-foreground text-sm">Поездки и общие траты</p>
            </div>

            <Dialog v-model:open="open">
                <DialogTrigger as-child>
                    <Button>Создать</Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Новое мероприятие</DialogTitle>
                        <DialogDescription>После создания появится ссылка, которой можно позвать друзей.</DialogDescription>
                    </DialogHeader>
                    <form class="grid gap-4" @submit.prevent="submit">
                        <div class="grid gap-2">
                            <Label for="event-name">Название</Label>
                            <Input id="event-name" v-model="form.name" required placeholder="Сочи, май" />
                            <InputError :message="form.errors.name" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="event-description">Описание</Label>
                            <textarea
                                id="event-description"
                                v-model="form.description"
                                rows="3"
                                placeholder="Необязательно"
                                class="border-input placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/50 min-h-20 w-full rounded-md border bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:ring-[3px] md:text-sm"
                            />
                            <InputError :message="form.errors.description" />
                        </div>
                        <DialogFooter>
                            <Button type="submit" :disabled="form.processing">Создать</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>

        <div v-if="events.length === 0" class="text-muted-foreground rounded-xl border border-dashed p-6 text-sm">
            Пока нет мероприятий. Создайте первое и отправьте друзьям ссылку-приглашение.
        </div>

        <div v-else class="grid gap-3">
            <Link v-for="event in events" :key="event.id" :href="`/events/${event.id}`" class="block">
                <Card class="transition-colors hover:bg-accent/40">
                    <CardHeader>
                        <CardTitle>{{ event.name }}</CardTitle>
                        <CardDescription v-if="event.description">{{ event.description }}</CardDescription>
                    </CardHeader>
                    <CardContent class="text-muted-foreground text-sm">
                        {{ peopleLabel(event.members_count) }} · чеков: {{ event.checks_count }}
                    </CardContent>
                </Card>
            </Link>
        </div>
    </div>
</template>
