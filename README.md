# litecart-postage

LiteCart 2.x shipping module that offers **USPS First Class Mail** at checkout when an order is eligible by weight.

## Behavior

- Adds a shipping option named **USPS First Class Mail** (shown as “USPS First Class Mail Letter” or “USPS First Class Parcel” based on total weight).
- Only appears after the customer has entered a shipping address (country + city/postcode/address).
- Uses LiteCart’s built-in product **Weight** + **Weight Class** for each cart item, converted to ounces (oz).
- Eligible only when total weight is **> 0 oz** and **< Max Weight (oz)** (default 13 oz, hard-capped at 13 oz).
- Mail-class toggles:
  - **Allow Letters**: total weight <= 3.5 oz
  - **Allow Parcels**: total weight > 3.5 oz (and under max)
- If any cart item is missing/invalid weight (or weight can’t be converted), the option is **not** offered.
- Postage is calculated by billed whole ounces (fractions round up): `first_oz_cost + (additional_oz * additional_oz_cost) + handling_fee`.
- Option description shows total weight (and “For orders under N oz…” when parcels are enabled) plus a configurable disclaimer.

## Install

1. Copy `includes/modules/shipping/sm_usps_first_class.inc.php` to:
   `public_html/includes/modules/shipping/`
2. (Optional, recommended) Copy `vmods/usps-first-class-admin-warning.xml` to:
   `public_html/vmods/`
   - Warns on product edit when a product is missing built-in weight.
3. (Optional) Copy `vmods/usps-first-class-admin-range-field.xml` to:
   `public_html/vmods/`
   - Enables a slider for the Max Weight setting (`range()` support in module settings).
4. (Optional) Copy `assets/forever-stamp.jpg` to `public_html/images/forever-stamp.jpg` (default icon).
5. In Admin: **Modules > Shipping Modules** > install/enable **USPS First Class Mail**.

## Settings

- **Max Weight (oz)**: eligibility cutoff (default `13`, slider). Set below 13 to leave a buffer for packaging material (box/envelope, tape, label). Hard limit 13 oz.
- **Allow Letters / Allow Parcels**: enable/disable by weight class.
- **First Ounce Cost**: default `0.82`.
- **Additional Ounce Cost**: per additional oz/fraction, default `0.29`.
- **Handling Fee**: added once to calculated postage.
- **Disclaimer**: shown under the option (default: “By selecting this option, you acknowledge that First-Class Mail does not include tracking.”). Blank to hide.
- **Icon**: image path (default `images/forever-stamp.jpg`).
- **Geo Zone / Tax Class / Priority / Status**: standard LiteCart shipping module options.

## Product setup

Set a built-in **Weight** and **Weight Class** on every shippable product (e.g. oz/lb). Products missing weight will trigger the admin warning (if vMod installed) and will make the shipping option unavailable when in cart.

## Development / tests

```sh
php -l includes/modules/shipping/sm_usps_first_class.inc.php
php tests/run.php
```

## Notes

- Uses LiteCart’s built-in product weight (not a custom attribute).
- Confirm current USPS First-Class rules/rates for your use case; defaults are configurable.
