# litecart-postage

LiteCart 2.x shipping module that offers **USPS First-Class Mail** at checkout when an order is eligible by weight and dimensions.

## Behavior

- Adds a shipping option named **USPS First-Class Mail Flat** (USPS ended First-Class Package Service in 2023, so there are no parcels).
- Only appears after the customer has entered a shipping address (country + city/postcode/address), and only when **Allow Flats** is enabled.
- Uses LiteCart’s built-in product **Weight + Weight Class** and **Dimensions (x/y/z) + Length Class** on every cart item, converted to ounces/inches.
- Eligible only when **product weight + Weight Margin < 13 oz** (equivalently, total weight < `13 oz − Weight Margin`). Missing/invalid/unconvertible weight or dimensions hides the option.
- Strict size enforcement per item: **each item side + Size Margin** must be <= 15 in (longest), 12 in (next), and 0.75 in (shortest). Items that are rigid or not uniformly thick cannot be detected automatically; the admin note in the module settings explains this.
- Postage is calculated by billed whole ounces (fractions round up): `first_oz_cost + (additional_oz * additional_oz_cost) + handling_fee`.
- Option description shows total weight/effective limit plus a configurable disclaimer.

## Install

1. Copy `includes/modules/shipping/sm_usps_first_class.inc.php` to:
   `public_html/includes/modules/shipping/`
2. (Recommended) Copy `vmods/usps-first-class-admin-warning.xml` to `public_html/vmods/`.
   - Warns on product edit when built-in weight or dimensions are missing.
3. (Optional) Copy `vmods/usps-first-class-admin-range-field.xml` to `public_html/vmods/`.
   - Enables sliders (`range()` support) for the margin settings in module settings.
4. (Optional) Copy `assets/forever-stamp.jpg` to `public_html/images/forever-stamp.jpg` (default icon).
5. In Admin: **Modules > Shipping Modules** > install/enable **USPS First Class Mail**.

## Settings

- **Size Margin (in)** (slider, default `0.25`): inches reserved for envelope/box, tape, and label. Added to each item's dimensions before checking the USPS flat limits (15 in long, 12 in high, 3/4 in thick).
- **Weight Margin (oz)** (slider, default `1`): ounces reserved for packaging weight (envelope, tape, label). Added to the order's product weight before checking the USPS 13 oz hard limit, so the default effective cutoff is 12 oz.
- **Allow Flats**: enable/disable First-Class flats entirely.
- **First Ounce Cost**: default `0.82`.
- **Additional Ounce Cost**: per additional oz/fraction, default `0.29`.
- **Handling Fee**: added once to calculated postage.
- **Disclaimer**: shown under the option (default: “By selecting this option, you acknowledge that First-Class Mail does not include tracking.”). Blank to hide.
- **Icon**: image path (default `images/forever-stamp.jpg`).
- **Geo Zone / Tax Class / Priority / Status**: standard LiteCart shipping module options.

The module settings page also shows an admin-only note with the USPS First-Class flat rules (size, no rigid items, uniform thickness).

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
