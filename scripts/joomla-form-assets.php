<?php

/** Resolve the form editor assets with the real Joomla Web Asset Manager in CI. */
declare(strict_types=1);

define('_JEXEC', 1);
define('JPATH_BASE', '/var/www/html');
require JPATH_BASE . '/includes/defines.php';
require JPATH_BASE . '/libraries/bootstrap.php';

$registry = new Joomla\CMS\WebAsset\WebAssetRegistry();
$registry->addRegistryFile(JPATH_ROOT . '/media/system/joomla.asset.json');
$registry->addRegistryFile(JPATH_ROOT . '/media/com_contentbuilderng/joomla.asset.json');
$manager = new Joomla\CMS\WebAsset\WebAssetManager($registry);
$manager->useScript('com_contentbuilderng.form-edit-init');
$assets = $manager->getAssets('script', true);

foreach (['form-edit-init', 'form-edit-dirty-tracking', 'form-edit-dirty-editors', 'form-edit-editors'] as $name) {
    if (!isset($assets['com_contentbuilderng.' . $name])) {
        throw new RuntimeException('Editor asset was lost during dependency resolution: ' . $name);
    }
}

echo "Form editor assets resolved successfully.\n";
