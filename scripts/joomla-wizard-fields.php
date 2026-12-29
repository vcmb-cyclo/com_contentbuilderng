<?php

/** Count actual storage fields and preserve wizard resume state in Joomla CI. */
declare(strict_types=1);

define('_JEXEC', 1);
define('JPATH_BASE', '/var/www/html');
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
require JPATH_BASE . '/includes/defines.php';
require JPATH_BASE . '/includes/framework.php';

use CB\Component\Contentbuilderng\Administrator\Model\StorageModel;
use CB\Component\Contentbuilderng\Administrator\Service\StorageWizardService;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\Database\DatabaseInterface;

$container = Factory::getContainer();
$container->alias('session.web', 'session.web.administrator')->alias('session', 'session.web.administrator')
    ->alias(Joomla\Session\SessionInterface::class, 'session.web.administrator');
$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage($container->get(LanguageFactoryInterface::class)->createLanguage('en-GB', false));
$app->createExtensionNamespaceMap();
$app->bootComponent('com_contentbuilderng');
$db = $container->get(DatabaseInterface::class);
$service = new StorageWizardService($app);
$storage = (object) ['name' => 'wizard_' . bin2hex(random_bytes(6)), 'title' => 'Wizard test'];
$db->insertObject('#__contentbuilderng_storages', $storage, 'id');
$id = (int) $storage->id;

try {
    foreach (StorageModel::SYSTEM_FIELD_NAMES as $name) {
        $field = (object) ['storage_id' => $id, 'name' => $name, 'title' => $name];
        $db->insertObject('#__contentbuilderng_storage_fields', $field);
    }
    if ($service->countUserFields($db, $id) !== 0) {
        throw new RuntimeException('System columns were counted as user fields.');
    }

    $field = (object) ['storage_id' => $id, 'name' => 'marker', 'title' => 'Marker'];
    $db->insertObject('#__contentbuilderng_storage_fields', $field);
    if ($service->countUserFields($db, $id) !== 1) {
        throw new RuntimeException('The user field was not counted.');
    }

    $state = $service->returnToStorage(['storage_id' => $id, 'form_id' => 15]);
    if ($state['pending_storage_input'] !== ['source' => StorageWizardService::SOURCE_RESUME, 'existing_storage_id' => $id]) {
        throw new RuntimeException('The previous storage is not selected for resume.');
    }
    if ($service->countUserFields($db, $id) !== 1) {
        throw new RuntimeException('Going back changed the existing storage.');
    }
} finally {
    $db->setQuery('DELETE FROM #__contentbuilderng_storage_fields WHERE storage_id = ' . $id)->execute();
    $db->setQuery('DELETE FROM #__contentbuilderng_storages WHERE id = ' . $id)->execute();
}

echo "Wizard user-field counting and resume state passed.\n";
