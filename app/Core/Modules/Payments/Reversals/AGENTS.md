# Payments — возвраты и чарджбэки для разработчиков шлюзов

Money rules for the whole module: `../AGENTS.md`.

> **EN summary:** implement `Contracts\HandlesPaymentReversals` on your driver; return a `Reversals\PaymentReversal` (refund | dispute_opened | dispute_won | dispute_lost, our transaction id, PSP event id, optional partial amount in minor units + currency) from verified webhook data. Core dedupes per (invoice, event id), debits proportionally for refunds, runs the dispute lifecycle, and never double-applies. Polling code calls `payments()->processor()->applyReversal($reversal)`.

## Что есть что

| Тип | Кто инициирует | Что делает ядро | Блокировка покупок |
| --- | --- | --- | --- |
| `refund` | магазин (вы вернули деньги в кабинете PSP) | списывает с баланса ту же **долю** зачисленного по счёту, включая бонусы шлюза и промокода (вернули 30 из 100, зачислено было 110 → спишется 33). Последний возврат забирает весь остаток, копейка округления не теряется. Строка истории `refund`, аудит `payment.invoice.refunded`, пользователю уведомление «Возврат по счёту …». Баланс может уйти в минус | нет, бана тоже нет |
| `dispute_opened` | банк плательщика открыл спор | ставит флаг (строка в `payment_chargebacks`, статус `opened`), уведомляет админов. Деньги списываются сразу только при `lk.dispute_debit_on_open = true` (Настройки → Баланс → «Списывать при открытии спора») | только если списание при открытии ушло в минус |
| `dispute_lost` | спор проигран = окончательный чарджбэк | списывает **остаток** зачисленного по счёту (за вычетом уже сделанных возвратов), если ещё не списывал. Статус `lost`, аудит `payment.dispute_lost`, уведомление админам, опциональный бан (`lk.chargeback_auto_ban`) | только если баланс после списания < 0; снимается пополнением до ≥ 0 или вручную |
| `dispute_won` | спор выигран | если деньги списывались при открытии — возвращает их, снимает блокировку этого спора. Статус `won`. Бан (если был) не снимается автоматически | снимается |

«Оплачено» для возвратов — `ReversalLedger::paidMinor()`: сумма, которую шлюз подтвердил при зачислении (`additional.gateway_paid`, в валюте счёта и её разрядах), иначе база + комиссия счёта (`additional.fee` с момента создания, у старых счетов — текущая комиссия шлюза), округлённая в разрядах валюты, как при оплате. Журнал возвратов хранит два знака: третий знак (KWD) отбрасывается. Код валюты не из трёх букв (остался от старых данных) считается в двух знаках, без `Money`. Ручной возврат — только `RefundService::permits()` (свой счёт только `admin.boss`, чужой — `canAdjustBalanceOf`), его зовёт и админка, и любой другой адаптер. Возврат с `actor` (форма, ассистент) не мельче единицы валюты (0.50 JPY отклоняется), кроме возврата всего остатка.

`payments()->processor()->markChargeback($tx, $reason)` оставлен и равен `dispute_lost` без id события (админская кнопка «Чарджбэк» и старые драйверы).

## Контракт

```php
namespace Flute\Core\Modules\Payments\Contracts;

interface HandlesPaymentReversals
{
    /** $verified — ответ шлюза, построенный из ЭТОГО запроса; подпись уже проверена. */
    public function parseReversal(FluteRequest $request, ResponseInterface $verified): ?PaymentReversal;
}
```

`Flute\Core\Modules\Payments\Reversals\PaymentReversal` (неизменяемый объект, конструктор проверяет поля):

| Поле | Тип | Смысл |
| --- | --- | --- |
| `type` | `Enums\PaymentReversalType` | `Refund`, `DisputeOpened`, `DisputeWon`, `DisputeLost` |
| `transactionId` | string | **наш** `PaymentInvoice.transactionId` (то, что вы передали PSP как order id / metadata при оплате), не id платежа PSP |
| `gatewayEventId` | string, 1..191 | id события у PSP (`re_…`, `du_…`, id уведомления). Ключ идемпотентности вместе со счётом |
| `amountMinor` | ?int | сумма возврата в единицах 10^-`places` **валюты счёта** (без `places` — ×100). `null` = вернуть всё, что осталось. Для споров игнорируется |
| `currency` | ?string | ISO-код `amountMinor`. Если у счёта есть валюта и коды не совпали — событие отклоняется |
| `reason` | string | причина для аудита/админки (до 255 символов) |
| `places` | ?int | знаков в `amountMinor`: `null` = ×100; `Money::places($currency)` передаёт `Money::minor` как есть, с третьим знаком KWD. Сумма мельче единицы валюты (0.50 JPY) отклоняется |
| `cumulative` | bool | `amountMinor` — накопленный итог всех возвратов по счёту, а не этот возврат. Ядро само применит только разницу (под блокировкой счёта); итог не больше уже возвращённого — дубль. Требует `amountMinor` |
| `raw` | array | исходный payload для вашего кода. Ядро его **не логирует и не хранит**; само уведомление шлюза попадает только в журнал уведомлений — замаскированным (`Payments/AGENTS.md` §4a) |

## Как ядро вызывает драйвер

1. PSP шлёт уведомление на тот же `POST /api/lk/handle/{adapter}`, что и об оплате (без CSRF).
2. Ядро находит шлюз, строит Omnipay-ответ (`acceptNotification()` / `completePurchase()` / `notification()`) — **подпись проверяется здесь, в конструкторе ответа вашего драйвера**, ровно как для оплаты. Невалидная подпись → исключение → 4xx, ничего не применяется.
3. Если драйвер с `getAdapter() === {adapter}` реализует `HandlesPaymentReversals`, ядро вызывает `parseReversal()`. Не `null` → событие применяется (`applyReversal`, счёт обязан принадлежать этому же адаптеру), ветка оплаты пропускается, PSP получает `200 OK`. `null` → это обычное уведомление об оплате, всё как раньше.
4. PSP без вебхуков: опрашивайте API по крону (`TaskScheduler`, см. `app/Core/AGENTS.md`) и вызывайте `payments()->processor()->applyReversal($reversal)` — повторные вызовы с тем же `gatewayEventId` безопасны.

Правила проверки: берите тип, суммы и id **только из проверенных данных** (`$verified->getData()` или payload, чью подпись вы проверили сами через `hash_equals`). Если PSP подписывает уведомления о возвратах иначе, чем об оплатах, проверяйте в ответе `acceptNotification()` оба формата. Никогда не принимайте `transactionId` из непроверенного тела.

## Идемпотентность и суммы

- Одно и то же событие (`счёт + gatewayEventId`) применяется один раз: повтор возвращает `false`, вебхук получает `200`. Уникальный индекс `payment_reversals(invoice_id, event_id)` — последняя защита.
- Частичные возвраты суммируются; сумма всех возвратов не может превысить оплаченную (`PaymentException`, вебхук ответит ошибкой — не отправляйте такое повторно).
- Возврат после проигранного спора отклоняется (деньги уже забраны). Спор после частичного возврата забирает только остаток.
- Валюта: сравнивается с валютой счёта; у счёта без валюты сумма считается в валюте сайта.
- Всё списание идёт через `WalletLedger::apply()` под блокировкой строки счёта и пользователя в одной транзакции.
- Возврат сам владеет своей транзакцией: `applyReversal()` для возврата внутри чужой открытой транзакции бросает `LogicException` (уведомление пользователю уходит только после настоящего COMMIT). Не оборачивайте вызов в `db()->begin()`.

## События для модулей

Модуль, выдавший товар или начисливший награду, узнаёт о возврате и споре из событий ядра (`Flute\Core\Modules\Payments\Events`). Источник не важен: драйвер шлюза, старый `HandlesPaymentReversals`, опрос, админские «Возврат» и «Чарджбэк» — все идут через `RefundService` / `ChargebackService`.

| Событие | Имя (и имя в outbox) | Когда | Поля |
| --- | --- | --- | --- |
| `PaymentRefundedEvent` | `payment.refunded` | применён возврат, полный или частичный | `invoice`, `user`, `balanceDebited` (снято с баланса этим возвратом, единицы баланса; 0, если снимать было нечего), `full` (счёт возвращён полностью), `reversalId` |
| `PaymentDisputeOpenedEvent` | `payment.dispute_opened` | банк открыл спор | `invoice`, `user`, `reversalId` |
| `PaymentDisputeResolvedEvent` | `payment.dispute_resolved` | спор выигран или проигран (в т.ч. админский «Чарджбэк») | `invoice`, `user`, `won`, `reversalId` |

- `reversalId` = `payment_reversals.id`. Остальное читается по нему и по счёту: сумма в валюте шлюза — `PaymentReversalRecord::$gatewayAmountMinor` в единицах 10^-`$gatewayAmountPlaces` (null = ×100, старые строки; показ — `ReversalLedger::shown()`), причина — `$reason`, шлюз и id платежа у шлюза — `$invoice->gateway`, `$invoice->externalId`.
- Событие диспатчится после COMMIT; строка outbox пишется в той же транзакции, что и списание, и доставит событие ещё раз, если процесс упал между коммитом и диспатчем. **Слушатель обязан быть идемпотентным по `reversalId`.**
- Одно событие на одну применённую строку `payment_reversals`: повтор уведомления (`false` из `applyReversal`) ничего не диспатчит, откат (превышение суммы, чужой шлюз) — тоже.
- Исключение слушателя логируется и не откатывает возврат.
- Те же три имени уходят исходящими вебхуками (`Webhooks\WebhookEvents`).

## Пример (иллюстрация, не готовый драйвер)

```php
final class ExampleDriver extends AbstractOmnipayDriver implements HandlesPaymentReversals
{
    public ?string $adapter = 'Example';

    public function parseReversal(FluteRequest $request, ResponseInterface $verified): ?PaymentReversal
    {
        $e = $verified->getData();              // уже проверенный payload

        // Example: {"event":"refund.succeeded","object":{"id":"2d8…","payment_id":"…",
        //   "amount":{"value":"30.00","currency":"RUB"},"metadata":{"order_id":"<наш tx>"}}}
        if (($e['event'] ?? '') === 'refund.succeeded') {
            $o = $e['object'];
            return new PaymentReversal(
                PaymentReversalType::Refund,
                (string) $o['metadata']['order_id'],
                (string) $o['id'],
                WalletLedger::minor((string) $o['amount']['value']),   // строка → копейки, без float
                (string) $o['amount']['currency'],
                'Example refund',
            );
        }

        // Stripe: charge.refunded — в объекте charge список refunds; событие = evt_…
        if (($e['type'] ?? '') === 'charge.refunded') {
            $charge = $e['data']['object'];
            $refund = $charge['refunds']['data'][0];          // самый свежий возврат
            return new PaymentReversal(
                PaymentReversalType::Refund,
                (string) $charge['metadata']['order_id'],
                (string) $refund['id'],                        // re_… — стабилен между повторами
                (int) $refund['amount'],                       // Stripe уже шлёт minor units
                strtoupper((string) $refund['currency']),
            );
        }

        // Stripe: charge.dispute.created / charge.dispute.closed (status won|lost)
        if (in_array($e['type'] ?? '', ['charge.dispute.created', 'charge.dispute.closed'], true)) {
            $d = $e['data']['object'];
            $type = match (true) {
                $e['type'] === 'charge.dispute.created' => PaymentReversalType::DisputeOpened,
                $d['status'] === 'won' => PaymentReversalType::DisputeWon,
                default => PaymentReversalType::DisputeLost,
            };
            return new PaymentReversal(
                $type,
                (string) $d['metadata']['order_id'],           // положите order_id в metadata платежа
                (string) $d['id'] . ':' . $type->value,        // du_… + стадия: разные стадии — разные события
                reason: (string) ($d['reason'] ?? ''),
            );
        }

        return null;                                           // это уведомление об оплате
    }
}
```

Регистрация как у любого драйвера: `app(PaymentDriverFactory::class)->register('Example', ExampleDriver::class)` в `boot()` модуля. Id события для стадий спора делайте разным (`du_…:dispute_opened`, `du_…:dispute_lost`), иначе вторая стадия будет принята за повтор первой.

## Как проверить локально

- События: `tests/Integration/Core/PaymentReversalEventsIntegrationTest.php` (одно на возврат, после коммита, outbox, откат, падающий слушатель, пары спора, старый драйвер, восстановление из outbox).
- Тест-драйвер: `tests/Integration/Core/Fixtures/FakeReversalDriver.php` (адаптер `PHPUnitFake`, событие берёт из полей `event`, `event_id`, `amount_minor`). Интеграционные тесты: `tests/Integration/Core/PaymentReversalIntegrationTest.php` — частичные возвраты, превышение, дубль события, спор opened→won / opened→lost, вебхук через драйвер.
- Живой вебхук на dev-стенде с тестовым режимом вашего PSP: оплатите счёт, сделайте возврат в песочнице PSP и перешлите уведомление на свой стенд (CLI шлюза с пересылкой на `http://127.0.0.1:8088/api/payments/<id>/webhook` либо адрес уведомлений в тестовом магазине PSP). Или руками, если драйвер в тестовом режиме принимает неподписанный payload:

```bash
curl -X POST http://127.0.0.1:8088/api/lk/handle/Example \
  -H 'Content-Type: application/json' \
  -d '{"event":"refund.succeeded","object":{"id":"rf_test_1","amount":{"value":"30.00","currency":"RUB"},"metadata":{"order_id":"<transactionId счёта>"}}}'
# повторите тот же запрос — баланс не изменится, ответ 200
```

- Без драйвера: `payments()->processor()->applyReversal(new PaymentReversal(PaymentReversalType::Refund, '<tx>', 'manual-1', 3000))` из `php flute`-скрипта, или админские кнопки ниже.

## Что видят пользователь и админ

- Пользователь: в «Финансы → История баланса» строка «Возврат по счёту …» или «Чарджбэк по счёту …» с минусом; уведомление о возврате; при долге после чарджбэка — отказ в покупках с текстом «пополните баланс до нуля», после погашения — уведомление «Покупки снова доступны».
- Админ: в списке счетов бейдж «Частично возвращён / Возвращён / Спор / Чарджбэк / Спор выигран», действия «Возврат» (сумма, по умолчанию весь остаток; одна отправка формы = одно событие) и «Чарджбэк»; страница `/admin/payment/chargebacks` со статусом спора и блокировки, кнопкой «Разблокировать»; уведомление в админ-колокольчике на каждый спор/чарджбэк; записи аудита `payment.invoice.refunded`, `payment.dispute_*`.

