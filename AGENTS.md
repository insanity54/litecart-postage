# AGENTS.md

Guidance for coding agents working in this repository.

## Project overview

This repo contains a LiteCart 2.x shipping module (`sm_usps_first_class`) that offers USPS First-Class Mail only after a shipping address is entered and when the order is eligible by weight and dimensions. USPS ended First-Class Package Service in 2023, so this module offers **letters and flats** only: size determines the category (letter vs flat limits), then weight must qualify for that category. Built-in product weight (`weight` + `weight_class`) is converted to ounces, and built-in dimensions (`dim_x/y/z` + `dim_class`) are converted to inches. Each category has a configurable envelope (outer length/height/thickness in inches plus empty weight in oz, all number inputs; defaults are the USPS maxima). An item is eligible when it fits inside its category's envelope, the envelope itself is within USPS limits (letters: 11.5 x 6.125 x 0.25 in, 3.5 oz; flats: 15 x 12 x 0.75 in, 13 oz), and item weight + envelope weight is under the category limit.

## Key files

- `includes/modules/shipping/sm_usps_first_class.inc.php` — the shipping module (main logic).
- `vmods/usps-first-class-admin-warning.xml` — vMod that warns admins about products missing built-in weight or dimensions.
- `vmods/usps-first-class-admin-range-field.xml` — vMod that adds `range(min,max,step)` support for slider settings.
- `vmods/usps-first-class-envelope-tester.xml` — vMod that adds envelope presets and a live eligibility tester to the module settings page.
- `tests/` — small standalone PHP tests for the weight/dimension eligibility logic (no LiteCart runtime required).
- `.github/workflows/nightly.yml` — nightly CI to validate the module.

## Conventions

- Follow LiteCart 2.x module conventions:
  - Shipping modules live in `includes/modules/shipping/` and are named `sm_*.inc.php`.
  - Class name must match filename.
  - Implement `__construct()`, `options($items, $subtotal, $tax, $currency_code, $customer)`, `settings()`, and `install()/uninstall()`.
- Keep the module self-contained and defensive: if weight or dimension data is missing/invalid, do **not** offer the shipping option.
- Do not offer the option until a shipping address is present, and respect the `allow_flats` toggle.
- Postage is ounce-based (not flat): first ounce + per-additional-ounce (fractions round up to the next ounce), plus optional handling fee.
- Use `language::translate()` for user-facing strings.
- Refer to flats as “Large Envelope (flats)” (USPS terminology), not “Flat envelope”, in user-facing text and docs. Internal setting keys/method names use `flat` for compatibility and do not need renaming.
- Avoid hard-coding store-specific assumptions; make behavior configurable via module settings.
- Husky hooks (installed by `npm install`): pre-commit auto-bumps the semver version (module `$version` + `package.json`; `BUMP=major|minor` overrides, `HUSKY_SKIP_VERSION_BUMP=1` opts out — the hook skips if a bump is already staged). Pre-push creates a GitHub release zip via `gh` (`scripts/create-release.sh`). Do not bump versions by hand unless overriding.

## Local checks

- Syntax check: `php -l includes/modules/shipping/sm_usps_first_class.inc.php`
- Run tests: `php tests/run.php`
- Smoke test: `php tests/smoke.php`

## Notes for changes

- Do not add secrets or credentials.
- Keep README succinct and accurate.
- If you change eligibility logic, update tests to match.
