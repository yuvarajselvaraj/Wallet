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

    private function createAccount(): int
    {
        return $this->postJson('/api/v1/accounts')->assertCreated()
            ->assertJsonPath('balance_paise', 0)->json('id');
    }
}
