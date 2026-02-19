<?php
/**
 * Adds drupal/core to vendor/composer/installed.php
 * Run: docker exec votingsystem_appserver_1 php /app/fix-installed.php
 */
$lockFile = __DIR__ . '/composer.lock';
$instFile = __DIR__ . '/vendor/composer/installed.php';

$lock = json_decode(file_get_contents($lockFile), true);
$coreData = null;
foreach ($lock['packages'] as $p) {
    if ($p['name'] === 'drupal/core') {
        $coreData = $p;
        break;
    }
}
if (!$coreData) { die('drupal/core not in composer.lock' . PHP_EOL); }

$inst = include($instFile);
if (isset($inst['versions']['drupal/core'])) {
    echo 'Already registered: ' . $inst['versions']['drupal/core']['pretty_version'] . PHP_EOL;
    exit(0);
}

$inst['versions']['drupal/core'] = [
    'pretty_version'  => $coreData['version'],
    'version'         => $coreData['version_normalized'] ?? $coreData['version'],
    'reference'       => $coreData['dist']['reference'] ?? $coreData['source']['reference'] ?? null,
    'type'            => 'drupal-core',
    'install_path'    => __DIR__ . '/vendor/composer/../../web/core',
    'aliases'         => [],
    'dev_requirement' => false,
];

$export = var_export($inst, true);
$content = "<?php\nreturn " . $export . ";\n";
file_put_contents($instFile, $content);
echo 'drupal/core ' . $coreData['version'] . ' added to installed.php' . PHP_EOL;
