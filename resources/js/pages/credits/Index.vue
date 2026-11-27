<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Separator } from '@/components/ui/separator';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Credits',
                href: '/credits',
            },
        ],
    },
});

type Transaction = {
    id: number;
    type: string;
    amount_nano: number;
    description: string | null;
    created_at: string;
};

type Paginated = {
    data: Transaction[];
    current_page: number;
    last_page: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
};

const props = defineProps<{
    transactions: Paginated;
}>();

const page = usePage();
const user = computed(() => page.props.auth.user);

const buy = useForm({
    amount: 5,
});

function formatNano(nano: number): string {
    const decimals = nano > 0 && nano < 100000 ? 6 : 4;
    const dollars = nano / 1_000_000_000;
    let formatted = dollars.toFixed(decimals);
    const [whole, fraction] = formatted.split('.');
    let trimmed = fraction.replace(/0+$/, '');
    if (trimmed.length < 2) trimmed = trimmed.padEnd(2, '0');
    return `$${whole}.${trimmed}`;
}

function purchase(amount: number): void {
    buy.amount = amount;
    buy.post('/credits', {
        preserveScroll: true,
        onSuccess: () => buy.reset('amount'),
    });
}
</script>

<template>
    <Head title="Credits" />

    <div class="space-y-6">
        <div class="grid gap-4 md:grid-cols-3">
            <Card>
                <CardHeader>
                    <CardTitle>Balance</CardTitle>
                    <CardDescription>Available credits</CardDescription>
                </CardHeader>
                <CardContent>
                    <p class="text-3xl font-semibold">{{ user.balance }}</p>
                </CardContent>
            </Card>

            <Card class="md:col-span-2">
                <CardHeader>
                    <CardTitle>Buy credits</CardTitle>
                    <CardDescription>Add play money to your Pixelforge Studio account.</CardDescription>
                </CardHeader>
                <CardContent class="flex flex-wrap gap-3">
                    <Button
                        v-for="amount in [5, 10, 25]"
                        :key="amount"
                        variant="outline"
                        :disabled="buy.processing"
                        @click="purchase(amount)"
                    >
                        Buy ${{ amount }}
                    </Button>
                </CardContent>
            </Card>
        </div>

        <Separator />

        <div>
            <h2 class="text-lg font-semibold">Ledger</h2>
            <div class="mt-4 rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Date</TableHead>
                            <TableHead>Type</TableHead>
                            <TableHead>Description</TableHead>
                            <TableHead class="text-right">Amount</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="tx in transactions.data" :key="tx.id">
                            <TableCell>{{ new Date(tx.created_at).toLocaleString() }}</TableCell>
                            <TableCell>
                                <span :class="tx.type === 'purchase' || tx.type === 'release' ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400'">
                                    {{ tx.type }}
                                </span>
                            </TableCell>
                            <TableCell>{{ tx.description || '—' }}</TableCell>
                            <TableCell class="text-right font-mono">
                                {{ formatNano(tx.amount_nano) }}
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="!transactions.data.length">
                            <TableCell colspan="4" class="text-center text-muted-foreground">
                                No transactions yet.
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <div v-if="transactions.last_page > 1" class="mt-4 flex gap-2">
                <Button
                    v-for="link in transactions.links"
                    :key="link.label"
                    variant="outline"
                    size="sm"
                    :disabled="!link.url"
                    :class="link.active ? 'bg-primary text-primary-foreground' : ''"
                >
                    <a v-if="link.url" :href="link.url">{{ link.label }}</a>
                </Button>
            </div>
        </div>
    </div>
</template>
