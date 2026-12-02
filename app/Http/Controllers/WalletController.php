<?php

namespace App\Http\Controllers;

use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WalletController extends Controller
{
    public function __construct(private WalletService $wallet) {}

    public function store(): JsonResponse
    {
        return response()->json($this->wallet->createAccount(), 201);
    }

    public function show(string $account): JsonResponse
    {
        return response()->json(['balance_paise' => $this->wallet->balance($account)]);
    }

    public function deposit(Request $request, string $account): Response
    {
        $data = $request->validate([
            'amount_paise' => ['required', 'integer:strict', 'min:1'],
        ]);

        $this->wallet->deposit($account, $data['amount_paise'], $this->idempotencyKey($request));

        return response()->noContent();
    }

    public function transfer(Request $request): Response
    {
        $data = $request->validate([
            'from_account_id' => ['required', 'integer:strict', 'min:1'],
            'to_account_id' => ['required', 'integer:strict', 'min:1', 'different:from_account_id'],
            'amount_paise' => ['required', 'integer:strict', 'min:1'],
        ]);

        $this->wallet->transfer(
            $data['from_account_id'],
            $data['to_account_id'],
            $data['amount_paise'],
            $this->idempotencyKey($request),
        );

        return response()->noContent();
    }

    private function idempotencyKey(Request $request): ?string
    {
        if (! $request->hasHeader('Idempotency-Key')) {
            return null;
        }

        $data = validator(
            ['idempotency_key' => implode(',', $request->headers->all('Idempotency-Key'))],
            ['idempotency_key' => ['required', 'string', 'max:128', 'regex:/\A[A-Za-z0-9._:-]+\z/']],
        )->validate();

        return $data['idempotency_key'];
    }
}
