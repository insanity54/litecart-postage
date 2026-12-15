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
      $this->description = language::translate(__CLASS__.':description', 'Offers USPS First-Class Mail letters and flats for eligible orders') . '<br><br>'
        . '<strong>'. language::translate(__CLASS__.':title_usps_rules', 'USPS rules (admin note)') .'</strong><br>'
        . language::translate(__CLASS__.':text_usps_rules_intro', 'Size determines whether a piece is a letter or a flat; weight then determines whether it qualifies for that category:') . '<br>'
        . '&#8226; '. language::translate(__CLASS__.':text_usps_rule_letter', 'Letters: rectangular, up to 11-1/2" long, 6-1/8" high, 1/4" thick, and 3.5 oz.') .'<br>'
        . '&#8226; '. language::translate(__CLASS__.':text_usps_rule_flat', 'Flats: exceed at least one letter limit, but no more than 15" long, 12" high, or 3/4" thick, up to 13 oz; must be rectangular, flexible (not rigid), and uniformly thick.') .'<br>'
        . '&#8226; '. language::translate(__CLASS__.':text_usps_rule_package', 'Rigid, lumpy, square, or vertical letters (or letters with clasps, string, or buttons) are nonmachinable: they still mail as letters, with a $0.49 surcharge (currently), not at package prices. Flats that are rigid, nonrectangular, not uniformly thick, or exceed the flat maxima are charged package prices.') .'<br><br>'
        . language::translate(__CLASS__.':text_usps_rules_note', 'This module checks that each item fits in your letter envelope or large envelope (flats), and that the envelope itself meets USPS size and weight limits. It cannot detect rigidity, uneven thickness, or other nonmachinable characteristics, so confirm those manually — they can add a surcharge to a letter or cause a large envelope (flats) to be charged package prices.');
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

      // USPS category is determined by which envelope the items fit in:
      // letter-envelope pieces are letters; flat-envelope-only pieces are
      // flats. Missing dims or no fitting envelope => ineligible.
      $mail_class = $this->classify_mailpiece($items);
      if ($mail_class === null) return;

      if ($mail_class === 'letter') {
        if (!$this->allows_letters()) return;
        $weight_limit_oz = self::USPS_LETTER_MAX_OZ;
        $envelope_weight_oz = $this->get_letter_envelope_weight_oz();
      } else {
        if (!$this->allows_flats()) return;
        $weight_limit_oz = self::USPS_MAX_OZ;
        $envelope_weight_oz = $this->get_flat_envelope_weight_oz();
      }

      // Envelope weight is added to the product weight before comparing
      // against the category's USPS weight limit.
      if (!$this->is_eligible_total($total_oz + $envelope_weight_oz, $weight_limit_oz)) return;

      $cost = $this->calculate_shipping_cost($total_oz);
      if ($cost === null) return;

      $effective_max_oz = max(0.0, $weight_limit_oz - $envelope_weight_oz);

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

    /**
     * Envelope dimensions in inches, sorted largest → smallest
     * ([length, height, thickness]). Defaults are the USPS category
     * maxima, so an unconfigured module accepts anything physically
     * mailable in that category.
     */
    public function get_letter_envelope_in() {
      return $this->resolve_envelope_in('letter', [
        self::USPS_LETTER_MAX_LENGTH_IN,
        self::USPS_LETTER_MAX_HEIGHT_IN,
        self::USPS_LETTER_MAX_THICKNESS_IN,
      ]);
    }

    public function get_flat_envelope_in() {
      return $this->resolve_envelope_in('flat', [
        self::USPS_MAX_LENGTH_IN,
        self::USPS_MAX_HEIGHT_IN,
        self::USPS_MAX_THICKNESS_IN,
      ]);
    }

    /**
     * Resolve an envelope's dimensions. Falls back to deriving the
     * envelope from legacy size-margin settings (USPS limit minus
     * margin) when envelope keys are absent, then to the USPS maxima.
     */
    protected function resolve_envelope_in($category, $usps_limits) {
      $keys = [
        $category . '_envelope_length_in',
        $category . '_envelope_height_in',
        $category . '_envelope_thickness_in',
      ];

      $values = [];
      foreach ($keys as $key) {
        if (!isset($this->settings[$key]) || !is_numeric($this->settings[$key]) || (float)$this->settings[$key] <= 0) {
          $values = null;
          break;
        }
        $values[] = (float)$this->settings[$key];
      }

      if ($values === null) {
        $margin = null;
        foreach ([$category . '_size_margin_in', 'size_margin_in'] as $margin_key) {
          if (isset($this->settings[$margin_key]) && is_numeric($this->settings[$margin_key])) {
            $margin = max(0.0, (float)$this->settings[$margin_key]);
            break;
          }
        }
        $values = ($margin !== null)
          ? [
              max(0.0, $usps_limits[0] - $margin),
              max(0.0, $usps_limits[1] - $margin),
              max(0.0, $usps_limits[2] - $margin),
            ]
          : $usps_limits;
      }

      rsort($values);
      return $values;
    }

    public function get_letter_envelope_weight_oz() {
      return $this->resolve_envelope_weight_oz('letter', 0.5);
    }

    public function get_flat_envelope_weight_oz() {
      return $this->resolve_envelope_weight_oz('flat', 1.0);
    }

    /**
     * Resolve an envelope's empty weight in ounces. Falls back to the
     * legacy weight-margin settings (which reserve the same ounces for
     * packaging), then to the given default.
     */
    protected function resolve_envelope_weight_oz($category, $default) {
      foreach ([$category . '_envelope_weight_oz', $category . '_weight_margin_oz', 'weight_margin_oz'] as $key) {
        if (isset($this->settings[$key])) {
          $weight = self::parse_oz_value($this->settings[$key]);
          if ($weight !== null) {
            return max(0.0, min($weight, self::USPS_MAX_OZ));
          }
        }
      }
      return $default;
    }

    public function get_effective_max_weight_oz() {
      $max = self::USPS_MAX_OZ - $this->get_flat_envelope_weight_oz();
      return $max > 0 ? $max : 0.0;
    }

    public function get_effective_letter_max_weight_oz() {
      $max = self::USPS_LETTER_MAX_OZ - $this->get_letter_envelope_weight_oz();
      return $max > 0 ? $max : 0.0;
    }

    /**
     * Validate envelope settings against the USPS maxima. Returns a list
     * of human-readable errors (empty when valid): every envelope
     * dimension must be a positive number, the sorted dimensions must not
     * exceed the USPS category maxima, and the envelope weight must be
     * under the category weight limit. Used to reject oversized envelopes
     * when the admin saves module settings.
     */
    public static function validate_envelope_settings($settings) {
      if (!is_array($settings)) $settings = [];

      $categories = [
        'letter' => [
          'noun' => 'Letter envelope',
          'limits' => [self::USPS_LETTER_MAX_LENGTH_IN, self::USPS_LETTER_MAX_HEIGHT_IN, self::USPS_LETTER_MAX_THICKNESS_IN],
          'max_oz' => self::USPS_LETTER_MAX_OZ,
        ],
        'flat' => [
          'noun' => 'Large envelope (flats)',
          'limits' => [self::USPS_MAX_LENGTH_IN, self::USPS_MAX_HEIGHT_IN, self::USPS_MAX_THICKNESS_IN],
          'max_oz' => self::USPS_MAX_OZ,
        ],
      ];

      $errors = [];

      foreach ($categories as $category => $config) {
        $dims = [];
        $dims_valid = true;

        foreach (['length', 'height', 'thickness'] as $side) {
          $value = $settings[$category . '_envelope_' . $side . '_in'] ?? null;
          if (!is_numeric($value) || (float)$value <= 0) {
            $errors[] = $config['noun'] . ' ' . $side . ' must be a number greater than 0.';
            $dims_valid = false;
          } else {
            $dims[] = (float)$value;
          }
        }

        if ($dims_valid) {
          $sorted = $dims;
          rsort($sorted);
          $limits = $config['limits'];
          if ($sorted[0] > $limits[0] || $sorted[1] > $limits[1] || $sorted[2] > $limits[2]) {
            $errors[] = $config['noun'] . ' ('
              . implode(' × ', array_map([self::class, 'format_dimension'], $sorted)) . ' in) exceeds the USPS maxima ('
              . implode(' × ', array_map([self::class, 'format_dimension'], $limits)) . ' in).';
          }
        }

        $weight = $settings[$category . '_envelope_weight_oz'] ?? null;
        if (!is_numeric($weight) || (float)$weight < 0) {
          $errors[] = $config['noun'] . ' weight must be a number (0 or more).';
        } elseif ((float)$weight >= $config['max_oz']) {
          $errors[] = $config['noun'] . ' weight must be under the ' . self::format_dimension($config['max_oz']) . ' oz USPS limit.';
        }
      }

      return $errors;
    }

    private static function format_dimension($value) {
      $s = rtrim(rtrim(number_format((float)$value, 4, '.', ''), '0'), '.');
      return $s === '' ? '0' : $s;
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
     * Classify the mailpiece as 'letter' or 'flat' using the configured
     * envelopes.
     *
     * The item must fit inside the envelope, and the envelope as mailed
     * must itself satisfy USPS limits: a piece in the letter envelope is
     * a letter (<= 11-1/2 x 6-1/8 x 1/4 in); a piece that only fits the
     * large envelope (flats), but within its limits (15 x 12 x 3/4 in), is a
     * flat; anything else would be a package (ineligible here). Items
     * are checked individually; if any item needs the large envelope (flats),
     * the mailpiece is a flat. Missing/invalid dimensions make the
     * mailpiece ineligible (null). Weight eligibility is checked
     * separately against the category limit, using the envelope weight.
     */
    public function classify_mailpiece($items) {
      $letter_envelope = $this->get_letter_envelope_in();
      $flat_envelope = $this->get_flat_envelope_in();

      // The mailed piece is the envelope itself, so the envelope must
      // stay within the USPS limits of its category to count as such.
      $letter_envelope_ok = $letter_envelope[0] <= self::USPS_LETTER_MAX_LENGTH_IN
        && $letter_envelope[1] <= self::USPS_LETTER_MAX_HEIGHT_IN
        && $letter_envelope[2] <= self::USPS_LETTER_MAX_THICKNESS_IN;
      $flat_envelope_ok = $flat_envelope[0] <= self::USPS_MAX_LENGTH_IN
        && $flat_envelope[1] <= self::USPS_MAX_HEIGHT_IN
        && $flat_envelope[2] <= self::USPS_MAX_THICKNESS_IN;

      $mail_class = 'letter';

      foreach ($items as $item) {
        $dims = $this->get_item_dimensions_in($item);
        if ($dims === null) return null;

        // Normalize so largest side is length, middle height, smallest thickness.
        $sides = $dims;
        rsort($sides);

        if ($letter_envelope_ok && self::fits_in_envelope($sides, $letter_envelope)) {
          continue;
        }

        if ($flat_envelope_ok && self::fits_in_envelope($sides, $flat_envelope)) {
          $mail_class = 'flat';
          continue;
        }

        return null;
      }

      return $mail_class;
    }

    /**
     * True when sorted item sides fit within sorted envelope sides.
     */
    public static function fits_in_envelope($sides, $envelope) {
      return $sides[0] <= $envelope[0]
        && $sides[1] <= $envelope[1]
        && $sides[2] <= $envelope[2];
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
          'key' => 'letter_envelope_length_in',
          'default_value' => '11.5',
          'title' => language::translate(__CLASS__.':title_letter_envelope_length_in', 'Letter Envelope Length (in)'),
          'description' => language::translate(__CLASS__.':description_letter_envelope_length_in', 'Outer length of your letter envelope'),
          'function' => 'decimal()',
        ],
        [
          'key' => 'letter_envelope_height_in',
          'default_value' => '6.125',
          'title' => language::translate(__CLASS__.':title_letter_envelope_height_in', 'Letter Envelope Height (in)'),
          'description' => language::translate(__CLASS__.':description_letter_envelope_height_in', 'Outer height of your letter envelope'),
          'function' => 'decimal()',
        ],
        [
          'key' => 'letter_envelope_thickness_in',
          'default_value' => '0.25',
          'title' => language::translate(__CLASS__.':title_letter_envelope_thickness_in', 'Letter Envelope Thickness (in)'),
          'description' => language::translate(__CLASS__.':description_letter_envelope_thickness_in', 'Thickest contents your letter envelope can hold'),
          'function' => 'decimal()',
        ],
        [
          'key' => 'letter_envelope_weight_oz',
          'default_value' => '0.5',
          'title' => language::translate(__CLASS__.':title_letter_envelope_weight_oz', 'Letter Envelope Weight (oz)'),
          'description' => language::translate(__CLASS__.':description_letter_envelope_weight_oz', 'Empty weight of your letter envelope'),
          'function' => 'decimal()',
        ],
        [
          'key' => 'flat_envelope_length_in',
          'default_value' => '15',
          'title' => language::translate(__CLASS__.':title_flat_envelope_length_in', 'Large Envelope (flats) Length (in)'),
          'description' => language::translate(__CLASS__.':description_flat_envelope_length_in', 'Outer length of your large envelope (flats)'),
          'function' => 'decimal()',
        ],
        [
          'key' => 'flat_envelope_height_in',
          'default_value' => '12',
          'title' => language::translate(__CLASS__.':title_flat_envelope_height_in', 'Large Envelope (flats) Height (in)'),
          'description' => language::translate(__CLASS__.':description_flat_envelope_height_in', 'Outer height of your large envelope (flats)'),
          'function' => 'decimal()',
        ],
        [
          'key' => 'flat_envelope_thickness_in',
          'default_value' => '0.75',
          'title' => language::translate(__CLASS__.':title_flat_envelope_thickness_in', 'Large Envelope (flats) Thickness (in)'),
          'description' => language::translate(__CLASS__.':description_flat_envelope_thickness_in', 'Thickest contents your large envelope (flats) can hold'),
          'function' => 'decimal()',
        ],
        [
          'key' => 'flat_envelope_weight_oz',
          'default_value' => '1',
          'title' => language::translate(__CLASS__.':title_flat_envelope_weight_oz', 'Large Envelope (flats) Weight (oz)'),
          'description' => language::translate(__CLASS__.':description_flat_envelope_weight_oz', 'Empty weight of your large envelope (flats)'),
          'function' => 'decimal()',
        ],
        [
          'key' => 'allow_letters',
          'default_value' => '1',
          'title' => language::translate(__CLASS__.':title_allow_letters', 'Allow Letters'),
          'description' => language::translate(__CLASS__.':description_allow_letters', 'Allow USPS First-Class Mail letters (rectangular, up to 11-1/2 in long, 6-1/8 in high, 1/4 in thick, and 3.5 oz).'),
          'function' => 'toggle("y/n")',
        ],
        [
          'key' => 'allow_flats',
          'default_value' => '1',
          'title' => language::translate(__CLASS__.':title_allow_flats', 'Allow Flats'),
          'description' => language::translate(__CLASS__.':description_allow_flats', 'Allow USPS First-Class Mail flats (rectangular, flexible, and uniformly thick; exceed at least one letter limit, but up to 15 in long, 12 in high, 3/4 in thick, and 13 oz). Not to be confused with First-Class Package Service which was discontinued in 2023.'),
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
