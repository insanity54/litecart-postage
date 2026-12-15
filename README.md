# litecart-postage

LiteCart 2.x shipping module that offers **USPS First-Class Mail** at checkout when an order is eligible by weight and dimensions.

## Behavior

- Adds a shipping option for **USPS First-Class Mail Letters** and **Flats** (not to be confused with First-Class Package Service, discontinued in 2023 — there are no parcels).
- Only appears after the customer has entered a shipping address (country + city/postcode/address), and only if the matching category (**Allow Letters** / **Allow Flats**) is enabled.
- Uses LiteCart’s built-in product **Weight + Weight Class** and **Dimensions (x/y/z) + Length Class** on every cart item, converted to ounces/inches.
- Size determines the category, then weight must qualify for it (**product weight + the category's packaging weight margin** must be under its limit: 3.5 oz for letters, 13 oz for flats). Missing/invalid/unconvertible weight or dimensions hides the option.
- Size rules (each category adds its own size margin to each side for its check): letters fit within 11½ × 6⅛ × ¼ in (after the letter size margin); flats exceed at least one letter limit but fit within 15 × 12 × ¾ in (after the flats size margin). Rigid, lumpy, or oversize pieces are packages, not First-Class Mail — rigidity/uniformity can't be detected automatically; the admin note in the module settings explains this.
- Postage is calculated by billed whole ounces (fractions round up): `first_oz_cost + (additional_oz * additional_oz_cost) + handling_fee`.
- Option description shows total weight/effective limit plus a configurable disclaimer.

## Install

1. Copy `includes/modules/shipping/sm_usps_first_class.inc.php` to:
   `public_html/includes/modules/shipping/`
2. (Recommended) Copy `vmods/usps-first-class-admin-warning.xml` to `public_html/vmods/`.
   - Warns on product edit when built-in weight or dimensions are missing.
3. (Optional) Copy `vmods/usps-first-class-admin-range-field.xml` to `public_html/vmods/`.
   - Adds `range()` form-field support in case you use slider-style fields.
4. (Optional) Copy `assets/forever-stamp.jpg` to `public_html/images/forever-stamp.jpg` (default icon).
5. In Admin: **Modules > Shipping Modules** > install/enable **USPS First Class Mail**.

## Settings

- **Letter Packaging Weight Margin (oz)** (number, default `0.5`): ounces reserved for letter packaging weight. Added to the order's product weight before checking the USPS 3.5 oz letter limit (default effective cutoff 3 oz).
- **Letter Size Margin (in)** (number, default `0`): inches reserved for letter packaging size. Added to each item's dimensions before checking the letter limits (11½ × 6⅛ × ¼ in). Note: a letter must stay within ¼″ thick after this margin, so use a small margin for letter mailers.
- **Flats Packaging Weight Margin (oz)** (number, default `1`): ounces reserved for flats packaging weight. Added to the order's product weight before checking the USPS 13 oz flat limit (default effective cutoff 12 oz).
- **Flats Size Margin (in)** (number, default `0.25`): inches reserved for flats packaging size. Added to each item's dimensions before checking the flat limits (15 × 12 × ¾ in).
- **Allow Letters**: enable/disable First-Class letters (up to 11½ × 6⅛ × ¼ in, 3.5 oz).
- **Allow Flats**: enable/disable First-Class flats (exceed a letter limit, up to 15 × 12 × ¾ in, 13 oz).
- **First Ounce Cost**: default `0.82`.
- **Additional Ounce Cost**: per additional oz/fraction, default `0.29`.
- **Handling Fee**: added once to calculated postage.
- **Disclaimer**: shown under the option (default: “By selecting this option, you acknowledge that First-Class Mail does not include tracking.”). Blank to hide.
- **Icon**: image path (default `images/forever-stamp.jpg`).
- **Geo Zone / Tax Class / Priority / Status**: standard LiteCart shipping module options.

The module settings page also shows an admin-only note with the USPS First-Class letter/flat rules (size limits per category, no rigid items, uniform thickness).

## Product setup

Set built-in **Weight + Weight Class** and **Dimensions + Length Class** on every shippable product. Products missing either will trigger an admin warning (if the vMod is installed) and will make the shipping option unavailable when in cart.

## Development / tests

```sh
php -l includes/modules/shipping/sm_usps_first_class.inc.php
php tests/run.php
```

## Notes

- Developed by Chris Grimmett — <https://github.com/insanity54/litecart-postage>.
- Confirm current USPS First-Class rules/rates for your use case; defaults are configurable.
