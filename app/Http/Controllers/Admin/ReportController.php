<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function index(Request $request, PixelforgeClient $client): Response
    {
        abort_unless($request->user()->can('viewAdminReport'), 403);

        $validated = $request->validate([
            'start_date' => ['sometimes', 'date_format:Y-m-d'],
            'end_date' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        $end = $validated['end_date'] ?? now('UTC')->toDateString();
        $start = $validated['start_date'] ?? now('UTC')->subDays(14)->toDateString();

        $startDate = Carbon::parse($start, 'UTC')->startOfDay();
        $endDate = Carbon::parse($end, 'UTC')->endOfDay();

        // Pixelforge's /v1/usage accepts at most 92 days.
        if ($startDate->diffInDays($endDate) >= 92) {
            throw ValidationException::withMessages(['start_date' => 'The range can cover at most 92 days.']);
        }

        try {
            $usage = Cache::remember(
                "pixelforge_usage_{$start}_{$end}",
                60,
                fn () => $client->usage($start, $end),
            );
        } catch (\Throwable $e) {
            $usage = ['data' => []];
        }

        $usageMap = [];
        foreach (($usage['data'] ?? []) as $row) {
            $usageMap[$row['date']] = [
                'generations' => (int) ($row['generations'] ?? 0),
                'cost_nano' => Money::fromDecimal($row['cost_usd'] ?? '0.000000000'),
            ];
        }

        $systemAgg = Generation::query()
            ->where('status', 'succeeded')
            ->whereBetween('completed_at', [$startDate, $endDate])
            ->selectRaw('
                DATE(completed_at) as day,
                COUNT(*) as generations,
                SUM(user_cost_nano) as credit_spend_nano,
                SUM(provider_cost_nano) as provider_cost_nano,
                (SUM(user_cost_nano) - SUM(provider_cost_nano)) as profit_nano
            ')
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        $usageDates = array_keys($usageMap);
        if (empty($usageDates)) {
            $usageDates = $systemAgg->keys()->all();
        }

        $daily = collect($usageDates)->map(function ($date) use ($systemAgg, $usageMap) {
            $row = $systemAgg->get($date);
            $usage = $usageMap[$date] ?? null;

            $providerCostNano = (int) ($row->provider_cost_nano ?? 0);
            $usageCostNano = (int) ($usage['cost_nano'] ?? 0);

            return [
                'day' => $date,
                'generations' => (int) ($row->generations ?? 0),
                'credit_spend_nano' => (int) ($row->credit_spend_nano ?? 0),
                'provider_cost_nano' => $providerCostNano,
                'profit_nano' => (int) ($row->profit_nano ?? 0),
                'credit_spend_formatted' => Money::format((int) ($row->credit_spend_nano ?? 0)),
                'provider_cost_formatted' => Money::format($providerCostNano),
                'profit_formatted' => Money::format((int) ($row->profit_nano ?? 0)),
                'usage_cost_nano' => $usageCostNano,
                'usage_cost_formatted' => Money::format($usageCostNano),
                'usage_generations' => (int) ($usage['generations'] ?? 0),
                'matches' => $usage !== null && $usageCostNano === $providerCostNano,
                'diff_nano' => $usage !== null ? $providerCostNano - $usageCostNano : null,
                'diff_formatted' => $usage !== null
                    ? Money::format(abs($providerCostNano - $usageCostNano))
                    : null,
            ];
        })->values();

        $userAgg = Generation::query()
            ->where('status', 'succeeded')
            ->whereBetween('completed_at', [$startDate, $endDate])
            ->selectRaw('
                user_id,
                COUNT(*) as generations,
                SUM(user_cost_nano) as credit_spend_nano,
                SUM(provider_cost_nano) as provider_cost_nano,
                (SUM(user_cost_nano) - SUM(provider_cost_nano)) as profit_nano
            ')
            ->groupBy('user_id')
            ->with('user:id,name,email')
            ->get();

        $failedCounts = Generation::query()
            ->where('status', 'failed')
            ->whereBetween('completed_at', [$startDate, $endDate])
            ->selectRaw('user_id, COUNT(*) as failed_count')
            ->groupBy('user_id')
            ->pluck('failed_count', 'user_id');

        $userTotals = $userAgg->map(function ($row) use ($failedCounts) {
            return [
                'user_id' => (int) $row->user_id,
                'name' => $row->user->name ?? 'Unknown',
                'email' => $row->user->email ?? '',
                'generations' => (int) $row->generations,
                'credit_spend_nano' => (int) $row->credit_spend_nano,
                'provider_cost_nano' => (int) $row->provider_cost_nano,
                'profit_nano' => (int) $row->profit_nano,
                'failed_count' => (int) ($failedCounts[$row->user_id] ?? 0),
                'credit_spend_formatted' => Money::format((int) $row->credit_spend_nano),
                'provider_cost_formatted' => Money::format((int) $row->provider_cost_nano),
                'profit_formatted' => Money::format((int) $row->profit_nano),
            ];
        });

        $totals = [
            'generations' => (int) $userAgg->sum('generations'),
            'credit_spend_nano' => (int) $userAgg->sum('credit_spend_nano'),
            'provider_cost_nano' => (int) $userAgg->sum('provider_cost_nano'),
            'profit_nano' => (int) $userAgg->sum('profit_nano'),
            'failed_count' => (int) $failedCounts->sum(),
            'credit_spend_formatted' => Money::format((int) $userAgg->sum('credit_spend_nano')),
            'provider_cost_formatted' => Money::format((int) $userAgg->sum('provider_cost_nano')),
            'profit_formatted' => Money::format((int) $userAgg->sum('profit_nano')),
        ];

        return Inertia::render('admin/Report', [
            'start_date' => $start,
            'end_date' => $end,
            'daily' => $daily,
            'userTotals' => $userTotals,
            'totals' => $totals,
        ]);
    }
}
