<?php

  #[AllowDynamicProperties]
  class sm_usps_first_class {
    public $id = __CLASS__;
    public $name = 'USPS First Class Mail';
    public $description = '';
    public $author = 'Chris Grimmett';
    public $version = '1.0.0';
    public $website = 'https://github.com/insanity54/litecart-postage';

    public function __construct() {
      $this->name = language::translate(__CLASS__.':title', 'USPS First Class Mail');
      $this->description = language::translate(__CLASS__.':description', 'Offers USPS First-Class Mail letters and flats for eligible orders (not to be confused with First-Class Package Service, discontinued in 2023).') . '<br><br>'
        . '<strong>'. language::translate(__CLASS__.':title_usps_rules', 'USPS rules (admin note)') .'</strong><br>'
        . language::translate(__CLASS__.':text_usps_rules_intro', 'Size determines whether a piece is a letter or a flat; weight then determines whether it qualifies for that category:') . '<br>'
        . '&#8226; '. language::translate(__CLASS__.':text_usps_rule_letter', 'Letters: up to 11-1/2" long, 6-1/8" high, 1/4" thick, and 3.5 oz.') .'<br>'
        . '&#8226; '. language::translate(__CLASS__.':text_usps_rule_flat', 'Flats: exceed at least one letter limit, but no more than 15" long, 12" high, or 3/4" thick, up to 13 oz; must be flexible (not rigid) and uniformly thick.') .'<br>'
        . '&#8226; '. language::translate(__CLASS__.':text_usps_rule_package', 'Rigid, lumpy, or oversize pieces are treated as packages, not First-Class Mail.') .'<br><br>'
        . language::translate(__CLASS__.':text_usps_rules_note', 'This module enforces weight and dimensions using product dimensions (with your packaging margins added). It cannot detect rigidity or uneven thickness, so confirm those manually.');
    }

    public function options($items, $subtotal, $tax, $currency_code, $customer) {

      if (empty($this->settings['status'])) return;
      if (empty($items)) return;

      // Do not show until the customer has entered a shipping address.
      if (!$this->has_shipping_address($customer)) return;

      // Optional geo zone restriction
      if (!empty($this->settings['geo_zone_id'])) {
        if (!reference::country($customer['shipping_address']['country_code'])->in_geo_zone($this->settings['geo_zone_id'], $customer['shipping_address'])) {
          return;
        }
      }

      $total_oz = $this->calculate_total_oz($items);

      // Missing/invalid weight => do not offer.
      if ($total_oz === null) return;

      // USPS category is determined by size (margins added first):
      // letter-sized pieces are letters; larger pieces within flat limits
      // are flats. Missing dims or exceeding flat limits => ineligible.
      $mail_class = $this->classify_mailpiece($items);
      if ($mail_class === null) return;

      if ($mail_class === 'letter') {
        if (!$this->allows_letters()) return;
        $weight_limit_oz = self::USPS_LETTER_MAX_OZ;
        $weight_margin_oz = $this->get_letter_weight_margin_oz();
      } else {
        if (!$this->allows_flats()) return;
        $weight_limit_oz = self::USPS_MAX_OZ;
        $weight_margin_oz = $this->get_flat_weight_margin_oz();
      }

      // Packaging weight is added to the product weight before comparing
      // against the category's USPS weight limit.
      if (!$this->is_eligible_total($total_oz + $weight_margin_oz, $weight_limit_oz)) return;

      $cost = $this->calculate_shipping_cost($total_oz);
      if ($cost === null) return;

      $effective_max_oz = max(0.0, $weight_limit_oz - $weight_margin_oz);

      if ($mail_class === 'letter') {
        $title = language::translate(__CLASS__.':title_option_letter', 'USPS First-Class Mail Letter');
        $line = strtr(language::translate(__CLASS__.':description_option_letter', 'First-Class letter: total :total oz (limit :max oz)'), [
          ':max' => self::format_oz($effective_max_oz),
          ':total' => self::format_oz($total_oz),
        ]);
      } else {
        $title = language::translate(__CLASS__.':title_option_flats', 'USPS First-Class Mail Flat');
        $line = strtr(language::translate(__CLASS__.':description_option_flats', 'First-Class flat: total :total oz (limit :max oz)'), [
          ':max' => self::format_oz($effective_max_oz),
          ':total' => self::format_oz($total_oz),
        ]);
      }

      $disclaimer = trim((string)($this->settings['disclaimer'] ?? 'By selecting this option, you acknowledge that First-Class Mail does not include tracking.'));
      $description = htmlspecialchars($line, ENT_QUOTES, 'UTF-8');
      if ($disclaimer !== '') {
        $description .= '<br><small>'. htmlspecialchars($disclaimer, ENT_QUOTES, 'UTF-8') .'</small>';
      }

      $icon = !empty($this->settings['icon']) ? $this->settings['icon'] : 'images/forever-stamp.jpg';

      return [
        'title' => $this->name,
        'options' => [
          [
            'id' => 'usps_first_class',
            'icon' => $icon,
            'name' => $title,
            'description' => $description,
            'fields' => '',
            'cost' => $cost,
            'tax_class_id' => (int)$this->settings['tax_class_id'],
            'exclude_cheapest' => false,
          ],
        ],
      ];
    }

    /**
     * Only show shipping once the shopper has provided a shipping address.
     * We require at minimum a country code (LiteCart always tracks it) and a
     * city or postcode so we don't quote before address entry.
     */
    public function has_shipping_address($customer) {
      if (!is_array($customer)) return false;

      $address = $customer['shipping_address'] ?? [];
      $country = trim((string)($address['country_code'] ?? ''));
      if ($country === '') return false;

      $city = trim((string)($address['city'] ?? ''));
      $postcode = trim((string)($address['postcode'] ?? ''));
      $address1 = trim((string)($address['address1'] ?? ''));

      // Consider address "entered" when country is known and at least one
      // location field is present.
      return ($city !== '' || $postcode !== '' || $address1 !== '');
    }

    // USPS First-Class flat limits
    public const USPS_MAX_OZ = 13.0;
    public const USPS_MAX_LENGTH_IN = 15.0;
    public const USPS_MAX_HEIGHT_IN = 12.0;
    public const USPS_MAX_THICKNESS_IN = 0.75;

    // USPS First-Class letter limits
    public const USPS_LETTER_MAX_OZ = 3.5;
    public const USPS_LETTER_MAX_LENGTH_IN = 11.5;
    public const USPS_LETTER_MAX_HEIGHT_IN = 6.125;
    public const USPS_LETTER_MAX_THICKNESS_IN = 0.25;

    public function get_letter_weight_margin_oz() {
      return $this->get_category_weight_margin_oz('letter_weight_margin_oz', 0.5);
    }

    public function get_flat_weight_margin_oz() {
      return $this->get_category_weight_margin_oz('flat_weight_margin_oz', 1.0);
    }

    /**
     * Resolve a category weight margin in ounces. Values may be entered as
     * fractions ('1/2') or decimals ('0.5'). Falls back to the legacy single
     * 'weight_margin_oz' setting, then to the given default.
     */
    protected function get_category_weight_margin_oz($key, $default) {
      foreach ([$key, 'weight_margin_oz'] as $setting_key) {
        if (isset($this->settings[$setting_key])) {
          $margin = self::parse_oz_value($this->settings[$setting_key]);
          if ($margin !== null) {
            return max(0.0, min($margin, self::USPS_MAX_OZ));
          }
        }
      }
      return $default;
    }

    public function get_letter_size_margin_in() {
      return $this->get_category_size_margin_in('letter_size_margin_in', 0.0);
    }

    public function get_flat_size_margin_in() {
      return $this->get_category_size_margin_in('flat_size_margin_in', 0.25);
    }

    /**
     * Resolve a category size margin in inches. Falls back to the legacy
     * single 'size_margin_in' setting, then to the given default.
     */
    protected function get_category_size_margin_in($key, $default) {
      foreach ([$key, 'size_margin_in'] as $setting_key) {
        if (isset($this->settings[$setting_key]) && is_numeric($this->settings[$setting_key])) {
          return max(0.0, (float)$this->settings[$setting_key]);
        }
      }
      return $default;
    }

    public function get_effective_max_weight_oz() {
      $max = self::USPS_MAX_OZ - $this->get_flat_weight_margin_oz();
      return $max > 0 ? $max : 0.0;
    }

    public function get_effective_letter_max_weight_oz() {
      $max = self::USPS_LETTER_MAX_OZ - $this->get_letter_weight_margin_oz();
      return $max > 0 ? $max : 0.0;
    }

    public function get_first_oz_cost() {
      $cost = isset($this->settings['first_oz_cost']) ? (float)$this->settings['first_oz_cost'] : 0.82;
      return $cost >= 0 ? $cost : 0.0;
    }

    public function get_additional_oz_cost() {
      $cost = isset($this->settings['additional_oz_cost']) ? (float)$this->settings['additional_oz_cost'] : 0.29;
      return $cost >= 0 ? $cost : 0.0;
    }

    public function get_handling_fee() {
      $fee = isset($this->settings['handling_fee']) ? (float)$this->settings['handling_fee'] : 0.0;
      return $fee >= 0 ? $fee : 0.0;
    }

    public function allows_letters() {
      return !isset($this->settings['allow_letters']) || !empty($this->settings['allow_letters']);
    }

    public function allows_flats() {
      return !isset($this->settings['allow_flats']) || !empty($this->settings['allow_flats']);
    }

    /**
     * Classify the mailpiece as 'letter' or 'flat' from item dimensions.
     *
     * USPS determines the category by size: a piece within letter limits
     * (11-1/2 x 6-1/8 x 1/4 in) is a letter; a piece exceeding at least one
     * letter limit but within flat limits (15 x 12 x 3/4 in) is a flat; a
     * piece exceeding flat limits would be a package (ineligible here).
     *
     * Each category's size margin is added to the item dimensions for its
     * own check, since a piece mailed as a letter gets letter packaging
     * and a piece mailed as a flat gets flat packaging. Items are checked
     * individually; if any item is flat-sized, the mailpiece is a flat.
     * Missing/invalid dimensions make the mailpiece ineligible (null).
     * Weight eligibility is checked separately against the category limit.
     */
    public function classify_mailpiece($items) {
      $letter_margin_in = $this->get_letter_size_margin_in();
      $flat_margin_in = $this->get_flat_size_margin_in();
      $mail_class = 'letter';

      foreach ($items as $item) {
        $dims = $this->get_item_dimensions_in($item);
        if ($dims === null) return null;

        // Normalize so largest side is length, middle height, smallest thickness.
        $sides = $dims;
        rsort($sides);

        // Letter check: item plus letter packaging margin within letter limits.
        $is_letter = ($sides[0] + $letter_margin_in <= self::USPS_LETTER_MAX_LENGTH_IN)
          && ($sides[1] + $letter_margin_in <= self::USPS_LETTER_MAX_HEIGHT_IN)
          && ($sides[2] + $letter_margin_in <= self::USPS_LETTER_MAX_THICKNESS_IN);

        if ($is_letter) continue;

        // Flat check: item plus flat packaging margin within flat limits.
        if ($sides[0] + $flat_margin_in > self::USPS_MAX_LENGTH_IN
          || $sides[1] + $flat_margin_in > self::USPS_MAX_HEIGHT_IN
          || $sides[2] + $flat_margin_in > self::USPS_MAX_THICKNESS_IN) {
          return null;
        }

        $mail_class = 'flat';
      }

      return $mail_class;
    }

    /**
     * Return item dimensions (x, y, z) in inches, or null if missing/invalid.
     */
    public function get_item_dimensions_in($item) {
      if (!is_array($item)) return null;

      $values = [];
      foreach (['dim_x', 'dim_y', 'dim_z'] as $field) {
        $value = isset($item[$field]) ? (float)$item[$field] : 0.0;
        $class = isset($item['dim_class']) ? trim((string)$item['dim_class']) : '';
        if ($value <= 0 || $class === '') return null;
        $in = $this->convert_length_to_in($value, $class);
        if ($in === null || $in <= 0) return null;
        $values[] = (float)$in;
      }
      return $values;
    }

    protected function convert_length_to_in($value, $class) {
      if (!class_exists('length') || !method_exists('length', 'convert')) return null;
      $converted = length::convert((float)$value, $class, 'in');
      if ($converted === null || $converted === false || !is_numeric($converted)) return null;
      return (float)$converted;
    }

    /**
     * Calculate postage cost by ounce.
     * First ounce (or fraction) uses first_oz_cost; each additional ounce
     * (or fraction) uses additional_oz_cost. Handling fee is added once.
     */
    public function calculate_shipping_cost($total_oz) {
      $postage = self::calculate_postage_cost(
        $total_oz,
        $this->get_first_oz_cost(),
        $this->get_additional_oz_cost()
      );

      if ($postage === null) return null;

      return $postage + $this->get_handling_fee();
    }

    public static function calculate_postage_cost($total_oz, $first_oz_cost, $additional_oz_cost) {
      if (!is_numeric($total_oz) || !is_numeric($first_oz_cost) || !is_numeric($additional_oz_cost)) return null;

      $total_oz = (float)$total_oz;
      $first_oz_cost = (float)$first_oz_cost;
      $additional_oz_cost = (float)$additional_oz_cost;

      if ($total_oz <= 0) return null;
      if ($first_oz_cost < 0 || $additional_oz_cost < 0) return null;

      $billed_oz = (int)ceil($total_oz - 0.0000001);
      if ($billed_oz < 1) $billed_oz = 1;

      $additional_oz = max(0, $billed_oz - 1);
      return $first_oz_cost + ($additional_oz * $additional_oz_cost);
    }

    /**
     * Calculate total order weight in ounces using LiteCart's built-in
     * product weight (weight + weight_class) on each cart item.
     * Returns float on success, or null if any item is missing/invalid weight.
     */
    public function calculate_total_oz($items) {
      $total_oz = 0.0;

      foreach ($items as $item) {
        $item_oz = $this->get_item_weight_oz($item);

        // If any item is missing a weight, do not offer this shipping method.
        if ($item_oz === null) {
          return null;
        }

        $total_oz += $item_oz * (float)($item['quantity'] ?? 0);
      }

      return $total_oz;
    }

    /**
     * Eligibility rule: total weight must be > 0 and strictly less than the max.
     */
    public static function is_eligible_total($total_oz, $max_oz) {
      if (!is_numeric($total_oz) || !is_numeric($max_oz)) return false;
      $total_oz = (float)$total_oz;
      $max_oz = (float)$max_oz;
      if ($max_oz <= 0) return false;
      return $total_oz > 0 && $total_oz < $max_oz;
    }

    /**
     * Resolve per-item weight in ounces from the built-in cart item fields.
     * Returns float ounces, or null if missing/invalid/unconvertible.
     */
    public function get_item_weight_oz($item) {
      if (!is_array($item)) return null;

      $weight = isset($item['weight']) ? (float)$item['weight'] : 0.0;
      $class = isset($item['weight_class']) ? trim((string)$item['weight_class']) : '';

      if ($weight <= 0 || $class === '') return null;

      $oz = $this->convert_to_oz($weight, $class);
      if ($oz === null || $oz <= 0) return null;

      return (float)$oz;
    }

    /**
     * Convert a weight value to ounces using LiteCart's weight library.
     */
    protected function convert_to_oz($value, $class) {
      if (!class_exists('weight') || !method_exists('weight', 'convert')) return null;

      $converted = weight::convert((float)$value, $class, 'oz');
      if ($converted === null || $converted === false || !is_numeric($converted)) return null;

      return (float)$converted;
    }

    public static function format_oz($oz) {
      $s = rtrim(rtrim(number_format((float)$oz, 2, '.', ''), '0'), '.');
      return $s === '' ? '0' : $s;
    }

    /**
     * Parse an ounce value entered as a decimal ('0.5'), a fraction
     * ('1/2'), or a mixed number ('1 1/2' / '1-1/2').
     * Returns float ounces, or null if unparseable.
     */
    public static function parse_oz_value($value) {
      if (is_numeric($value)) return (float)$value;
      if (!is_string($value)) return null;

      $value = trim($value);
      if ($value === '') return null;

      if (preg_match('#^(?:(\d+)[\s\-]+)?(\d+)\s*/\s*(\d+)$#', $value, $m)) {
        $denominator = (int)$m[3];
        if ($denominator === 0) return null;
        $whole = (isset($m[1]) && $m[1] !== '') ? (int)$m[1] : 0;
        return $whole + ((int)$m[2] / $denominator);
      }

      return null;
    }

    /**
     * Format an ounce value (in eighths) as a fraction string,
     * e.g. 0 -> '0', 0.5 -> '1/2', 1.5 -> '1 1/2'.
     */
    public static function format_fraction_oz($value) {
      if (!is_numeric($value)) return '0';

      $value = (float)$value;
      $whole = (int)floor($value);
      $eighths = (int)round(($value - $whole) * 8);
      if ($eighths === 8) { $whole++; $eighths = 0; }
      if ($eighths === 0) return (string)$whole;

      $divisor = self::gcd($eighths, 8);
      $numerator = intdiv($eighths, $divisor);
      $denominator = intdiv(8, $divisor);

      return ($whole > 0 ? $whole . ' ' : '') . $numerator . '/' . $denominator;
    }

    private static function gcd($a, $b) {
      while ($b) { list($a, $b) = [$b, $a % $b]; }
      return $a;
    }

    /**
     * Build a quoted, comma-separated fraction option list (in eighths)
     * for a LiteCart select() setting function string.
     */
    private static function fraction_select_options($eighths_list) {
      $labels = [];
      foreach ($eighths_list as $eighths) {
        $labels[] = '"' . self::format_fraction_oz($eighths / 8) . '"';
      }
      return implode(',', $labels);
    }

    public function settings() {
      return [
        [
          'key' => 'status',
          'default_value' => '1',
          'title' => language::translate(__CLASS__.':title_status', 'Status'),
          'description' => language::translate(__CLASS__.':description_status', 'Enable or disable USPS First Class Mail.'),
          'function' => 'toggle("e/d")',
        ],
        [
          'key' => 'icon',
          'default_value' => 'images/forever-stamp.jpg',
          'title' => language::translate(__CLASS__.':title_icon', 'Icon'),
          'description' => language::translate(__CLASS__.':description_icon', 'Path to an image to be displayed (default: forever-stamp.jpg).'),
          'function' => 'text()',
        ],
        [
          'key' => 'letter_weight_margin_oz',
          'default_value' => '0.5',
          'title' => language::translate(__CLASS__.':title_letter_weight_margin_oz', 'Letter Packaging Weight Margin (oz)'),
          'description' => language::translate(__CLASS__.':description_letter_weight_margin_oz', 'Ounces reserved for letter packaging weight'),
          'function' => 'decimal()',
        ],
        [
          'key' => 'letter_size_margin_in',
          'default_value' => '0',
          'title' => language::translate(__CLASS__.':title_letter_size_margin_in', 'Letter Size Margin (in)'),
          'description' => language::translate(__CLASS__.':description_letter_size_margin_in', 'Inches reserved for letter packaging size'),
          'function' => 'decimal()',
        ],
        [
          'key' => 'flat_weight_margin_oz',
          'default_value' => '1',
          'title' => language::translate(__CLASS__.':title_flat_weight_margin_oz', 'Flats Packaging Weight Margin (oz)'),
          'description' => language::translate(__CLASS__.':description_flat_weight_margin_oz', 'Ounces reserved for flats packaging weight'),
          'function' => 'decimal()',
        ],
        [
          'key' => 'flat_size_margin_in',
          'default_value' => '0.25',
          'title' => language::translate(__CLASS__.':title_flat_size_margin_in', 'Flats Size Margin (in)'),
          'description' => language::translate(__CLASS__.':description_flat_size_margin_in', 'Inches reserved for flats packaging size'),
          'function' => 'decimal()',
        ],
        [
          'key' => 'allow_letters',
          'default_value' => '1',
          'title' => language::translate(__CLASS__.':title_allow_letters', 'Allow Letters'),
          'description' => language::translate(__CLASS__.':description_allow_letters', 'Allow USPS First-Class Mail letters (up to 11-1/2 in long, 6-1/8 in high, 1/4 in thick, and 3.5 oz).'),
          'function' => 'toggle("y/n")',
        ],
        [
          'key' => 'allow_flats',
          'default_value' => '1',
          'title' => language::translate(__CLASS__.':title_allow_flats', 'Allow Flats'),
          'description' => language::translate(__CLASS__.':description_allow_flats', 'Allow USPS First-Class Mail flats (exceed at least one letter limit, but up to 15 in long, 12 in high, 3/4 in thick, and 13 oz). Not to be confused with First-Class Package Service which was discontinued in 2023.'),
          'function' => 'toggle("y/n")',
        ],
        [
          'key' => 'disclaimer',
          'default_value' => 'By selecting this option, you acknowledge that First-Class Mail does not include tracking.',
          'title' => language::translate(__CLASS__.':title_disclaimer', 'Disclaimer'),
          'description' => language::translate(__CLASS__.':description_disclaimer', 'Optional notice shown below the shipping option description.'),
          'function' => 'text()',
        ],
        [
          'key' => 'first_oz_cost',
          'default_value' => '0.82',
          'title' => language::translate(__CLASS__.':title_first_oz_cost', 'First Ounce Cost'),
          'description' => language::translate(__CLASS__.':description_first_oz_cost', 'Postage cost for the first ounce (or fraction). Default: 0.82.'),
          'function' => 'decimal()',
        ],
        [
          'key' => 'additional_oz_cost',
          'default_value' => '0.29',
          'title' => language::translate(__CLASS__.':title_additional_oz_cost', 'Additional Ounce Cost'),
          'description' => language::translate(__CLASS__.':description_additional_oz_cost', 'Postage cost for each additional ounce (or fraction). Default: 0.29.'),
          'function' => 'decimal()',
        ],
        [
          'key' => 'handling_fee',
          'default_value' => '0',
          'title' => language::translate(__CLASS__.':title_handling_fee', 'Handling Fee'),
          'description' => language::translate(__CLASS__.':description_handling_fee', 'Handling fee added once to the calculated postage.'),
          'function' => 'decimal()',
        ],
        [
          'key' => 'geo_zone_id',
          'default_value' => '',
          'title' => language::translate(__CLASS__.':title_geo_zone', 'Geo Zone'),
          'description' => language::translate(__CLASS__.':description_geo_zone', 'Limit availability to this geo zone. Leave empty for all zones.'),
          'function' => 'geo_zone()',
        ],
        [
          'key' => 'tax_class_id',
          'default_value' => '',
          'title' => language::translate(__CLASS__.':title_tax_class', 'Tax Class'),
          'description' => language::translate(__CLASS__.':description_tax_class', 'The tax class for the shipping cost.'),
          'function' => 'tax_class()',
        ],
        [
          'key' => 'priority',
          'default_value' => '0',
          'title' => language::translate(__CLASS__.':title_priority', 'Priority'),
          'description' => language::translate(__CLASS__.':description_priority', 'Process this module by the given priority value.'),
          'function' => 'number()',
        ],
      ];
    }

    public function install() {}

    public function uninstall() {}
  }
