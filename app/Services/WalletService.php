<?php

namespace App\Services;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class WalletService
{
    /** @return array{id: int, balance_paise: int} */
    public function createAccount(): array
    {
        $id = DB::table('accounts')->insertGetId(['balance_paise' => 0]);

        return ['id' => $id, 'balance_paise' => 0];
    }

    public function balance(int|string $accountId): int
    {
        $balance = $this->account($accountId)->value('balance_paise');

        if ($balance === null) {
            throw new AccountNotFound('Account not found.');
        }

        return $balance;
    }

    public function deposit(int|string $accountId, int $amountPaise, ?string $idempotencyKey = null): void
    {
        $this->ensurePositiveAmount($amountPaise);
        $normalizedAccountId = ltrim((string) $accountId, '0');

        $this->moveMoney(
            $idempotencyKey,
            ['deposit', $normalizedAccountId, $amountPaise],
            fn () => $this->credit($this->account($accountId), $amountPaise),
        );
    }

    public function transfer(int $sourceId, int $destinationId, int $amountPaise, ?string $idempotencyKey = null): void
    {
        $this->ensurePositiveAmount($amountPaise);

        if ($sourceId === $destinationId) {
            throw new InvalidArgumentException('Source and destination accounts must differ.');
        }

        $this->moveMoney($idempotencyKey, ['transfer', $sourceId, $destinationId, $amountPaise], function () use ($sourceId, $destinationId, $amountPaise): void {
            $source = $this->account($sourceId);

            $debited = (clone $source)->where('balance_paise', '>=', $amountPaise)
                ->decrement('balance_paise', $amountPaise);

            if ($debited === 0) {
                if (! $source->exists()) {
                    throw new AccountNotFound('Source account not found.');
                }

                throw new WalletConflict('Insufficient funds.');
            }

            $this->credit($this->account($destinationId), $amountPaise);
        });
    }

    /** @param list<int|string> $request */
    private function moveMoney(?string $idempotencyKey, array $request, Closure $operation): void
    {
        DB::transaction(function () use ($idempotencyKey, $request, $operation): void {
            if ($idempotencyKey !== null) {
                $keyHash = hash('sha256', $idempotencyKey);
                $requestHash = hash('sha256', json_encode($request, JSON_THROW_ON_ERROR));

                $inserted = DB::table('wallet_idempotency_keys')->insertOrIgnore([
                    'key_hash' => $keyHash,
                    'request_hash' => $requestHash,
                ]);

                if ($inserted === 0) {
                    $previousRequestHash = DB::table('wallet_idempotency_keys')
                        ->where('key_hash', $keyHash)
                        ->value('request_hash');

                    if ($previousRequestHash !== $requestHash) {
                        throw new WalletConflict('Idempotency key was already used for a different request.');
                    }

                    return;
                }
            }

            $operation();
        }, attempts: 3);
    }

    private function account(int|string $accountId): Builder
    {
        return DB::table('accounts')->where('id', $accountId);
    }

    private function credit(Builder $account, int $amountPaise): void
    {
        $credited = (clone $account)->where('balance_paise', '<=', PHP_INT_MAX - $amountPaise)
            ->increment('balance_paise', $amountPaise);

        if ($credited === 0) {
            if (! $account->exists()) {
                throw new AccountNotFound('Account not found.');
            }

            throw new WalletConflict('Balance would exceed the supported limit.');
        }
    }

    private function ensurePositiveAmount(int $amountPaise): void
    {
        if ($amountPaise < 1) {
            throw new InvalidArgumentException('Amount must be positive.');
        }
    }
}
