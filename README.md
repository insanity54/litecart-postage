# litecart-postage

LiteCart 2.x shipping module that offers **USPS First-Class Mail** at checkout when an order is eligible by weight and dimensions.

## Behavior

- Adds a shipping option for **USPS First-Class Mail Letters** and **Flats** (not to be confused with First-Class Package Service, discontinued in 2023 — there are no parcels).
- Only appears after the customer has entered a shipping address (country + city/postcode/address), and only if the matching category (**Allow Letters** / **Allow Flats**) is enabled.
- Uses LiteCart’s built-in product **Weight + Weight Class** and **Dimensions (x/y/z) + Length Class** on every cart item, converted to ounces/inches.
- You configure the actual envelopes you mail in: a **letter envelope** and a **large envelope (flats)** (outer dimensions + empty weight). An item is eligible when it fits inside its category's envelope, the envelope itself is within USPS limits, and **product weight + envelope weight** is under the category limit (3.5 oz letters, 13 oz flats). Defaults are the USPS maxima, so an unconfigured module accepts anything physically mailable. Missing/invalid/unconvertible weight or dimensions hides the option.
- Size rules: letters mail in the letter envelope (rectangular, ≤ 11½ × 6⅛ × ¼ in, ≤ 3.5 oz); items that only fit the large envelope (flats) (rectangular, flexible, uniformly thick, ≤ 15 × 12 × ¾ in, ≤ 13 oz) mail as flats. Rigid, lumpy, square, or vertical letters still mail as letters but pay a nonmachinable surcharge (currently $0.49); flats that are rigid, nonrectangular, not uniformly thick, or larger than the large envelope (flats) maxima are charged package prices instead. Rigidity/uniformity can't be detected automatically; the admin note in the module settings explains this.
- Postage is calculated by billed whole ounces (fractions round up): `first_oz_cost + (additional_oz * additional_oz_cost) + handling_fee`.
- Option description shows total weight/effective limit plus a configurable disclaimer.

## Install

1. Copy `includes/modules/shipping/sm_usps_first_class.inc.php` to:
   `public_html/includes/modules/shipping/`
2. (Recommended) Copy `vmods/usps-first-class-admin-warning.xml` to `public_html/vmods/`.
   - Warns on product edit when built-in weight or dimensions are missing.
3. (Recommended) Copy `vmods/usps-first-class-envelope-tester.xml` to `public_html/vmods/`.
   - Adds envelope presets and a live eligibility tester to the module settings page.
4. (Optional) Copy `vmods/usps-first-class-admin-range-field.xml` to `public_html/vmods/`.
   - Adds `range()` form-field support in case you use slider-style fields.
5. (Optional) Copy `assets/forever-stamp.jpg` to `public_html/images/forever-stamp.jpg` (default icon).
6. In Admin: **Modules > Shipping Modules** > install/enable **USPS First Class Mail**.

> Upgrading from older margin-based settings? Enter your real envelope dimensions/weights instead — older saved margin values still work as fallbacks (envelope = USPS limit − margin), but new installs default to the USPS maxima.

## Settings

- **Letter Envelope Length / Height / Thickness (in)** (numbers, defaults `11.5` / `6.125` / `0.25` — the USPS letter maxima): outer dimensions of your letter envelope; thickness is the thickest contents it can hold. Items must fit inside, and the envelope must stay within USPS letter limits to mail as a letter.
- **Letter Envelope Weight (oz)** (number, default `0.5`): empty weight of your letter envelope. Added to product weight before checking the USPS 3.5 oz letter limit (default effective cutoff 3 oz).
- **Large Envelope (flats) Length / Height / Thickness (in)** (numbers, defaults `15` / `12` / `0.75` — the USPS large envelope (flats) maxima): same idea for your large envelope (flats).
- **Large Envelope (flats) Weight (oz)** (number, default `1`): empty weight of your large envelope (flats) (default effective cutoff 12 oz of the 13 oz limit).

> Envelope values are validated against the USPS maxima when saving (with the envelope-tester vMod): dimensions larger than the maxima, or an envelope weight meeting/exceeding the category limit, are rejected with an error and not saved.
- **Allow Letters**: enable/disable First-Class letters (rectangular, up to 11½ × 6⅛ × ¼ in, 3.5 oz).
- **Allow Flats**: enable/disable First-Class flats (rectangular, flexible, uniformly thick; exceed a letter limit, up to 15 × 12 × ¾ in, 13 oz).
- **First Ounce Cost**: default `0.82`.
- **Additional Ounce Cost**: per additional oz/fraction, default `0.29`.
- **Handling Fee**: added once to calculated postage.
- **Disclaimer**: shown under the option (default: “By selecting this option, you acknowledge that First-Class Mail does not include tracking.”). Blank to hide.
- **Icon**: image path (default `images/forever-stamp.jpg`).
- **Geo Zone / Tax Class / Priority / Status**: standard LiteCart shipping module options.

The module settings page also shows an admin-only note with the USPS First-Class letter/flat rules (per-category size/weight limits, rectangular and flexibility requirements, the letter nonmachinable surcharge, and when flats are charged package prices). With the envelope-tester vMod installed, the settings page additionally offers one-click envelope presets (#10, 6×9 mailer, 9×12 and 10×13 large envelopes (flats)) and a live tester that shows how a sample item would mail with your current settings.

## Product setup

Set built-in **Weight + Weight Class** and **Dimensions + Length Class** on every shippable product. Products missing either will trigger an admin warning (if the vMod is installed) and will make the shipping option unavailable when in cart.

## Development / tests

```sh
php -l includes/modules/shipping/sm_usps_first_class.inc.php
php tests/run.php
```

### Release automation (Husky)

After `npm install` (installs Husky hooks from `.husky/`):

- **Pre-commit** always bumps the semver version (patch by default) in the module's `$version` and `package.json`, staging the bump into the same commit. Use `BUMP=minor git commit ...` or `BUMP=major git commit ...` for a bigger bump; `HUSKY_SKIP_VERSION_BUMP=1 git commit ...` skips bumping entirely.
- **Pre-push** creates a GitHub release for the new version: it pushes the commit to a temporary tag ref (so the release tag can target it; the branch itself is untouched), builds `litecart-postage-vX.Y.Z.zip` from the install files (module, `vmods/`, `assets/`, README), runs `gh release create vX.Y.Z` with generated notes, then deletes the temporary ref. Requires an authenticated GitHub CLI (`gh auth login`); if `gh` is missing or unauthenticated it warns and skips without blocking the push. Re-pushing an existing version is a no-op.

## Notes

![CI](https://github.com/insanity54/litecart-postage/actions/workflows/nightly.yml/badge.svg)

- Developed by Chris Grimmett — <https://github.com/insanity54/litecart-postage>.
- Confirm current USPS First-Class rules/rates for your use case; defaults are configurable.
