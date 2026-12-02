# Wallet service

A small Laravel JSON API for wallets with balances in integer paise. SQLite stores accounts and balances across server restarts.

## Run locally

You need 64-bit PHP 8.4+, the PDO SQLite extension, and Composer. From the repository root, copy the environment template if `.env` is missing.

PowerShell

```powershell
Copy-Item .env.example .env
```

macOS or Linux

```sh
cp .env.example .env
```

Then run `composer wallet`. It installs dependencies, creates the SQLite file if needed, runs migrations, and starts the API on `http://127.0.0.1:8000`. Press Ctrl+C to stop it.

Run the tests with `composer test`.

## API

Use `Content-Type: application/json` for requests with a body. Send amounts and account IDs in JSON bodies as integers.

| Method and path | JSON body | Success |
| --- | --- | --- |
| `POST /api/v1/accounts` | None | `201` with `{"id":1,"balance_paise":0}` |
| `POST /api/v1/accounts/1/deposits` | `{"amount_paise":1000}` | `204` |
| `POST /api/v1/transfers` | `{"from_account_id":1,"to_account_id":2,"amount_paise":350}` | `204` |
| `GET /api/v1/accounts/1/balance` | None | `200` with `{"balance_paise":650}` after the example deposit and transfer |

Create two accounts before trying the example transfer and use the IDs returned by the API. Invalid input, including a nonpositive amount or a transfer to the same account, returns `422`. Missing accounts return `404`. Insufficient funds and credits that would exceed the signed 64-bit balance limit return `409`.

The debit checks the available balance in the same SQL statement that subtracts the amount. The debit and credit share a database transaction, so a failed credit rolls back the debit.

## Retrying writes

Send an optional `Idempotency-Key` header on a deposit or transfer. Use a new key for each intended money movement. Keys are case-sensitive and accept up to 128 letters, digits, dots, underscores, colons, or hyphens.

Retry with the same key, account IDs, and amount. A successful retry returns `204` again without moving money. Reusing a successful key for a different request, including across the two endpoints, returns `409`. Failed requests leave the key available for a later retry. Successful keys persist in SQLite.

## What I would change next

I would add a test that races concurrent transfers against the same balance and checks that the total is conserved.
