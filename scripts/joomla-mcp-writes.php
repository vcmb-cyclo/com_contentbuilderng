<?php

/** MCP write regressions on the disposable Joomla CI installation. */
declare(strict_types=1);

define('_JEXEC', 1);
define('JPATH_BASE', '/var/www/html');
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
require JPATH_BASE . '/includes/defines.php';
require JPATH_BASE . '/includes/framework.php';

use CB\Component\Contentbuilderng\Administrator\Mcp\McpCatalog;
use CB\Component\Contentbuilderng\Administrator\Mcp\McpConfigWriter;
use CB\Component\Contentbuilderng\Administrator\Model\FormModel;
use CB\Component\Contentbuilderng\Administrator\Model\StorageModel;
use CB\Component\Contentbuilderng\Administrator\Service\DirectStorageFormProvisioningService;
use CB\Component\Contentbuilderng\Administrator\Service\StorageFieldService;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;

$container = Factory::getContainer();
$container->alias('session.web', 'session.web.administrator')->alias('session', 'session.web.administrator')
    ->alias(Joomla\Session\SessionInterface::class, 'session.web.administrator');
$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage($container->get(LanguageFactoryInterface::class)->createLanguage('en-GB', false));
$app->createExtensionNamespaceMap();
$db = $container->get(DatabaseInterface::class);
$adminId = (int) $db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id = 8')->loadResult();
$app->loadIdentity($container->get(UserFactoryInterface::class)->loadUserById($adminId));
$component = $app->bootComponent('com_contentbuilderng');
$app->getLanguage()->load('com_contentbuilderng', JPATH_ADMINISTRATOR . '/components/com_contentbuilderng');
$mvc = $component->getMVCFactory();
$forms = $mvc->createModel('Form', 'Administrator', ['ignore_request' => true]);
if (!$forms instanceof FormModel) {
    throw new RuntimeException('The view model is unavailable.');
}
$catalog = new McpCatalog($db);
$writer = new McpConfigWriter(
    $db,
    $catalog,
    static function () use ($mvc): StorageModel {
        $model = $mvc->createModel('Storage', 'Administrator', ['ignore_request' => true]);
        if (!$model instanceof StorageModel) {
            throw new RuntimeException('The storage model is unavailable.');
        }
        return $model;
    },
    $component->getContainer()->get(StorageFieldService::class),
    $component->getContainer()->get(DirectStorageFormProvisioningService::class),
    $forms
);
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$name = 'mcp_regression_' . bin2hex(random_bytes(6));
$storageId = 0;
$viewId = 0;

try {
    $storageId = $writer->createStorage($name, 'MCP regression', [['name' => 'initial', 'sql_type' => 'text']]);
    $provisioned = $writer->provisionView($storageId);
    $viewId = $provisioned['id'];
    $view = $catalog->getView($viewId);
    $check($provisioned['created'] && $view !== null && $view['version'] === 1, 'The initial MCP view was not versioned.');
    $element = array_values(array_filter($view['elements'], static fn (array $row): bool => $row['type'] === 'text'))[0];
    $writer->updateView($viewId, [], [['id' => $element['id'], 'search_include' => false]], $app->getIdentity());
    $before = $catalog->getView($viewId);
    $writer->provisionView($storageId);
    $check($catalog->getView($viewId) === $before, 'An unchanged provision overwrote options or created a version.');

    // Same process, as for several tool calls in a legacy MCP batch.
    $writer->addFields($storageId, [['name' => 'additional', 'sql_type' => 'text']]);
    $writer->provisionView($storageId);
    $after = $catalog->getView($viewId);
    $check($after['version'] === $before['version'] + 1, 'Provisioning a new field did not create a version.');
    $check(count($after['elements']) === count($before['elements']) + 1, 'The new field was not synchronized.');
    $oldElement = array_values(array_filter($after['elements'], static fn (array $row): bool => $row['id'] === $element['id']))[0];
    $check($oldElement['search_include'] === false, 'The chosen search setting was overwritten.');

    $itemId = 'com_contentbuilderng.form.' . $viewId;
    $history = $db->setQuery($db->createQuery()->select('*')->from('#__history')
        ->where('item_id = ' . $db->quote($itemId))->order('version_id'))->loadAssocList();
    $check(count($history) === 3 && (int) $history[0]['keep_forever'] === 1, 'The origin or change history is missing.');
    $last = $history[count($history) - 1];
    $snapshot = json_decode($last['version_data'], true, 512, JSON_THROW_ON_ERROR);
    $check($last['version_note'] === McpConfigWriter::VERSION_NOTE && count($snapshot['cb_elements']) === count($after['elements']), 'The final snapshot does not contain the new elements.');
} finally {
    if ($viewId > 0) {
        $db->setQuery('DELETE FROM #__history WHERE item_id = ' . $db->quote('com_contentbuilderng.form.' . $viewId))->execute();
        foreach (['elements', 'list_states', 'forms'] as $table) {
            $column = $table === 'forms' ? 'id' : 'form_id';
            $db->setQuery('DELETE FROM #__contentbuilderng_' . $table . ' WHERE ' . $column . ' = ' . $viewId)->execute();
        }
    }
    if ($storageId > 0) {
        $db->setQuery('DELETE FROM #__contentbuilderng_storage_fields WHERE storage_id = ' . $storageId)->execute();
        $db->setQuery('DELETE FROM #__contentbuilderng_storages WHERE id = ' . $storageId)->execute();
        $db->setQuery('DROP TABLE IF EXISTS ' . $db->quoteName('#__' . $name))->execute();
    }
}

echo "MCP provisioning history and existing search options passed.\n";
