# Payments/Services — purchase for the balance (`Purchase`), money arithmetic (`Minor`)

Money rules of the whole area: `../AGENTS.md` (wallet writes — §3a there).

The one way to sell something for the balance, for core and modules alike; the module writes only what to deliver.

```php
$result = Purchase::run(
    $buyer,
    $price,                     // float, balance units, > 0
    'example',                     // source: the module id
    'order-' . $order->id,      // reference: unique within the source = the idempotency key
    static function () use ($order): void {   // inside the transaction, after the debit
        $order->status = 'paid';
        $order->saveOrFail();
    },
    BalanceHistoryMeta::make()->itemId($order->itemId)->itemName($order->title),
    __('example.history.order', [':id' => $order->id]),
);   // PurchaseResult: purchaseId, amount, ledgerId, replayed, refunded, delivered

Purchase::refund('example', 'order-' . $order->id);   // everything not returned yet, once

Purchase::refund(                                   // a part, with the goods taken back in the same transaction
    'example',
    'order-' . $order->id,
    amount: 40.0,
    refundKey: 'line-' . $line->id,                 // a repeat of this key returns replayed = true
    within: static function (float $returned) use ($line): void {
        $line->refunded = true;
        $line->saveOrFail();
    },
);   // PurchaseResult: refunded (all of it is back), refundedAmount (returned so far), delivered (what $within returned)
```

- One transaction it owns: buyer row lock → key lookup (a plain read: a locking read of a key that is not there yet locks the gap of the index, and buyers with different keys then end each other's insert as deadlock 1213; the unique index is the backstop — a duplicate insert is answered as a repeat) → `ChargebackService::assertCanSpend` → `WalletLedger::entry` (`purchase` ledger row, `reference` in its meta) → `balance_purchases` row → `$deliver()` → outbox `purchase.completed` → commit → `WalletLedger::announce` + `Events\PurchaseCompletedEvent` (`user`, `amount`, `source`, `reference`, `purchaseId`, `ledgerId`; relayed again from the outbox — dedupe by `purchaseId`).
- A throw from `$deliver` rolls the debit back and frees the key; the throwable reaches the caller. `$deliver` only writes to the database — notifications, HTTP and `GrantService` come after `run()` returns.
- The key is the unique `(source, reference)` index of `balance_purchases` (`PurchaseRecord`; `source` ≤ 64, `reference` ≤ 191 characters). A repeat — retry, double click, two processes at once — charges nothing, skips `$deliver`, fires nothing and returns the first purchase with `replayed = true`, even after a refund or under a later purchase block. The same key with another buyer is a `LogicException`. The buyer's row lock is taken first, so the second of two concurrent calls reads what the first committed.
- «One per user» goods whose key cannot be stable (a revoked item may be bought again): a per-attempt reference and the ownership check inside `$deliver`, which throws when the buyer already owns it — `Core\Services\CosmeticShopService::purchase`.
- Refusals: `BalanceNotEnoughException` (`getNeededSum()`), `WalletException` (open chargeback, user-facing text), `InvalidArgumentException` (price ≤ 0 or below one minor unit, empty / oversized key). A free item is not a purchase — deliver it without `Purchase`.
- `run()` and `refund()` throw `LogicException` inside another transaction: their events must follow a durable commit.
- `run()` and `refund()` work at READ COMMITTED: a delivery that writes a row other buyers write too waits for it and goes on (no 1020 «record has changed», no gap locks), so a caller needs no retry of its own for these two; deliveries that lock two shared rows in different orders still deadlock each other — keep one order. A server with `binlog_format=STATEMENT` refuses every write at this level (error 1665): the binary log must be `ROW` or `MIXED` (the defaults). Covered by `PurchaseIntegrationTest::test_buyers_whose_delivery_writes_one_shared_row_all_buy` (8 processes).
- Lock order everywhere: the buyer's row, then the purchase row. `refund()` locks the purchase row it has already found — never a missing key.
- `refund()` returns what is left of the purchase, or `amount:` of it (`refund` ledger row, same `source`). Under the buyer and purchase row locks: returned so far is `balance_purchases.refunded_amount`; more than is left → `PaymentException`, nothing left → `replayed = true` and nothing fires; `refunded_at` is set when the last of it goes back. `within:` runs inside the transaction after the credit (database writes only; a throw undoes the refund). Outbox `purchase.refunded`, then after the commit the balance announcement and `Events\PurchaseRefundedEvent` (`amount` = this refund, `ledgerId` = its ledger row, `full` = nothing is left; relayed again from the outbox — dedupe by `ledgerId`, one purchase can be refunded several times). A partial refund is made repeatable with `refundKey:` (the caller's id of this refund, unique within the purchase, kept in the refund ledger row's `refund_key`): a repeat of the key returns `replayed = true` and moves nothing; without the key the caller makes its repeat harmless (a flag on its own row, written in `within:`). An unknown key is a `PaymentException`. Both purchase events are outgoing webhooks (`Webhooks\WebhookEvents`).
- Never return purchase money around `refund()` (`WalletLedger::apply(TYPE_REFUND)` by hand): the purchase row stays unrefunded, a later `refund()` pays twice and no event is sent.
- MariaDB with `innodb_snapshot_isolation` (the default since 11.6) refuses a locking read of a row changed after the transaction's first plain read (error 1020). `run()` itself reads plainly only after the buyer's lock; inside `$deliver` lock first, read after.
- Tests: `tests/Integration/Core/PurchaseIntegrationTest` (worker `Fixtures/purchase-race-worker.php`: one key twice at once, two keys with money for one, eight buyers with different keys and no deadlock, two partial refunds that together exceed the price).

## Amounts and arithmetic (`Minor`)

Money is computed as integers or carried as a `Gateway\Money` — never as a float. `Services/Minor` is the one place a number becomes minor units and the one place anything is rounded (half away from zero on the decimal digits, the same result as SQL `ROUND()` on a `DECIMAL`; pinned against the database by `MoneyColumnsMigrationIntegrationTest`).

| Need | Call |
| --- | --- |
| amount → minor units | `Minor::of($amount)` (`WalletLedger::minor()` is the same function); a database value goes in as the string it came back as; `Minor::of($amount, Money::places($code))` for a gateway currency |
| minor units → what a float contract or a column takes | `Minor::major($minor)`, `Minor::decimal($minor)` |
| percent (fee, bonus, promo, transfer fee) | `Minor::percent($minor, $percent)` |
| currency → balance units | `Minor::convert($minor, $rate)` — only in `InvoiceCreator`, which also stores the rate (`payment_invoices.exchange_rate`) |
| proportional part (refund) | `Minor::share($total, $part, $whole)` |
| fee-inclusive amount, sent and verified | `GatewayPaymentDataBuilder::withFee()` — `gatewayMoney()` at checkout and `AmountVerifier` share it |

- Columns: amounts `decimal(10,2)`, rates `decimal(18,8)`, percents `decimal(5,2)`. Entity properties and the wallet API (`WalletLedger::apply`, `user()->topup()`, `Purchase::run`, `setInvoiceAsPaid(?float)`, event fields like `PaymentRefundedEvent::$balanceDebited`) stay `float` as a shape only: the value is converted with `Minor::of()` on entry and produced with `Minor::major()` on exit, and nothing is added, multiplied or compared in between.
- `PaymentCreditor::credit` never converts: it credits the stored `invoice.amount` plus bonuses and writes the total to `payment_invoices.credited_amount`. Refunds and chargebacks read that column (`ReversalLedger::creditedMinor`); an invoice paid before the column existed falls back to its topup ledger row. The refund ceiling is `ReversalLedger::paidMinor`: the invoice amount plus the gateway fee — what the gateway charged.
- Promo bonus: one calculation, `Enums\PromoType::bonusOf($promo, $amount)`, on one base — `invoice.amount`, before the gateway bonus. `PaymentCreditor::credit` is the source of truth; the preview (`Wire/ValidatePromoAction`) asks `PaymentAmountResolver::invoiceAmount()` for the same base. Pinned by `PaymentWireSurfaceTest::test_percentage_promo_preview_is_taken_from_the_invoice_amount_like_the_credit`.
- Admin forms never clamp a number into a column: `Admin/Packages/Payment/Support/MoneyInput::amount|percent|rate` returns null for anything the column cannot hold and the handler answers `validationErrors()` (gateway fee / bonus / minimum, currency minimum / rate / markup, promo value / minimum; a percentage promo above 100 is refused at save). Tests: `MoneyInputTest`, `AdminMoneyRangeIntegrationTest`, `GatewayAdminSettingsIntegrationTest`.
- `InvoiceCreator` refuses an amount that converts to nothing or to more than `99 999 999.99` balance units.
- Three decimals (KWD, BHD …): the invoice amount is two decimals like every amount column, the gateway amount and its fee are exact to the third. The refund ledger counts in the invoice currency's own minor unit (`ReversalLedger::places`: 0 for JPY, 3 for KWD, 2 for a non-ISO code): `payment_reversals.gateway_amount_minor` with `gateway_amount_places` (null on rows written before it was kept = ×100), read through `ReversalLedger::refundedMinor($id, $places)` / `folded()` / `shown()`, never summed raw. A refund finer than the currency (0.50 JPY) is refused; a full refund of 10.805 KWD is exact.
- `tests/Unit/CoreModules/Payments/MoneyArithmeticGuardTest` fails the build on `… * 100)`, `$…minor / 100`, `(float)` on a stored amount, and a float column in a money entity. Tests: `MinorTest`, `AmountVerifierMinorUnitsTest` (unit), `tests/Integration/Core/MoneyPrecisionIntegrationTest`.
- Known leftovers: invoices created before the money migration have no `exchange_rate` snapshot and no `credited_amount` (their credit is found by the topup ledger row); `reversal-preview.js` still previews with float — display only, the invoice, the credit and the refund are computed on the server.
