<?php

namespace App\Http\Controllers;

use App\Billing\Wallet;
use App\Support\Money;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CreditsController extends Controller
{
    public function index(Request $request): Response
    {
        $transactions = $request->user()
            ->creditTransactions()
            ->latest('created_at')
            ->paginate(20);

        return Inertia::render('credits/Index', [
            'transactions' => $transactions,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'in:5,10,25'],
        ]);

        app(Wallet::class)->purchase(
            $request->user(),
            Money::fromDecimal((string) $data['amount']),
            'Credit purchase',
        );

        return back()->with('flash', [
            'type' => 'success',
            'message' => 'Credits added.',
        ]);
    }
}
