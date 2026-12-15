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
  'letter_weight_margin_oz' => '0.5',
  'letter_size_margin_in' => '0',
  'flat_weight_margin_oz' => '1',
  'flat_size_margin_in' => '0.25',
  'allow_letters' => '1',
  'allow_flats' => '1',
  'first_oz_cost' => '0.82',
  'additional_oz_cost' => '0.29',
  'handling_fee' => '0.10',
  'tax_class_id' => '',
  'icon' => '',
  'geo_zone_id' => '',
  'disclaimer' => 'By selecting this option, you acknowledge that First-Class Mail does not include tracking.',
];

// author/website shown in the admin module settings page
assert_same('Chris Grimmett', $module->author, 'author is Chris Grimmett');
assert_same('https://github.com/insanity54/litecart-postage', $module->website, 'website links to GitHub');
assert_true(strpos($module->description, 'USPS rules') !== false, 'admin description includes USPS rules note');

// per-category weight margins (fractions of an oz)
assert_same_float(0.5, $module->get_letter_weight_margin_oz(), 'letter weight margin parses 1/2 oz');
assert_same_float(1.0, $module->get_flat_weight_margin_oz(), 'flat weight margin is 1 oz');
assert_same_float(12.0, $module->get_effective_max_weight_oz(), 'effective flat max is 13 oz minus flat margin');
assert_same_float(3.0, $module->get_effective_letter_max_weight_oz(), 'effective letter max is 3.5 oz minus letter margin');
assert_same_float(0.0, $module->get_letter_size_margin_in(), 'default letter size margin is 0 in');
assert_same_float(0.25, $module->get_flat_size_margin_in(), 'default flat size margin is 0.25 in');
assert_true(sm_usps_first_class::is_eligible_total(11.5 + 1.0, 13) === true, '11.5 oz product + 1 oz flat packaging margin is under 13 oz');
assert_true(sm_usps_first_class::is_eligible_total(12.0 + 1.0, 13) === false, '12 oz product + 1 oz flat packaging margin hits the 13 oz limit');
assert_true(sm_usps_first_class::is_eligible_total(3.0 + 0.5, 3.5) === false, '3 oz product + 1/2 oz letter packaging margin hits the 3.5 oz limit');
$module->settings['flat_weight_margin_oz'] = '1/2';
assert_same_float(12.5, $module->get_effective_max_weight_oz(), 'flat weight margin is configurable as a fraction');
$module->settings['flat_weight_margin_oz'] = '20';
assert_same_float(13.0, $module->get_flat_weight_margin_oz(), 'flat weight margin clamps to 13 oz');
assert_same_float(0.0, $module->get_effective_max_weight_oz(), 'effective flat max cannot go below zero');
$module->settings['flat_weight_margin_oz'] = '1';

// legacy single weight margin still works as a fallback
$saved_letter_margin = $module->settings['letter_weight_margin_oz'];
$saved_flat_margin = $module->settings['flat_weight_margin_oz'];
unset($module->settings['letter_weight_margin_oz'], $module->settings['flat_weight_margin_oz']);
$module->settings['weight_margin_oz'] = '3/4';
assert_same_float(0.75, $module->get_letter_weight_margin_oz(), 'legacy weight margin applies to letters');
assert_same_float(0.75, $module->get_flat_weight_margin_oz(), 'legacy weight margin applies to flats');
unset($module->settings['weight_margin_oz']);
assert_same_float(0.5, $module->get_letter_weight_margin_oz(), 'letter margin defaults to 1/2 oz');
assert_same_float(1.0, $module->get_flat_weight_margin_oz(), 'flat margin defaults to 1 oz');
$module->settings['letter_weight_margin_oz'] = $saved_letter_margin;
$module->settings['flat_weight_margin_oz'] = $saved_flat_margin;

// fraction parsing/formatting
assert_same_float(0.5, sm_usps_first_class::parse_oz_value('1/2'), 'parses 1/2');
assert_same_float(1.5, sm_usps_first_class::parse_oz_value('1 1/2'), 'parses mixed 1 1/2');
assert_same_float(1.5, sm_usps_first_class::parse_oz_value('1-1/2'), 'parses mixed 1-1/2');
assert_same_float(0.75, sm_usps_first_class::parse_oz_value('3/4'), 'parses 3/4');
assert_same_float(0.25, sm_usps_first_class::parse_oz_value('0.25'), 'parses decimal');
assert_same_float(2.0, sm_usps_first_class::parse_oz_value(2), 'parses int');
assert_true(sm_usps_first_class::parse_oz_value('1/0') === null, 'zero denominator rejected');
assert_true(sm_usps_first_class::parse_oz_value('abc') === null, 'garbage rejected');
assert_true(sm_usps_first_class::parse_oz_value('') === null, 'empty rejected');
assert_same('0', sm_usps_first_class::format_fraction_oz(0), 'formats 0');
assert_same('1/2', sm_usps_first_class::format_fraction_oz(0.5), 'formats 1/2');
assert_same('1', sm_usps_first_class::format_fraction_oz(1.0), 'formats 1');
assert_same('1 1/2', sm_usps_first_class::format_fraction_oz(1.5), 'formats 1 1/2');
assert_same('1/8', sm_usps_first_class::format_fraction_oz(0.125), 'formats 1/8');
assert_same('2 3/4', sm_usps_first_class::format_fraction_oz(2.75), 'formats 2 3/4');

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

// dimensions are resolved in inches and missing/invalid data is rejected
$item_dims = ['dim_x' => 10, 'dim_y' => 7, 'dim_z' => 0.5, 'dim_class' => 'in'];
assert_same_float(10.0, $module->get_item_dimensions_in($item_dims)[0], 'dim_x reads in inches');
assert_same_float(10.0, $module->get_item_dimensions_in(['dim_x' => 25.4, 'dim_y' => 17.78, 'dim_z' => 1.27, 'dim_class' => 'cm'])[0], 'cm dimensions convert to inches');
assert_true($module->get_item_dimensions_in(['dim_x' => 10, 'dim_y' => 7, 'dim_z' => 0.5]) === null, 'missing dim class rejected');
assert_true($module->get_item_dimensions_in(['dim_x' => 0, 'dim_y' => 7, 'dim_z' => 0.5, 'dim_class' => 'in']) === null, 'zero dimension rejected');

// mailpiece classification by size (size margin added to each side)
assert_same('flat', $module->classify_mailpiece([$item_dims]), '10x7x0.5 in is a flat');
assert_same('flat', $module->classify_mailpiece([['dim_x' => 14.5, 'dim_y' => 11, 'dim_z' => 0.5, 'dim_class' => 'in']]), 'just under flat limits is a flat');
assert_same('flat', $module->classify_mailpiece([['dim_x' => 14.7, 'dim_y' => 11.7, 'dim_z' => 0.5, 'dim_class' => 'in']]), '0.25 in margin added to 14.7x11.7x0.5 stays within flat limits');
assert_true($module->classify_mailpiece([['dim_x' => 14.8, 'dim_y' => 11.8, 'dim_z' => 0.6, 'dim_class' => 'in']]) === null, '0.25 in margin added to 14.8x11.8x0.6 exceeds flat limits');
assert_true($module->classify_mailpiece([['dim_x' => 15, 'dim_y' => 11, 'dim_z' => 0.5, 'dim_class' => 'in']]) === null, 'over 15 in long is ineligible');
assert_true($module->classify_mailpiece([['dim_x' => 13, 'dim_y' => 12, 'dim_z' => 0.5, 'dim_class' => 'in']]) === null, '12 in middle side exceeds flat height with margin');
assert_true($module->classify_mailpiece([['dim_x' => 10, 'dim_y' => 7, 'dim_z' => 0.75, 'dim_class' => 'in']]) === null, 'over 3/4 in thick is ineligible');
assert_true($module->classify_mailpiece([['dim_x' => 10, 'dim_y' => 7, 'dim_class' => 'in']]) === null, 'missing dimension is ineligible');
assert_true($module->classify_mailpiece([['product_id' => 999]]) === null, 'product without dimensions is ineligible');

// letter classification needs a small/zero letter size margin (thickness limit is 1/4 in)
$module->settings['letter_size_margin_in'] = '0';
$module->settings['flat_size_margin_in'] = '0';
assert_same('letter', $module->classify_mailpiece([['dim_x' => 10, 'dim_y' => 6, 'dim_z' => 0.2, 'dim_class' => 'in']]), '10x6x0.2 in is a letter');
assert_same('flat', $module->classify_mailpiece([['dim_x' => 12, 'dim_y' => 6, 'dim_z' => 0.2, 'dim_class' => 'in']]), 'over 11-1/2 in long is a flat');
assert_same('flat', $module->classify_mailpiece([['dim_x' => 10, 'dim_y' => 7, 'dim_z' => 0.2, 'dim_class' => 'in']]), 'over 6-1/8 in high is a flat');
assert_same('flat', $module->classify_mailpiece([['dim_x' => 10, 'dim_y' => 6, 'dim_z' => 0.3, 'dim_class' => 'in']]), 'over 1/4 in thick is a flat');
assert_same('flat', $module->classify_mailpiece([
  ['dim_x' => 10, 'dim_y' => 6, 'dim_z' => 0.2, 'dim_class' => 'in'],
  ['dim_x' => 12, 'dim_y' => 6, 'dim_z' => 0.2, 'dim_class' => 'in'],
]), 'any flat-sized item makes the mailpiece a flat');
$module->settings['letter_size_margin_in'] = '0.25';
$module->settings['flat_size_margin_in'] = '0.25';
assert_same('flat', $module->classify_mailpiece([['dim_x' => 2, 'dim_y' => 2, 'dim_z' => 0.004, 'dim_class' => 'in']]), 'sticker with 0.25 in letter size margin exceeds letter thickness and is a flat');

// options: only eligible weight + dimensions + address + flats toggle
$address = ['shipping_address' => ['country_code' => 'US', 'postcode' => '97205']];
$eligible_item = $item_dims + ['weight' => 4.0, 'weight_class' => 'oz', 'quantity' => 1];

$module->settings['disclaimer'] = 'No tracking.';
$opts = $module->options([$eligible_item], 0, 0, 'USD', $address);
assert_true(is_array($opts) && isset($opts['options'][0]['description']), 'eligible order returns an option');
assert_same('USPS First-Class Mail Flat', $opts['options'][0]['name'], 'option is labeled as a flat');
assert_true(strpos($opts['options'][0]['description'], 'First-Class flat: total 4 oz (limit 12 oz)') !== false, 'description shows total and effective max');
assert_true(strpos($opts['options'][0]['description'], 'No tracking.') !== false, 'disclaimer shown');

$no_dims_item = ['weight' => 4.0, 'weight_class' => 'oz', 'quantity' => 1];
assert_true($module->options([$no_dims_item], 0, 0, 'USD', $address) === null, 'missing dimensions hide the option');
assert_true($module->options([$eligible_item], 0, 0, 'USD', []) === null, 'missing address hides the option');

$module->settings['allow_flats'] = '0';
assert_true($module->options([$eligible_item], 0, 0, 'USD', $address) === null, 'flats disabled hides the option');
$module->settings['allow_flats'] = '1';

// letter-sized order: letters toggle + 3.5 oz category limit
$module->settings['letter_size_margin_in'] = '0';
$module->settings['flat_size_margin_in'] = '0';
$letter_item = ['dim_x' => 10, 'dim_y' => 6, 'dim_z' => 0.2, 'dim_class' => 'in', 'weight' => 2.0, 'weight_class' => 'oz', 'quantity' => 1];
$opts_letter = $module->options([$letter_item], 0, 0, 'USD', $address);
assert_true(is_array($opts_letter), 'letter-sized order returns an option');
assert_same('USPS First-Class Mail Letter', $opts_letter['options'][0]['name'], 'letter-sized order is labeled as a letter');
assert_true(strpos($opts_letter['options'][0]['description'], 'First-Class letter: total 2 oz (limit 3 oz)') !== false, 'letter description shows letter limit');

$module->settings['allow_letters'] = '0';
assert_true($module->options([$letter_item], 0, 0, 'USD', $address) === null, 'letters disabled hides letter option');
$module->settings['allow_letters'] = '1';

$heavy_letter_item = $letter_item;
$heavy_letter_item['weight'] = 3.0;
assert_true($module->options([$heavy_letter_item], 0, 0, 'USD', $address) === null, 'letter-sized piece hitting the 3.5 oz limit with margin is ineligible');
$module->settings['letter_size_margin_in'] = '0';
$module->settings['flat_size_margin_in'] = '0.25';

echo "OK\n";
