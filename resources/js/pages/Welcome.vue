<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { buttonVariants } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';
</script>

<template>
    <Head title="Party Stash" />

    <div class="bg-background text-foreground flex min-h-screen flex-col">
        <header class="flex items-center justify-between px-4 py-4">
            <span class="font-semibold">Party Stash</span>
            <nav class="flex items-center gap-2">
                <Link
                    v-if="$page.props.auth.user"
                    :href="dashboard()"
                    :class="buttonVariants({ variant: 'outline', size: 'sm' })"
                >
                    Мероприятия
                </Link>
                <template v-else>
                    <Link :href="login()" :class="buttonVariants({ variant: 'ghost', size: 'sm' })">Войти</Link>
                    <Link :href="register()" :class="buttonVariants({ size: 'sm' })">Регистрация</Link>
                </template>
            </nav>
        </header>

        <main class="mx-auto flex w-full max-w-lg flex-1 flex-col justify-center gap-6 px-4 py-12">
            <div class="grid gap-3">
                <h1 class="text-3xl font-semibold tracking-tight">Кто кому должен после поездки</h1>
                <p class="text-muted-foreground text-base leading-relaxed">
                    Создайте мероприятие, позовите друзей по ссылке и записывайте чеки. Party Stash посчитает, кто кому сколько возвращает — отдельно по каждой валюте.
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Link :href="$page.props.auth.user ? dashboard() : register()" :class="buttonVariants()">
                    {{ $page.props.auth.user ? 'К мероприятиям' : 'Начать' }}
                </Link>
                <Link v-if="!$page.props.auth.user" :href="login()" :class="buttonVariants({ variant: 'outline' })">
                    Уже есть аккаунт
                </Link>
            </div>
        </main>
    </div>
</template>
