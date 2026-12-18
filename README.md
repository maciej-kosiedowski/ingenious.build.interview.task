# Invoices module

An invoice module for a Laravel modular monolith. It creates invoices, shows them as JSON or PDF, and sends
them to the customer through the Notifications module. The original task is in [docs/TASK.md](docs/TASK.md).

## Key decisions

### Invoice ID is a UUIDv7

- **Fast sorting and search.** The first 48 bits are a millisecond timestamp, so new IDs are almost
  sequential. B-tree indexes stay compact, and sorting by ID equals sorting by creation time.
- **Unique without coordination.** The ID is generated in the application (`InvoiceRepository::nextIdentity()`)
  before the insert. No database round trip, no collisions between servers.
- **Safe as an external identifier.** It can go into URLs, emails, webhooks and other systems. It does not
  reveal how many invoices exist, unlike an auto-increment ID.

Trade-off: the ID reveals when the invoice was created. That is acceptable for invoices, because the
creation date is printed on them anyway.

### Customer data is a snapshot

The invoice stores the customer name and email as they were when the invoice was created. It also stores an
optional `customer_id` reference to the customer record.

An invoice is a legal document. It must not change when the customer later changes their name or email. The
reference keeps the link for reporting and for looking up the current customer.

### Product lines

Product lines are a separate table, keyed by `(invoice_id, position)`.

- `position` keeps the order the client sent. Positions are consecutive, starting at 1.
- `product_name` allows letters, digits, punctuation and spaces in any script. Control characters,
  emoji and other symbols are rejected. Names are normalized to Unicode NFC.
- `quantity` and `unit_price` are unsigned big integers, from 1 to `PHP_INT_MAX`.
- The line total and invoice total are calculated, never stored.

### Money

- Money uses [`moneyphp/money`](https://github.com/moneyphp/money), the most popular PHP money library.
- Amounts are integers in minor units (cents). There are no floats anywhere.
- Totals use arbitrary precision (bcmath). `PHP_INT_MAX × PHP_INT_MAX` is exact.
- The API returns amounts as strings, because JSON numbers lose precision above 2^53 in most clients.
- The currency and the display format come from the app locale (`APP_LOCALE=en_US` gives USD and `$1,234.56`).
- ICU formatting goes through a float, which keeps only 15 significant digits. Above that the formatter builds the string from the exact
  decimal value, with the locale's symbols and grouping.

### Status is a state machine

```
draft ──send──▶ sending ──delivered webhook──▶ sent-to-client
```

`InvoiceStatusMachine` holds the allowed transitions. The `Invoice` aggregate asks it before every change.
Any other transition throws `InvalidInvoiceStatusTransition` (HTTP 409). An invoice without product lines
cannot be sent (HTTP 422).

### Reliable sending: transactional outbox

Sending must not lose or duplicate notifications, even when the queue or the notification provider fails.

1. `POST /send` changes the status to `sending` and writes an outbox row **in the same transaction**.
2. After the commit, a queued job relays pending outbox rows to the Notifications module.
   The scheduler also runs the relay every minute, so a lost job only delays delivery.
3. The outbox row ID is the notification reference. The delivery webhook carries it back, and the invoice
   module maps it to the invoice and marks it `sent-to-client`.

| Failure | What happens | Recovery |
|---|---|---|
| Queue is down when sending | Request still succeeds (202). Row stays `pending`. | Scheduled relay picks it up within a minute. |
| Two relays run at once | Rows are claimed one at a time, with compare-and-set and a 5-minute lease. | The second relay skips claimed rows. |
| Relay crashes after claiming | The lease expires. | The row is claimed again (at-least-once delivery). |
| Provider or invoice load throws | Attempt is counted. Retry with backoff 1, 2, 4, 8 minutes. | After 5 attempts the row is `failed`. `php artisan invoices:notifications:retry-failed` requeues it. |
| Invoice deleted or not `sending` | Nothing to send. | Row is marked `failed` or `dispatched`, no email. |
| Webhook arrives twice | Second call is a no-op. | Idempotent: `sent-to-client` stays. |
| Webhook has an unknown reference | Ignored. | The Notifications module answers 204 either way. |
| Two requests change one invoice | Optimistic lock on `version`. | The loser gets 409 and can retry. |

Delivery is at least once. A crash between the provider call and `markDispatched`, or a single send slower
than the 5-minute lease, can send one email twice. Exactly-once needs an idempotency key on the provider
side, which the mock provider does not have.

The repository also publishes every domain event in process after the commit, for listeners inside the
module. Other modules never listen to Invoices domain events; they would get an `Api` event.

### Module boundaries

```
src/Modules/
  Invoices/
    Domain/          Invoice aggregate, value objects, state machine, events, repository port
    Application/     Use cases (CreateInvoice, GetInvoice, SendInvoice, MarkInvoiceAsSentToClient,
                     RelayInvoiceNotifications), ports, read models, access policy port
    Infrastructure/  Database repository and outbox, queue job, console commands, PDF renderer,
                     money formatter, Notifications adapter, service provider
    Presentation/    Routes, invokable controllers, form requests, resources, responses
  Notifications/     Mock provider from the task (unchanged)
  Shared/            RFC 9457 problem details
```

- Domain and Application do not know Laravel. PHPStan forbids framework helpers and facades there.
- Only Infrastructure talks to another module, and only through that module's `Api` namespace
  (`NotificationFacadeInterface`, `WebhookDeliveredEvent`).
- Deptrac checks both rules in CI and after every edit by an AI agent:
  `deptrac.modules.yaml` (between modules, and which Invoices layer may cross) and `deptrac.layers.yaml`
  (inside a module). Any library outside the allowed list is forbidden in Domain and Application by default.
- A new module plugs in the same way: its own layers, its own service provider, and an `Api` namespace
  for the others.

### Authorization intent

Every use case receives an `Actor` and calls `InvoiceAccessPolicy::authorize()` before it reads or changes
data. The current adapter `AllowAllInvoiceAccessPolicy` allows everything, because the task has no users.
A real policy (for example, "only the owner's accounting team") replaces one binding in the service provider.
Denied access returns 403.

Until real authentication exists, the routes are rate limited per IP (120 requests per minute, then 429).
This limits abuse of the public send endpoint as an email relay.

## Design patterns

| Pattern | Where | Why |
|---|---|---|
| Aggregate root | `Invoice` | One consistency boundary for status, lines and totals. |
| Value object | `InvoiceId`, `CustomerName`, `Quantity`, `UnitPrice`, ... | Invalid values cannot exist. |
| State machine | `InvoiceStatusMachine` | One place for allowed status changes. |
| Repository + data mapper | `DatabaseInvoiceRepository` | Domain stays free of persistence. No Eloquent. |
| Optimistic locking | `version` column | Safe concurrent updates without long locks. |
| Domain events | `InvoiceSendRequested`, `InvoiceSentToClient` | Side effects follow state changes. |
| Transactional outbox | `invoice_notification_outbox` | No lost or phantom emails. |
| Ports and adapters | `InvoiceNotifier`, `MoneyFormatter`, `InvoiceDocumentRenderer`, ... | Swap infrastructure without touching use cases. |
| Command / query handlers | `Application/*` | One class per use case. |
| Anti-corruption layer | `NotificationsModuleInvoiceNotifier`, `WebhookDeliveredListener` | Notifications concepts stay out of the Invoices domain. |

## API

Base path `/api`. Errors use RFC 9457 `application/problem+json`. Try every request in
[`http/invoices.http`](http/invoices.http) (PhpStorm HTTP client).

| Method | Path | Result |
|---|---|---|
| `POST` | `/invoices` | 201, `Location` header, full invoice JSON |
| `GET` | `/invoices/{id}` | 200, JSON (`Accept: application/json`) or PDF (`Accept: application/pdf`) |
| `POST` | `/invoices/{id}/send` | 202, `Location` header, `{id, status, updated_at, links}` |

Each endpoint has its own controller, form request, response and resource.

Create request:

```json
{
  "customer_name": "Acme Corporation",
  "customer_email": "billing@acme.example",
  "customer_id": "0193f1c4-8a2e-7c3d-9b4a-2f6e8d1c0a5b",
  "product_lines": [
    { "product_name": "Consulting, hour", "quantity": 12, "unit_price": 15000 }
  ]
}
```

- `customer_id` is optional. `product_lines` is required but may be empty (at most 100 lines).
- `quantity` and `unit_price` must be JSON integers from 1 to `PHP_INT_MAX`. `"5"`, `5.0` and `true` are rejected.
- `status` is not accepted: new invoices are always `draft`.

Invoice response (shortened):

```json
{
  "data": {
    "id": "019b3a6e-5f10-7d2a-8c41-6e2b9f0d7a13",
    "status": "draft",
    "customer": {
      "id": "0193f1c4-8a2e-7c3d-9b4a-2f6e8d1c0a5b",
      "name": "Acme Corporation",
      "email": "billing@acme.example"
    },
    "currency": "USD",
    "product_lines": [
      {
        "position": 1,
        "product_name": "Consulting, hour",
        "quantity": 12,
        "unit_price": { "amount": "15000", "currency": "USD", "formatted": "$150.00" },
        "total_unit_price": { "amount": "180000", "currency": "USD", "formatted": "$1,800.00" }
      }
    ],
    "total_price": { "amount": "180000", "currency": "USD", "formatted": "$1,800.00" },
    "created_at": "2026-12-18T12:00:00.000+00:00",
    "updated_at": "2026-12-18T12:00:00.000+00:00",
    "links": {
      "self": "http://localhost/api/invoices/019b3a6e-…",
      "send": "http://localhost/api/invoices/019b3a6e-…/send"
    }
  }
}
```

The PDF response has `Content-Type: application/pdf`, `Content-Disposition: inline; filename=...`,
`Cache-Control: private, no-store` and `X-Content-Type-Options: nosniff`. Dompdf runs with remote
resources, PHP and JavaScript disabled.

## Run it

```bash
./start.sh
```

It starts the app, a queue worker and the scheduler, so the full send workflow runs. The API listens on
`http://localhost` (bound to 127.0.0.1).

Or without Docker (PHP 8.5 with `bcmath`, `intl`, `pdo_sqlite`):

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan serve
```

Without Docker, run the send workflow with `QUEUE_CONNECTION=sync`, or start `php artisan queue:work` and
`php artisan schedule:work`. You can also relay by hand: `php artisan invoices:notifications:relay`.

## Quality

```bash
composer check   # rector --dry-run, pint --test, phpstan (level 9), deptrac, phpunit
```

- Unit tests cover value objects, the state machine, the aggregate and every use case with in-memory fakes.
  Data providers test the limits: `PHP_INT_MAX`, 255-character names, 100 lines, multibyte text.
- Feature tests cover every endpoint, the validation cases, the 403, 404, 409, 422 and 429 responses, the
  PDF headers and the full create → send → relay → webhook flow. They also cover provider failures, retries,
  a queue outage while sending and the scheduler entry.
- Integration tests cover the database repository, optimistic locking (the 409 on concurrent updates),
  event publishing and the outbox claim.
- CI (GitHub Actions) runs the same checks plus `composer audit` and a gitleaks scan of the full history.
- Pre-commit hooks scan staged changes for secrets: `pre-commit install`.
- AI agent rules are in [AGENTS.md](AGENTS.md). Claude Code hooks run Pint and Deptrac after each edit
  and block `git commit` until all checks pass.

## Process summary

1. **Audit.** I read the starter project first. I upgraded it to PHP 8.5 and Laravel 13, removed unused
   dependencies and fixed setup issues (sample `APP_KEY` in `.env.example`, Redis port open on all
   interfaces, `start.sh` needing `vendor/` before the build).
2. **Model.** I started from the invoice rules and wrote the domain without the framework: value objects,
   the aggregate and the state machine.
3. **Workflow.** The hardest part is sending. A direct call from the HTTP request would lose emails when the
   queue fails and could mark invoices `sending` with no email sent. The outbox fixes both, at the cost of
   one table, a relay job and a scheduled command.
4. **Edges.** I tested the PHP limits and found that ICU formatting loses cents above 15 significant digits. I added an
   exact path for large amounts.
5. **Guard rails.** PHPStan level 9, Deptrac, Rector, Pint and gitleaks run in CI and in agent hooks, so the
   architecture stays as designed.

Trade-offs:

- PDF uses content negotiation on the view endpoint instead of a fourth endpoint. This keeps the three
  endpoints from the task.
- No Eloquent. The data mapper is more code, but the domain does not depend on the ORM.
- The outbox gives at-least-once delivery, not exactly-once (see the failure table).

AI usage: I used Claude Code as a pair programmer. It helped with the audit of the starter project, a design
review of the outbox and module boundaries, the test cases for limits and failures, and the quality tooling.
I made the design decisions, reviewed every change and ran all checks locally.
