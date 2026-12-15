<?php
declare(strict_types=1);

// Minimal stubs so the module file can be required and logic tested without LiteCart.

if (!class_exists('language')) {
  class language {
    public static $selected = ['code' => 'en', 'charset' => 'UTF-8', 'decimal_point' => '.', 'thousands_sep' => ','];
    public static function translate($code, $default = null, $language_code = null) { return $default; }
  }
}

if (!class_exists('database')) {
  class database {
    public static function query($sql) { return $sql; }
    public static function fetch($result) { return false; }
    public static function input($value) { return addslashes((string)$value); }
  }
}

if (!defined('DB_TABLE_PREFIX')) {
  define('DB_TABLE_PREFIX', 'lc_');
}

if (!class_exists('reference')) {
  class reference {
    public static function country($code) { return new class { public function in_geo_zone($id, $address) { return true; } }; }
  }
}

// Minimal weight converter stub mirroring the units LiteCart supports.
if (!class_exists('weight')) {
  class weight {
    public static $classes = [
      'kg'  => 1.0,
      'g'   => 1000.0,
      'oz'  => 35.274,
      'lb'  => 2.2046,
      'st'  => 0.1575,
      'dwt' => 643.01493137256,
    ];

    public static function convert($value, $from, $to) {
      if ((float)$value == 0) return 0;
      if ($from == $to) return (float)$value;
      if (!isset(self::$classes[$from]) || !isset(self::$classes[$to])) return null;
      return (float)$value * (self::$classes[$to] / self::$classes[$from]);
    }
  }
}

// Minimal length converter stub mirroring LiteCart's length classes.
if (!class_exists('length')) {
  class length {
    public static $classes = [
      'm'  => ['value' => 1.0],
      'cm' => ['value' => 100.0],
      'mm' => ['value' => 1000.0],
      'in' => ['value' => 39.37],
      'ft' => ['value' => 3.2808],
      'yd' => ['value' => 1.0936133],
    ];

    public static function convert($value, $from, $to) {
      if ((float)$value == 0) return 0;
      if ($from == $to) return (float)$value;
      if (!isset(self::$classes[$from]) || !isset(self::$classes[$to])) return null;
      return (float)$value * (self::$classes[$to]['value'] / self::$classes[$from]['value']);
    }
  }
}

function assert_true($cond, string $message): void {
  if (!$cond) {
    fwrite(STDERR, "FAIL: {$message}\n");
    exit(1);
  }
}

function assert_same($expected, $actual, string $message): void {
  if ($expected !== $actual) {
    fwrite(STDERR, "FAIL: {$message}\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true) . "\n");
    exit(1);
  }
}

function assert_same_float(float $expected, $actual, string $message, float $delta = 0.0001): void {
  if (!is_float($actual) && !is_int($actual)) {
    fwrite(STDERR, "FAIL: {$message}\nExpected float: {$expected}\nActual: " . var_export($actual, true) . "\n");
    exit(1);
  }
  if (abs($expected - (float)$actual) > $delta) {
    fwrite(STDERR, "FAIL: {$message}\nExpected: {$expected}\nActual: {$actual}\n");
    exit(1);
  }
}
