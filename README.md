# litecart-postage

LiteCart shipping module that offers **USPS First Class Mail** at checkout only when the order is eligible by weight.

## What it does

- Adds a shipping option: `USPS First Class Mail` (letter/parcel label based on weight).
- Shows the option only after the customer has entered a shipping address.
- Calculates total order weight from LiteCart's built-in product weight (`weight` + `weight_class`), converted to ounces.
- Shows the option only when total weight is > 0 and < the configured max (default **13 oz**, hard-capped at 13 oz).
- Optional toggles for **Letters** (<= 3.5 oz) and **Parcels** (> 3.5 oz).
- If any cart item is missing/invalid weight, the option is hidden (so ineligible/misconfigured orders don't slip through).
- Postage is ounce-based: first ounce/fraction + each additional ounce/fraction, plus optional handling fee.

## Requirements

- LiteCart 2.x (shipping module API: `sm_*`).

## Install

1. Copy the module into your LiteCart install:
   - `includes/modules/shipping/sm_usps_first_class.inc.php` -> `public_html/includes/modules/shipping/`
2. (Optional but recommended) Copy the vMod for admin warnings:
   - `vmods/usps-first-class-admin-warning.xml` -> `public_html/vmods/`
3. In LiteCart admin, go to **Modules > Shipping Modules** and install/enable **USPS First Class Mail**.
4. Configure the module settings:
   - **Max Weight (oz)**: eligibility cutoff (default `13`, slider). Set below 13 to provide a safe buffer for packaging material (box/envelope, tape, label); hard limit 13 oz.
- **Disclaimer**: configurable notice shown under the option (default: First-Class Mail does not include tracking).
   - **Allow Letters / Allow Parcels**: enable/disable by mail class (letters <= 3.5 oz, parcels > 3.5 oz).
   - **First Ounce Cost**: cost for the first ounce/fraction (default `0.82`).
   - **Additional Ounce Cost**: cost for each additional ounce/fraction (default `0.29`).
   - **Handling Fee / Geo Zone / Tax Class / Priority / Icon** as needed.

## Product setup

For every shippable product, set the built-in **Weight** (and weight class) on the product so it can be converted to ounces.

When the admin-warning vMod is installed, the catalog admin page shows a warning banner for products missing a weight:

> Item <name> is missing a weight attribute. Please add a weight attribute to facilitate postage eligibility checks.

## Development / tests

Run the lightweight logic tests (no LiteCart install required):

```sh
php tests/run.php
```

## Notes

- This module uses a product **attribute** (not the built-in product weight field) for eligibility, as requested. The attribute name/code is configurable in settings.
- "First Class Mail" eligibility is based on the configured ounce limit; confirm current USPS rules/rates for your use case.
