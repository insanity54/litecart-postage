<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../includes/modules/shipping/sm_usps_first_class.inc.php';

// eligibility
assert_true(sm_usps_first_class::is_eligible_total(1, 13) === true, '1 oz eligible under 13');
assert_true(sm_usps_first_class::is_eligible_total(12.99, 13) === true, '12.99 oz eligible under 13');
assert_true(sm_usps_first_class::is_eligible_total(13, 13) === false, '13 oz not eligible at limit');
assert_true(sm_usps_first_class::is_eligible_total(13.1, 13) === false, 'over limit not eligible');
assert_true(sm_usps_first_class::is_eligible_total(0, 13) === false, 'zero not eligible');
assert_true(sm_usps_first_class::is_eligible_total(5, 0) === false, 'invalid max not eligible');

// postage calculation (82c first oz, 29c each additional oz/fraction)
assert_same_float(0.82, sm_usps_first_class::calculate_postage_cost(1.0, 0.82, 0.29), '1 oz costs first oz');
assert_same_float(0.82, sm_usps_first_class::calculate_postage_cost(0.5, 0.82, 0.29), 'fraction of first oz bills as 1 oz');
assert_same_float(1.11, sm_usps_first_class::calculate_postage_cost(1.1, 0.82, 0.29), '1.1 oz bills as 2 oz');
assert_same_float(1.11, sm_usps_first_class::calculate_postage_cost(2.0, 0.82, 0.29), '2 oz costs first + 1 additional');
assert_same_float(1.40, sm_usps_first_class::calculate_postage_cost(3.0, 0.82, 0.29), '3 oz costs first + 2 additional');
assert_true(sm_usps_first_class::calculate_postage_cost(0, 0.82, 0.29) === null, 'zero weight has no postage');

$module = new sm_usps_first_class();
$module->settings = [
  'status' => '1',
  'max_weight_oz' => '13',
  'first_oz_cost' => '0.82',
  'additional_oz_cost' => '0.29',
  'handling_fee' => '0.10',
  'allow_letters' => '1',
  'allow_parcels' => '1',
  'tax_class_id' => '',
  'icon' => '',
  'geo_zone_id' => '',
  'disclaimer' => 'By selecting this option, you acknowledge that First-Class Mail does not include tracking.',
];

// built-in weight resolution
assert_same_float(4.0, $module->get_item_weight_oz(['weight' => 4.0, 'weight_class' => 'oz']), 'oz weight reads directly');
assert_same_float(16.0, $module->get_item_weight_oz(['weight' => 1.0, 'weight_class' => 'lb']), 'lb converts to oz', 0.01);
assert_same_float(35.274, $module->get_item_weight_oz(['weight' => 1.0, 'weight_class' => 'kg']), 'kg converts to oz');
assert_true($module->get_item_weight_oz(['weight' => 0, 'weight_class' => 'oz']) === null, 'zero weight missing');
assert_true($module->get_item_weight_oz(['weight' => 4, 'weight_class' => '']) === null, 'missing class missing');
assert_true($module->get_item_weight_oz(['name' => 'no weight']) === null, 'no weight fields missing');

// total ounces sums correctly (built-in weight + quantity)
$total = $module->calculate_total_oz([
  ['weight' => 4.0, 'weight_class' => 'oz', 'quantity' => 2], // 8
  ['weight' => 2.5, 'weight_class' => 'oz', 'quantity' => 1], // 2.5 => 10.5
]);
assert_same_float(10.5, $total, 'total ounces sums correctly');

$total_lb = $module->calculate_total_oz([
  ['weight' => 0.5, 'weight_class' => 'lb', 'quantity' => 1], // 8 oz
]);
assert_same_float(8.0, $total_lb, 'pounds convert in total');

$total_missing = $module->calculate_total_oz([
  ['weight' => 4.0, 'weight_class' => 'oz', 'quantity' => 1],
  ['product_id' => 999, 'quantity' => 1], // missing weight
]);
assert_true($total_missing === null, 'missing weight returns null total');

$total_empty = $module->calculate_total_oz([]);
assert_same_float(0.0, $total_empty, 'empty cart totals 0');

// cost = 11 billed oz (10.5 rounds up) => 0.82 + 10*0.29 = 3.72 + 0.10 handling
assert_same_float(3.82, $module->calculate_shipping_cost(10.5), 'total cost uses billed ounces plus handling');

// address gating
assert_true($module->has_shipping_address([]) === false, 'no address means no quote');
assert_true($module->has_shipping_address(['shipping_address' => ['country_code' => 'US']]) === false, 'country only is not enough');
assert_true($module->has_shipping_address(['shipping_address' => ['country_code' => 'US', 'postcode' => '97205']]) === true, 'postcode counts as entered address');
assert_true($module->has_shipping_address(['shipping_address' => ['country_code' => 'US', 'city' => 'Portland']]) === true, 'city counts as entered address');

// mail class selection
assert_same('letter', $module->determine_mail_class(3.5), '3.5oz is a letter');
assert_same('parcel', $module->determine_mail_class(3.6), 'over 3.5oz is a parcel');
$module->settings['allow_parcels'] = '0';
assert_true($module->determine_mail_class(4.0) === null, 'parcel disallowed hides parcel-weight order');
$module->settings['allow_parcels'] = '1';
$module->settings['allow_letters'] = '0';
assert_true($module->determine_mail_class(2.0) === null, 'letter disallowed hides letter-weight order');
$module->settings['allow_letters'] = '1';
$module->settings['max_weight_oz'] = '12.5';
assert_same_float(12.5, $module->get_max_weight_oz(), 'max weight is configurable');
$module->settings['max_weight_oz'] = '20';
assert_same_float(13.0, $module->get_max_weight_oz(), 'max weight clamps to 13oz hard limit');

// description/disclaimer behavior
$module->settings['allow_parcels'] = '1';
$module->settings['disclaimer'] = 'No tracking.';
$opts = $module->options(
  [['weight' => 4.0, 'weight_class' => 'oz', 'quantity' => 1]],
  0, 0, 'USD',
  ['shipping_address' => ['country_code' => 'US', 'postcode' => '97205']]
);
assert_true(is_array($opts) && isset($opts['options'][0]['description']), 'options returned');
assert_true(strpos($opts['options'][0]['description'], 'For orders under 13 oz (total: 4 oz)') !== false, 'parcel-enabled description shows max');
assert_true(strpos($opts['options'][0]['description'], 'No tracking.') !== false, 'disclaimer shown');

$module->settings['allow_parcels'] = '0';
$opts2 = $module->options(
  [['weight' => 2.0, 'weight_class' => 'oz', 'quantity' => 1]],
  0, 0, 'USD',
  ['shipping_address' => ['country_code' => 'US', 'postcode' => '97205']]
);
assert_true(strpos($opts2['options'][0]['description'], 'For orders under') === false, 'letter-only mode hides misleading max text');
assert_true(strpos($opts2['options'][0]['description'], 'Total weight: 2 oz') !== false, 'letter-only mode shows total weight');

echo "OK\n";
