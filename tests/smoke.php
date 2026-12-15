<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../includes/modules/shipping/sm_usps_first_class.inc.php';

if (!class_exists('sm_usps_first_class')) {
  fwrite(STDERR, "class missing\n");
  exit(1);
}

$m = new ReflectionClass('sm_usps_first_class');
foreach (['options', 'settings', 'install', 'uninstall'] as $method) {
  if (!$m->hasMethod($method)) {
    fwrite(STDERR, "missing method {$method}\n");
    exit(1);
  }
}

echo "SMOKE OK\n";
