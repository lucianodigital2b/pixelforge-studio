<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Admin report',
                href: '/admin/report',
            },
        ],
    },
});

type DailyRow = {
    day: string;
    generations: number;
    credit_spend_formatted: string;
    provider_cost_formatted: string;
    profit_formatted: string;
    usage_cost_formatted: string;
    usage_generations: number;
    matches: boolean;
    diff_formatted: string | null;
    diff_nano: number | null;
};

type UserTotal = {
    user_id: number;
    name: string;
    email: string;
    generations: number;
    credit_spend_formatted: string;
    provider_cost_formatted: string;
    profit_formatted: string;
    failed_count: number;
};

type Totals = {
    generations: number;
    credit_spend_formatted: string;
    provider_cost_formatted: string;
    profit_formatted: string;
    failed_count: number;
};

const props = defineProps<{
    start_date: string;
    end_date: string;
    daily: DailyRow[];
    userTotals: UserTotal[];
    totals: Totals;
}>();

const startDate = ref(props.start_date);
const endDate = ref(props.end_date);

function apply(): void {
    router.get('/admin/report', {
        start_date: startDate.value,
        end_date: endDate.value,
    }, {
        preserveState: true,
    });
}
</script>

<template>
    <Head title="Admin report" />

    <div class="space-y-6">
        <Card>
            <CardHeader>
                <CardTitle>Date range</CardTitle>
                <CardDescription>Provider usage is billed on the UTC day a generation completes.</CardDescription>
            </CardHeader>
            <CardContent class="flex flex-wrap items-end gap-3">
                <div class="grid gap-2">
                    <Label for="start_date">Start</Label>
                    <Input id="start_date" v-model="startDate" type="date" />
                </div>
                <div class="grid gap-2">
                    <Label for="end_date">End</Label>
                    <Input id="end_date" v-model="endDate" type="date" />
                </div>
                <Button @click="apply">Apply</Button>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Daily report</CardTitle>
                <CardDescription>Aggregated by UTC completion day.</CardDescription>
            </CardHeader>
            <CardContent>
                <div class="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Day</TableHead>
                                <TableHead class="text-right">Generations</TableHead>
                                <TableHead class="text-right">Credit spend</TableHead>
                                <TableHead class="text-right">Provider cost</TableHead>
                                <TableHead class="text-right">Profit</TableHead>
                                <TableHead class="text-right">Pixelforge usage</TableHead>
                                <TableHead class="text-right">Match</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="row in daily" :key="row.day">
                                <TableCell>{{ row.day }}</TableCell>
                                <TableCell class="text-right">{{ row.generations }}</TableCell>
                                <TableCell class="text-right">{{ row.credit_spend_formatted }}</TableCell>
                                <TableCell class="text-right">{{ row.provider_cost_formatted }}</TableCell>
                                <TableCell class="text-right">{{ row.profit_formatted }}</TableCell>
                                <TableCell class="text-right">{{ row.usage_cost_formatted }}</TableCell>
                                <TableCell class="text-right">
                                    <span v-if="row.matches" class="text-green-600">✓</span>
                                    <span v-else class="text-red-600">✗ {{ row.diff_formatted }}</span>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </CardContent>
        </Card>

        <Separator />

        <Card>
            <CardHeader>
                <CardTitle>User report</CardTitle>
                <CardDescription>All users with succeeded generations in the selected range.</CardDescription>
            </CardHeader>
            <CardContent>
                <div class="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>User</TableHead>
                                <TableHead class="text-right">Generations</TableHead>
                                <TableHead class="text-right">Credit spend</TableHead>
                                <TableHead class="text-right">Provider cost</TableHead>
                                <TableHead class="text-right">Profit</TableHead>
                                <TableHead class="text-right">Failed</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="user in userTotals" :key="user.user_id">
                                <TableCell>{{ user.name }} ({{ user.email }})</TableCell>
                                <TableCell class="text-right">{{ user.generations }}</TableCell>
                                <TableCell class="text-right">{{ user.credit_spend_formatted }}</TableCell>
                                <TableCell class="text-right">{{ user.provider_cost_formatted }}</TableCell>
                                <TableCell class="text-right">{{ user.profit_formatted }}</TableCell>
                                <TableCell class="text-right">{{ user.failed_count }}</TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Totals</CardTitle>
                <CardDescription>Summed across all selected days.</CardDescription>
            </CardHeader>
            <CardContent class="grid gap-3 sm:grid-cols-5">
                <div>
                    <p class="text-muted-foreground">Generations</p>
                    <p class="font-semibold">{{ totals.generations }}</p>
                </div>
                <div>
                    <p class="text-muted-foreground">Credit spend</p>
                    <p class="font-semibold">{{ totals.credit_spend_formatted }}</p>
                </div>
                <div>
                    <p class="text-muted-foreground">Provider cost</p>
                    <p class="font-semibold">{{ totals.provider_cost_formatted }}</p>
                </div>
                <div>
                    <p class="text-muted-foreground">Profit</p>
                    <p class="font-semibold">{{ totals.profit_formatted }}</p>
                </div>
                <div>
                    <p class="text-muted-foreground">Failed</p>
                    <p class="font-semibold">{{ totals.failed_count }}</p>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
