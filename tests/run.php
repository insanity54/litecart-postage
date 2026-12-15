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
  'letter_envelope_length_in' => '11.5',
  'letter_envelope_height_in' => '6.125',
  'letter_envelope_thickness_in' => '0.25',
  'letter_envelope_weight_oz' => '0.5',
  'flat_envelope_length_in' => '15',
  'flat_envelope_height_in' => '12',
  'flat_envelope_thickness_in' => '0.75',
  'flat_envelope_weight_oz' => '1',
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

// envelope settings are exposed as number inputs
$defined_keys = array_column($module->settings(), 'key');
foreach (['letter_envelope_length_in', 'letter_envelope_height_in', 'letter_envelope_thickness_in', 'letter_envelope_weight_oz', 'flat_envelope_length_in', 'flat_envelope_height_in', 'flat_envelope_thickness_in', 'flat_envelope_weight_oz'] as $env_key) {
  assert_true(in_array($env_key, $defined_keys, true), "settings define $env_key");
}

// envelope dimensions/weights (fixture mirrors the USPS-max defaults)
assert_same_float(11.5, $module->get_letter_envelope_in()[0], 'letter envelope length');
assert_same_float(6.125, $module->get_letter_envelope_in()[1], 'letter envelope height');
assert_same_float(0.25, $module->get_letter_envelope_in()[2], 'letter envelope thickness');
assert_same_float(15.0, $module->get_flat_envelope_in()[0], 'large envelope (flats) length');
assert_same_float(12.0, $module->get_flat_envelope_in()[1], 'large envelope (flats) height');
assert_same_float(0.75, $module->get_flat_envelope_in()[2], 'large envelope (flats) thickness');
assert_same_float(0.5, $module->get_letter_envelope_weight_oz(), 'letter envelope weight is 0.5 oz');
assert_same_float(1.0, $module->get_flat_envelope_weight_oz(), 'large envelope (flats) weight is 1 oz');
assert_same_float(12.0, $module->get_effective_max_weight_oz(), 'effective flat max is 13 oz minus envelope weight');
assert_same_float(3.0, $module->get_effective_letter_max_weight_oz(), 'effective letter max is 3.5 oz minus envelope weight');
assert_true(sm_usps_first_class::is_eligible_total(11.5 + 1.0, 13) === true, '11.5 oz product + 1 oz large envelope (flats) is under 13 oz');
assert_true(sm_usps_first_class::is_eligible_total(12.0 + 1.0, 13) === false, '12 oz product + 1 oz large envelope (flats) hits the 13 oz limit');
assert_true(sm_usps_first_class::is_eligible_total(3.0 + 0.5, 3.5) === false, '3 oz product + 0.5 oz letter envelope hits the 3.5 oz limit');
$module->settings['flat_envelope_weight_oz'] = '0.5';
assert_same_float(12.5, $module->get_effective_max_weight_oz(), 'large envelope (flats) weight is configurable');
$module->settings['flat_envelope_weight_oz'] = '20';
assert_same_float(13.0, $module->get_flat_envelope_weight_oz(), 'envelope weight clamps to 13 oz');
assert_same_float(0.0, $module->get_effective_max_weight_oz(), 'effective flat max cannot go below zero');
$module->settings['flat_envelope_weight_oz'] = '1';

// envelope sides are normalized so entry order does not matter
$module->settings['flat_envelope_length_in'] = '9';
$module->settings['flat_envelope_height_in'] = '12';
assert_same_float(12.0, $module->get_flat_envelope_in()[0], 'envelope sides sort descending');
$module->settings['flat_envelope_length_in'] = '15';

// legacy margin settings still work as fallbacks
$saved_letter_env = [
  $module->settings['letter_envelope_length_in'],
  $module->settings['letter_envelope_height_in'],
  $module->settings['letter_envelope_thickness_in'],
  $module->settings['letter_envelope_weight_oz'],
];
$saved_flat_env = [
  $module->settings['flat_envelope_length_in'],
  $module->settings['flat_envelope_height_in'],
  $module->settings['flat_envelope_thickness_in'],
  $module->settings['flat_envelope_weight_oz'],
];
unset($module->settings['letter_envelope_length_in'], $module->settings['letter_envelope_height_in'], $module->settings['letter_envelope_thickness_in'], $module->settings['letter_envelope_weight_oz'], $module->settings['flat_envelope_length_in'], $module->settings['flat_envelope_height_in'], $module->settings['flat_envelope_thickness_in'], $module->settings['flat_envelope_weight_oz']);
$module->settings['letter_weight_margin_oz'] = '3/4';
$module->settings['flat_weight_margin_oz'] = '1';
$module->settings['letter_size_margin_in'] = '0';
$module->settings['flat_size_margin_in'] = '0.25';
assert_same_float(0.75, $module->get_letter_envelope_weight_oz(), 'legacy letter weight margin becomes envelope weight');
assert_same_float(1.0, $module->get_flat_envelope_weight_oz(), 'legacy flat weight margin becomes envelope weight');
assert_same_float(11.5, $module->get_letter_envelope_in()[0], 'legacy letter size margin 0 derives the USPS-max letter envelope');
assert_same_float(14.75, $module->get_flat_envelope_in()[0], 'legacy flat size margin 0.25 derives envelope from the USPS limit');
assert_same_float(0.5, $module->get_flat_envelope_in()[2], 'legacy flat thickness is 0.75 minus the 0.25 margin');
unset($module->settings['letter_weight_margin_oz'], $module->settings['flat_weight_margin_oz'], $module->settings['letter_size_margin_in'], $module->settings['flat_size_margin_in']);
assert_same_float(0.5, $module->get_letter_envelope_weight_oz(), 'letter envelope weight defaults to 0.5 oz');
assert_same_float(15.0, $module->get_flat_envelope_in()[0], 'large envelope (flats) defaults to the USPS max');
$module->settings['letter_envelope_length_in'] = $saved_letter_env[0];
$module->settings['letter_envelope_height_in'] = $saved_letter_env[1];
$module->settings['letter_envelope_thickness_in'] = $saved_letter_env[2];
$module->settings['letter_envelope_weight_oz'] = $saved_letter_env[3];
$module->settings['flat_envelope_length_in'] = $saved_flat_env[0];
$module->settings['flat_envelope_height_in'] = $saved_flat_env[1];
$module->settings['flat_envelope_thickness_in'] = $saved_flat_env[2];
$module->settings['flat_envelope_weight_oz'] = $saved_flat_env[3];

// legacy fraction values still parse (used by the weight fallback)
assert_same_float(0.5, sm_usps_first_class::parse_oz_value('1/2'), 'parses 1/2');
assert_same_float(1.5, sm_usps_first_class::parse_oz_value('1 1/2'), 'parses mixed 1 1/2');
assert_same_float(1.5, sm_usps_first_class::parse_oz_value('1-1/2'), 'parses mixed 1-1/2');
assert_same_float(0.75, sm_usps_first_class::parse_oz_value('3/4'), 'parses 3/4');
assert_same_float(0.25, sm_usps_first_class::parse_oz_value('0.25'), 'parses decimal');
assert_same_float(2.0, sm_usps_first_class::parse_oz_value(2), 'parses int');
assert_true(sm_usps_first_class::parse_oz_value('1/0') === null, 'zero denominator rejected');
assert_true(sm_usps_first_class::parse_oz_value('abc') === null, 'garbage rejected');
assert_true(sm_usps_first_class::parse_oz_value('') === null, 'empty rejected');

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

// mailpiece classification by envelope fit (fixture envelopes are the USPS maxima)
assert_same('letter', $module->classify_mailpiece([['dim_x' => 10, 'dim_y' => 6, 'dim_z' => 0.2, 'dim_class' => 'in']]), '10x6x0.2 in fits the max letter envelope');
assert_same('flat', $module->classify_mailpiece([$item_dims]), '10x7x0.5 in exceeds letter height and is a flat');
assert_same('flat', $module->classify_mailpiece([['dim_x' => 12, 'dim_y' => 6, 'dim_z' => 0.2, 'dim_class' => 'in']]), 'over 11-1/2 in long is a flat');
assert_same('flat', $module->classify_mailpiece([['dim_x' => 10, 'dim_y' => 7, 'dim_z' => 0.2, 'dim_class' => 'in']]), 'over 6-1/8 in high is a flat');
assert_same('flat', $module->classify_mailpiece([['dim_x' => 10, 'dim_y' => 6, 'dim_z' => 0.3, 'dim_class' => 'in']]), 'over 1/4 in thick is a flat');
assert_same('flat', $module->classify_mailpiece([['dim_x' => 14.8, 'dim_y' => 11.8, 'dim_z' => 0.6, 'dim_class' => 'in']]), '14.8x11.8x0.6 in fits the max large envelope (flats)');
assert_same('flat', $module->classify_mailpiece([['dim_x' => 15, 'dim_y' => 11, 'dim_z' => 0.5, 'dim_class' => 'in']]), '15 in long fits the large envelope (flats) exactly');
assert_true($module->classify_mailpiece([['dim_x' => 15.1, 'dim_y' => 11, 'dim_z' => 0.5, 'dim_class' => 'in']]) === null, 'over 15 in long fits no envelope');
assert_true($module->classify_mailpiece([['dim_x' => 13, 'dim_y' => 12.1, 'dim_z' => 0.5, 'dim_class' => 'in']]) === null, 'over 12 in high fits no envelope');
assert_true($module->classify_mailpiece([['dim_x' => 10, 'dim_y' => 7, 'dim_z' => 0.76, 'dim_class' => 'in']]) === null, 'over 3/4 in thick fits no envelope');
assert_same('flat', $module->classify_mailpiece([
  ['dim_x' => 10, 'dim_y' => 6, 'dim_z' => 0.2, 'dim_class' => 'in'],
  ['dim_x' => 12, 'dim_y' => 6, 'dim_z' => 0.2, 'dim_class' => 'in'],
]), 'any item needing the large envelope (flats) makes the mailpiece a flat');
assert_true($module->classify_mailpiece([['dim_x' => 10, 'dim_y' => 7, 'dim_class' => 'in']]) === null, 'missing dimension is ineligible');
assert_true($module->classify_mailpiece([['product_id' => 999]]) === null, 'product without dimensions is ineligible');

// a real #10 letter envelope (9.5 x 4.125 x 0.25) narrows what mails as a letter
$module->settings['letter_envelope_length_in'] = '9.5';
$module->settings['letter_envelope_height_in'] = '4.125';
$module->settings['letter_envelope_thickness_in'] = '0.25';
assert_same('letter', $module->classify_mailpiece([['dim_x' => 9, 'dim_y' => 4, 'dim_z' => 0.2, 'dim_class' => 'in']]), '9x4x0.2 in fits the #10 letter envelope');
assert_same('flat', $module->classify_mailpiece([['dim_x' => 10, 'dim_y' => 6, 'dim_z' => 0.2, 'dim_class' => 'in']]), '10x6 in does not fit the #10 envelope and mails as a flat');
assert_same('letter', $module->classify_mailpiece([['dim_x' => 2, 'dim_y' => 2, 'dim_z' => 0.004, 'dim_class' => 'in']]), 'sticker fits the #10 letter envelope');

// a smaller large envelope (flats) makes formerly-flat items ineligible
$module->settings['flat_envelope_length_in'] = '12';
$module->settings['flat_envelope_height_in'] = '9';
$module->settings['flat_envelope_thickness_in'] = '0.5';
assert_true($module->classify_mailpiece([['dim_x' => 14.8, 'dim_y' => 11.8, 'dim_z' => 0.6, 'dim_class' => 'in']]) === null, 'item larger than the large envelope (flats) is ineligible');
assert_same('flat', $module->classify_mailpiece([['dim_x' => 12, 'dim_y' => 6, 'dim_z' => 0.2, 'dim_class' => 'in']]), '12 in item fits the smaller large envelope (flats) exactly');

// a letter envelope beyond USPS letter limits cannot mail as a letter
$module->settings['letter_envelope_length_in'] = '13';
$module->settings['letter_envelope_height_in'] = '8';
$module->settings['letter_envelope_thickness_in'] = '0.25';
$module->settings['flat_envelope_length_in'] = '15';
$module->settings['flat_envelope_height_in'] = '12';
$module->settings['flat_envelope_thickness_in'] = '0.75';
assert_same('flat', $module->classify_mailpiece([['dim_x' => 10, 'dim_y' => 6, 'dim_z' => 0.2, 'dim_class' => 'in']]), 'oversized letter envelope falls back to flat');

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

// letter-sized order: letters toggle + 3.5 oz category limit (USPS-max envelopes)
$module->settings['letter_envelope_length_in'] = '11.5';
$module->settings['letter_envelope_height_in'] = '6.125';
$module->settings['letter_envelope_thickness_in'] = '0.25';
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
assert_true($module->options([$heavy_letter_item], 0, 0, 'USD', $address) === null, 'letter-sized piece hitting the 3.5 oz limit with envelope weight is ineligible');

// envelope save validation mirrors the USPS maxima
$valid_env = [
  'letter_envelope_length_in' => '11.5', 'letter_envelope_height_in' => '6.125', 'letter_envelope_thickness_in' => '0.25', 'letter_envelope_weight_oz' => '0.5',
  'flat_envelope_length_in' => '15', 'flat_envelope_height_in' => '12', 'flat_envelope_thickness_in' => '0.75', 'flat_envelope_weight_oz' => '1',
];
assert_true(sm_usps_first_class::validate_envelope_settings($valid_env) === [], 'USPS-max envelopes are valid');
$bad_env = $valid_env;
$bad_env['flat_envelope_thickness_in'] = '1.75';
assert_true(count(sm_usps_first_class::validate_envelope_settings($bad_env)) === 1, 'flat thickness over 3/4 in is rejected');
$bad_env = $valid_env;
$bad_env['flat_envelope_length_in'] = '16';
assert_true(count(sm_usps_first_class::validate_envelope_settings($bad_env)) === 1, 'flat length over 15 in is rejected');
$bad_env = $valid_env;
$bad_env['letter_envelope_height_in'] = '7';
assert_true(count(sm_usps_first_class::validate_envelope_settings($bad_env)) === 1, 'letter height over 6-1/8 in is rejected');
$bad_env = $valid_env;
$bad_env['letter_envelope_length_in'] = '4';
$bad_env['letter_envelope_height_in'] = '9';
assert_true(sm_usps_first_class::validate_envelope_settings($bad_env) === [], 'swapped-but-valid letter envelope passes the sorted check');
$bad_env = $valid_env;
$bad_env['letter_envelope_weight_oz'] = '3.5';
assert_true(count(sm_usps_first_class::validate_envelope_settings($bad_env)) === 1, 'letter envelope at the 3.5 oz limit is rejected');
$bad_env = $valid_env;
$bad_env['flat_envelope_weight_oz'] = '13';
assert_true(count(sm_usps_first_class::validate_envelope_settings($bad_env)) === 1, 'large envelope (flats) at the 13 oz limit is rejected');
$bad_env = $valid_env;
$bad_env['flat_envelope_length_in'] = '0';
assert_true(count(sm_usps_first_class::validate_envelope_settings($bad_env)) >= 1, 'zero envelope dimension is rejected');
$bad_env = $valid_env;
unset($bad_env['flat_envelope_length_in']);
assert_true(count(sm_usps_first_class::validate_envelope_settings($bad_env)) >= 1, 'missing envelope dimension is rejected');
$bad_env = $valid_env;
$bad_env['letter_envelope_weight_oz'] = '-1';
assert_true(count(sm_usps_first_class::validate_envelope_settings($bad_env)) === 1, 'negative envelope weight is rejected');

echo "OK\n";
