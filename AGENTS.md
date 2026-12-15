# AGENTS.md

Guidance for coding agents working in this repository.

## Project overview

This repo contains a LiteCart 2.x shipping module (`sm_usps_first_class`) that offers USPS First Class Mail only when an order's total weight is under a configurable limit (default 13 oz). Weight is read from LiteCart's built-in product weight (`weight` + `weight_class`) and converted to ounces.

## Key files

- `includes/modules/shipping/sm_usps_first_class.inc.php` — the shipping module (main logic).
- `vmods/usps-first-class-admin-warning.xml` — vMod that warns admins about products missing the built-in weight.
- `tests/` — small standalone PHP tests for the weight/eligibility logic (no LiteCart runtime required).
- `.github/workflows/nightly.yml` — nightly CI to validate the module.

## Conventions

- Follow LiteCart 2.x module conventions:
  - Shipping modules live in `includes/modules/shipping/` and are named `sm_*.inc.php`.
  - Class name must match filename.
  - Implement `__construct()`, `options($items, $subtotal, $tax, $currency_code, $customer)`, `settings()`, and `install()/uninstall()`.
- Keep the module self-contained and defensive: if weight data is missing/invalid, do **not** offer the shipping option.
- Postage is ounce-based (not flat): first ounce + per-additional-ounce (fractions round up to the next ounce), plus optional handling fee.
- Use `language::translate()` for user-facing strings.
- Avoid hard-coding store-specific assumptions; make behavior configurable via module settings.

## Local checks

- Syntax check: `php -l includes/modules/shipping/sm_usps_first_class.inc.php`
- Run tests: `php tests/run.php`

## Notes for changes

- Do not add secrets or credentials.
- Keep README succinct and accurate.
- If you change eligibility logic, update tests to match.
