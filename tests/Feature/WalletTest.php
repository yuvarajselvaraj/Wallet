<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class WalletTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_transfer_moves_paise_between_accounts(): void
    {
        $source = $this->createAccount();
        $destination = $this->createAccount();
        $this->postJson("/api/v1/accounts/{$source}/deposits", ['amount_paise' => 1000])
            ->assertNoContent();

        $this->postJson('/api/v1/transfers', [
            'from_account_id' => $source,
            'to_account_id' => $destination,
            'amount_paise' => 350,
        ])->assertNoContent();

        $this->getJson("/api/v1/accounts/{$source}/balance")
            ->assertOk()->assertExactJson(['balance_paise' => 650]);
        $this->getJson("/api/v1/accounts/{$destination}/balance")
            ->assertOk()->assertExactJson(['balance_paise' => 350]);
    }

    public function test_transfer_returns_409_when_funds_are_insufficient(): void
    {
        $source = $this->createAccount();
        $destination = $this->createAccount();
        $this->postJson("/api/v1/accounts/{$source}/deposits", ['amount_paise' => 100])
            ->assertNoContent();

        $this->postJson('/api/v1/transfers', [
            'from_account_id' => $source,
            'to_account_id' => $destination,
            'amount_paise' => 101,
        ])->assertConflict()->assertJsonPath('message', 'Insufficient funds.');

        $this->getJson("/api/v1/accounts/{$source}/balance")
            ->assertOk()->assertExactJson(['balance_paise' => 100]);
        $this->getJson("/api/v1/accounts/{$destination}/balance")
            ->assertOk()->assertExactJson(['balance_paise' => 0]);
    }

    public function test_transfer_rolls_back_the_debit_when_the_destination_is_missing(): void
    {
        $source = $this->createAccount();
        $this->postJson("/api/v1/accounts/{$source}/deposits", ['amount_paise' => 100])
            ->assertNoContent();

        $this->postJson('/api/v1/transfers', [
            'from_account_id' => $source,
            'to_account_id' => $source + 1,
            'amount_paise' => 100,
        ])->assertNotFound();

        $this->getJson("/api/v1/accounts/{$source}/balance")
            ->assertOk()->assertExactJson(['balance_paise' => 100]);
    }

    public function test_retrying_a_deposit_only_credits_the_account_once(): void
    {
        $account = $this->createAccount();
        $url = "/api/v1/accounts/{$account}/deposits";
        $headers = ['Idempotency-Key' => 'deposit-1'];

        $this->postJson($url, ['amount_paise' => 100], $headers)->assertNoContent();
        $this->postJson($url, ['amount_paise' => 100], $headers)->assertNoContent();
        $this->postJson($url, ['amount_paise' => 150], $headers)
            ->assertConflict()
            ->assertJsonPath('message', 'Idempotency key was already used for a different request.');

        $this->getJson("/api/v1/accounts/{$account}/balance")
            ->assertOk()->assertExactJson(['balance_paise' => 100]);
    }

    public function test_retrying_a_transfer_only_moves_money_once(): void
    {
        $source = $this->createAccount();
        $destination = $this->createAccount();
        $this->postJson("/api/v1/accounts/{$source}/deposits", ['amount_paise' => 100])
            ->assertNoContent();
        $transfer = [
            'from_account_id' => $source,
            'to_account_id' => $destination,
            'amount_paise' => 100,
        ];
        $headers = ['Idempotency-Key' => 'transfer-1'];

        $this->postJson('/api/v1/transfers', $transfer, $headers)->assertNoContent();
        $this->postJson('/api/v1/transfers', $transfer, $headers)->assertNoContent();
        $this->postJson("/api/v1/accounts/{$source}/deposits", ['amount_paise' => 100], $headers)
            ->assertConflict();

        $this->getJson("/api/v1/accounts/{$source}/balance")
            ->assertOk()->assertExactJson(['balance_paise' => 0]);
        $this->getJson("/api/v1/accounts/{$destination}/balance")
            ->assertOk()->assertExactJson(['balance_paise' => 100]);
    }

    public function test_failed_transfer_can_be_retried_with_the_same_key(): void
    {
        $source = $this->createAccount();
        $destination = $this->createAccount();
        $transfer = [
            'from_account_id' => $source,
            'to_account_id' => $destination,
            'amount_paise' => 100,
        ];
        $headers = ['Idempotency-Key' => 'transfer-2'];

        $this->postJson('/api/v1/transfers', $transfer, $headers)->assertConflict();
        $this->postJson("/api/v1/accounts/{$source}/deposits", ['amount_paise' => 100])
            ->assertNoContent();
        $this->postJson('/api/v1/transfers', $transfer, $headers)->assertNoContent();

        $this->getJson("/api/v1/accounts/{$source}/balance")
            ->assertOk()->assertExactJson(['balance_paise' => 0]);
        $this->getJson("/api/v1/accounts/{$destination}/balance")
            ->assertOk()->assertExactJson(['balance_paise' => 100]);
    }

    public function test_invalid_idempotency_key_is_rejected_before_money_moves(): void
    {
        $account = $this->createAccount();

        $this->postJson("/api/v1/accounts/{$account}/deposits", ['amount_paise' => 100], [
            'Idempotency-Key' => 'not a valid key',
        ])->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');

        $this->getJson("/api/v1/accounts/{$account}/balance")
            ->assertOk()->assertExactJson(['balance_paise' => 0]);
    }

    private function createAccount(): int
    {
        return $this->postJson('/api/v1/accounts')->assertCreated()
            ->assertJsonPath('balance_paise', 0)->json('id');
    }
}
