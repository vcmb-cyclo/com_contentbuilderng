<?php

/**
 * ContentBuilder NG Edit view.
 *
 * Edit view of the site interface
 *
 * @package     ContentBuilderNG
 * @subpackage  Site.View
 * @author      Xavier DANO
 * @copyright   Copyright © 2024–2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 * @link        https://breezingforms-ng.vcmb.fr
 * @since       6.0.0  Joomla 6 rewrite.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Site\View\Edit;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use CB\Component\Contentbuilderng\Administrator\Extension\ContentbuilderngComponent;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use CB\Component\Contentbuilderng\Site\Model\EditModel;
use CB\Component\Contentbuilderng\Site\Helper\NavigationLinkHelper;
use CB\Component\Contentbuilderng\Site\Helper\PreviewThemeHelper;
use CB\Component\Contentbuilderng\Site\Helper\MenuThemeHelper;
use CB\Component\Contentbuilderng\Administrator\Service\PermissionService;

class HtmlView extends BaseHtmlView
{
    /** @var string */
    public $theme_css = '';
    /** @var string */
    public $theme_js = '';
    /** @var mixed */
    public $show_page_heading = false;
    /** @var string */
    public $form_name = '';
    /** @var mixed */
    public $page_title = '';
    /** @var \stdClass|null */
    public $event;
    /** @var int */
    public $record_id = 0;
    /** @var mixed */
    public $edit_by_type = false;
    public bool $editable_template_configured = false;
    /** @var mixed */
    public $latest = false;
    /** @var mixed */
    public $back_button = false;
    /** @var mixed */
    public $created = null;
    /** @var mixed */
    public $created_by = null;
    /** @var mixed */
    public $modified = null;
    /** @var mixed */
    public $modified_by = null;
    /** @var mixed */
    public $create_articles = false;
    /** @var mixed */
    public $apply_button_title = '';
    /** @var mixed */
    public $save_button_title = '';
    /** @var int */
    public $id = 0;
    /** @var mixed */
    public $article_options = null;
    /** @var mixed */
    public $article_settings = null;
    /** @var mixed */
    public $limited_options = false;
    /** @var mixed */
    public $show_id_column = 0;
    /** @var string|null */
    public $toc = null;
    /** @var mixed */
    public $tpl = null;
    /** @var int */
    public $prev_record_id = 0;
    /** @var int */
    public $next_record_id = 0;
    public int $prev_record_start = 0;
    public int $next_record_start = 0;
    public string $preview_theme = '';
    public string $stored_theme = '';
    public int $cb_show_author = 1;
    public int $show_title_breadcrumb = 1;
    public int $cb_show_top_bar = 1;
    public int $cb_show_bottom_bar = 0;
    public int $cb_filter_in_title = 0;
    public int $cb_prefix_in_title = 0;
    public int $debug_mode = 0;
    public int $debug_show_bf_id = 0;
    public int $debug_enable_logs = 0;
    public int $debug_show_request_logs = 0;
    public int $debug_show_permissions = 0;
    public int $debug_show_filters = 0;
    public int $debug_show_cb_id = 0;
    public int $cb_record_id = 0;
    public int $list_state = 0;
    /** @var array<mixed> */
    public array $states = [];
    /** @var array<mixed> */
    public array $state_ids = [];
    /** @var array<mixed> */
    public array $state_titles = [];
    /** @var array<mixed> */
    public array $state_colors = [];
    public int $list_rating = 0;
    public int $rating_slots = 0;
    public float $rating = 0.0;
    public int $rating_count = 0;
    public int $rating_sum = 0;
    public float $render_time_ms = 0;

    /** @var mixed */
    protected $state;
    /** @var \stdClass|null */
    protected $item;
    /** @var \CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_breezingformsng|\CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_contentbuilderng|null */
    protected $form;
    /** @var array<string, string> */
    private array $breezingFormsRenderCache = [];
    private ?bool $frontendEditAllowedForNavigation = null;
    private ?bool $ownerEditNavigationEnabled = null;
    private ?int $ownerEditNavigationUserId = null;

    private function getApp(): SiteApplication
    {
        $app = RuntimeContextHelper::getApplication();

        if (!$app instanceof SiteApplication) {
            throw new \RuntimeException('Unexpected application instance');
        }

        return $app;
    }

    private function getComponent(): ContentbuilderngComponent
    {
        $component = $this->getApp()->bootComponent('com_contentbuilderng');

        if (!$component instanceof ContentbuilderngComponent) {
            throw new \RuntimeException('Unexpected component instance');
        }

        return $component;
    }

    private function getDatabase(): DatabaseInterface
    {
        return $this->getComponent()->getContainer()->get(DatabaseInterface::class);
    }

    /**
     * @return array<mixed>
     */
    private function getStoredFrontendPermissions(): array
    {
        return PermissionService::createFromRuntimeContext()->getStoredPermissions(null, '_fe');
    }

    private function isFrontendEditAllowedForNavigation(): bool
    {
        if ($this->frontendEditAllowedForNavigation === null) {
            $permissions = $this->getStoredFrontendPermissions();
            $user = $this->getApp()->getIdentity();
            $groups = (array) $user?->getAuthorisedGroups();

            $this->frontendEditAllowedForNavigation = false;
            if ($this->canUseEditPermissionBase($permissions)) {
                foreach ($groups as $groupId) {
                    if (is_array($permissions[(int) $groupId] ?? null) && !empty($permissions[(int) $groupId]['edit'])) {
                        $this->frontendEditAllowedForNavigation = true;
                        break;
                    }
                }
            }
        }

        return $this->frontendEditAllowedForNavigation;
    }

    /** @param array<mixed> $permissions */
    private function canUseEditPermissionBase(array $permissions): bool
    {
        return ($permissions['published'] ?? false) === true
            && ($permissions['limit_edit'] ?? false) === true
            && ($permissions['verify_edit'] ?? false) === true;
    }

    private function getOwnerEditNavigationUserId(): int
    {
        if ($this->ownerEditNavigationUserId !== null) {
            return $this->ownerEditNavigationUserId;
        }

        $app = $this->getApp();
        $previewActorId = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active()
            ? (int) $app->getInput()->getInt('cb_preview_actor_id', 0)
            : 0;

        if ($previewActorId > 0) {
            $this->ownerEditNavigationUserId = $previewActorId;
            return $this->ownerEditNavigationUserId;
        }

        $user = $app->getIdentity();
        $this->ownerEditNavigationUserId = (int) ($user->id ?? 0);

        return $this->ownerEditNavigationUserId;
    }

    private function isOwnerEditNavigationEnabled(): bool
    {
        if ($this->ownerEditNavigationEnabled !== null) {
            return $this->ownerEditNavigationEnabled;
        }

        $ownerPermissionMatrix = $this->getStoredFrontendPermissions();
        $ownerRuleSet = (array) ($ownerPermissionMatrix['own_fe'] ?? []);

        $this->ownerEditNavigationEnabled = $this->canUseEditPermissionBase($ownerPermissionMatrix)
            && $this->getOwnerEditNavigationUserId() > 0
            && !empty($ownerRuleSet['edit'])
            && is_object($this->form)
            && method_exists($this->form, 'isOwner');

        return $this->ownerEditNavigationEnabled;
    }

    private function canNavigateToEditableRecord(int $recordId): bool
    {
        if ($recordId < 1) {
            return false;
        }

        if ($this->isFrontendEditAllowedForNavigation()) {
            return true;
        }

        return $this->isOwnerEditNavigationEnabled()
            && $this->form !== null
            && $this->form->isOwner($this->getOwnerEditNavigationUserId(), $recordId);
    }

    /** @param array<mixed> $recordIds */
    private function findEditableRecordId(array $recordIds): int
    {
        foreach ($recordIds as $recordId) {
            $recordId = CastHelper::toInt($recordId);

            if ($this->canNavigateToEditableRecord($recordId)) {
                return $recordId;
            }
        }

        return 0;
    }

    /**
     * @return array<string, int>
     * @param \stdClass $subject
     */
    private function resolveSiblingRecordIdsByRecordId(object $subject, int $currentRecordId): array
    {
        $app = $this->getApp();
        $currentList = (array) $app->getInput()->get('list', [], 'array');
        $currentListStart = array_key_exists('start', $currentList) ? max(0, (int) $currentList['start']) : 0;
        if (
            $currentRecordId < 1
            || !isset($subject->type)
            || trim((string) $subject->type) === ''
            || !isset($subject->reference_id)
            || trim((string) $subject->reference_id) === ''
        ) {
            return ['previous' => 0, 'next' => 0, 'previous_start' => $currentListStart, 'next_start' => $currentListStart];
        }

        $db = $this->getDatabase();
        $isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();

        $baseWhere = [
            $db->quoteName('type') . ' = ' . $db->quote((string) $subject->type),
            $db->quoteName('reference_id') . ' = ' . $db->quote((string) $subject->reference_id),
        ];

        if (!$isAdminPreview && !empty($subject->published_only)) {
            $baseWhere[] = $db->quoteName('published') . ' = 1';
        }

        try {
            $prevQuery = $db->getQuery(true)
                ->select($db->quoteName('record_id'))
                ->from($db->quoteName('#__contentbuilderng_records'))
                ->where($baseWhere)
                ->where($db->quoteName('record_id') . ' < ' . (int) $currentRecordId)
                ->order($db->quoteName('record_id') . ' DESC');

            $db->setQuery($prevQuery);
            $previous = $this->findEditableRecordId((array) $db->loadColumn());

            $nextQuery = $db->getQuery(true)
                ->select($db->quoteName('record_id'))
                ->from($db->quoteName('#__contentbuilderng_records'))
                ->where($baseWhere)
                ->where($db->quoteName('record_id') . ' > ' . (int) $currentRecordId)
                ->order($db->quoteName('record_id') . ' ASC');

            $db->setQuery($nextQuery);
            $next = $this->findEditableRecordId((array) $db->loadColumn());
        } catch (\Throwable $e) {
            return ['previous' => 0, 'next' => 0, 'previous_start' => $currentListStart, 'next_start' => $currentListStart];
        }

        return ['previous' => $previous, 'next' => $next];
    }

    /** @return array<string, string> */
    private function getListPaginationStateKeys(int $formId): array
    {
        $app = $this->getApp();
        $option = 'com_contentbuilderng';
        $layout = (string) $app->getInput()->getCmd('layout', 'default');

        if ($layout === '') {
            $layout = 'default';
        }

        $itemId = (int) $app->getInput()->getInt('Itemid', 0);
        $prefix = $option . '.liststate.' . $formId . '.' . $layout . '.' . $itemId;

        return [
            'limit' => $prefix . '.limit',
            'start' => $prefix . '.start',
        ];
    }

    /**
     * @return array<string, int>
     * @param \stdClass $subject
     */
    private function resolveSiblingRecordIds(object $subject): array
    {
        $app = $this->getApp();
        $currentRecordId = (int) $app->getInput()->getInt('record_id', 0);
        $fallback = $this->resolveSiblingRecordIdsByRecordId($subject, $currentRecordId);

        if ($currentRecordId < 1) {
            return $fallback;
        }

        $formId = (int) $app->getInput()->getInt('id', 0);
        $paginationKeys = $this->getListPaginationStateKeys($formId);
        $limitStateBackup = $app->getUserState($paginationKeys['limit'], null);
        $startStateBackup = $app->getUserState($paginationKeys['start'], null);
        $originalList = (array) $app->getInput()->get('list', [], 'array');
        $resolvedList = NavigationLinkHelper::resolveListState(
            $app,
            $originalList,
            $formId,
            (string) $app->getInput()->getCmd('layout', 'default'),
            (int) $app->getInput()->getInt('Itemid', 0)
        );
        $listLimit = (int) $resolvedList['limit'];

        try {
            // Reuse list ordering/filtering so Previous/Next matches the active list context.
            $listForNavigation = $resolvedList;
            $listForNavigation['start'] = 0;
            $listForNavigation['limit'] = 1000000;
            $app->getInput()->set('list', $listForNavigation);

            $factory = $app->bootComponent('com_contentbuilderng')->getMVCFactory();
            $listModel = $factory->createModel('List', 'Site', ['ignore_request' => false]);

            if (!is_object($listModel) || !method_exists($listModel, 'getData')) {
                return $fallback;
            }

            $listData = $listModel->getData();
            $items = (is_object($listData) && isset($listData->items) && is_array($listData->items))
                ? $listData->items
                : [];

            if (!$items) {
                return $fallback;
            }

            $recordIds = [];
            foreach ($items as $row) {
                if (is_object($row) && isset($row->colRecord)) {
                    $recordIds[] = (int) $row->colRecord;
                }
            }

            $position = array_search($currentRecordId, $recordIds, true);
            if ($position === false) {
                return $fallback;
            }

            $previousPosition = null;
            for ($i = $position - 1; $i >= 0; $i--) {
                if ($this->canNavigateToEditableRecord((int) $recordIds[$i])) {
                    $previousPosition = $i;
                    break;
                }
            }

            $nextPosition = null;
            for ($i = $position + 1, $count = count($recordIds); $i < $count; $i++) {
                if ($this->canNavigateToEditableRecord((int) $recordIds[$i])) {
                    $nextPosition = $i;
                    break;
                }
            }

            $listLimit = max(1, $listLimit);

            return [
                'previous' => $previousPosition !== null ? (int) $recordIds[$previousPosition] : 0,
                'next' => $nextPosition !== null ? (int) $recordIds[$nextPosition] : 0,
                'previous_start' => $previousPosition !== null ? (int) (floor($previousPosition / $listLimit) * $listLimit) : 0,
                'next_start' => $nextPosition !== null ? (int) (floor($nextPosition / $listLimit) * $listLimit) : 0,
            ];
        } catch (\Throwable $e) {
            return $fallback;
        } finally {
            $app->getInput()->set('list', $originalList);
            $app->setUserState($paginationKeys['limit'], $limitStateBackup);
            $app->setUserState($paginationKeys['start'], $startStateBackup);
        }
    }

    private function toUnicodeSlug(string $string): string
    {
        $str = preg_replace('/\xE3\x80\x80/', ' ', $string) ?? $string;
        $str = str_replace('-', ' ', $str);
        $str = preg_replace('#[:\#\*"@+=;!&\.%()\]\/\'\\\\|\[]#', ' ', $str) ?? $str;
        $str = str_replace('?', '', $str);
        $str = trim(strtolower($str));
        $str = preg_replace('#\x20+#', '-', $str) ?? $str;

        return $str;
    }

    private function rewriteSlugLinks(string $markup): string
    {
        if (strpos($markup, 'contentbuilderng_slug_used') === false) {
            return $markup;
        }

        $app = $this->getApp();
        $matches = array(array(), array());
        preg_match_all('/\"([^\"]*contentbuilderng_slug_used[^\"]*)\"/i', $markup, $matches);

        foreach ($matches[1] as $match) {
            $sub = '';
            $parameters = explode('?', $match, 2);
            if (count($parameters) === 2) {
                $parameters[1] = str_replace('&amp;', '&', $parameters[1]);
                foreach (explode('&', $parameters[1]) as $par) {
                    $keyval = explode('=', $par, 2);
                    $key = $keyval[0] ?? '';
                    $value = $keyval[1] ?? '';
                    if (
                        $key !== ''
                        && $key !== 'option'
                        && $key !== 'id'
                        && $key !== 'record_id'
                        && $key !== 'view'
                        && $key !== 'catid'
                        && $key !== 'Itemid'
                        && $key !== 'lang'
                    ) {
                        $sub .= '&' . $key . '=' . $value;
                    }
                }
            }

            $replacement = Route::_(
                'index.php?option=com_contentbuilderng&view=details&id='
                . $app->getInput()->getInt('id')
                . '&record_id=' . $app->getInput()->getCmd('record_id', '')
                . '&Itemid=' . $app->getInput()->getInt('Itemid', 0)
                . $sub
            );
            $markup = str_replace($match, $replacement, $markup);
        }

        return $markup;
    }

    private function hasBreezingFormsPlaceholder(string $markup): bool
    {
        return (bool) preg_match('/\{BreezingForms\s*:/i', $markup);
    }

    /** @return array<mixed> */
    private function resolveBreezingFormsComponent(): ?array
    {
        static $resolved = false;
        static $component = null;

        if ($resolved) {
            return $component;
        }

        $resolved = true;
        $candidates = [
            'com_breezingformsng' => JPATH_ROOT . '/components/com_breezingformsng/breezingformsng.php',
        ];

        try {
            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->select($db->quoteName('element'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                ->where($db->quoteName('enabled') . ' = 1')
                ->where(
                    $db->quoteName('element') . ' = ' . $db->quote('com_breezingformsng')
                );

            $db->setQuery($query);
            $installed = (array) $db->loadColumn();

            foreach ($installed as $option) {
                if (isset($candidates[(string) $option]) && is_file($candidates[(string) $option])) {
                    $component = ['option' => (string) $option, 'entry' => $candidates[(string) $option]];
                    return $component;
                }
            }
        } catch (\Throwable $e) {
            // Fall back to file-based detection below.
        }

        foreach ($candidates as $option => $entry) {
            if (is_file($entry)) {
                $component = ['option' => $option, 'entry' => $entry];
                return $component;
            }
        }

        return null;
    }

    /** @param \Joomla\Event\DispatcherInterface $dispatcher */
    private function dispatchContentPrepare($dispatcher, \Joomla\CMS\Table\Content $table, Registry $registry, int $page): void
    {
        $dispatcher->dispatch(
            'onContentPrepare',
            new \Joomla\CMS\Event\Content\ContentPrepareEvent('onContentPrepare', [
                'context' => 'com_content.article',
                'subject' => $table,
                'params' => $registry,
                'page' => $page,
            ])
        );
    }

    private function renderBreezingFormsShortcodes(string $markup): string
    {
        if (!$this->hasBreezingFormsPlaceholder($markup)) {
            return $markup;
        }

        $rendered = preg_replace_callback(
            '/\{BreezingForms\s*:\s*([^}]+)\}/i',
            function (array $matches): string {
                $formReference = trim($matches[1]);
                if ($formReference === '') {
                    return $matches[0];
                }

                $cacheKey = strtolower($formReference);
                if (array_key_exists($cacheKey, $this->breezingFormsRenderCache)) {
                    return $this->breezingFormsRenderCache[$cacheKey] !== ''
                        ? $this->breezingFormsRenderCache[$cacheKey]
                        : $matches[0];
                }

                $replacement = $this->renderBreezingFormsByComponent($formReference);
                $this->breezingFormsRenderCache[$cacheKey] = $replacement;

                return $replacement !== '' ? $replacement : $matches[0];
            },
            $markup
        );

        return $rendered ?? $markup;
    }

    private function renderBreezingFormsByComponent(string $formReference): string
    {
        $component = $this->resolveBreezingFormsComponent();
        if (!is_array($component) || !isset($component['entry'], $component['option'])) {
            return '';
        }
        $componentEntry = (string) $component['entry'];
        $componentOption = (string) $component['option'];

        $requestSnapshot = $_REQUEST;
        $getSnapshot = $_GET;
        $postSnapshot = $_POST;

        $globalNames = ['ff_applic', 'plg_editable', 'plg_editable_override', 'xModuleId'];
        $globalSnapshot = [];
        foreach ($globalNames as $name) {
            $globalSnapshot[$name . '_set'] = array_key_exists($name, $GLOBALS);
            $globalSnapshot[$name] = $globalSnapshot[$name . '_set'] ? $GLOBALS[$name] : null;
        }

        try {
            $_REQUEST['option'] = $componentOption;
            $_GET['option'] = $componentOption;
            $_REQUEST['ff_applic'] = 'plg_facileforms';
            $_GET['ff_applic'] = 'plg_facileforms';
            $_REQUEST['ff_task'] = 'view';
            $_GET['ff_task'] = 'view';
            $_REQUEST['ff_page'] = 1;
            $_GET['ff_page'] = 1;
            $_REQUEST['ff_target'] = 1;
            $_GET['ff_target'] = 1;
            $_REQUEST['ff_frame'] = 0;
            $_GET['ff_frame'] = 0;
            $_REQUEST['ff_module_id'] = 0;
            $_GET['ff_module_id'] = 0;
            $_REQUEST['ff_contentid'] = (int) $this->id;
            $_GET['ff_contentid'] = (int) $this->id;

            if (ctype_digit($formReference)) {
                $_REQUEST['ff_form'] = (int) $formReference;
                $_GET['ff_form'] = (int) $formReference;
                unset($_REQUEST['ff_name'], $_GET['ff_name']);
            } else {
                $_REQUEST['ff_name'] = $formReference;
                $_GET['ff_name'] = $formReference;
                unset($_REQUEST['ff_form'], $_GET['ff_form']);
            }

            $GLOBALS['ff_applic'] = 'plg_facileforms';
            $GLOBALS['plg_editable'] = 1;
            // Keep override disabled to avoid destructive replacement of user records.
            $GLOBALS['plg_editable_override'] = 0;
            $GLOBALS['xModuleId'] = 0;

            ob_start();
            include $componentEntry;
            $output = ob_get_clean();

            return is_string($output) ? $output : '';
        } catch (\Throwable $e) {
            return '';
        } finally {
            $_REQUEST = $requestSnapshot;
            $_GET = $getSnapshot;
            $_POST = $postSnapshot;

            foreach ($globalNames as $name) {
                if (!empty($globalSnapshot[$name . '_set'])) {
                    $GLOBALS[$name] = $globalSnapshot[$name];
                } else {
                    unset($GLOBALS[$name]);
                }
            }
        }
    }

    private function applyEditByTypeRendering(): void
    {
        if (!is_object($this->item) || !$this->edit_by_type) {
            return;
        }

        $template = (string) ($this->item->template ?? $this->tpl ?? '');
        if ($template === '') {
            return;
        }

        $db = $this->getDatabase();
        $db->setQuery(
            'Select articles.`article_id`'
            . ' From #__contentbuilderng_articles As articles, #__content As content'
            . ' Where content.id = articles.article_id'
            . ' And (content.state = 1 Or content.state = 0)'
            . ' And articles.form_id = ' . (int) $this->id
            . ' And articles.record_id = ' . $db->quote((string) $this->record_id)
        );
        $articleId = (int) $db->loadResult();

        $table = new \Joomla\CMS\Table\Content($db);
        if ($articleId > 0) {
            $table->load($articleId);
        }

        $table->cbrecord = $this->item;
        $table->text = $template;

        $alias = $table->alias
            ? $this->toUnicodeSlug((string) $table->alias)
            : $this->toUnicodeSlug((string) ($this->item->page_title ?? $this->page_title));
        if (trim(str_replace('-', '', $alias)) === '') {
            $alias = (new Date())->format('%Y-%m-%d-%H-%M-%S');
        }
        $table->slug = ($articleId > 0 ? $articleId : 0) . ':' . $alias . ':contentbuilderng_slug_used';

        $registry = new Registry();
        $registry->loadString((string) ($table->attribs ?? ''));

        $app = $this->getApp();
        $limitstart = $app->getInput()->getInt('limitstart', 0);
        $start = $app->getInput()->getInt('start', 0);
        $page = $limitstart ? $limitstart : $start;
        $dispatcher = $app->getDispatcher();
        $hasBfShortcode = $this->hasBreezingFormsPlaceholder($template);

        PluginHelper::importPlugin('content');

        $this->dispatchContentPrepare($dispatcher, $table, $registry, $page);

        if ($hasBfShortcode && $this->hasBreezingFormsPlaceholder((string) ($table->text ?? ''))) {
            $table->text = $this->renderBreezingFormsShortcodes((string) ($table->text ?? ''));
        }

        $this->event ??= new \stdClass();
        $eventResult = $dispatcher->dispatch(
            'onContentAfterTitle',
            new \Joomla\CMS\Event\Content\AfterTitleEvent('onContentAfterTitle', [
                'context' => 'com_content.article',
                'subject' => $table,
                'params' => $registry,
                'page' => $page,
            ])
        );
        $results = array_map(CastHelper::toString(...), (array) $eventResult->getArgument('result'));
        $this->event->afterDisplayTitle = trim(implode("\n", $results));

        $eventResult = $dispatcher->dispatch(
            'onContentBeforeDisplay',
            new \Joomla\CMS\Event\Content\BeforeDisplayEvent('onContentBeforeDisplay', [
                'context' => 'com_content.article',
                'subject' => $table,
                'params' => $registry,
                'page' => $page,
            ])
        );
        $results = array_map(CastHelper::toString(...), (array) $eventResult->getArgument('result'));
        $this->event->beforeDisplayContent = trim(implode("\n", $results));

        $eventResult = $dispatcher->dispatch(
            'onContentAfterDisplay',
            new \Joomla\CMS\Event\Content\AfterDisplayEvent('onContentAfterDisplay', [
                'context' => 'com_content.article',
                'subject' => $table,
                'params' => $registry,
                'page' => $page,
            ])
        );
        $results = array_map(CastHelper::toString(...), (array) $eventResult->getArgument('result'));
        $this->event->afterDisplayContent = trim(implode("\n", $results));

        $processedTemplate = (string) ($table->text ?? '');
        $processedTemplate = $this->rewriteSlugLinks($processedTemplate);
        $processedTemplate = preg_replace('#<hr\s+id=("|\')system-readmore("|\')\s*\/*>#i', '', $processedTemplate) ?? $processedTemplate;

        if ($this->item !== null) {
            $this->item->template = $processedTemplate;
        }
        $this->tpl = $processedTemplate;

        if (isset($table->toc)) {
            $this->toc = $this->rewriteSlugLinks((string) $table->toc);
        }
    }

    private function useFallbackEditThemeCss(): void
    {
        $wa = $this->getDocument()->getWebAssetManager();
        $wa->getRegistry()->addExtensionRegistryFile('com_contentbuilderng');
        $wa->useStyle('com_contentbuilderng.content-fallback');
    }

    #[\Override]
    public function display($tpl = null): void
    {
        $debugRenderStart = microtime(true);
        $app = $this->getApp();
        /** @var EditModel|null $model */
        $model = $this->getModel();
        if ($model) {
            $this->state = method_exists($model, 'getState') ? $model->getState() : null;
            /** @var \stdClass|null $item */
            $item = method_exists($model, 'getItem') ? $model->getItem() : null;
            $this->item  = $item;
            /** @var \CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_breezingformsng|\CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_contentbuilderng|null $form */
            $form = method_exists($model, 'getForm') ? $model->getForm() : null;
            $this->form  = $form;
            $this->event = (object) [
                'afterDisplayTitle' => '',
                'beforeDisplayContent' => '',
                'afterDisplayContent' => '',
            ];

            if ($this->item instanceof \stdClass) {
                $props = [
                    'theme_css', 'theme_js', 'show_page_heading', 'page_title', 'record_id',
                    'edit_by_type', 'editable_template_configured', 'latest', 'back_button', 'created', 'created_by',
                    'modified', 'modified_by', 'create_articles', 'apply_button_title',
                    'save_button_title', 'id', 'article_options', 'article_settings',
                    'limited_options', 'show_id_column', 'toc', 'tpl',
                    'cb_show_author', 'cb_show_top_bar', 'cb_show_bottom_bar',
                    'show_title_breadcrumb',
                    'cb_filter_in_title', 'cb_prefix_in_title', 'debug_mode',
                    'debug_show_bf_id', 'debug_enable_logs', 'debug_show_request_logs',
                    'debug_show_permissions', 'debug_show_filters', 'debug_show_cb_id',
                    'cb_record_id', 'list_state',
                    'states', 'state_ids', 'state_titles', 'state_colors',
                    'list_rating', 'rating_slots', 'rating', 'rating_count', 'rating_sum',
                ];

                foreach ($props as $prop) {
                    if (property_exists($this->item, $prop)) {
                        $this->$prop = $this->item->$prop;
                    }
                }

                // Model exposes the rendered markup as $item->template; accept null/empty here.
                if (($this->tpl === null || $this->tpl === '') && property_exists($this->item, 'template')) {
                    $this->tpl = $this->item->template;
                }

                if ($this->form_name === '' && property_exists($this->item, 'name')) {
                    $this->form_name = (string) $this->item->name;
                }

                if ($this->id === 0 && property_exists($this->item, 'form_id')) {
                    $this->id = (int) $this->item->form_id;
                }

                if ($this->record_id === 0 && property_exists($this->item, 'record_id')) {
                    $this->record_id = (int) $this->item->record_id;
                }

                $siblings = $this->resolveSiblingRecordIds($this->item);
                $this->prev_record_id = (int) ($siblings['previous'] ?? 0);
                $this->next_record_id = (int) ($siblings['next'] ?? 0);
                $this->prev_record_start = (int) ($siblings['previous_start'] ?? 0);
                $this->next_record_start = (int) ($siblings['next_start'] ?? 0);

                $this->applyEditByTypeRendering();

                if ($this->theme_css === '' && $this->theme_js === '' && $this->item !== null && property_exists($this->item, 'theme_plugin')) {
                    $this->stored_theme = (string) ($this->item->theme_plugin ?? '');
                    $this->preview_theme = PreviewThemeHelper::resolve(
                        $app->getInput(),
                        \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active()
                    );
                    $menuTheme = MenuThemeHelper::resolve($app->getInput(), $this->stored_theme);
                    $themePlugin = PreviewThemeHelper::apply($menuTheme, $this->preview_theme);
                    $fallbackTheme = false;
                    if ($themePlugin === '' || !PluginHelper::importPlugin('contentbuilderng_themes', $themePlugin)) {
                        $themePlugin = 'thoth';
                        $fallbackTheme = !PluginHelper::importPlugin('contentbuilderng_themes', $themePlugin);
                    }
                    $dispatcher = $app->getDispatcher();

                    $eventObj = new \Joomla\CMS\Event\GenericEvent('onEditableTemplateCss', ['theme' => $themePlugin]);
                    $dispatcher->dispatch('onEditableTemplateCss', $eventObj);
                    $results = array_map(CastHelper::toString(...), (array) $eventObj->getArgument('result'));
                    $this->theme_css = trim(implode('', $results));
                    if ($this->theme_css === '' && $fallbackTheme) {
                        $this->useFallbackEditThemeCss();
                    }

                    $eventObj = new \Joomla\CMS\Event\GenericEvent('onEditableTemplateJavascript', ['theme' => $themePlugin]);
                    $dispatcher->dispatch('onEditableTemplateJavascript', $eventObj);
                    $results = array_map(CastHelper::toString(...), (array) $eventObj->getArgument('result'));
                    $this->theme_js = implode('', $results);
                }
            }
        } else {
            $this->state = null;
            $this->item  = null;
            $this->form  = null;
            $this->event = (object) [
                'afterDisplayTitle' => '',
                'beforeDisplayContent' => '',
                'afterDisplayContent' => '',
            ];
            $app->enqueueMessage(
                Text::_('COM_CONTENTBUILDERNG_EDIT_MODEL_NOT_FOUND'),
                'warning'
            );
        }

        if (!empty($this->debug_mode)) {
            $this->render_time_ms = round((microtime(true) - $debugRenderStart) * 1000, 1);
        }

        parent::display($tpl);
    }
}
