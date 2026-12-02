<?php

namespace App\Http\Controllers;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class WalletController extends Controller
{
    public function store(): JsonResponse
    {
        $id = DB::table('accounts')->insertGetId(['balance_paise' => 0]);

        return response()->json(['id' => $id, 'balance_paise' => 0], 201);
    }

    public function show(string $account): JsonResponse
    {
        $balance = $this->account($account)->value('balance_paise');
        abort_if($balance === null, 404, 'Account not found.');

        return response()->json(['balance_paise' => $balance]);
    }

    public function deposit(Request $request, string $account): Response
    {
        $data = $request->validate([
            'amount_paise' => ['required', 'integer:strict', 'min:1'],
        ]);

        $this->credit($this->account($account), $data['amount_paise']);

        return response()->noContent();
    }

    public function transfer(Request $request): Response
    {
        $data = $request->validate([
            'from_account_id' => ['required', 'integer:strict', 'min:1'],
            'to_account_id' => ['required', 'integer:strict', 'min:1', 'different:from_account_id'],
            'amount_paise' => ['required', 'integer:strict', 'min:1'],
        ]);

        DB::transaction(function () use ($data): void {
            $amount = $data['amount_paise'];
            $source = $this->account($data['from_account_id']);

            $debited = (clone $source)->where('balance_paise', '>=', $amount)
                ->decrement('balance_paise', $amount);

            if ($debited === 0) {
                abort_unless($source->exists(), 404, 'Source account not found.');
                abort(409, 'Insufficient funds.');
            }

            $this->credit($this->account($data['to_account_id']), $amount);
        }, attempts: 3);

        return response()->noContent();
    }

    private function account(int|string $id): Builder
    {
        return DB::table('accounts')->where('id', $id);
    }

    private function credit(Builder $account, int $amount): void
    {
        $credited = (clone $account)->where('balance_paise', '<=', PHP_INT_MAX - $amount)
            ->increment('balance_paise', $amount);

        if ($credited === 0) {
            abort_unless($account->exists(), 404, 'Account not found.');
            abort(409, 'Balance would exceed the supported limit.');
        }
    }
}
