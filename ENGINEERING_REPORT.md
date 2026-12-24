# Engineering Report - Finance Tracker

**Date:** December 24, 2026
**Scope:** Final engineering & UX audit of the existing application (no redesign, no rebuild).

## 1. What was audited

Backend services:

- `FinancialSnapshotService`, `ForecastService`, `FinancialCopilotService`, `FinancialContextService`, `InsightsService`
- `Money`, `CurrencyService`, `PaydayService`, `PaydayCalendar`, `RecurringSchedule`, `SimulationService`, `DebtService`
- `PostRecurringTransactions` console command, `CopilotController`, `SimulatorController`

Frontend:

- `Dashboard.vue`, `Copilot.vue`, `Forecast.vue`, `Payday.vue`, `Simulator.vue`
- `AppLayout.vue`, shared UI primitives (`button`, `dialog`, `sidebar`), `ConfirmDialog.vue`, `useConfirm`, `useFocusTrap`

Supporting:

- Routes, migrations, seeders, and the PHPUnit suite (`tests/Feature`, `tests/Unit`)
- Git history and the previous design/build documents (now archived, see below)

## 2. Issues discovered and corrections

| # | Issue | Impact | Fix |
|---|-------|--------|-----|
| 1 | `finance:post-recurring` advanced monthly due dates with `addMonth()`, so a bill due Jan 31 was re-scheduled to Mar 3 | A recurring bill could skip February entirely | The command now uses `RecurringSchedule::advance()` (`addMonthNoOverflow`), matching the rest of the app |
| 2 | `RecurringSchedule`/`PaydayCalendar` accepted only mutable `Carbon`, but Eloquent date casts return `CarbonImmutable` | `TypeError` whenever a model date was passed directly (e.g. posting command) | Signatures widened to `CarbonInterface` |
| 3 | Wallet flows and period totals were summed in SQL as `SUM(amount)` (float) before conversion | Float drift on large or many-decimal values | Rows are summed in integer minor units (`Money::toCents`) per currency, then converted |
| 4 | `InsightsService` hardcoded `(₱250 or less)` in a user-facing insight while the display currency is configurable | Wrong symbol for non-PHP users | The threshold is formatted with the user's currency |
| 5 | The What-If Simulator accepted a category cut larger than the category's recorded spending | Scenario could "invent" savings that never existed | Cut is clamped to this month's recorded spending for the chosen category, with a visible assumption note |
| 6 | `Dashboard.vue` never killed its GSAP ring tweens or cleared onboarding `setTimeout`s on unmount | Tweens/timeouts could touch a detached component | Tweens are killed and tracked timeouts cleared in `onBeforeUnmount` |
| 7 | Copilot conversation list previewed the *oldest* message and chat switching remounted the page | Stale previews; page felt like it refreshed on every chat switch | `latestMessage()` relation, pathname-only page key, `preserveState` navigation, optimistic rendering |
| 8 | Native `confirm()` popups, icon-only buttons without labels, sub-44px targets, and a 768px breakpoint gap between the sidebar and bottom nav | Accessibility and HIG consistency issues | Shared HIG alert dialog (`useConfirm`), aria-labels, coarse-pointer touch targets, aligned breakpoints |

## 3. Tests executed and results

Backend:

- `php artisan test --compact` -> **218 passed (986 assertions)**
- `composer lint:check` (Pint) -> pass

Frontend:

- `npm run types:check` -> pass
- `npm run lint:check` (ESLint) -> pass
- `npm run format:check` (Prettier) -> pass
- `npm run build` (Vite) -> pass

New regression coverage added in this audit:

- `tests/Unit/MoneyTest.php`: half-up rounding, float drift (`0.1 + 0.2`), negative amounts, very large values, separators, zero-decimal currencies.
- `tests/Feature/FinanceEdgeCasesTest.php`: empty accounts, missing exchange rates (wallet and transaction), multi-currency conversion, negative balances, large and many-decimal expenses, duplicate recurring posting, month-end recurring overflow, irregular/biweekly/semi-monthly paydays, forecast without history, simulator category clamping, simulator read-only guarantee, payday multiple dates, payday safe-to-spend, user data isolation.

Browser verification was performed in the local development browser: Copilot send/typewriter/scroll-pinning, HIG delete alert, page smoke tests across 15 authenticated pages, and responsive layouts at 320/390/767/768/1024 px.

## 4. Remaining limitations

- Projections (`ForecastService`) are estimates from trailing spending and scheduled items; unrecorded one-time transactions are not included.
- Variable spending uses `trailing 30-day expenses - recurring monthly equivalent`, a heuristic that can under- or over-state discretionary spend in unusual months.
- Multi-currency math depends on user-supplied exchange rates; amounts in unsupported currencies are excluded and reported, never guessed.
- A category cut in the simulator is capped at this month's recorded spending; it does not model behavior changes.
- The AI copilot (when a provider key is configured) is grounded in backend context, but model output quality still varies; offline calculations are the deterministic fallback.
- Dense list-row icon buttons are enlarged to 44px only on coarse pointers; desktop keeps compact targets.
- Smooth scrolling cannot be animation-tested in a hidden automated browser window; behavior was verified manually via scroll positions where possible.

## 5. Production deployment checklist

- [ ] `composer install --no-dev --optimize-autoloader`
- [ ] `npm ci && npm run build`
- [ ] Set `.env` production values (`APP_ENV=production`, `APP_DEBUG=false`, real `APP_URL`, `APP_KEY`)
- [ ] Configure the database and run `php artisan migrate --force`
- [ ] Configure a mail transport and a queue worker (`php artisan queue:work`) if queues are used
- [ ] Schedule `php artisan schedule:work` / cron for `finance:post-recurring` and other scheduled commands
- [ ] Set the AI provider key (or leave it unset for offline calculations only)
- [ ] `php artisan optimize` (config/route/view caches) and `php artisan storage:link`
- [ ] HTTPS termination + secure cookies; confirm `SESSION_SECURE_COOKIE=true` behind TLS
- [ ] Smoke test login, dashboard, copilot, wallets, simulator after deploy
- [ ] Run `php artisan test` in CI against the release commit

## 6. Documentation

The previous design/build notes described an older OKLCH/white design that no longer matches the application. They were moved to `docs/archive/` for history; this report is the current source of truth.
