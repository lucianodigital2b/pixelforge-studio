<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'History',
                href: '/generations',
            },
        ],
    },
});

type Generation = {
    id: number;
    uuid: string;
    pixelforge_id: string | null;
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
    status: 'pending' | 'queued' | 'processing' | 'succeeded' | 'failed';
    image_url: string | null;
    image_url_expires_at: string | null;
    input_text_tokens: number | null;
    input_image_tokens: number | null;
    output_tokens: number | null;
    reasoning_tokens: number | null;
    estimated_user_nano: number;
    max_user_nano: number;
    provider_cost_nano: number | null;
    user_cost_nano: number | null;
    estimated_user_formatted: string | null;
    max_user_formatted: string | null;
    user_cost_formatted: string | null;
    provider_cost_formatted: string | null;
    error_code: string | null;
    error_message: string | null;
    created_at: string;
    started_at: string | null;
    completed_at: string | null;
    provider_created_at: string | null;
};

type Paginated = {
    data: Generation[];
    current_page: number;
    last_page: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
};

const props = defineProps<{
    generations: Paginated;
}>();

const selected = ref<Generation | null>(null);
const isDialogOpen = ref(false);

const statusColors: Record<Generation['status'], string> = {
    pending: 'bg-muted text-muted-foreground',
    queued: 'bg-yellow-500/20 text-yellow-700 dark:text-yellow-400',
    processing: 'bg-blue-500/20 text-blue-700 dark:text-blue-400',
    succeeded: 'bg-green-500/20 text-green-700 dark:text-green-400',
    failed: 'bg-red-500/20 text-red-700 dark:text-red-400',
};

const hasActive = computed(() =>
    props.generations.data.some((generation) => !['succeeded', 'failed'].includes(generation.status)),
);

// Poll only while something is still queued or processing.
const { start, stop } = usePoll(
    2500,
    { only: ['generations', 'auth'] },
    { autoStart: false },
);

onMounted(() => {
    if (hasActive.value) start();
});

watch(hasActive, (value) => {
    if (value) {
        start();
    } else {
        stop();
    }
});

function isExpired(generation: Generation): boolean {
    if (!generation.image_url_expires_at) return false;
    return new Date(generation.image_url_expires_at).getTime() < Date.now();
}

function openDetails(generation: Generation): void {
    selected.value = generation;
    isDialogOpen.value = true;
}
</script>

<template>
    <Head title="History" />

    <div class="space-y-4">
        <div v-if="!generations.data.length" class="rounded-xl border border-dashed p-10 text-center">
            <p class="text-muted-foreground">No generations yet.</p>
            <Button as-child class="mt-4">
                <Link href="/generate">Create your first image</Link>
            </Button>
        </div>

        <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <Card
                v-for="generation in generations.data"
                :key="generation.id"
                class="cursor-pointer"
                @click="openDetails(generation)"
            >
                <CardContent class="p-3">
                    <div class="aspect-square overflow-hidden rounded-lg border border-sidebar-border/70">
                        <template v-if="generation.status === 'succeeded' && generation.image_url && !isExpired(generation)">
                            <img
                                :src="generation.image_url"
                                :alt="generation.prompt"
                                class="h-full w-full object-cover"
                            />
                        </template>
                        <template v-else-if="generation.status === 'failed'">
                            <div class="flex h-full items-center justify-center bg-red-500/10 p-4 text-center text-sm text-destructive">
                                <div>
                                    <p class="font-semibold">Generation failed</p>
                                    <p class="mt-1 text-xs">{{ generation.error_message || generation.error_code }}</p>
                                </div>
                            </div>
                        </template>
                        <template v-else-if="generation.status === 'succeeded' && isExpired(generation)">
                            <div class="flex h-full items-center justify-center bg-muted p-4 text-center text-sm text-muted-foreground">
                                Image expired
                            </div>
                        </template>
                        <template v-else>
                            <div class="flex h-full items-center justify-center bg-muted p-4">
                                <Spinner class="h-6 w-6 text-muted-foreground" />
                            </div>
                        </template>
                    </div>

                    <div class="mt-3 space-y-2">
                        <p class="line-clamp-2 text-sm">{{ generation.prompt }}</p>
                        <div class="flex flex-wrap gap-1">
                            <Badge variant="outline">{{ generation.size }}</Badge>
                            <Badge variant="outline">{{ generation.quality }}</Badge>
                            <Badge :class="statusColors[generation.status]">{{ generation.status }}</Badge>
                        </div>
                        <div class="text-xs text-muted-foreground">
                            <template v-if="generation.status === 'failed'">
                                Free, not charged
                            </template>
                            <template v-else-if="generation.status === 'succeeded'">
                                Charged {{ generation.user_cost_formatted }} · Est. {{ generation.estimated_user_formatted }}
                            </template>
                            <template v-else>
                                Est. {{ generation.estimated_user_formatted }} · Max {{ generation.max_user_formatted }}
                            </template>
                        </div>
                        <div class="text-xs text-muted-foreground">
                            Created {{ new Date(generation.created_at).toLocaleString() }}
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>

        <div v-if="generations.last_page > 1" class="flex gap-2">
            <Button
                v-for="link in generations.links"
                :key="link.label"
                as-child
                variant="outline"
                size="sm"
                :disabled="!link.url"
                :class="link.active ? 'bg-primary text-primary-foreground' : ''"
            >
                <Link v-if="link.url" :href="link.url">{{ link.label }}</Link>
            </Button>
        </div>
    </div>

    <Dialog v-model:open="isDialogOpen">
        <DialogContent class="max-w-2xl">
            <DialogHeader>
                <DialogTitle>Generation details</DialogTitle>
                <DialogDescription>Full prompt, token usage, rates and timestamps.</DialogDescription>
            </DialogHeader>

            <div v-if="selected" class="space-y-4">
                <p class="whitespace-pre-wrap rounded-md bg-muted p-3 text-sm">{{ selected.prompt }}</p>

                <div class="grid grid-cols-2 gap-3 text-sm">
                    <div>
                        <p class="text-muted-foreground">Size</p>
                        <p>{{ selected.size }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Quality</p>
                        <p>{{ selected.quality }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Status</p>
                        <Badge :class="statusColors[selected.status]">{{ selected.status }}</Badge>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Estimated typical</p>
                        <p>{{ selected.estimated_user_formatted }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Maximum held</p>
                        <p>{{ selected.max_user_formatted }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Actual charge</p>
                        <p>{{ selected.user_cost_formatted ?? '—' }}</p>
                    </div>
                </div>

                <Separator />

                <div class="grid grid-cols-2 gap-3 text-sm">
                    <div>
                        <p class="text-muted-foreground">Input text tokens</p>
                        <p>{{ selected.input_text_tokens ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Input image tokens</p>
                        <p>{{ selected.input_image_tokens ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Output tokens</p>
                        <p>{{ selected.output_tokens ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Reasoning tokens</p>
                        <p>{{ selected.reasoning_tokens ?? '—' }}</p>
                    </div>
                </div>

                <Separator />

                <div class="grid grid-cols-2 gap-3 text-sm">
                    <div>
                        <p class="text-muted-foreground">Pixelforge ID</p>
                        <p class="font-mono">{{ selected.pixelforge_id ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Created</p>
                        <p>{{ selected.created_at ? new Date(selected.created_at).toLocaleString() : '—' }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Started</p>
                        <p>{{ selected.started_at ? new Date(selected.started_at).toLocaleString() : '—' }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Completed</p>
                        <p>{{ selected.completed_at ? new Date(selected.completed_at).toLocaleString() : '—' }}</p>
                    </div>
                </div>

                <div v-if="selected.status === 'failed'" class="rounded-md bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-400">
                    {{ selected.error_message || selected.error_code }}
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
