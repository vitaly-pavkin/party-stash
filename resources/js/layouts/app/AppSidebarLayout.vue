<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Toaster } from '@/components/ui/sonner';
import { getInitials } from '@/composables/useInitials';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const page = usePage();
const user = computed(() => page.props.auth.user);
</script>

<template>
    <div class="bg-background flex min-h-svh w-full flex-col">
        <header class="border-border/80 bg-card/80 sticky top-0 z-20 border-b backdrop-blur">
            <div class="mx-auto flex h-14 w-full max-w-5xl items-center justify-between gap-3 px-4">
                <Link :href="dashboard()" class="flex min-w-0 items-center gap-2">
                    <AppLogo />
                </Link>

                <DropdownMenu v-if="user">
                    <DropdownMenuTrigger as-child>
                        <Button variant="ghost" class="h-9 gap-2 px-2" data-test="user-menu-button">
                            <Avatar class="size-7 rounded-lg">
                                <AvatarImage v-if="user.avatar" :src="user.avatar" :alt="user.name" />
                                <AvatarFallback class="rounded-lg text-xs">{{ getInitials(user.name) }}</AvatarFallback>
                            </Avatar>
                            <span class="hidden max-w-32 truncate text-sm sm:inline">{{ user.name }}</span>
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="min-w-56">
                        <UserMenuContent :user="user" />
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </header>

        <main class="mx-auto w-full max-w-5xl flex-1">
            <slot />
        </main>
        <Toaster />
    </div>
</template>
