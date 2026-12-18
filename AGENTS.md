# AGENTS.md

Rules for AI agents and people working in this repository. Config files are the source of truth:
`composer.json`, `phpunit.xml`, `pint.json`, `phpstan.neon.dist`, `rector.php`, `deptrac.*.yaml`.

## Role and method

- Work as a senior backend engineer. Quality, testability and architecture come before speed.
- Test first: red, green, refactor. No production code without a test.
- Code, docs and commit messages are in English.

## Stack

- PHP 8.5, Laravel 13, PHPUnit 12 on SQLite in memory.
- Quality: Pint (`per` preset), PHPStan level 9 with Larastan and strict rules, Rector (PHP 8.5 sets),
  Deptrac (module boundaries and layers), gitleaks (secrets).

## Architecture

Modular monolith with Domain-Driven Design and ports and adapters. Laravel is an implementation detail.

```
src/Modules/<Module>/
  Domain/          Entities, value objects, domain events, domain exceptions, repository ports. Pure PHP.
  Application/     Use cases (command/query + handler), ports for side effects, read models (views).
  Infrastructure/  Adapters: persistence, queue, PDF, other modules, service provider (composition root).
  Presentation/    HTTP: routes, invokable controllers, form requests, resources, responses.
  Api/             The module's public contract for other modules: facades, DTOs, events.
src/Modules/Shared/  Code shared by all modules. It knows no module.
```

Dependency rules (Deptrac enforces them, `composer deptrac`):

- Domain depends only on PHP and value libraries (`moneyphp/money`, `ramsey/uuid`).
- Application depends on Domain, its module's Api and PSR contracts (clock, logger). No framework.
- Presentation depends on Application and Domain. Never on Infrastructure.
- Infrastructure may depend on everything. It is the only layer that talks to other modules.
- A module uses another module only through that module's `Api` namespace.
- Never add entries to the Deptrac baselines. They hold legacy violations and may only shrink.

## Coding rules

- Every PHP file starts with `declare(strict_types=1);`. Classes are `final`; use `readonly` where possible.
- SOLID. Small classes with one reason to change. Depend on interfaces (ports), not implementations.
- No Laravel magic in Domain and Application: no facades, no global helpers (`app()`, `config()`, `now()`,
  `request()`, `event()`, `dispatch()`), no Eloquent, no `Collection`. PHPStan blocks them.
- Inject dependencies through the constructor. Bind ports to adapters in the module's service provider.
- Persistence uses the query builder through repositories (data mapper). No Eloquent models in the domain.
- DTOs are plain PHP `final readonly` classes. No arrays across layers, no `spatie/laravel-data`.
- Value objects validate themselves in named constructors. Invalid state must not be representable.
- Money is `Money\Money` in minor units. Amounts leave the API as strings. Never use `float` for money.
- Time comes from `Psr\Clock\ClockInterface`. Never call `new DateTimeImmutable()` for "now" in Domain or Application.
- HTTP: one invokable controller per endpoint, one `FormRequest`, one response class, one resource.
  Errors are RFC 9457 `application/problem+json`.
- Use modern PHP: property hooks, asymmetric visibility, `#[\Override]`, `#[\NoDiscard]`, enums, `match`,
  the pipe operator, `clone()` with properties.
- No inline comments. Explain "why" in docblocks or in the README.

## Testing

- Unit tests (`tests/Unit`) do not touch the database, network or files. Use in-memory fakes for ports.
- Feature tests (`tests/Feature`) go through HTTP. Integration tests (`tests/Integration`) cover adapters.
- PHPUnit attributes only: `#[Test]`, `#[DataProvider]`, `#[CoversClass]`. Name data provider cases.
- Do not change existing tests to make them pass. Fix the code.
- Test limits: `PHP_INT_MAX`, empty input, maximum lengths, multibyte strings.

## Commands

```
composer check      # rector --dry-run, pint --test, phpstan, deptrac, phpunit. Run before every commit.
composer lint       # Pint, fix mode
composer stan       # PHPStan
composer deptrac    # Deptrac, modules and layers
composer test       # PHPUnit
```

Claude Code hooks (`.claude/settings.json`) run Pint and Deptrac after each edit and the full gate before
`git commit`. The gate blocks the commit when any check fails.

## Git

- Conventional commits with a Jira key, title only: `feat(FFF-101): add invoice sending`.
- Types: `feat`, `fix`, `refactor`, `test`, `docs`, `chore`, `ci`, `perf`.
- No commit body, no `Co-Authored-By` or other trailers.
- Fill every section of `.github/pull_request_template.md`.

## Security

- The repository is public. Never commit secrets, `.env` files or real customer data.
- Install the pre-commit hooks: `pre-commit install`. CI runs gitleaks on the full history.
- Do not weaken security settings (for example Dompdf remote access, CSRF, validation) to make a test pass.
