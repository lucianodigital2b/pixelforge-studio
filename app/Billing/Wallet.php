<?php

namespace App\Billing;

use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class Wallet
{
    public function purchase(User $user, int $amountNano, string $description): void
    {
        DB::transaction(function () use ($user, $amountNano, $description) {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            CreditTransaction::create([
                'user_id' => $locked->id,
                'generation_id' => null,
                'type' => 'purchase',
                'amount_nano' => $amountNano,
                'description' => $description,
            ]);

            $locked->balance_nano += $amountNano;
            $locked->save();

            $user->balance_nano = $locked->balance_nano;
        });
    }

    public function hold(Generation $generation): void
    {
        DB::transaction(function () use ($generation) {
            $user = User::whereKey($generation->user_id)->lockForUpdate()->firstOrFail();

            $exists = CreditTransaction::where('generation_id', $generation->id)
                ->where('type', 'hold')
                ->exists();

            if ($exists) {
                return;
            }

            if ($user->balance_nano < $generation->max_user_nano) {
                throw new RuntimeException('Insufficient credits for this generation.');
            }

            CreditTransaction::create([
                'user_id' => $user->id,
                'generation_id' => $generation->id,
                'type' => 'hold',
                'amount_nano' => -$generation->max_user_nano,
                'description' => 'Hold for generation',
            ]);

            $user->balance_nano -= $generation->max_user_nano;
            $user->save();
        });
    }

    public function settle(Generation $generation): void
    {
        DB::transaction(function () use ($generation) {
            $user = User::whereKey($generation->user_id)->lockForUpdate()->firstOrFail();

            $hold = CreditTransaction::where('generation_id', $generation->id)
                ->where('type', 'hold')
                ->lockForUpdate()
                ->first();

            if (! $hold) {
                return;
            }

            $releaseExists = CreditTransaction::where('generation_id', $generation->id)
                ->where('type', 'release')
                ->exists();

            if (! $releaseExists) {
                $amount = abs($hold->amount_nano);

                CreditTransaction::create([
                    'user_id' => $user->id,
                    'generation_id' => $generation->id,
                    'type' => 'release',
                    'amount_nano' => $amount,
                    'description' => 'Release generation hold',
                ]);

                $user->balance_nano += $amount;
            }

            if ($generation->status === 'succeeded' && $generation->user_cost_nano !== null) {
                $chargeExists = CreditTransaction::where('generation_id', $generation->id)
                    ->where('type', 'charge')
                    ->exists();

                if (! $chargeExists) {
                    CreditTransaction::create([
                        'user_id' => $user->id,
                        'generation_id' => $generation->id,
                        'type' => 'charge',
                        'amount_nano' => -$generation->user_cost_nano,
                        'description' => 'Generation charge',
                    ]);

                    $user->balance_nano -= $generation->user_cost_nano;
                }
            }

            $user->save();
        });
    }
}
