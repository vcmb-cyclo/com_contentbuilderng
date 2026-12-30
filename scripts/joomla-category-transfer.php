<?php

/** Category transfer regression on the disposable Joomla CI installation. */
declare(strict_types=1);

define('_JEXEC', 1);
define('JPATH_BASE', '/var/www/html');
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_URI'] = '/index.php';
require JPATH_BASE . '/includes/defines.php';
require JPATH_BASE . '/includes/framework.php';

use CB\Component\Contentbuilderng\Administrator\Service\FormCategoryService;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Table\Category;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

$container = Factory::getContainer();
$container->alias('session.web', 'session.web.site')->alias('session', 'session.web.site')
    ->alias(Joomla\Session\SessionInterface::class, 'session.web.site');
$app = $container->get(SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage($container->get(LanguageFactoryInterface::class)->createLanguage('en-GB', false));
$app->createExtensionNamespaceMap();
$app->loadIdentity(new User());
$app->bootComponent('com_contentbuilderng');
$db = $container->get(DatabaseInterface::class);
$service = new FormCategoryService($db);
$suffix = bin2hex(random_bytes(6));
$roots = [];
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};

try {
    $path = [['alias' => 'transfer-' . $suffix, 'title' => 'Transfer root'], ['alias' => 'child', 'title' => 'Child']];
    [$source] = $service->remapImportedForms([['name' => 'test', '_category_path' => $path]]);
    $sourceId = (int) $source['catid'];
    $exported = $service->exportPath($sourceId);
    $check($exported === $path, 'The exported category hierarchy changed.');
    $root = $db->setQuery($db->createQuery()->select('parent_id')->from('#__categories')->where('id = ' . $sourceId))->loadResult();
    $roots[] = (int) $root;
    $table = new Category($db);
    $check($table->load((int) $root) && $table->delete((int) $root), 'Could not remove source fixture: ' . $table->getError());

    [$target] = $service->remapImportedForms([['name' => 'test', 'catid' => $sourceId, '_category_path' => $exported]]);
    $targetId = (int) $target['catid'];
    $roots[] = (int) $db->setQuery($db->createQuery()->select('parent_id')->from('#__categories')->where('id = ' . $targetId))->loadResult();
    $check($targetId !== $sourceId, 'The numeric source category ID was retained.');
    $check($service->exportPath($targetId) === $exported, 'The imported hierarchy changed.');
    $check(!isset($target['_category_path']), 'Transfer metadata leaked into form data.');

    $legacy = [['name' => 'first', 'tag' => 'Team A ' . $suffix], ['name' => 'second', 'tag' => 'Team-A ' . $suffix]];
    $mapped = $service->remapImportedForms($legacy);
    foreach ($mapped as $row) {
        $roots[] = (int) $row['catid'];
    }
    $check($mapped[0]['catid'] !== $mapped[1]['catid'], 'Distinct old tags were merged.');
    $check($service->remapImportedForms($legacy) === $mapped, 'Repeated import created different categories.');
} finally {
    foreach (array_unique($roots) as $id) {
        $table = new Category($db);
        if ($table->load($id)) {
            $table->delete($id);
        }
    }
}

echo "Category hierarchy transfer and legacy tag collisions passed.\n";
