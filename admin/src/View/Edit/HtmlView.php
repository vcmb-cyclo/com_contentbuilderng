<?php

/**
 * @package     ContentBuilderNG
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\View\Edit;

// No direct access
\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use CB\Component\Contentbuilderng\Administrator\Extension\ContentbuilderngComponent;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Date\Date;
use Joomla\Registry\Registry;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Plugin\PluginHelper;
use CB\Component\Contentbuilderng\Site\Model\EditModel;
use CB\Component\Contentbuilderng\Administrator\View\Contentbuilderng\HtmlView as BaseHtmlView;

class HtmlView extends BaseHtmlView
{
    /** @var mixed */
    public $id;
    /** @var mixed */
    public $theme_css;
    /** @var mixed */
    public $theme_js;
    /** @var mixed */
    public $toc;
    /** @var mixed */
    public $event;
    /** @var mixed */
    public $show_page_heading;
    /** @var mixed */
    public $back_button;
    /** @var mixed */
    public $latest;
    /** @var mixed */
    public $limited_options;
    /** @var mixed */
    public $edit_by_type;
    /** @var mixed */
    public $create_articles;
    /** @var mixed */
    public $record_id;
    /** @var mixed */
    public $tpl;
    /** @var mixed */
    public $page_title;
    /** @var mixed */
    public $created;
    /** @var mixed */
    public $created_by;
    /** @var mixed */
    public $modified;
    /** @var mixed */
    public $modified_by;
    /** @var mixed */
    public $save_button_title;
    /** @var mixed */
    public $apply_button_title;

    /** @var mixed */
    protected $sectioncategories;
    /** @var mixed */
    protected $lists;
    /** @var mixed */
    protected $row;
    /** @var mixed */
    protected $article_settings;
    /** @var mixed */
    protected $article_options;
    private bool $frontend;
    /** @var array<string, string> */
    private array $breezingFormsRenderCache = [];

    private function getApp(): CMSApplicationInterface
    {
        $app = RuntimeContextHelper::getApplication();

        if (!$app instanceof CMSApplicationInterface) {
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

    #[\Override]
    public function getDispatcher()
    {
        return $this->getApp()->getDispatcher();
    }

    private function toUnicodeSlug(string $string): string
    {
        // Preserve the established Unicode slug normalization.
        $str = preg_replace('/\xE3\x80\x80/', ' ', $string) ?? $string;
        $str = str_replace('-', ' ', $str);
        $str = preg_replace('#[:\#\*"@+=;!&\.%()\]\/\'\\\\|\[]#', ' ', $str) ?? $str;
        $str = str_replace('?', '', $str);
        $str = trim(strtolower($str));
        $str = preg_replace('#\x20+#', '-', $str) ?? $str;

        return $str;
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
                'params'  => $registry,
                'page'    => $page,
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
            $_REQUEST['ff_contentid'] = CastHelper::toInt($this->id);
            $_GET['ff_contentid'] = CastHelper::toInt($this->id);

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

    #[\Override]
    public function display($tpl = null)
    {
        // Get data from the model
        $app = $this->getApp();
        $this->frontend = $app->isClient('site');
        //HTMLHelper::_('bootstrap.tooltip');

        // Get data from the model
        /** @var EditModel $model */
        $model = $this->getModel();
        $subject = (is_object($model) && method_exists($model, 'getData')) ? $model->getData() : null;
        if (!$subject instanceof \stdClass) {
            $subject = (object) [
                'edit_by_type' => false,
                'form_id' => 0,
                'record_id' => 0,
                'page_title' => '',
                'template' => '',
                'theme_plugin' => '',
                'show_page_heading' => false,
                'back_button' => false,
                'latest' => false,
                'limited_options' => false,
                'frontend' => $this->frontend,
                'create_articles' => false,
                'id' => 0,
                'created' => null,
                'created_by' => null,
                'modified' => null,
                'modified_by' => null,
                'save_button_title' => '',
                'apply_button_title' => '',
            ];
        }

        $event = new \stdClass();
        $event->afterDisplayTitle = '';
        $event->beforeDisplayContent = '';
        $event->afterDisplayContent = '';

        $table2 = new \stdClass();
        $table2->toc = '';

        if ($subject->edit_by_type) {
                $db = $this->getDatabase();
                $formIdValue = (int) $subject->form_id;
                $recordIdValue = (string) $subject->record_id;
                $query = $db->getQuery(true)
                    ->select('articles.' . $db->quoteName('article_id'))
                    ->from($db->quoteName('#__contentbuilderng_articles', 'articles'))
                    ->join('INNER', $db->quoteName('#__content', 'content'), 'content.id = articles.article_id')
                    ->where('(content.state = 1 OR content.state = 0)')
                    ->where('articles.form_id = :formId')
                    ->where('articles.record_id = :recordId')
                    ->bind(':formId', $formIdValue, ParameterType::INTEGER)
                    ->bind(':recordId', $recordIdValue);
                $db->setQuery($query);
                $article = $db->loadResult();

                $table = new \Joomla\CMS\Table\Content($db);

            $isNew = true;
            if ($article > 0) {
                $table->load($article);
                $isNew = false;
            }

            $table->cbrecord = $subject;
            $table->text = $table->cbrecord->template;

                $alias = $table->alias ? $this->toUnicodeSlug((string) $table->alias) : $this->toUnicodeSlug((string) $subject->page_title);
            if (trim(str_replace('-', '', $alias)) == '') {
                $datenow = (new Date());
                $alias = $datenow->format("%Y-%m-%d-%H-%M-%S");
            }

            // we pass the slug with a flag in the end, and see in the end if the slug has been used in the output
            $table->slug = ($article > 0 ? $article : 0) . ':' . $alias . ':contentbuilderng_slug_used';

            $registry = new Registry();
            $registry->loadString($table->attribs ?? '');

            // seems to be a joomla bug. if sef urls is enabled, "start" is used for paging in articles, else "limitstart" will be used
            $limitstart = $app->getInput()->getInt('limitstart', 0);
            $start = $app->getInput()->getInt('start', 0);
            $page = $limitstart ? $limitstart : $start;
            $hasBfShortcode = $this->hasBreezingFormsPlaceholder((string) ($table->text ?? ''));

            $dispatcher = $this->getDispatcher();
            PluginHelper::importPlugin('content');

            $this->dispatchContentPrepare($dispatcher, $table, $registry, $page);

            if ($hasBfShortcode && $this->hasBreezingFormsPlaceholder((string) ($table->text ?? ''))) {
                $table->text = $this->renderBreezingFormsShortcodes((string) ($table->text ?? ''));
            }
            $subject->template = $table->text;

            $eventResult = $dispatcher->dispatch(
                'onContentAfterTitle',
                new \Joomla\CMS\Event\Content\AfterTitleEvent('onContentAfterTitle', [
                    'context' => 'com_content.article',
                    'subject' => $table,
                    'params'  => $registry,
                    'page'    => $limitstart ? $limitstart : $start,
                ])
            );
            $results = array_map(CastHelper::toString(...), (array) $eventResult->getArgument('result'));
            $event->afterDisplayTitle = trim(implode("\n", $results));

            $eventResult = $dispatcher->dispatch(
                'onContentBeforeDisplay',
                new \Joomla\CMS\Event\Content\BeforeDisplayEvent('onContentBeforeDisplay', [
                    'context' => 'com_content.article',
                    'subject' => $table,
                    'params'  => $registry,
                    'page'    => $limitstart ? $limitstart : $start,
                ])
            );
            $results = array_map(CastHelper::toString(...), (array) $eventResult->getArgument('result'));
            $event->beforeDisplayContent = trim(implode("\n", $results));

            $eventResult = $dispatcher->dispatch(
                'onContentAfterDisplay',
                new \Joomla\CMS\Event\Content\AfterDisplayEvent('onContentAfterDisplay', [
                    'context' => 'com_content.article',
                    'subject' => $table,
                    'params'  => $registry,
                    'page'    => $limitstart ? $limitstart : $start,
                ])
            );
            $results = array_map(CastHelper::toString(...), (array) $eventResult->getArgument('result'));

            // if the slug has been used, we would like to stay in COM_CONTENTBUILDERNG, so we re-arrange the resulting url a little
            if (strstr($subject->template, 'contentbuilderng_slug_used') !== false) {
                $matches = array(array(), array());
                preg_match_all("/\\\"([^\"]*contentbuilderng_slug_used[^\"]*)\\\"/i", $subject->template, $matches);

                foreach ($matches[1] as $match) {
                    $sub = '';
                    $parameters = explode('?', $match);
                    if (count($parameters) == 2) {
                        $parameters[1] = str_replace('&amp;', '&', $parameters[1]);
                        $parameter = explode('&', $parameters[1]);
                        foreach ($parameter as $par) {
                            $keyval = explode('=', $par);
                            if ($keyval[0] != '' && $keyval[0] != 'option' && $keyval[0] != 'id' && $keyval[0] != 'record_id' && $keyval[0] != 'view' && $keyval[0] != 'catid' && $keyval[0] != 'Itemid' && $keyval[0] != 'lang') {
                                $sub .= '&' . $keyval[0] . '=' . (isset($keyval[1]) ? $keyval[1] : '');
                            }
                        }
                    }
                    $subject->template = str_replace($match, Route::_('index.php?option=com_contentbuilderng&view=details&id=' . $app->getInput()->getInt('id') . '&record_id=' . $app->getInput()->getCmd('record_id', '') . '&Itemid=' . $app->getInput()->getInt('Itemid', 0) . $sub), $subject->template);
                }
            }

            // the same for the case a toc has been created
            if (isset($table->toc) && strstr($table->toc, 'contentbuilderng_slug_used') !== false) {
                preg_match_all("/\\\"([^\"]*contentbuilderng_slug_used[^\"]*)\\\"/i", $table->toc, $matches);

                foreach ($matches[1] as $match) {
                    $sub = '';
                    $parameters = explode('?', $match);
                    if (count($parameters) == 2) {
                        $parameters[1] = str_replace('&amp;', '&', $parameters[1]);
                        $parameter = explode('&', $parameters[1]);
                        foreach ($parameter as $par) {
                            $keyval = explode('=', $par);
                            if ($keyval[0] != '' && $keyval[0] != 'option' && $keyval[0] != 'id' && $keyval[0] != 'record_id' && $keyval[0] != 'view' && $keyval[0] != 'catid' && $keyval[0] != 'Itemid' && $keyval[0] != 'lang') {
                                $sub .= '&' . $keyval[0] . '=' . (isset($keyval[1]) ? $keyval[1] : '');
                            }
                        }
                    }
                    $table->toc = str_replace($match, Route::_('index.php?option=com_contentbuilderng&view=details&id=' . $app->getInput()->getInt('id') . '&record_id=' . $app->getInput()->getCmd('record_id', '') . '&Itemid=' . $app->getInput()->getInt('Itemid', 0) . $sub), $table->toc);
                }
            }

            if (!isset($table->toc)) {
                $table2->toc = '';
            }

            $pattern = '#<hr\s+id=("|\')system-readmore("|\')\s*\/*>#i';
            $subject->template = preg_replace($pattern, '', $subject->template);
        }

        if (!$this->frontend) {
            ToolbarHelper::title($subject->page_title, 'logo_left');
        }

                $themePlugin = trim((string) ($subject->theme_plugin ?? ''));
        if ($themePlugin === '' || !PluginHelper::importPlugin('contentbuilderng_themes', $themePlugin)) {
            $themePlugin = 'thoth';
            PluginHelper::importPlugin('contentbuilderng_themes', $themePlugin);
        }
        $dispatcher = $this->getDispatcher();
        $eventResult = $dispatcher->dispatch('onEditableTemplateCss', new \Joomla\CMS\Event\GenericEvent('onEditableTemplateCss', ['theme' => $themePlugin]));
        $results = array_map(CastHelper::toString(...), (array) $eventResult->getArgument('result'));
        $theme_css = implode('', $results);
        $this->theme_css = $theme_css;

            $dispatcher = $this->getDispatcher();
        $eventResult = $dispatcher->dispatch('onEditableTemplateJavascript', new \Joomla\CMS\Event\GenericEvent('onEditableTemplateJavascript', ['theme' => $themePlugin]));
        $results = array_map(CastHelper::toString(...), (array) $eventResult->getArgument('result'));
        $theme_js = implode('', $results);
        $this->theme_js = $theme_js;

        $this->toc = $table2->toc;
        $this->event = $event;
        $this->show_page_heading = $subject->show_page_heading;
        $this->back_button = $subject->back_button;
        $this->latest = $subject->latest;

        $this->limited_options = $subject->limited_options;
        $this->edit_by_type = $subject->edit_by_type;
        $this->frontend = $subject->frontend;

        if (isset($subject->sectioncategories)) {
            $this->sectioncategories = $subject->sectioncategories;
        }

        if (isset($subject->lists)) {
            $this->lists = $subject->lists; // special for 1.5
        }
        if (isset($subject->row)) {
            $this->row = $subject->row; // special for 1.5
        }
        if (isset($subject->article_settings)) {
            $this->article_settings = $subject->article_settings;
        }
        if (isset($subject->article_options)) {
            $this->article_options = $subject->article_options;
        }
        $this->create_articles = $subject->create_articles;
        $this->record_id = $subject->record_id;
        $this->id = $subject->id;
        $this->tpl = $subject->template;
        $this->page_title = $subject->page_title;
        $this->created = $subject->created;
        $this->created_by = $subject->created_by;
        $this->modified = $subject->modified;
        $this->modified_by = $subject->modified_by;

        $this->save_button_title = $subject->save_button_title;
        $this->apply_button_title = $subject->apply_button_title;

        parent::display($tpl);
    }
}
