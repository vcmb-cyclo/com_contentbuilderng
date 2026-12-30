<?php

/** Execute the real trash controller and Joomla article model on CI fixtures. */
declare(strict_types=1);

define('_JEXEC', 1);
define('JPATH_BASE', '/var/www/html');
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
require JPATH_BASE . '/includes/defines.php';
require JPATH_BASE . '/includes/framework.php';

use CB\Component\Contentbuilderng\Administrator\Controller\DashboardController;
use CB\Component\Contentbuilderng\Administrator\Service\TrashInventoryService;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Table\Content;
use Joomla\CMS\User\User;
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
$controller = new DashboardController(['base_path' => JPATH_ADMINISTRATOR . '/components/com_contentbuilderng'], $component->getMVCFactory(), $app, $app->getInput());
$trash = new TrashInventoryService($db);
$ids = [];
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$state = static fn (int $id): mixed => $db->setQuery('SELECT state FROM #__content WHERE id = ' . $id)->loadResult();

try {
    foreach ([-2, -2, -2, 0, -2] as $index => $published) {
        $article = (object) [
            'title' => 'CB trash regression ' . $index, 'alias' => 'cb-trash-' . bin2hex(random_bytes(6)),
            'state' => $published, 'catid' => 2, 'access' => 1, 'language' => '*',
            'introtext' => '', 'fulltext' => '', 'images' => '{}', 'urls' => '{}', 'attribs' => '{}',
            'metadata' => '{}', 'created' => gmdate('Y-m-d H:i:s'), 'created_by' => $adminId,
        ];
        $table = new Content($db);
        $table->setCurrentUser($app->getIdentity());
        $check($table->bind((array) $article) && $table->check() && $table->store(), 'Could not create article fixture.');
        $id = (int) $table->id;
        $ids[] = $id;

        // The last article is deliberately unrelated to ContentBuilder NG.
        if ($index < 4) {
            $link = (object) ['article_id' => $id, 'type' => 'com_contentbuilderng', 'form_id' => 0, 'record_id' => $index];
            $db->insertObject('#__contentbuilderng_articles', $link);
        }
    }

    $app->getInput()->set('cid', [$ids[0], $ids[3], $ids[4]]);
    $app->getInput()->post->set(Session::getFormToken(), '1');
    $controller->restoreTrash();
    $check((int) $state($ids[0]) === 0, 'Restored article is not unpublished.');
    $check((int) $state($ids[4]) === -2, 'Unrelated article was restored.');

    $app->getInput()->set('cid', [$ids[1], $ids[3], $ids[4]]);
    $controller->deleteTrash();
    $check($state($ids[1]) === null, 'Selected trashed article was not deleted.');
    $check($state($ids[3]) !== null && $state($ids[4]) !== null, 'An out-of-scope article was deleted.');

    $app->loadIdentity(new User());
    $app->getInput()->post->set(Session::getFormToken(), '1');
    $articleModel = $app->bootComponent('com_content')->getMVCFactory()->createModel('Article', 'Administrator', ['ignore_request' => true]);
    $articleModel->setCurrentUser($app->getIdentity());
    $deniedIds = [$ids[2]];
    $articleModel->delete($deniedIds);
    $check((int) $state($ids[2]) === -2, 'The article model ignored article deletion rights.');
    try {
        $controller->emptyTrash();
        throw new RuntimeException('Trash accepted an unauthorised user.');
    } catch (RuntimeException $exception) {
        $check($exception->getCode() === 403, 'Wrong access-denied outcome.');
    }
    $check((int) $state($ids[2]) === -2, 'Access denial changed the remaining trash.');

    $app->loadIdentity($container->get(UserFactoryInterface::class)->loadUserById($adminId));
    $app->getInput()->post->set(Session::getFormToken(), '1');
    $controller->emptyTrash();
    $check($state($ids[2]) === null, 'Empty trash left a generated trashed article.');
    $check($state($ids[0]) !== null && $state($ids[3]) !== null && $state($ids[4]) !== null, 'Empty trash exceeded its scope.');
    $check($trash->onlyTrashed($ids) === [], 'Deleted article links remain in the trash.');
} finally {
    foreach ($ids as $id) {
        $db->setQuery('DELETE FROM #__contentbuilderng_articles WHERE article_id = ' . $id)->execute();
        $table = new Content($db);
        if ($table->load($id)) {
            $table->delete();
        }
    }
}

echo "Trash restore, selected deletion, empty trash and access denial passed.\n";
