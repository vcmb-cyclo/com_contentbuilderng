<?php

/**
 * @version     6.0
 * @package     ContentBuilderNG
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Plugin\System\ContentbuilderngSystem\Extension;

// No direct access
\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use CB\Component\Contentbuilderng\Administrator\Service\ArticleService;
use CB\Component\Contentbuilderng\Administrator\Helper\FormSourceFactory;

final class ContentbuilderngSystem extends CMSPlugin implements SubscriberInterface
{
    /**
     * Application object.
     *
     * @var    \Joomla\CMS\Application\CMSApplication
     * @since  5.0.0
     */
    protected $app;

    /**
     * Database object.
     *
     * @var    \Joomla\Database\DatabaseDriver
     * @since  5.0.0
     */
    protected $db;

    /** @var mixed */
    private $caching = 0;

    /**
     * True when current request is a write mutation for CB/Joomla/BF.
     * Display/read requests must not trigger synchronization work.
     */
    private function isSyncMutationRequest(): bool
    {
        $input = $this->app->getInput();
        $option = $input->getCmd('option', '');
        $task = $input->getCmd('task', '');
        $task = strtolower($task);
        $method = strtoupper((string) $input->getMethod());

        if (!in_array($option, ['com_contentbuilderng', 'com_content', 'com_breezingforms'], true)) {
            return false;
        }

        // BreezingForms submissions often do not send a Joomla "task".
        // Keep BF sync active for explicit ff_task requests and BF POST submissions.
        if ($option === 'com_breezingforms') {
            if ($input->getBool('confirmStripe')) {
                return true;
            }

            if ($input->getCmd('ff_task', '') !== '') {
                return true;
            }

            if ($method === 'POST') {
                return true;
            }
        }

        if ($task === '') {
            return false;
        }

        // Explicit CB mutation handlers.
        if ($option === 'com_contentbuilderng' && (str_starts_with($task, 'edit.') || str_starts_with($task, 'details.'))) {
            return true;
        }

        // Generic mutation tasks for Joomla content / BF.
        return (bool) preg_match('/(^|\.)(save|apply|publish|unpublish|archive|trash|delete|remove|batch)$/', $task);
    }

    /**
     * Ensure ContentBuilder NG helper classes are available for this plugin lifecycle.
     */
    private function bootstrapContentbuilder(): bool
    {
        if (class_exists(FormSourceFactory::class)) {
            return true;
        }

        $base = JPATH_ADMINISTRATOR . '/components/com_contentbuilderng';
        if (!is_dir($base)) {
            return false;
        }

        $files = [
            $base . '/src/Helper/PackedDataHelper.php',
            $base . '/src/Helper/Logger.php',
            $base . '/src/Helper/ContentbuilderngHelper.php',
            $base . '/src/Helper/FormSourceFactory.php',
        ];

        foreach ($files as $file) {
            if (!is_file($file)) {
                return false;
            }
            require_once $file;
        }

        return class_exists(FormSourceFactory::class);
    }

    /**
     * com_contentbuilderng's language files are extension-scoped only (no
     * copy under the global site/administrator language directory), so
     * Language::load('com_contentbuilderng') with no explicit base path
     * looks in the wrong place and silently fails: the plugin's messages
     * then render as their raw language keys. Normal requests to the
     * component itself don't hit this, since Joomla's own
     * ComponentDispatcher already retries with the extension-scoped path —
     * but this plugin can fire outside that dispatch (e.g. blocking a
     * com_content submission), where no such retry happens.
     */
    private function loadComponentLanguage(): void
    {
        $basePath = ($this->app->isClient('site') ? JPATH_SITE : JPATH_ADMINISTRATOR)
            . '/components/com_contentbuilderng';
        $this->app->getLanguage()->load('com_contentbuilderng', $basePath);
    }

    /** @return array<string, string> */
    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [
            'onError' => 'onError',
            'onAfterDispatch' => 'onAfterDispatch',
            'onAfterInitialise' => 'onAfterInitialise',
            'onAfterRoute' => 'onAfterRoute',
            'onBeforeRender' => 'onBeforeRender',
        ];
    }

    public function onError(\Joomla\CMS\Event\ErrorEvent $event): void
    {
        if ($this->app->getInput()->getCmd('option') !== 'com_contentbuilderng') {
            return;
        }

        $error = $event->getError();
        try {
            $code = (int) $error->getCode();
            if ($code >= 400 && $code < 500) {
                \CB\Component\Contentbuilderng\Administrator\Helper\Logger::warning('CB request refused', [
                    'status' => $code, 'exception' => $error::class, 'line' => $error->getLine(),
                ]);
            } else {
                \CB\Component\Contentbuilderng\Administrator\Helper\Logger::exception($error);
            }
        } catch (\Throwable) {
            // Joomla must still render the original error if logging fails.
        }
    }

    /** @return void */
    public function onBeforeRender()
    {
        $pluginParams = $this->params;
        //        CBCompat::getPluginParams($this, 'system', 'contentbuilderng_system');

        if ($pluginParams->def('nocache', 1)) {
            $this->app->getConfig()->set('config.caching', $this->caching);
        }

        $this->keepContentbuilderAdminMenuOpenInOptions();
        $this->restoreCategoriesBreadcrumb();

        $input = $this->app->getInput();
        if (
            $this->app->isClient('administrator')
            && $input->getCmd('option') === 'com_categories'
            && $input->getCmd('view', 'categories') === 'categories'
            && $input->getCmd('extension') === 'com_contentbuilderng'
            && $this->app->getDocument() instanceof \Joomla\CMS\Document\HtmlDocument
        ) {
            $this->app->getDocument()->getWebAssetManager()->addInlineStyle(<<<'CSS'
#adminForm > .row > * { min-width: 0; }
#categoryList :is(th, td) { padding-inline: clamp(.35rem, 1vw - .4rem, 1rem); }
#categoryList th[scope="row"] { overflow-wrap: anywhere; }
#categoryList thead th.w-10.text-center { white-space: normal; }
#adminForm .js-stools-container-bar { flex-wrap: wrap; }
CSS);
        }

        if (
            $this->app->isClient('administrator')
            && $input->getCmd('option') === 'com_categories'
            && $input->getCmd('view') === 'category'
            && $input->getCmd('layout') === 'edit'
            && $input->getCmd('extension') === 'com_contentbuilderng'
            && $this->app->getDocument() instanceof \Joomla\CMS\Document\HtmlDocument
        ) {
            $this->app->getDocument()->getWebAssetManager()->addInlineScript(<<<'JS'
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('item-form');
    const apply = document.getElementById('toolbar-apply');
    const saveClose = document.getElementById('save-group-children-save');
    const group = document.getElementById('toolbar-dropdown-save-group');
    const menu = group?.querySelector('.dropdown-menu');

    if (!form || !apply || !saveClose || !group || !menu) {
        return;
    }

    // Joomla's toolbar button reads its form when it is detached; this form has no "adminForm".
    [apply, saveClose, document.getElementById('toolbar-versions')].forEach((button) => {
        if (button) {
            button.formElement = form;
        }
    });

    // One split button: Save on the left, Save & Close and Save & New in the list.
    group.insertBefore(apply, group.firstElementChild);
    menu.insertBefore(saveClose, menu.firstElementChild);
    const closeButton = saveClose.querySelector('button');
    closeButton.className = 'button-save dropdown-item first';
    menu.querySelector('.last')?.classList.remove('first');

    // Versions sits before Close, next to the save button.
    const versions = document.getElementById('toolbar-versions');
    const cancel = document.getElementById('toolbar-cancel');

    if (versions && cancel) {
        cancel.before(versions);
    }

    const saveButtons = [
        apply.querySelector('button'),
        group.querySelector('.dropdown-toggle-split'),
        closeButton,
        ...menu.querySelectorAll('button'),
    ];
    const setEnabled = (enabled) => saveButtons.forEach((button) => {
        button.disabled = !enabled;
        button.setAttribute('aria-disabled', enabled ? 'false' : 'true');
    });
    const serialize = () => {
        const editors = Object.entries(window.Joomla?.editors?.instances ?? {})
            .map(([id, editor]) => id + '=' + editor.getValue());

        return JSON.stringify([...new FormData(form).entries()]
            .filter(([name]) => name !== 'task' && !/^[0-9a-f]{32}$/.test(name))
            .map(([name, value]) => [name, typeof value === 'string' ? value : value.name]))
            + editors.join('|');
    };

    let snapshot = serialize();
    let submitting = false;
    const refresh = () => setEnabled(submitting || serialize() !== snapshot);

    setEnabled(false);
    window.addEventListener('load', () => setTimeout(() => {
        snapshot = serialize();
        refresh();
    }, 500));
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    setInterval(refresh, 1000);
    form.addEventListener('submit', () => { submitting = true; });
    document.getElementById('toolbar')?.addEventListener('click', (event) => {
        const task = event.target.closest('joomla-toolbar-button')?.getAttribute('task') ?? '';

        if (/\.(apply|save|save2new)$/.test(task)) {
            submitting = true;
        }
    });
    window.addEventListener('beforeunload', (event) => {
        if (!submitting && serialize() !== snapshot) {
            event.preventDefault();
        }
    });
});
JS);
        }
    }

    /**
     * The Joomla Categories screens of ContentBuilder NG carry the same title as
     * the component screens: logo, linked levels and the "›" separator.
     */
    private function restoreCategoriesBreadcrumb(): void
    {
        $input = $this->app->getInput();

        if (
            !$this->app->isClient('administrator')
            || $input->getCmd('option') !== 'com_categories'
            || $input->getCmd('extension') !== 'com_contentbuilderng'
            || !($this->app->getDocument() instanceof \Joomla\CMS\Document\HtmlDocument)
        ) {
            return;
        }

        $view = $input->getCmd('view', 'categories');
        $isEdit = $view === 'category' && $input->getCmd('layout') === 'edit';

        if ($view !== 'categories' && !$isEdit) {
            return;
        }

        $link = static fn(string $label, string $url): string => '<a href="' . Route::_($url) . '">'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a>';
        $root = $link(Text::_('COM_CONTENTBUILDERNG'), 'index.php?option=com_contentbuilderng&view=dashboard');
        $listUrl = 'index.php?option=com_categories&view=categories&extension=com_contentbuilderng';

        if (!$isEdit) {
            $title = $root . ' › ' . htmlspecialchars(Text::_('JCATEGORIES'), ENT_QUOTES, 'UTF-8');
        } else {
            $id = $input->getInt('id', 0);
            $label = Text::_('JCATEGORY');

            if ($id > 0) {
                $db = $this->db;
                $name = (string) $db->setQuery(
                    $db->getQuery(true)
                        ->select($db->quoteName('title'))
                        ->from($db->quoteName('#__categories'))
                        ->where($db->quoteName('id') . ' = ' . $id)
                )->loadResult();
                $label = $name !== '' ? $name : '#' . $id;
            }

            $title = $root . ' › ' . $link(Text::_('JCATEGORIES'), $listUrl) . ' › '
                . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
                . ' <small><small>[ ' . Text::_($id > 0 ? 'COM_CONTENTBUILDERNG_EDIT' : 'COM_CONTENTBUILDERNG_NEW') . ' ]</small></small>';
        }

        $this->app->getDocument()->getWebAssetManager()->addInlineStyle(
            '.icon-logo_left{background-image:url(' . \Joomla\CMS\Uri\Uri::root(true) . '/media/com_contentbuilderng/images/logo_left.png);'
            . 'background-size:contain;background-repeat:no-repeat;background-position:center;'
            . 'display:inline-block;width:48px;height:48px;vertical-align:middle;}'
        );
        ToolbarHelper::title($title, 'logo_left');

        // Joomla's default Help button points to an empty page of its help site: use the categories help of the component.
        $helpUrl = json_encode(
            \Joomla\CMS\Uri\Uri::base() . 'index.php?option=com_contentbuilderng&view=forms&layout=categories_help&tmpl=component',
            JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
        );
        $helpTitle = json_encode(Text::_('COM_CONTENTBUILDERNG_HELP_CATEGORIES_TITLE'), JSON_HEX_TAG | JSON_HEX_AMP);
        $this->app->getDocument()->getWebAssetManager()->addInlineScript(
            "document.addEventListener('DOMContentLoaded', () => {"
            . "const help = document.querySelector('#toolbar-help .js-toolbar-help-btn');"
            . "if (help) { help.dataset.url = {$helpUrl}; help.dataset.title = {$helpTitle}; }"
            . '});'
        );
    }

    /**
     * Keep the ContentBuilder NG branch visible while Joomla renders its
     * component configuration through com_config.
     */
    private function keepContentbuilderAdminMenuOpenInOptions(): void
    {
        if (!$this->app->isClient('administrator')) {
            return;
        }

        $input = $this->app->getInput();

        $option = $input->getCmd('option');
        $isContentbuilder = $option === 'com_contentbuilderng';
        $isContentbuilderOptions = $option === 'com_config'
            && $input->getCmd('view') === 'component'
            && $input->getCmd('component') === 'com_contentbuilderng';

        if (!$isContentbuilder && !$isContentbuilderOptions) {
            return;
        }

        $document = $this->app->getDocument();

        if (!method_exists($document, 'getWebAssetManager')) {
            return;
        }

        $document->getWebAssetManager()->addInlineScript(<<<'JS'
document.addEventListener('DOMContentLoaded', () => {
    const viewsLink = document.querySelector(
        '.main-nav a[href*="option=com_contentbuilderng"][href*="view=forms"]'
    );

    let parent = viewsLink?.closest('li')?.parentElement?.closest('li') ?? null;

    while (parent) {
        parent.classList.add('mm-active');
        parent.querySelector(':scope > a.has-arrow')?.setAttribute('aria-expanded', 'true');
        parent.querySelector(':scope > ul.mm-collapse')?.classList.add('mm-show');
        parent = parent.parentElement?.closest('li') ?? null;
    }
});
JS);
    }

    /** @return void */
    public function onAfterDispatch()
    {
        if (!$this->bootstrapContentbuilder()) {
            return;
        }

        // Managing auto-groups
        $app = $this->app;
        $option = $app->getInput()->getCmd('option', '');
        if ($option === 'com_kunena' || $option === 'com_contentbuilderng') {
            $pluginParams = $this->params;

            $isAutoGroups = $pluginParams->get('is_auto_groups', 0);
            $autoGroups = array_map('intval', array_filter((array) $pluginParams->get('auto_groups', []), 'is_scalar'));

            if (is_numeric($isAutoGroups) && (int) $isAutoGroups === 1 && $autoGroups !== []) {
                $operateViews = array();
                $limitViews = $pluginParams->get('auto_groups_limit_views', '');
                if (is_scalar($limitViews) && (string) $limitViews !== '') {
                    $operateViews = explode(',', (string) $limitViews);
                    $operateViewsCnt = count($operateViews);
                    for ($i = 0; $i < $operateViewsCnt; $i++) {
                        $operateViews[$i] = intval($operateViews[$i]);
                    }
                }

                // KUNENA SUPPORT, REMOVES THE KUNENA SESSION IF EXISTING ON GROUP UPDATES
                $kill_kunena_session = false;
                if (is_dir(JPATH_SITE . '/administrator/components/com_kunena/')) {
                    $kill_kunena_session = true;
                }

                $db = $this->db;
                $autoGroupsIntList = implode(',', $autoGroups);
                $autoGroupsRawList = implode(',', $autoGroups);
                $query = $db->getQuery(true)
                    ->select([
                        $db->quoteName('cv.userid'),
                        $db->quoteName('cv.verified_view'),
                        $db->quoteName('cv.verification_date_view'),
                        $db->quoteName('forms.verification_days_view'),
                        $db->quoteName('groups.group_id'),
                        $db->quoteName('groups.user_id'),
                    ])
                    ->from('(' . $db->quoteName('#__contentbuilderng_users', 'cv') . ', ' . $db->quoteName('#__contentbuilderng_forms', 'forms') . ')')
                    ->join('LEFT', $db->quoteName('#__user_usergroup_map', 'groups') . ' ON (' . $db->quoteName('groups.user_id') . ' = ' . $db->quoteName('cv.userid') . ' AND ' . $db->quoteName('groups.group_id') . ' IN (' . $autoGroupsIntList . '))')
                    ->where([
                        $db->quoteName('cv.verification_date_view') . ' IS NOT NULL',
                        $db->quoteName('cv.verified_view') . ' = 1',
                        $db->quoteName('cv.userid') . ' <> 0',
                        $db->quoteName('cv.form_id') . ' = ' . $db->quoteName('forms.id'),
                        $db->quoteName('cv.published') . ' = 1',
                        $db->quoteName('forms.verification_required_view') . ' = 1',
                        $db->quoteName('forms.published') . ' = 1',
                        '(' . $db->quoteName('groups.user_id') . ' IS NULL AND ' . $db->quoteName('groups.group_id') . ' IS NULL OR ' . $db->quoteName('groups.user_id') . ' = ' . $db->quoteName('cv.userid') . ' AND ' . $db->quoteName('groups.group_id') . ' NOT IN (' . $autoGroupsRawList . '))',
                    ]);
                if (count($operateViews)) {
                    $query->where($db->quoteName('forms.id') . ' IN (' . implode(',', $operateViews) . ')');
                }
                $db->setQuery($query);

                $users = $this->db->loadAssocList();

                foreach ($users as $user) {
                    foreach ($autoGroups as $group) {
                        $db = $this->db;
                        $query = $db->getQuery(true)
                            ->insert($db->quoteName('#__user_usergroup_map'))
                            ->columns([$db->quoteName('user_id'), $db->quoteName('group_id')])
                            ->values((int)$user['userid'] . ',' . $group);
                        $db->setQuery($query);
                        $db->execute();
                        if ($kill_kunena_session) {
                            $kunenaQuery = $db->getQuery(true)
                                ->delete($db->quoteName('#__kunena_sessions'))
                                ->where($db->quoteName('userid') . ' = ' . (int) $user['userid']);
                            $db->setQuery($kunenaQuery);
                            $db->execute();
                        }
                    }
                }

                $autoGroupsIntList2 = implode(',', $autoGroups);
                $query2 = $db->getQuery(true)
                    ->select([
                        $db->quoteName('cv.id'),
                        $db->quoteName('groups.user_id'),
                        $db->quoteName('groups.group_id'),
                        $db->quoteName('cv.userid'),
                        $db->quoteName('cv.verified_view'),
                    ])
                    ->from($db->quoteName('#__user_usergroup_map', 'groups'))
                    ->join('LEFT', $db->quoteName('#__contentbuilderng_users', 'cv') . ' ON (' . $db->quoteName('cv.userid') . ' = ' . $db->quoteName('groups.user_id') . ' AND ' . $db->quoteName('groups.group_id') . ' IN (' . $autoGroupsIntList2 . '))')
                    ->where([
                        $db->quoteName('cv.userid') . ' = ' . $db->quoteName('groups.user_id'),
                        $db->quoteName('cv.userid') . ' IS NOT NULL',
                        $db->quoteName('groups.group_id') . ' IN (' . $autoGroupsIntList2 . ')',
                    ])
                    ->group([$db->quoteName('groups.user_id'), $db->quoteName('groups.group_id')])
                    ->having('SUM(' . $db->quoteName('cv.verified_view') . ') = 0');
                $this->db->setQuery($query2);

                $user_groups = $this->db->loadAssocList();

                foreach ($user_groups as $user_group) {
                    $db = $this->db;
                    $query = $db->getQuery(true)
                        ->delete($db->quoteName('#__user_usergroup_map'))
                        ->where($db->quoteName('user_id') . ' = ' . (int)$user_group['user_id'])
                        ->where($db->quoteName('group_id') . ' = ' . (int)$user_group['group_id']);
                    $db->setQuery($query);
                    $db->execute();
                    if ($kill_kunena_session) {
                        $kunenaQuery2 = $db->getQuery(true)
                            ->delete($db->quoteName('#__kunena_sessions'))
                            ->where($db->quoteName('userid') . ' = ' . (int) $user_group['user_id']);
                        $db->setQuery($kunenaQuery2);
                        $db->execute();
                    }
                }
            }
        }
        // managing auto-groups END

        if ($this->app->isClient('site')) {
            // loading the required themes, if any
            $document = $this->app->getDocument();

            if ($document instanceof \Joomla\CMS\Document\HtmlDocument) {
                $body = $document->getBuffer('component');
                $body = is_string($body) ? $body : '';
            } else {
                return;
            }
            preg_match_all("/<!--\(cbArticleId:(\d{1,})\)-->/si", $body, $matched_ids);

            $ids = array();
            if ($matched_ids[1] !== []) {
                foreach ($matched_ids[1] as $id) {
                    if (!in_array(intval($id), $ids)) {
                        $ids[] = intval($id);
                    }
                }
            }
            $the_ids = implode(',', $ids);

            if ($the_ids) {
                $wa = $this->app->getDocument()->getWebAssetManager();

                // Charge le manifeste joomla.asset.json du composant
                $wa->getRegistry()->addExtensionRegistryFile('com_contentbuilderng');
                $wa->useScript('com_contentbuilderng.contentbuilderng');

                $themeQuery = $this->db->getQuery(true)
                    ->select('DISTINCT ' . $this->db->quoteName('forms.theme_plugin'))
                    ->from($this->db->quoteName('#__contentbuilderng_forms', 'forms'))
                    ->from($this->db->quoteName('#__contentbuilderng_articles', 'articles'))
                    ->from($this->db->quoteName('#__content', 'content'))
                    ->where([
                        $this->db->quoteName('forms.id') . ' = ' . $this->db->quoteName('articles.form_id'),
                        $this->db->quoteName('articles.article_id') . ' IN (' . $the_ids . ')',
                        $this->db->quoteName('content.id') . ' = ' . $this->db->quoteName('articles.article_id'),
                        '(' . $this->db->quoteName('content.state') . ' = 1 OR ' . $this->db->quoteName('content.state') . ' = 0)',
                    ]);
                $this->db->setQuery($themeQuery);
                $themes = $this->db->loadColumn();
                foreach ($themes as $theme) {
                    if ($theme) {
                        if (!PluginHelper::importPlugin('contentbuilderng_themes', (string) $theme)) {
                            PluginHelper::importPlugin('contentbuilderng_themes', 'thoth');
                        }
                        $dispatcher = $this->app->getDispatcher();
                        $eventresults_css = $dispatcher->dispatch('onContentTemplateCss', new \Joomla\CMS\Event\GenericEvent('onContentTemplateCss', ['theme' => $theme]));
                        $eventresults_js = $dispatcher->dispatch('onContentTemplateJavascript', new \Joomla\CMS\Event\GenericEvent('onContentTemplateJavascript', ['theme' => $theme]));
                        $results_css = $eventresults_css->getArgument('result');
                        $results_js = $eventresults_js->getArgument('result');

                        $css = implode('', array_filter((array) $results_css, 'is_string'));
                        $js = implode('', array_filter((array) $results_js, 'is_string'));

                        if ($css !== '') {
                            $wa->addInlineStyle($css);
                        }
                        if ($js !== '') {
                            $wa->addInlineScript($js);
                        }
                    }
                }
            }
            // theme loading end

            $option = $app->getInput()->getCmd('option', '');
            $view = $app->getInput()->getCmd('view', '');
            $task = $app->getInput()->getCmd('task', '');
            $layout = $app->getInput()->getCmd('layout', '');
            $id = $app->getInput()->getString('id', '0');
            $id = explode(':', $id);
            $id = intval($id[0]);
            $a_id = $app->getInput()->getString('a_id', '0');
            $a_id = explode(':', $a_id);
            $a_id = intval($a_id[0]);

            $pluginParams = $this->params;

            // if somebody tries to submit an article through the built-in joomla content submit
            if ($pluginParams->def('disable_new_articles', 0) && trim($app->getInput()->getCmd('option', '')) == 'com_content' && (trim($app->getInput()->getCmd('task', '')) == 'new' || trim($app->getInput()->getCmd('task', '')) == 'article.add' || (trim($app->getInput()->getCmd('view', '')) == 'article' && trim($app->getInput()->getCmd('layout', '')) == 'form') || (trim($app->getInput()->getCmd('view', '')) == 'form' && trim($app->getInput()->getCmd('layout', '')) == 'edit') && $a_id <= 0)) {
                $this->loadComponentLanguage();
                $this->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_PERMISSIONS_NEW_NOT_ALLOWED'), 'error');
                $this->app->redirect('index.php');
            }

            // redirect to content edit if there is a record existing for this article
            if ($option == 'com_content' && (($id && $view == 'article' && $task == 'edit') || ($a_id && $view == 'form' && $layout == 'edit'))) {
                $id = $a_id;
                $redirectQuery = $this->db->getQuery(true)
                    ->select([$this->db->quoteName('article.record_id'), $this->db->quoteName('article.form_id')])
                    ->from($this->db->quoteName('#__contentbuilderng_articles', 'article'))
                    ->from($this->db->quoteName('#__content', 'content'))
                    ->where([
                        $this->db->quoteName('content.id') . ' = ' . (int) $id,
                        '(' . $this->db->quoteName('content.state') . ' = 0 OR ' . $this->db->quoteName('content.state') . ' = 1)',
                        $this->db->quoteName('article.article_id') . ' = ' . $this->db->quoteName('content.id'),
                    ]);
                $this->db->setQuery($redirectQuery);
                $article = $this->db->loadAssoc();
                if (is_array($article)) {
                    $this->app->redirect('index.php?option=com_contentbuilderng&task=edit.display&id=' . $article['form_id'] . "&record_id=" . $article['record_id'] . "&jsback=1&Itemid=" . $app->getInput()->getInt('Itemid', 0));
                }
            }
        }
    }

    /** @return void */
    public function onAfterRoute()
    {
        if (!$this->bootstrapContentbuilder()) {
            return;
        }

        $app = $this->app;
        $isSyncMutationRequest = $this->isSyncMutationRequest();
        // register non-existent records
        if ($isSyncMutationRequest) {
            $formsQuery = $this->db->getQuery(true)
                ->select([$this->db->quoteName('type'), $this->db->quoteName('reference_id')])
                ->from($this->db->quoteName('#__contentbuilderng_forms'))
                ->where($this->db->quoteName('published') . ' = 1');
            $this->db->setQuery($formsQuery);
            $views = $this->db->loadAssocList();
            $typeview = array();
            foreach ($views as $view) {
                if (!isset($typeview[$view['type'] . $view['reference_id']])) {
                    $typeview[$view['type'] . $view['reference_id']] = true;
                    $form = FormSourceFactory::getForm((string) $view['type'], (string) $view['reference_id']);
                    if (is_object($form)) {
                        $form->synchRecords();
                    }
                }
            }

            $this->createMissingArticles();
        }

        if ($isSyncMutationRequest) {
            // managing published states
            $date = (new Date())->toSql();

            $db = $this->db;
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__contentbuilderng_records'))
                ->set($db->quoteName('published') . ' = 1')
                ->where($db->quoteName('is_future') . ' = 1')
                ->where($db->quoteName('publish_up') . ' IS NOT NULL')
                ->where($db->quoteName('publish_up') . ' <= ' . $db->quote($date));
            $db->setQuery($query);
            $db->execute();

            $query = $db->getQuery(true)
                ->update($db->quoteName('#__contentbuilderng_records'))
                ->set($db->quoteName('published') . ' = 0')
                ->where($db->quoteName('publish_down') . ' IS NOT NULL')
                ->where($db->quoteName('publish_down') . ' <= ' . $db->quote($date));
            $db->setQuery($query);
            $db->execute();

            // published states END
        }

        // Keep logout return URLs stable when the return target points to com_contentbuilderng.
        $enc = base64_decode($app->getInput()->getString('return', ''), true);
        if (is_string($enc) && $enc !== '') {
            $enc = explode('?', $enc);
            count($enc) > 1 ? parse_str($enc[1], $out) : $out = array();
            if (isset($out['option']) && $out['option'] == 'com_contentbuilderng') {
                unset($out['view']);
                $return = http_build_query($out, '', '&');
                $app->getInput()->set('return', base64_encode('index.php' . ($return ? '?' : '') . $return));
            }
        }

        $option = $app->getInput()->getCmd('option', '');

        if ($option === 'com_content') {
            $pluginParams = $this->params;

            if ($pluginParams->def('nocache', 1)) {
                $this->caching = $app->getConfig()->get('caching', null);
                $this->app->getConfig()->set('config.caching', 0);
            }
        }

        if ($isSyncMutationRequest) {
            // Multi-table UPDATE (MySQL-specific syntax): DDL-style raw string with quoted identifiers.
            $db = $this->db;
            $db->setQuery(
                'UPDATE ' . $db->quoteName('#__contentbuilderng_records', 'records') . ','
                . $db->quoteName('#__contentbuilderng_forms', 'forms') . ','
                . $db->quoteName('#__contentbuilderng_registered_users', 'cbusers') . ','
                . $db->quoteName('#__users', 'users')
                . ' SET ' . $db->quoteName('records.published') . ' = 0'
                . ' WHERE ' . $db->quoteName('records.reference_id') . ' = ' . $db->quoteName('forms.reference_id')
                . ' AND ' . $db->quoteName('records.published') . ' = 1'
                . ' AND ' . $db->quoteName('records.type') . ' = ' . $db->quoteName('forms.type')
                . ' AND ' . $db->quoteName('forms.act_as_registration') . ' = 1'
                . ' AND ' . $db->quoteName('forms.id') . ' = ' . $db->quoteName('cbusers.form_id')
                . ' AND ' . $db->quoteName('records.record_id') . ' = ' . $db->quoteName('cbusers.record_id')
                . ' AND (' . $db->quoteName('users.id') . ' = ' . $db->quoteName('cbusers.user_id')
                . ' AND ' . $db->quoteName('users.block') . ' = 1)'
            );
            $db->execute();

            $db->setQuery(
                'UPDATE ' . $db->quoteName('#__contentbuilderng_records', 'records') . ','
                . $db->quoteName('#__contentbuilderng_forms', 'forms') . ','
                . $db->quoteName('#__contentbuilderng_registered_users', 'cbusers') . ','
                . $db->quoteName('#__users', 'users')
                . ' SET ' . $db->quoteName('records.published') . ' = ' . $db->quoteName('forms.auto_publish')
                . ' WHERE ' . $db->quoteName('records.reference_id') . ' = ' . $db->quoteName('forms.reference_id')
                . ' AND ' . $db->quoteName('records.published') . ' = 0'
                . ' AND ' . $db->quoteName('records.type') . ' = ' . $db->quoteName('forms.type')
                . ' AND ' . $db->quoteName('forms.act_as_registration') . ' = 1'
                . ' AND ' . $db->quoteName('forms.id') . ' = ' . $db->quoteName('cbusers.form_id')
                . ' AND ' . $db->quoteName('records.record_id') . ' = ' . $db->quoteName('cbusers.record_id')
                . ' AND ' . $db->quoteName('users.id') . ' = ' . $db->quoteName('cbusers.user_id')
                . ' AND ' . $db->quoteName('users.block') . ' = 0'
            );
            $db->execute();
        }
    }

    /** @return void */
    public function onAfterInitialise()
    {
        $this->onAfterInitialize();
    }

    /** @return void */
    public function onAfterInitialize()
    {
        if (!$this->bootstrapContentbuilder()) {
            return;
        }

        $app = $this->app;

        if (!$app->isClient('site')) {
            return;
        }

        // Keep this plugin passive on non-mutation frontend requests.
        if (!$this->isSyncMutationRequest()) {
            return;
        }

        // synch the records if there are any changes
        $user = $this->app->getIdentity();

        // Multi-table UPDATE (MySQL-specific syntax): DDL-style raw string with quoted identifiers.
        $db = $this->db;
        $db->setQuery(
            'UPDATE ' . $db->quoteName('#__contentbuilderng_articles', 'articles') . ','
            . $db->quoteName('#__content', 'content') . ','
            . $db->quoteName('#__contentbuilderng_forms', 'forms') . ','
            . $db->quoteName('#__contentbuilderng_registered_users', 'cbusers') . ','
            . $db->quoteName('#__users', 'users')
            . ' SET ' . $db->quoteName('content.state') . ' = 0'
            . ' WHERE ' . $db->quoteName('articles.article_id') . ' = ' . $db->quoteName('content.id')
            . ' AND ' . $db->quoteName('content.state') . ' = 1'
            . ' AND ' . $db->quoteName('articles.form_id') . ' = ' . $db->quoteName('forms.id')
            . ' AND ' . $db->quoteName('forms.act_as_registration') . ' = 1'
            . ' AND ' . $db->quoteName('forms.id') . ' = ' . $db->quoteName('cbusers.form_id')
            . ' AND ' . $db->quoteName('content.created_by') . ' = ' . $db->quoteName('cbusers.user_id')
            . ' AND (' . $db->quoteName('users.id') . ' = ' . $db->quoteName('cbusers.user_id')
            . ' AND ' . $db->quoteName('users.block') . ' = 1)'
        );
        $db->execute();

        $db->setQuery(
            'UPDATE ' . $db->quoteName('#__contentbuilderng_articles', 'articles') . ','
            . $db->quoteName('#__content', 'content') . ','
            . $db->quoteName('#__contentbuilderng_forms', 'forms') . ','
            . $db->quoteName('#__contentbuilderng_records', 'records') . ','
            . $db->quoteName('#__contentbuilderng_registered_users', 'cbusers') . ','
            . $db->quoteName('#__users', 'users')
            . ' SET ' . $db->quoteName('content.state') . ' = ' . $db->quoteName('forms.auto_publish')
            . ' WHERE ' . $db->quoteName('articles.article_id') . ' = ' . $db->quoteName('content.id')
            . ' AND ' . $db->quoteName('content.state') . ' = 0'
            . ' AND ' . $db->quoteName('articles.form_id') . ' = ' . $db->quoteName('forms.id')
            . ' AND ' . $db->quoteName('forms.act_as_registration') . ' = 1'
            . ' AND ' . $db->quoteName('forms.id') . ' = ' . $db->quoteName('cbusers.form_id')
            . ' AND ' . $db->quoteName('content.created_by') . ' = ' . $db->quoteName('cbusers.user_id')
            . ' AND ' . $db->quoteName('users.id') . ' = ' . $db->quoteName('cbusers.user_id')
            . ' AND ' . $db->quoteName('records.record_id') . ' = ' . $db->quoteName('cbusers.record_id')
            . ' AND ' . $db->quoteName('records.type') . ' = ' . $db->quoteName('forms.type')
            . ' AND ' . $db->quoteName('users.block') . ' = 0'
        );
        $db->execute();

        $this->createMissingArticles();
    }

    private function createMissingArticles(): void
    {
        $db = $this->db;
        $pluginParams = $this->params;

        $limitPerTurn = $pluginParams->def('limit_per_turn', 50);
        $syncQuery = $db->getQuery(true)
            ->select([
                $db->quoteName('form.id', 'form_id'),
                $db->quoteName('form.act_as_registration'),
                $db->quoteName('form.default_category'),
                $db->quoteName('form.registration_name_field'),
                $db->quoteName('form.registration_username_field'),
                $db->quoteName('form.registration_email_field'),
                $db->quoteName('form.registration_email_repeat_field'),
                $db->quoteName('form.last_update'),
                $db->quoteName('article.article_id'),
                $db->quoteName('form.title_field'),
                $db->quoteName('form.create_articles'),
                $db->quoteName('form.name'),
                $db->quoteName('form.use_view_name_as_title'),
                $db->quoteName('form.protect_upload_directory'),
                $db->quoteName('form.reference_id'),
                $db->quoteName('records.record_id'),
                $db->quoteName('form.type'),
                $db->quoteName('form.published_only'),
                $db->quoteName('form.own_only'),
                $db->quoteName('form.own_only_fe'),
                $db->quoteName('records.last_update', 'record_last_update'),
                $db->quoteName('article.last_update', 'article_last_update'),
            ])
            ->from($db->quoteName('#__contentbuilderng_records', 'records'))
            ->join('LEFT', $db->quoteName('#__contentbuilderng_forms', 'form') . ' ON (' . $db->quoteName('form.type') . ' = ' . $db->quoteName('records.type') . ' AND ' . $db->quoteName('form.reference_id') . ' = ' . $db->quoteName('records.reference_id') . ')')
            ->join('LEFT', $db->quoteName('#__contentbuilderng_articles', 'article') . ' ON (' . $db->quoteName('form.type') . ' = ' . $db->quoteName('records.type') . ' AND ' . $db->quoteName('form.reference_id') . ' = ' . $db->quoteName('records.reference_id') . ' AND ' . $db->quoteName('article.form_id') . ' = ' . $db->quoteName('form.id') . ' AND ' . $db->quoteName('article.record_id') . ' = ' . $db->quoteName('records.record_id') . ')')
            ->join('LEFT', $db->quoteName('#__content', 'content') . ' ON (' . $db->quoteName('form.type') . ' = ' . $db->quoteName('records.type') . ' AND ' . $db->quoteName('form.reference_id') . ' = ' . $db->quoteName('records.reference_id') . ' AND ' . $db->quoteName('article.article_id') . ' = ' . $db->quoteName('content.id') . ' AND ' . $db->quoteName('article.form_id') . ' = ' . $db->quoteName('form.id') . ' AND ' . $db->quoteName('article.record_id') . ' = ' . $db->quoteName('records.record_id') . ')')
            ->where([
                $db->quoteName('form.published') . ' = 1',
                $db->quoteName('form.create_articles') . ' = 1',
                $db->quoteName('form.type') . ' = ' . $db->quoteName('records.type'),
                $db->quoteName('form.reference_id') . ' = ' . $db->quoteName('records.reference_id'),
                '((' . $db->quoteName('article.form_id') . ' = ' . $db->quoteName('form.id')
                    . ' AND ' . $db->quoteName('article.record_id') . ' = ' . $db->quoteName('records.record_id')
                    . ' AND ' . $db->quoteName('article.article_id') . ' = ' . $db->quoteName('content.id')
                    . ' AND (' . $db->quoteName('content.state') . ' = 1 OR ' . $db->quoteName('content.state') . ' = 0)'
                    . ' AND (' . $db->quoteName('form.last_update') . ' > ' . $db->quoteName('article.last_update')
                    . ' OR ' . $db->quoteName('records.last_update') . ' > ' . $db->quoteName('article.last_update') . ')'
                    . ') OR ('
                    . $db->quoteName('form.id') . ' IS NOT NULL AND ' . $db->quoteName('records.id') . ' IS NOT NULL AND ' . $db->quoteName('content.id') . ' IS NULL AND ' . $db->quoteName('article.id') . ' IS NULL'
                    . '))',
            ])
            ->setLimit(is_numeric($limitPerTurn) ? (int) $limitPerTurn : 50);
        $this->db->setQuery($syncQuery);
        $list = $this->db->loadAssocList();

        if (isset($list[0])) {
            $this->loadComponentLanguage();
        }

        $now = (new Date())->toSql();

        foreach ($list as $data) {
            if (!is_array($data) || !$data['create_articles']) {
                continue;
            }

            $form = FormSourceFactory::getForm((string) $data['type'], (string) $data['reference_id']);
            if (!$form || !$form->exists) {
                continue;
            }

            $ids = array();
            foreach ($form->getElementLabels() as $reference_id => $label) {
                $ids[] = $this->db->Quote($reference_id);
            }

            if (count($ids)) {
                $elementsQuery = $this->db->getQuery(true)
                    ->select('DISTINCT ' . $this->db->quoteName('label') . ', ' . $this->db->quoteName('reference_id'))
                    ->from($this->db->quoteName('#__contentbuilderng_elements'))
                    ->where([
                        $this->db->quoteName('form_id') . ' = ' . (int) $data['form_id'],
                        $this->db->quoteName('reference_id') . ' IN (' . implode(',', $ids) . ')',
                        $this->db->quoteName('published') . ' = 1',
                    ])
                    ->order($this->db->quoteName('ordering'));
                $this->db->setQuery($elementsQuery);
                $rows = $this->db->loadAssocList();
                $ids = array();
                foreach ($rows as $row) {
                    $ids[] = $row['reference_id'];
                }
            }

            $recordItems = $form->getRecord($data['record_id'], false, -1, true);

            /** @var ArticleService $articleService */
            $articleService = $this->app->bootComponent('com_contentbuilderng')->getContainer()->get(ArticleService::class);
            $article_id = $articleService->createArticle((int) $data['form_id'], (int) $data['record_id'], $recordItems, $ids, $data['title_field'], $form->getRecordMetadata($data['record_id']), array(), false, 1, $data['default_category']);

            if ($article_id) {
                $updateArticleQuery = $this->db->getQuery(true)
                    ->update($this->db->quoteName('#__contentbuilderng_articles'))
                    ->set($this->db->quoteName('last_update') . ' = ' . $this->db->quote($now))
                    ->where([
                        $this->db->quoteName('article_id') . ' = ' . $this->db->quote(CastHelper::toString($article_id)),
                        $this->db->quoteName('record_id') . ' = ' . $this->db->quote($data['record_id']),
                        $this->db->quoteName('form_id') . ' = ' . $this->db->quote($data['form_id']),
                    ]);
                $this->db->setQuery($updateArticleQuery);
                $this->db->execute();
            }
        }
    }
}
