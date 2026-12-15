<?php

  #[AllowDynamicProperties]
  class sm_usps_first_class {
    public $id = __CLASS__;
    public $name = 'USPS First Class Mail';
    public $description = 'Offers USPS First Class Mail for eligible orders under a configurable weight limit (default 13 oz).';
    public $author = 'litecart-postage';
    public $version = '1.0.0';
    public $website = '';

    public function __construct() {
      $this->name = language::translate(__CLASS__.':title', 'USPS First Class Mail');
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

      $max_oz = $this->get_max_weight_oz();
      $total_oz = $this->calculate_total_oz($items);

      // Missing/invalid weight or not eligible => do not offer.
      if ($total_oz === null) return;
      if (!$this->is_eligible_total($total_oz, $max_oz)) return;

      $mail_class = $this->determine_mail_class($total_oz);
      if ($mail_class === null) return;

      $cost = $this->calculate_shipping_cost($total_oz);
      if ($cost === null) return;

      $title = $mail_class === 'parcel'
        ? language::translate(__CLASS__.':title_option_parcel', 'USPS First Class Parcel')
        : language::translate(__CLASS__.':title_option_letter', 'USPS First Class Mail Letter');

      if ($this->allows_parcels()) {
        $line = strtr(language::translate(__CLASS__.':description_option', 'For orders under :max oz (total: :total oz)'), [
          ':max' => self::format_oz($max_oz),
          ':total' => self::format_oz($total_oz),
        ]);
      } else {
        $line = strtr(language::translate(__CLASS__.':description_option_letter_only', 'Total weight: :total oz'), [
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

    public function get_max_weight_oz() {
      $max_oz = isset($this->settings['max_weight_oz']) ? (float)$this->settings['max_weight_oz'] : 13.0;
      if ($max_oz <= 0) $max_oz = 13.0;
      // Never exceed the USPS First-Class hard limit.
      if ($max_oz > 13.0) $max_oz = 13.0;
      return $max_oz;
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

    public function allows_parcels() {
      // Default on for backward-friendly behavior.
      return !isset($this->settings['allow_parcels']) || !empty($this->settings['allow_parcels']);
    }

    /**
     * Determine which First-Class mail class applies for a given weight.
     * - Letters: <= 3.5 oz
     * - Parcels: > 3.5 oz and < 13 oz (USPS First-Class parcel threshold)
     */
    public function determine_mail_class($total_oz) {
      if (!is_numeric($total_oz)) return null;
      $total_oz = (float)$total_oz;
      if ($total_oz <= 0) return null;

      $is_letter = $total_oz <= 3.5;
      $is_parcel = $total_oz > 3.5;

      if ($is_letter) {
        return $this->allows_letters() ? 'letter' : null;
      }

      if ($is_parcel) {
        return $this->allows_parcels() ? 'parcel' : null;
      }

      return null;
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
          'key' => 'max_weight_oz',
          'default_value' => '13',
          'title' => language::translate(__CLASS__.':title_max_weight_oz', 'Max Weight (oz)'),
          'description' => language::translate(__CLASS__.':description_max_weight_oz', 'Maximum total order weight (ounces) allowed for this method. Set below 13 oz to provide a safe buffer for packaging material (box/envelope, tape, and label). Hard limit is 13 oz.'),
          'function' => 'range(1,13,0.1)',
        ],
        [
          'key' => 'disclaimer',
          'default_value' => 'By selecting this option, you acknowledge that First-Class Mail does not include tracking.',
          'title' => language::translate(__CLASS__.':title_disclaimer', 'Disclaimer'),
          'description' => language::translate(__CLASS__.':description_disclaimer', 'Optional notice shown below the shipping option description.'),
          'function' => 'text()',
        ],
        [
          'key' => 'allow_letters',
          'default_value' => '1',
          'title' => language::translate(__CLASS__.':title_allow_letters', 'Allow Letters'),
          'description' => language::translate(__CLASS__.':description_allow_letters', 'Allow USPS First Class Mail letters (total weight up to 3.5 oz).'),
          'function' => 'toggle("y/n")',
        ],
        [
          'key' => 'allow_parcels',
          'default_value' => '1',
          'title' => language::translate(__CLASS__.':title_allow_parcels', 'Allow Parcels'),
          'description' => language::translate(__CLASS__.':description_allow_parcels', 'Allow USPS First Class parcels (total weight over 3.5 oz and under 13 oz).'),
          'function' => 'toggle("y/n")',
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
