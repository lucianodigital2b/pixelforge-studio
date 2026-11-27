<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Generate',
                href: '/generate',
            },
        ],
    },
});

type TokenBreakdown = {
    input_text_tokens: number;
    input_image_tokens: number;
    output_tokens: number;
    reasoning_tokens: number;
};

type Estimate = {
    typical_user_nano: number;
    max_user_nano: number;
    min_user_nano: number;
    typical_user: string;
    max_user: string;
    min_user: string;
    typical_tokens: TokenBreakdown;
    min_tokens: TokenBreakdown;
    max_tokens: TokenBreakdown;
};

const page = usePage();
const user = computed(() => page.props.auth.user);
const balanceNano = computed<number>(() => Number(user.value.balance_nano ?? 0));
const balance = computed(() => user.value.balance ?? '$0.00');

const form = useForm({
    prompt: '',
    size: '1024x1024',
    quality: 'medium',
    reference_images: [] as string[],
});

const sizes = [
    { value: '1024x1024', label: 'Square 1024×1024' },
    { value: '1536x1024', label: 'Landscape 1536×1024' },
    { value: '1024x1536', label: 'Portrait 1024×1536' },
];
const qualities = ['low', 'medium', 'high'] as const;

const estimate = ref<Estimate | null>(null);
const estimating = ref(false);
const estimateFailed = ref(false);
const showBreakdown = ref(false);
let debounceTimer: ReturnType<typeof setTimeout> | null = null;
let abortController: AbortController | null = null;

// Only filled-in URLs are sent, and each one is billed as 765 image tokens.
const referenceUrls = computed(() => form.reference_images.map((url) => url.trim()).filter((url) => url !== ''));

const referenceErrors = computed(() =>
    Object.fromEntries(
        Object.entries(form.errors as Record<string, string>).filter(([key]) => key.startsWith('reference_images')),
    ),
);

const maxUserNano = computed(() => estimate.value?.max_user_nano ?? 0);
const insufficient = computed(() => estimate.value !== null && balanceNano.value < maxUserNano.value);

async function fetchEstimate(): Promise<void> {
    const params = new URLSearchParams({
        prompt: form.prompt,
        size: form.size,
        quality: form.quality,
        refs: String(referenceUrls.value.length),
    });

    abortController?.abort();
    abortController = new AbortController();
    estimating.value = true;

    try {
        const response = await fetch(`/generations/estimate?${params.toString()}`, {
            signal: abortController.signal,
            headers: { Accept: 'application/json' },
        });

        if (!response.ok) {
            // Never show a stale price for a different form: clear it instead.
            estimate.value = null;
            estimateFailed.value = true;

            return;
        }

        estimate.value = (await response.json()) as Estimate;
        estimateFailed.value = false;
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') return;
    } finally {
        if (abortController?.signal?.aborted !== true) {
            estimating.value = false;
        }
    }
}

watch(
    () => [form.prompt, form.size, form.quality, form.reference_images],
    () => {
        if (debounceTimer) clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => {
            void fetchEstimate();
        }, 300);
    },
    { deep: true },
);

onMounted(() => {
    void fetchEstimate();
});

function addReferenceImage(): void {
    if (form.reference_images.length < 4) {
        form.reference_images.push('');
    }
}

function removeReferenceImage(index: number): void {
    form.reference_images.splice(index, 1);
}

function submit(): void {
    form.transform((data) => ({ ...data, reference_images: referenceUrls.value })).post('/generations', {
        preserveScroll: true,
    });
}

const tokenKeys = [
    ['input_text_tokens', 'Input text'],
    ['input_image_tokens', 'Input image'],
    ['output_tokens', 'Output'],
    ['reasoning_tokens', 'Reasoning'],
] as const;

const textareaClass = 'flex min-h-[120px] w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-sm transition-colors file:border-0 file:bg-transparent file:text-sm file:font-medium placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50';
</script>

<template>
    <Head title="Generate" />

    <div class="grid gap-6 lg:grid-cols-[1fr_380px]">
        <Card>
            <CardHeader>
                <CardTitle>Create an image</CardTitle>
                <CardDescription>
                    Describe what you want Pixelforge to generate. Final price depends on actual token usage.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-6">
                <div class="grid gap-2">
                    <Label for="prompt">Prompt</Label>
                    <textarea
                        id="prompt"
                        v-model="form.prompt"
                        maxlength="4000"
                        class="w-full"
                        :class="textareaClass"
                        placeholder="A lighthouse on a cliff at dawn, oil painting"
                    ></textarea>
                    <div class="flex items-center justify-between">
                        <p class="text-xs text-muted-foreground">
                            Be as detailed as you like. Pixelforge charges based on actual tokens.
                        </p>
                        <span class="text-xs text-muted-foreground">{{ form.prompt.length }}/4000</span>
                    </div>
                    <InputError :message="form.errors.prompt" />
                </div>

                <div class="grid gap-2">
                    <Label for="size">Size</Label>
                    <Select v-model="form.size">
                        <SelectTrigger id="size" class="w-full">
                            <SelectValue placeholder="Select size" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem v-for="size in sizes" :key="size.value" :value="size.value">
                                {{ size.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError :message="form.errors.size" />
                </div>

                <div class="grid gap-2">
                    <Label>Quality</Label>
                    <div class="flex gap-2">
                        <Button
                            v-for="quality in qualities"
                            :key="quality"
                            type="button"
                            class="capitalize"
                            :variant="form.quality === quality ? 'default' : 'outline'"
                            @click="form.quality = quality"
                        >
                            {{ quality }}
                        </Button>
                    </div>
                    <InputError :message="form.errors.quality" />
                </div>

                <div class="grid gap-3">
                    <div class="flex items-center justify-between">
                        <Label>Reference images</Label>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            :disabled="form.reference_images.length >= 4"
                            @click="addReferenceImage"
                        >
                            Add URL
                        </Button>
                    </div>
                    <div v-for="(_, index) in form.reference_images" :key="index" class="flex gap-2">
                        <input
                            v-model="form.reference_images[index]"
                            type="url"
                            placeholder="https://example.com/style.png"
                            class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-sm transition-colors file:border-0 file:bg-transparent file:text-sm file:font-medium placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50"
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="removeReferenceImage(index)"
                        >
                            Remove
                        </Button>
                    </div>
                    <p v-if="form.reference_images.length === 0" class="text-xs text-muted-foreground">
                        Optional, up to 4. Each one adds 765 input image tokens to the price.
                    </p>
                    <InputError
                        v-for="(message, key) in referenceErrors"
                        :key="key"
                        :message="message"
                    />
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Estimated cost</CardTitle>
                <CardDescription>
                    Final price depends on actual tokens. Failed generations are free.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-4">
                <div v-if="estimating && !estimate" class="flex items-center gap-2 text-muted-foreground">
                    <Spinner class="h-4 w-4" />
                    Estimating…
                </div>

                <p v-else-if="estimateFailed" class="text-sm text-destructive">
                    We couldn't calculate the price right now. Try again in a moment.
                </p>

                <template v-else-if="estimate">
                    <div class="flex items-center justify-between">
                        <span class="text-muted-foreground">Estimated cost</span>
                        <span class="font-semibold">{{ estimate.typical_user }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-muted-foreground">Up to</span>
                        <span class="font-semibold">{{ estimate.max_user }}</span>
                    </div>
                    <div class="flex items-center justify-between text-sm text-muted-foreground">
                        <span>Minimum</span>
                        <span>{{ estimate.min_user }}</span>
                    </div>
                </template>

                <Separator />

                <div class="flex items-center justify-between">
                    <span class="text-muted-foreground">Current balance</span>
                    <span class="font-semibold">{{ balance }}</span>
                </div>

                <Button
                    variant="ghost"
                    size="sm"
                    type="button"
                    @click="showBreakdown = !showBreakdown"
                >
                    {{ showBreakdown ? 'Hide token breakdown' : 'Show token breakdown' }}
                </Button>

                <div v-if="showBreakdown && estimate" class="space-y-2 rounded-md bg-muted p-3 text-sm">
                    <div v-for="[key, label] in tokenKeys" :key="key" class="flex justify-between gap-4">
                        <span>{{ label }}</span>
                        <span class="font-mono">
                            {{ estimate.typical_tokens[key] }}
                            <span class="text-muted-foreground">
                                (min {{ estimate.min_tokens[key] }}, max {{ estimate.max_tokens[key] }})
                            </span>
                        </span>
                    </div>
                </div>

                <Alert v-if="insufficient" variant="destructive">
                    <AlertTitle>Insufficient credits</AlertTitle>
                    <AlertDescription>
                        This generation can hold up to {{ estimate?.max_user }}.
                        <Link href="/credits" class="underline">Buy credits</Link>
                    </AlertDescription>
                </Alert>

                <Button
                    class="w-full"
                    :disabled="form.processing || insufficient || !estimate"
                    @click="submit"
                >
                    Generate
                </Button>

                <p class="text-xs text-muted-foreground">
                    You are charged the actual cost + markup, never more than the maximum shown above.
                    Failed generations are free.
                </p>
            </CardContent>
        </Card>
    </div>
</template>
