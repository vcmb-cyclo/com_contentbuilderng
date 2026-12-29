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

namespace CB\Component\Contentbuilderng\Site\Model;

// No direct access
\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\DeliverableFileHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\Logger;
use Joomla\CMS\Application\ApplicationHelper;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;
use Joomla\Utilities\ArrayHelper;
use Joomla\CMS\Language\Text;
use Joomla\Filesystem\Folder;
use Joomla\Registry\Registry;
use Joomla\CMS\Uri\Uri;
use Joomla\Filesystem\File;
use Joomla\CMS\Helper\MediaHelper;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Mail\Mail;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserHelper;
use Joomla\CMS\Event\Model\PrepareFormEvent;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use CB\Component\Contentbuilderng\Administrator\Extension\ContentbuilderngComponent;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\ContentbuilderngHelper;
use CB\Component\Contentbuilderng\Administrator\Contract\FormElementAfterValidationInterface;
use CB\Component\Contentbuilderng\Administrator\Helper\PackedDataHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\FormSourceFactory;
use CB\Component\Contentbuilderng\Administrator\Helper\StorageColumnTypeHelper;
use CB\Component\Contentbuilderng\Administrator\Service\ArticleService;
use CB\Component\Contentbuilderng\Administrator\Service\RuntimeUtilityService;
use CB\Component\Contentbuilderng\Administrator\Service\ListSupportService;
use CB\Component\Contentbuilderng\Administrator\Service\PathService;
use CB\Component\Contentbuilderng\Administrator\Service\PermissionService;
use CB\Component\Contentbuilderng\Administrator\Service\TemplateRenderService;
use CB\Component\Contentbuilderng\Administrator\Service\FieldValidationService;
use CB\Component\Contentbuilderng\Site\Helper\DuplicateKeyViolationHelper;
use CB\Component\Contentbuilderng\Site\Helper\MenuParamHelper;
use CB\Component\Contentbuilderng\Site\Helper\MenuListConfigurationHelper;
use CB\Component\Contentbuilderng\Site\Helper\PublishedRecordVisibilityHelper;
use CB\Component\Contentbuilderng\Site\Service\MenuDataFilterService;
use CB\Component\Contentbuilderng\Site\Model\Edit\ListStateAndRatingTrait;
use CB\Component\Contentbuilderng\Site\Model\Edit\OwnershipTrait;
use CB\Component\Contentbuilderng\Site\Model\Edit\PathHelpersTrait;
use CB\Component\Contentbuilderng\Site\Model\Edit\VisibilityTrait;

class EditModel extends BaseDatabaseModel
{
    /** @var mixed */
    protected $_data;

    /**
     * Applied when an upload field has no explicit allow-list configured.
     *
     * Historically an empty "allowed_file_extensions" meant "accept anything",
     * which allowed .php uploads into the configured (often web-reachable)
     * destination directory. Form designers can still widen this per field.
     *
     * @var list<string>
     */
    private const DEFAULT_ALLOWED_UPLOAD_EXTENSIONS = [
        'pdf', 'txt', 'csv', 'rtf',
        'doc', 'docx', 'odt', 'xls', 'xlsx', 'ods', 'ppt', 'pptx', 'odp',
        // NB: svg is deliberately absent — it can carry script and is served
        // inline when linked directly. Enable it per field if really needed.
        'png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'tif', 'tiff',
        'zip', 'gz', 'rar', '7z',
        'mp3', 'mp4', 'ogg', 'webm', 'wav',
    ];

    /**
     * True when any dot-separated segment of the name is a server-executable
     * extension.
     *
     * Some server configurations execute "shell.php.pdf", so checking only the
     * trailing extension is not enough.
     */
    private static function hasExecutableExtension(string $filename): bool
    {
        $segments = array_map('strtolower', array_slice(explode('.', $filename), 1));

        if ($segments === []) {
            return false;
        }

        $executables = array_merge(MediaHelper::EXECUTABLES, InputFilter::FORBIDDEN_FILE_EXTENSIONS);

        return array_intersect($segments, $executables) !== [];
    }

    /**
     * Input filter for a field set to "allow raw HTML".
     *
     * Raw markup is stored then printed unescaped, so on a form open to
     * guests it would be a stored XSS: a visitor who is not signed in gets the
     * safe HTML filter instead.
     */
    private function allowRawInputFilter(): string
    {
        return (bool) ($this->app->getIdentity()->guest ?? true) ? 'html' : 'raw';
    }

    private function getComponent(): ContentbuilderngComponent
    {
        $component = RuntimeContextHelper::getApplication()->bootComponent('com_contentbuilderng');

        if (!$component instanceof ContentbuilderngComponent) {
            throw new \RuntimeException('Unexpected component instance');
        }

        return $component;
    }

    use ListStateAndRatingTrait;
    use OwnershipTrait;
    use PathHelpersTrait;
    use VisibilityTrait;

    private AdministratorApplication|SiteApplication $app;
    private readonly RuntimeUtilityService $runtimeUtilityService;
    private readonly ListSupportService $listSupportService;
    private readonly TemplateRenderService $templateRenderService;
    private readonly FieldValidationService $fieldValidationService;

    private int $_id = 0;
    /** @var int */
    private $_record_id = 0;

    /** @var bool */
    private $frontend = false;

    /** @var bool */
    private $_menu_item = false;

    /** @var bool */
    private $_show_back_button = true;

    /** @var bool|int */
    private $_show_page_heading = true;

    /** @var array<int|string, list<string>> */
    private array $recordFilters = [];

    /** @var mixed */
    private $_latest = false;

    /** @var string */
    private $_page_title = '';

    /** @var string */
    private $_page_heading = '';

    /**
     * @param mixed $pk
     * @return mixed
     */
    public function getItem($pk = null)
    {
        $data = $this->getData();

        if (is_array($data)) {
            return $data[0] ?? null;
        }

        return $data ?: null;
    }

    /**
     * @param mixed $data
     * @param mixed $loadData
     * @return mixed
     */
    public function getForm($data = [], $loadData = true)
    {
        $item = $this->getItem();

        return is_object($item) && property_exists($item, 'form') ? $item->form : null;
    }

    /** @param array<string, mixed> $config */
    public function __construct(
        array $config = [],
        ?MVCFactoryInterface $factory = null
    ) {
        // IMPORTANT : on transmet factory/app/input à BaseController
        parent::__construct($config, $factory);

        $container = $this->getComponent()->getContainer();
        $app = $container->get(CMSApplicationInterface::class);
        if (!$app instanceof AdministratorApplication && !$app instanceof SiteApplication) {
            throw new \RuntimeException('Unexpected application instance');
        }
        $this->app = $app;
        $this->runtimeUtilityService = new RuntimeUtilityService($app);
        $this->listSupportService = $container->get(ListSupportService::class);
        $this->templateRenderService = $container->get(TemplateRenderService::class);
        $this->fieldValidationService = $container->get(FieldValidationService::class);
        $option = 'com_contentbuilderng';

        $this->app->getInput()->set('cb_category_id', null);

        $this->frontend = $this->app->isClient('site');

        if ($this->frontend && $this->app->getInput()->getInt('Itemid', 0)) {
            $this->_menu_item = true;

            // try menu item
            $menu = $this->app->getMenu();
            $item = $menu->getActive();

            if (is_object($item)) {
                $params = $item->getParams();
                $this->app->getInput()->set('cb_category_id', CastHelper::toInt(MenuParamHelper::getMenuParam($params, 'cb_category_id', 0)));

                if ($this->app->getInput()->getString('cb_controller', '') == 'edit') {
                    $this->_show_back_button = MenuParamHelper::getResolvedMenuToggle(
                        $params,
                        'cb_show_details_back_button',
                        1
                    ) === 1;
                }

                if (MenuParamHelper::getMenuParam($params, 'cb_latest', null) !== null) {
                    $this->_latest = MenuParamHelper::getMenuParam($params, 'cb_latest', null);
                }

                $resolvedMenuParams = $menu->getParams((int) $item->id);
                if ($item->getParams()->get('show_page_heading', null) !== null) {
                    $this->_show_page_heading = MenuParamHelper::resolvePageHeadingToggle(
                        $this->app,
                        $item->getParams()->get('show_page_heading', null),
                        $resolvedMenuParams?->get('show_page_heading', null),
                        $this->_show_page_heading ? 1 : 0
                    );
                }

                if ($item->getParams()->get('page_title', null) !== null) {
                    $this->_page_title = CastHelper::toString($item->getParams()->get('page_title', null));
                }

                if ($item->getParams()->get('page_heading', null) !== null) {
                    $this->_page_heading = CastHelper::toString($item->getParams()->get('page_heading', null));
                }
            }
        }

        $this->recordFilters = MenuDataFilterService::decode(
            $this->app->getInput()->get(MenuDataFilterService::INPUT_NAME, '', 'raw'),
            $this->runtimeUtilityService
        );

        $this->setIds($this->app->getInput()->getInt('id', 0), (int) $this->app->getInput()->getCmd('record_id', 0));

        if (!$this->frontend) {
            $this->app->getLanguage()->load('com_content');
        } else {
            $this->app->getLanguage()->load('com_content', JPATH_SITE . '/administrator');
            $this->app->getLanguage()->load('joomla', JPATH_SITE . '/administrator');
        }
    }

    /**
     * @param array<string,mixed> $field
     * @param array<array<string,mixed>> $fields
     * @return array<string>
     */
    private function validateField(
        array $field,
        array $fields,
        int $recordId,
        mixed $form,
        mixed $value
    ): array {
        $results = $this->fieldValidationService->validate($field, $fields, $recordId, $form, $value);
        $externalValidations = $this->fieldValidationService->getExternalValidationNames($field);

        foreach ($externalValidations as $validation) {
            PluginHelper::importPlugin('contentbuilderng_validation', $validation);
        }

        if ($externalValidations === []) {
            return $results;
        }

        $eventResult = $this->app->getDispatcher()->dispatch(
            'onValidate',
            new \Joomla\CMS\Event\GenericEvent(
                'onValidate',
                [$field, $fields, $recordId, $form, $value]
            )
        );
        $externalResults = (array) $eventResult->getArgument('result');
        // A plugin may return several messages at once: none of them may be lost.
        array_walk_recursive($externalResults, static function (mixed $message) use (&$results): void {
            $results[] = CastHelper::toString($message);
        });

        return $results;
    }

    /** @param array<mixed> $field */
    private function enqueueFieldValidationMessage(array $field, string $message): void
    {
        $fieldName = trim(CastHelper::toString($field['label'] ?? ''));
        if ($fieldName === '') {
            $fieldName = trim(CastHelper::toString($field['name'] ?? ''));
        }

        $badge = '<span class="badge text-bg-secondary me-1">'
            . htmlspecialchars($fieldName, ENT_QUOTES, 'UTF-8')
            . '</span>';

        $this->app->enqueueMessage($badge . $message, 'error');
    }

    /*
     * MAIN DETAILS AREA
     */

    public function setIds(int $id, int $record_id): void
    {
        // Set id and wipe data
        $this->_id = $id;
        $this->_record_id = $record_id;
        $this->_data = null;
    }

    /**
     * Strips control bytes that must never be persisted in a group field value:
     * NUL and the ASCII unit separator (0x1F). The latter is used internally by
     * the BreezingForms source (com_breezingformsng.php::getRecord()) as the
     * unambiguous delimiter between multi-select values; a raw POST (the
     * 'array' input filter applies no sanitisation) could otherwise smuggle a
     * stray 0x1F into a stored value and corrupt that reconstruction later.
     * @param array<mixed> $values
     * @return array<string>
     */
    private function sanitizeGroupSubmissionValues(array $values): array
    {
        return array_map(
            static fn($value): string => str_replace(["\x00", "\x1F"], '', CastHelper::toString($value)),
            $values
        );
    }

    #[\Override]
    protected function getDatabase(): DatabaseInterface
    {
        return $this->getComponent()->getContainer()->get(DatabaseInterface::class);
    }

    public function isEditableTemplateConfigured(): bool
    {
        $db = $this->getDatabase();
        $formId = $this->_id;
        $query = $db->getQuery(true)
            ->select($db->quoteName('editable_template'))
            ->from($db->quoteName('#__contentbuilderng_forms'))
            ->where($db->quoteName('id') . ' = :formId')
            ->bind(':formId', $formId, ParameterType::INTEGER);
        $db->setQuery($query);

        return trim((string) $db->loadResult()) !== '';
    }

    private function createMailer(): Mail
    {
        return $this->getComponent()->getContainer()->get(MailerFactoryInterface::class)->createMailer();
    }

    /** @return string */
    private function _buildQuery()
    {
        $isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();
        $query = 'Select * From #__contentbuilderng_forms Where id = ' . intval($this->_id);

        if (!$isAdminPreview) {
            $query .= ' And published = 1';
        }

        return $query;
    }

    /**
     * Gets the currencies
     * @return \stdClass|null
     */
    function getData()
    {
        // Lets load the data if it doesn't already exist
        if (empty($this->_data)) {
            $query = $this->_buildQuery();
            $this->_data = $this->_getList($query, 0, 1);

            if (!count($this->_data)) {
                throw new \Exception(Text::_('COM_CONTENTBUILDERNG_FORM_NOT_FOUND'), 404);
            }

            foreach ($this->_data as $data) {
                $isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();

                if (!$isAdminPreview) {
                    if (!$this->frontend) {
                        throw new \Exception(Text::_('COM_CONTENTBUILDERNG_RECORD_NOT_FOUND'), 404);
                    }
                }

                $data->show_page_heading = $this->_show_page_heading;
                $data->limited_options = $this->frontend ? $data->limited_article_options_fe : $data->limited_article_options;
                $data->form_id = $this->_id;
                $data->record_id = $this->_record_id;
                $data->editable_template_configured = trim((string) ($data->editable_template ?? '')) !== '';
                if ($data->type && $data->reference_id) {

                    // article options
                    $db = $this->getDatabase();
                    $query = $db->getQuery(true)
                        ->select(['content.id', 'content.modified_by', 'content.version', 'content.hits', 'content.catid'])
                        ->from($db->quoteName('#__contentbuilderng_articles') . ' AS ' . $db->quoteName('articles'))
                        ->innerJoin($db->quoteName('#__content') . ' AS ' . $db->quoteName('content') . ' ON content.id = articles.article_id')
                        ->where('(content.state = 1 OR content.state = 0)')
                        ->where($db->quoteName('articles.form_id') . ' = ' . (int)$this->_id)
                        ->where($db->quoteName('articles.record_id') . ' = ' . $db->quote($this->_record_id));
                    $db->setQuery($query);
                    $article = $db->loadAssoc();

                    if ($data->create_articles) {
                        Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_contentbuilderng/forms');
                        $formGetInstance = 'getInstance';
                        $form = Form::{$formGetInstance}('com_content.article', 'article', array('control' => 'Form', 'load_data' => true));

                        if (is_array($article)) {

                            $table = new \Joomla\CMS\Table\Content($this->getDatabase());
                            $loaded = $table->load($article['id']);
                            if ($loaded) {
                                // Convert to stdClass before adding other data.
                                $properties = [];
                                foreach (array_keys((array) $table->getFields()) as $fieldName) {
                                    $properties[$fieldName] = $table->$fieldName ?? null;
                                }
                                $item = ArrayHelper::toObject($properties, \stdClass::class);

                                /** @var \stdClass $item */
                                if (property_exists($item, 'params')) {
                                    $registry = new Registry;
                                    $registry->loadString($item->params);
                                    $item->params = $registry->toArray();
                                }

                                // Convert the params field to an array.
                                $registry = new Registry;
                                $registry->loadString($item->attribs);
                                $item->attribs = $registry->toArray();

                                // Convert the params field to an array.
                                $registry = new Registry;
                                $registry->loadString($item->metadata);
                                $item->metadata = $registry->toArray();
                                $item->articletext = trim($item->fulltext) != '' ? $item->introtext . "<hr id=\"system-readmore\" />" . $item->fulltext : $item->introtext;

                                // Import the approriate plugin group.
                                PluginHelper::importPlugin('content');

                                // Trigger the form preparation event.
                                $dispatcher = $this->app->getDispatcher();
                                $eventResult = $dispatcher->dispatch(
                                    'onContentPrepareForm',
                                    new PrepareFormEvent('onContentPrepareForm', [
                                        'subject' => $form,
                                        'data'    => $item,
                                    ])
                                );
                                $results = array_map(CastHelper::toString(...), (array) $eventResult->getArgument('result'));

                                // Keep event results for compatibility; exceptions are handled upstream.

                                $form->bind($item);

                                $data->sectioncategories = array();
                                $data->row = $item;
                                $data->lists = array();
                            } else {
                                $data->sectioncategories = array();
                                $data->row = new \stdClass();
                                $data->row->title = '';
                                $data->row->alias = ''; // special for 1.5
                                $data->lists = array('state' => '', 'frontpage' => '', 'sectionid' => '', 'catid' => ''); // special for 1.5
                            }

                            $data->article_settings = new \stdClass();
                            $data->article_settings->modified_by = $article['modified_by'];
                            $data->article_settings->version = $article['version'];
                            $data->article_settings->hits = $article['hits'];
                            $data->article_settings->catid = $article['catid'];
                        } else {
                            $data->article_settings = new \stdClass();
                            $data->article_settings->modified_by = 0;
                            $data->article_settings->version = 0;
                            $data->article_settings->hits = 0;
                            $data->article_settings->catid = 0;
                        }

                        $data->article_options = $form;
                    }

                    $this->_show_back_button = MenuParamHelper::resolveInputOrMenuToggle(
                        $this->app,
                        'cb_show_details_back_button',
                        (int) ($data->show_back_button ?? 1)
                    ) === 1;
                    $data->back_button = $this->app->getInput()->getBool('latest', 0) && !$this->app->getInput()->getCmd('record_id', 0) ? false : $this->_show_back_button;
                    $data->latest = $this->_latest;
                    $data->frontend = $this->frontend;
                    $data->form = FormSourceFactory::getForm($data->type, $data->reference_id);
                    if (!$data->form?->exists) {
                        throw new \Exception(Text::_('COM_CONTENTBUILDERNG_FORM_NOT_FOUND'), 404);
                    }
                    $prefixInTitle = $this->getMenuToggle('cb_prefix_in_title', (int) ($data->cb_prefix_in_title ?? 0));
                    $baseTitle = '';
                    if ($this->_show_page_heading && $this->_page_title !== '') {
                        $baseTitle = (string) $this->_page_title;
                    } elseif ($this->_menu_item) {
                        $baseTitle = (string) $this->app->getDocument()->getTitle();
                    } else {
                        $baseTitle = (string) $data->form->getPageTitle();
                    }

                    $viewTitle = $data->use_view_name_as_title ? (string) $data->name : $baseTitle;
                    $data->page_title = $viewTitle;
                    if ($prefixInTitle === 1 && $data->use_view_name_as_title && $baseTitle !== '') {
                        $data->page_title = trim($viewTitle . ' - ' . $baseTitle);
                    }

                    $data->labels = $data->form->getElementLabels();
                    $ids = array();
                    foreach ($data->labels as $reference_id => $label) {
                        $ids[] = $this->getDatabase()->quote($reference_id);
                    }

                    if (count($ids)) {
                        $db = $this->getDatabase();
                        $query = $db->getQuery(true)
                            ->select([$db->quoteName('label'), $db->quoteName('reference_id')])
                            ->from($db->quoteName('#__contentbuilderng_elements'))
                            ->where($db->quoteName('form_id') . ' = ' . (int)$this->_id)
                            ->where($db->quoteName('reference_id') . ' IN (' . implode(',', $ids) . ')')
                            ->where($db->quoteName('published') . ' = 1')
                            ->order($db->quoteName('ordering'));
                        $db->setQuery($query);
                        /** @var array<array{reference_id: int|string, ...}> $rows */
                        $rows = $db->loadAssocList();
                        $ids = array();
                        foreach ($rows as $row) {
                            $ids[] = $row['reference_id'];
                        }
                        $ids = MenuListConfigurationHelper::filterSearchableElements(
                            $ids,
                            (string) $this->app->getInput()->getString('cb_menu_published_fields', '')
                        );
                    }

                    if (!$this->isRecordAllowedByMenuFilter($data, $ids)) {
                        throw new \Exception(Text::_('COM_CONTENTBUILDERNG_RECORD_NOT_FOUND'), 404);
                    }

                    $isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();
                    $publishedOnly = $this->shouldRestrictToPublishedOnly($data, $isAdminPreview);

                    $data->items = $data->form->getRecord(
                        $this->_record_id,
                        $publishedOnly,
                        $this->frontend ? $this->getEffectiveOwnershipUserId((bool) $data->own_only_fe) : $this->getEffectiveOwnershipUserId((bool) $data->own_only),
                        $this->frontend ? $data->show_all_languages_fe : true
                    );

                    if (count($data->items)) {

                        $user = null;

                        if ($data->act_as_registration) {
                            $meta = $data->form->getRecordMetadata($this->_record_id);
                            $db = $this->getDatabase();
                            $query = $db->getQuery(true)
                                ->select('*')
                                ->from($db->quoteName('#__users'))
                                ->where($db->quoteName('id') . ' = ' . (int)$meta->created_id);
                            $db->setQuery($query);
                            $user = $db->loadObject();
                        }

                        $label = '';
                        foreach ($data->items as $rec) {
                            if ($rec->recElementId == $data->title_field) {
                                if ($data->act_as_registration && $user !== null) {
                                    if ($data->registration_name_field == $rec->recElementId) {
                                        $rec->recValue = $user->name;
                                    } else
                                        if ($data->registration_username_field == $rec->recElementId) {
                                        $rec->recValue = $user->username;
                                    } else
                                            if ($data->registration_email_field == $rec->recElementId) {
                                        $rec->recValue = $user->email;
                                    } else
                                                if ($data->registration_email_repeat_field == $rec->recElementId) {
                                        $rec->recValue = $user->email;
                                    }
                                }
                                $candidateLabel = trim((string) ContentbuilderngHelper::cbinternal($rec->recValue));
                                if ($candidateLabel !== '') {
                                    $label = $candidateLabel;
                                    break;
                                }
                            }
                        }

                        // Preserve the computed CB title when Prefix In Title is enabled.
                        // Fall back to the Joomla menu title only when no CB title was built.
                        $prefixTitle = (string) $data->page_title;
                        if ($prefixTitle === '' && $this->_show_page_heading && $this->_page_title !== '') {
                            $data->page_title = (string) $this->_page_title;
                        }

                        if ($this->frontend) {
                            $document = $this->app->getDocument();
                            $document->setTitle(html_entity_decode($data->page_title, ENT_QUOTES, 'UTF-8'));
                        }
                    }

                    //if(!$data->edit_by_type){

                    $i = 0;
                    $api_items = '';
                    $api_names = $data->form->getElementNames();
                    $cntItems = count($api_names);
                    foreach ($api_names as $reference_id => $api_name) {
                        $api_items .= '"' . addslashes($api_name) . '": "' . addslashes((string) $reference_id) . '"' . ($i + 1 < $cntItems ? ',' : '');
                        $i++;
                    }
                    $items = $api_items;

                    $this->app->getDocument()->getWebAssetManager()->addInlineScript(
                        '
<!--
var contentbuilderng = new function(){

   this.items = {' . $items . '};
   var items = this.items;

   this._ = function(name){
     var els = document.getElementsByName("cb_"+items[name]);
     if(els.length == 0){
        els = document.getElementsByName("cb_"+items[name]+"[]");
     }
     return els.length == 1 ? els[0] : els;
   };
   
   var _ = this._;

   this.urldecode = function (str) {
       return decodeURIComponent((str+\'\').replace(/\+/g, \'%20\'));
   };

   this.getQuery = function ( name ){
       name = name.replace(/[\[]/,"\\\[").replace(/[\]]/,"\\\]");  
       var regexS = "[\\?&]"+name+"=([^&#]*)";  
       var regex = new RegExp( regexS );
       var results = regex.exec( window.location.href ); 
       if( results == null ){
           return null;
       } else {
           return this.urldecode(results[1]);
       }
   };

   this.onClick = function(name, func){
        if(typeof func != "function") return;
        var els = document.getElementsByName("cb_"+items[name]);
        if(els.length == 0){
            els = document.getElementsByName("cb_"+items[name]+"[]");
        }
        for(var i = 0; i < els.length; i++){
            els[i].onclick = func;
        }
   };
   this.onFocus = function(name, func){
        if(typeof func != "function") return;
        var els = document.getElementsByName("cb_"+items[name]);
        if(els.length == 0){
            els = document.getElementsByName("cb_"+items[name]+"[]");
        }
        for(var i = 0; i < els.length; i++){
            els[i].onfocus = func;
        }
   };
   this.onBlur = function(name, func){
        if(typeof func != "function") return;
        var els = document.getElementsByName("cb_"+items[name]);
        if(els.length == 0){
            els = document.getElementsByName("cb_"+items[name]+"[]");
        }
        for(var i = 0; i < els.length; i++){
            els[i].onblur = func;
        }
   };
   this.onChange = function(name, func){
        if(typeof func != "function") return;
        var els = document.getElementsByName("cb_"+items[name]);
        if(els.length == 0){
            els = document.getElementsByName("cb_"+items[name]+"[]");
        }
        for(var i = 0; i < els.length; i++){
            els[i].onchange = func;
        }
   };
   this.onSelect = function(name, func){
        if(typeof func != "function") return;
        var els = document.getElementsByName("cb_"+items[name]);
        if(els.length == 0){
            els = document.getElementsByName("cb_"+items[name]+"[]");
        }
        for(var i = 0; i < els.length; i++){
            els[i].onselect = func;
        }
   };
   
   this.submitReady = function(){ return true; };
   var _submitReady = this.submitReady;
   this.onSubmit = function(){ if(arguments.length > 0 && typeof arguments[0] == "function") { _submitReady = arguments[0]; return; } if(typeof _submitReady == "function" && _submitReady()) { document.forms.adminForm.submit(); } };
}
//-->
'
                    );
                    //}

                    $menuEditableIds = MenuListConfigurationHelper::filterSearchableElements(
                        $ids,
                        (string) $this->app->getInput()->getString('cb_menu_edit_fields', '')
                    );
                    $data->template = $this->templateRenderService->getEditableTemplate($this->_id, $this->_record_id, $data->items, $ids, !$data->edit_by_type, $menuEditableIds);

                    if (
                        $this->app->isClient('administrator')
                        && strpos($data->template, '[[hide-admin-title]]') !== false
                    ) {

                        $data->page_title = '';
                    }

                    $metadata = $data->form->getRecordMetadata($this->_record_id);

                    if ($metadata instanceof \stdClass && $data->metadata) {
                        $data->created = $metadata->created ? $metadata->created : '';
                        $data->created_by = $metadata->created_by ? $metadata->created_by : '';
                        $data->modified = $metadata->modified ? $metadata->modified : '';
                        $data->modified_by = $metadata->modified_by ? $metadata->modified_by : '';
                    } else {
                        $data->created = '';
                        $data->created_by = '';
                        $data->modified = '';
                        $data->modified_by = '';
                    }
                }
                $data = $this->appendListStateData($data);
                return $this->appendRatingData($data);
            }
        }
        return null;
    }

    /**
     * @param mixed $field
     * @param array<mixed> $fields
     * @param object|null $form
     * @param string $record_id
     * @param mixed $value
     * @return string
     */
    public static function customValidate(string $code, $field, $fields, $record_id, $form, $value)
    {
        $msg = '';
        eval($code);
        return $msg;
    }

    /**
     * @param mixed $article_id
     * @param mixed $field
     * @param list<mixed> $fields
     * @param object|null $form
     * @param mixed $record_id
     * @param list<mixed> $values
     * @return string
     */
    public static function customAction(string $code, $record_id, $article_id, $form, $field, $fields, array $values)
    {
        $msg = '';
        eval($code);
        return $msg;
    }

    /** @return mixed */
    function store()
    {

        if (!\Joomla\CMS\Session\Session::checkToken('post')) {
            throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
        }

        PluginHelper::importPlugin('contentbuilderng_submit');
        $session = $this->app->getSession();
        $session->remove('com_contentbuilderng.' . $this->_id . '.cb_failed_values');
        $this->app->getInput()->set('cb_submission_failed', 0);

        $query = $this->_buildQuery();
        $this->_data = $this->_getList($query, 0, 1);

        if (!count($this->_data)) {
            throw new \Exception(Text::_('COM_CONTENTBUILDERNG_FORM_NOT_FOUND'), 404);
        }

        $isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();

        foreach ($this->_data as $data) {
            if (!$isAdminPreview) {
                if (!$this->frontend) {
                    throw new \Exception(Text::_('COM_CONTENTBUILDERNG_RECORD_NOT_FOUND'), 404);
                }
            }

            $data->form_id = $this->_id;

            if ($data->type && $data->reference_id) {

                $values = array();
                $data->form = FormSourceFactory::getForm($data->type, $data->reference_id);

                if (!$data->form) {
                    throw new \Exception(Text::_('COM_CONTENTBUILDERNG_FORM_NOT_FOUND'), 404);
                }

                $meta = $data->form->getRecordMetadata($this->_record_id);
                if (!$data->edit_by_type) {

                    $noneditable_fields = $this->listSupportService->getListNonEditableElements($this->_id);
                    $names = $data->form->getElementNames();

                    $db = $this->getDatabase();
                    $query = $db->getQuery(true)
                        ->select('*')
                        ->from($db->quoteName('#__contentbuilderng_elements'))
                        ->where($db->quoteName('form_id') . ' = ' . (int)$this->_id)
                        ->where($db->quoteName('published') . ' = 1')
                        ->where($db->quoteName('editable') . ' = 1');
                    $db->setQuery($query);
                    /** @var array<array{reference_id: int|string, type: string, options: string|null, custom_action_script: string|null, custom_validation_script: string|null, ...}> $fields */
                    $fields = $db->loadAssocList();
                    $viewEditableIds = array_column($fields, 'reference_id');
                    $menuPublishedIds = MenuListConfigurationHelper::filterSearchableElements(
                        $viewEditableIds,
                        (string) $this->app->getInput()->getString('cb_menu_published_fields', '')
                    );
                    $menuEditableIds = MenuListConfigurationHelper::filterSearchableElements(
                        $menuPublishedIds,
                        (string) $this->app->getInput()->getString('cb_menu_edit_fields', '')
                    );
                    $menuEditableLookup = array_fill_keys(array_map('strval', $menuEditableIds), true);
                    foreach ($viewEditableIds as $viewEditableId) {
                        if (!isset($menuEditableLookup[(string) $viewEditableId])) {
                            $noneditable_fields[] = $viewEditableId;
                        }
                    }
                    $fields = array_values(array_filter(
                        $fields,
                        static fn(array $field): bool => isset($menuEditableLookup[(string) ($field['reference_id'] ?? '')])
                    ));

                    $the_fields = array();
                    $the_name_field = null;
                    $the_username_field = null;
                    $the_password_field = null;
                    $the_password_repeat_field = null;
                    $the_email_field = null;
                    $the_email_repeat_field = null;
                    $the_html_fields = array();
                    $the_upload_fields = array();
                    $the_captcha_field = null;
                    $the_failed_registration_fields = array();

                    foreach ($fields as $special_field) {
                        switch ($special_field['type']) {
                            case 'text':
                            case 'upload':
                            case 'captcha':
                            case 'textarea':
                                if ($special_field['type'] == 'upload') {
                                    $options = PackedDataHelper::decodePackedData($special_field['options'], null, false);
                                    if (!is_object($options)) {
                                        $options = new \stdClass();
                                    }
                                    $special_field['options'] = $options;
                                    $the_upload_fields[(string) $special_field['reference_id']] = $special_field;
                                } else if ($special_field['type'] == 'captcha') {
                                    $options = PackedDataHelper::decodePackedData($special_field['options'], null, false);
                                    if (!is_object($options)) {
                                        $options = new \stdClass();
                                    }
                                    $special_field['options'] = $options;
                                    $the_captcha_field = $special_field;
                                } else if ($special_field['type'] == 'textarea') {
                                    $options = PackedDataHelper::decodePackedData($special_field['options'], null, false);
                                    if (!is_object($options)) {
                                        $options = new \stdClass();
                                    }
                                    $special_field['options'] = $options;
                                    if (isset($special_field['options']->allow_html) && $special_field['options']->allow_html) {
                                        $the_html_fields[(string) $special_field['reference_id']] = $special_field;
                                    } else {
                                        $the_fields[(string) $special_field['reference_id']] = $special_field;
                                    }
                                } else {
                                    $options = PackedDataHelper::decodePackedData($special_field['options'], null, false);
                                    if (!is_object($options)) {
                                        $options = new \stdClass();
                                    }
                                    $special_field['options'] = $options;
                                    if ($data->act_as_registration && $data->registration_username_field == $special_field['reference_id']) {
                                        $the_username_field = $special_field;
                                    } else if ($data->act_as_registration && $data->registration_name_field == $special_field['reference_id']) {
                                        $the_name_field = $special_field;
                                    } else if ($data->act_as_registration && $data->registration_password_field == $special_field['reference_id']) {
                                        $the_password_field = $special_field;
                                    } else if ($data->act_as_registration && $data->registration_password_repeat_field == $special_field['reference_id']) {
                                        $the_password_repeat_field = $special_field;
                                    } else if ($data->act_as_registration && $data->registration_email_field == $special_field['reference_id']) {
                                        $the_email_field = $special_field;
                                    } else if ($data->act_as_registration && $data->registration_email_repeat_field == $special_field['reference_id']) {
                                        $the_email_repeat_field = $special_field;
                                    } else {
                                        $the_fields[(string) $special_field['reference_id']] = $special_field;
                                    }
                                }
                                break;
                            default:
                                $options = PackedDataHelper::decodePackedData($special_field['options'], null, false);
                                if (!is_object($options)) {
                                    $options = new \stdClass();
                                }
                                $special_field['options'] = $options;
                                $the_fields[(string) $special_field['reference_id']] = $special_field;
                        }
                    }

                    // we have defined a captcha, so let's test it
                    if ($the_captcha_field !== null && !in_array($the_captcha_field['reference_id'], $noneditable_fields)) {

                        if (!class_exists('Securimage')) {
                            $composerAutoload = JPATH_ADMINISTRATOR . '/components/com_contentbuilderng/vendor/autoload.php';
                            $vendorSecurimage = JPATH_ADMINISTRATOR . '/components/com_contentbuilderng/vendor/bgli100/securimage/securimage.php';

                            if (is_file($composerAutoload)) {
                                require_once $composerAutoload;
                            }

                            if (!class_exists('Securimage') && is_file($vendorSecurimage)) {
                                require_once $vendorSecurimage;
                            }
                        }

                        $securimage = new \Securimage();
                        $cap_value = $this->app->getInput()->post->get('cb_' . $the_captcha_field['reference_id'], null, 'raw');
                        if ($securimage->check(CastHelper::toString($cap_value)) == false) {
                            $this->app->getInput()->set('cb_submission_failed', 1);
                            $this->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_CAPTCHA_FAILED'), 'error');
                        }
                        $values[(string) $the_captcha_field['reference_id']] = $cap_value;
                        $noneditable_fields[] = $the_captcha_field['reference_id'];
                    }

                    // now let us see if we have a registration
                    // make sure to wait for previous errors
                    if ($data->act_as_registration && $the_name_field !== null && $the_email_field !== null && $the_email_repeat_field !== null && $the_password_field !== null && $the_password_repeat_field !== null && $the_username_field !== null) {

                        $pw1 = CastHelper::toString($this->app->getInput()->post->get('cb_' . $the_password_field['reference_id'], '', 'raw'));
                        $pw2 = CastHelper::toString($this->app->getInput()->post->get('cb_' . $the_password_repeat_field['reference_id'], '', 'raw'));
                        $email = CastHelper::toString($this->app->getInput()->post->get('cb_' . $the_email_field['reference_id'], '', 'raw'));
                        $email2 = CastHelper::toString($this->app->getInput()->post->get('cb_' . $the_email_repeat_field['reference_id'], '', 'raw'));
                        $name = CastHelper::toString($this->app->getInput()->post->get('cb_' . $the_name_field['reference_id'], '', 'raw'));
                        $username = CastHelper::toString($this->app->getInput()->post->get('cb_' . $the_username_field['reference_id'], '', 'raw'));
                        $usernameLength = function_exists('mb_strlen') ? mb_strlen($username, 'UTF-8') : strlen($username);

                        if (!$this->app->getInput()->get('cb_submission_failed', 0, 'string')) {

                            if (!trim($name)) {
                                $this->app->getInput()->set('cb_submission_failed', 1);
                                $this->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_NAME_EMPTY'), 'error');
                            }

                            if (!trim($username)) {
                                $this->app->getInput()->set('cb_submission_failed', 1);
                                $this->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_USERNAME_EMPTY'), 'error');
                            } else if (preg_match("#[<>\"'%;()&]#i", $username) || $usernameLength < 2) {
                                $this->app->getInput()->set('cb_submission_failed', 1);
                                $this->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_USERNAME_INVALID'), 'error');
                            }

                            if (!trim($email)) {
                                $this->app->getInput()->set('cb_submission_failed', 1);
                                $this->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_EMAIL_EMPTY'), 'error');
                            } else if (!ContentbuilderngHelper::isEmail($email)) {
                                $this->app->getInput()->set('cb_submission_failed', 1);
                                $this->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_EMAIL_INVALID'), 'error');
                            } else if ($email != $email2) {
                                $this->app->getInput()->set('cb_submission_failed', 1);
                                $this->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_EMAIL_MISMATCH'), 'error');
                            }

                            if (!$meta->created_id && !(int) ($this->app->getIdentity()->id ?? 0)) {

                                if ($this->userConflictExists('username', $username)) {
                                    $this->app->getInput()->set('cb_submission_failed', 1);
                                    $this->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_USERNAME_NOT_AVAILABLE'), 'error');
                                }

                                if ($this->userConflictExists('email', $email)) {
                                    $this->app->getInput()->set('cb_submission_failed', 1);
                                    $this->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_EMAIL_EMPTY'), 'error');
                                }

                                if ($pw1 != $pw2) {
                                    $this->app->getInput()->set('cb_submission_failed', 1);
                                    $this->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_PASSWORD_MISMATCH'), 'error');

                                    $this->app->getInput()->set('cb_' . $the_password_field['reference_id'], '');
                                    $this->app->getInput()->set('cb_' . $the_password_repeat_field['reference_id'], '');
                                } else if (!trim($pw1)) {
                                    $this->app->getInput()->set('cb_submission_failed', 1);
                                    $this->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_PASSWORD_EMPTY'), 'error');

                                    $this->app->getInput()->set('cb_' . $the_password_field['reference_id'], '');
                                    $this->app->getInput()->set('cb_' . $the_password_repeat_field['reference_id'], '');
                                }
                            } else {
                                $excludeId = ($meta->created_id && $meta->created_id != (int) ($this->app->getIdentity()->id ?? 0))
                                    ? (int) $meta->created_id
                                    : (int) ($this->app->getIdentity()->id ?? 0);

                                if ($this->userConflictExists('username', $username, $excludeId)) {
                                    $this->app->getInput()->set('cb_submission_failed', 1);
                                    $this->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_USERNAME_NOT_AVAILABLE'), 'error');
                                }

                                if ($this->userConflictExists('email', $email, $excludeId)) {
                                    $this->app->getInput()->set('cb_submission_failed', 1);
                                    $this->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_EMAIL_EMPTY'), 'error');
                                }

                                if (trim($pw1) != '' || trim($pw2) != '') {

                                    if ($pw1 != $pw2) {
                                        $this->app->getInput()->set('cb_submission_failed', 1);
                                        $this->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_PASSWORD_MISMATCH'), 'error');

                                        $this->app->getInput()->set('cb_' . $the_password_field['reference_id'], '');
                                        $this->app->getInput()->set('cb_' . $the_password_repeat_field['reference_id'], '');
                                    } else if (!trim($pw1)) {
                                        $this->app->getInput()->set('cb_submission_failed', 1);
                                        $this->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_PASSWORD_EMPTY'), 'error');

                                        $this->app->getInput()->set('cb_' . $the_password_field['reference_id'], '');
                                        $this->app->getInput()->set('cb_' . $the_password_repeat_field['reference_id'], '');
                                    }
                                }
                            }

                            if (!$this->app->getInput()->get('cb_submission_failed', 0, 'string')) {

                                //$noneditable_fields[] = $the_name_field['reference_id'];
                                $noneditable_fields[] = $the_password_field['reference_id'];
                                $noneditable_fields[] = $the_password_repeat_field['reference_id'];
                                //$noneditable_fields[] = $the_email_field['reference_id'];
                                $noneditable_fields[] = $the_email_repeat_field['reference_id'];
                                //$noneditable_fields[] = $the_username_field['reference_id'];

                            } else {

                                $the_failed_registration_fields[(string) $the_name_field['reference_id']] = $the_name_field;
                                //$the_failed_registration_fields[$the_password_field['reference_id']] = $the_password_field;
                                //$the_failed_registration_fields[$the_password_repeat_field['reference_id']] = $the_password_repeat_field;
                                $the_failed_registration_fields[(string) $the_email_field['reference_id']] = $the_email_field;
                                $the_failed_registration_fields[(string) $the_email_repeat_field['reference_id']] = $the_email_repeat_field;
                                $the_failed_registration_fields[(string) $the_username_field['reference_id']] = $the_username_field;
                            }
                        } else {
                            $the_failed_registration_fields[(string) $the_name_field['reference_id']] = $the_name_field;
                            //$the_failed_registration_fields[$the_password_field['reference_id']] = $the_password_field;
                            //$the_failed_registration_fields[$the_password_repeat_field['reference_id']] = $the_password_repeat_field;
                            $the_failed_registration_fields[(string) $the_email_field['reference_id']] = $the_email_field;
                            $the_failed_registration_fields[(string) $the_email_repeat_field['reference_id']] = $the_email_repeat_field;
                            $the_failed_registration_fields[(string) $the_username_field['reference_id']] = $the_username_field;
                        }
                    }

                    $form_elements_objects = array();

                    $isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();
                    $publishedOnly = $this->shouldRestrictToPublishedOnly($data, $isAdminPreview);

                    $_items = $data->form->getRecord(
                        $this->_record_id,
                        $publishedOnly,
                        $this->frontend ? $this->getEffectiveOwnershipUserId((bool) $data->own_only_fe) : $this->getEffectiveOwnershipUserId((bool) $data->own_only),
                        $this->frontend ? $data->show_all_languages_fe : true
                    );

                    // asigning the proper names first
                    foreach ($names as $id => $name) {

                        if ($noneditable_fields == null || !in_array($id, $noneditable_fields)) {
                            $value = '';
                            $missingFromPost = false;
                            $isGroupField = $data->form->isGroup($id);
                            if ($isGroupField) {
                                $groupValue = $this->app->getInput()->post->get('cb_' . $id, [], 'array');
                                if (!is_array($groupValue)) {
                                    $groupValue = array($groupValue);
                                }
                                $groupValue = $this->sanitizeGroupSubmissionValues($groupValue);
                                $value = array_values(array_filter($groupValue, static fn($v) => $v !== null && $v !== '' && $v !== 'cbGroupMark'));
                            } elseif (isset($the_fields[$id]['options']->allow_raw) && $the_fields[$id]['options']->allow_raw) {
                                $value = $this->app->getInput()->post->get('cb_' . $id, null, $this->allowRawInputFilter());
                            } else if (isset($the_fields[$id]['options']->allow_html) && $the_fields[$id]['options']->allow_html) {
                                $value = $this->app->getInput()->post->get('cb_' . $id, null, 'html');
                            } else {
                                $value = $this->app->getInput()->post->get('cb_' . $id, null, 'raw');
                            }

                            // A non-group field entirely absent from the POST was not
                            // rendered as an input (e.g. stale {name:value} marker in the
                            // editable template): keep the stored value instead of wiping
                            // it. A rendered but emptied input still posts ''.
                            if (!$isGroupField && $value === null) {
                                $missingFromPost = true;
                                $value = '';
                                foreach ($_items as $_item) {
                                    if ((string) $_item->recElementId === (string) $id) {
                                        $value = (string) $_item->recValue;
                                        break;
                                    }
                                }
                            }
                            if (!$isGroupField && !$missingFromPost && isset($the_fields[$id]['options']->format, $the_fields[$id]['options']->transfer_format)) {
                                $value = ContentbuilderngHelper::convertDate(CastHelper::toString($value), $the_fields[$id]['options']->format, $the_fields[$id]['options']->transfer_format);
                            }

                            if (isset($the_html_fields[$id])) {
                                $the_html_fields[$id]['name'] = $name;
                                $the_html_fields[$id]['value'] = $value;
                            } else if (isset($the_failed_registration_fields[$id])) {
                                $the_failed_registration_fields[$id]['name'] = $name;
                                $the_failed_registration_fields[$id]['value'] = $value;
                            } else if (isset($the_upload_fields[$id])) {
                                $the_upload_fields[$id]['name'] = $name;
                                $the_upload_fields[$id]['value'] = '';
                                $the_upload_fields[$id]['orig_value'] = '';

                                if ($id == $the_upload_fields[$id]['reference_id']) {

                                    // delete if triggered
                                    if ($this->app->getInput()->getInt('cb_delete_' . $id, 0) == 1 && isset($the_upload_fields[$id]['validations']) && $the_upload_fields[$id]['validations'] == '') {
                                        if (count($_items)) {
                                            foreach ($_items as $_item) {
                                                if ($_item->recElementId == $the_upload_fields[$id]['reference_id']) {
                                                    $_value = $_item->recValue;
                                                    $cbFiles = explode("\n", str_replace("\r", '', $_value));
                                                    foreach ($cbFiles as $cbFile) {
                                                        if (strpos(strtolower($cbFile), '{cbsite}') === 0) {
                                                            $cbFile = str_replace(array('{cbsite}', '{CBSite}'), array(JPATH_SITE, JPATH_SITE), $cbFile);
                                                        }
                                                        if (ContentbuilderngHelper::is_internal_path($cbFile) && file_exists($cbFile)) {
                                                            File::delete($cbFile);
                                                        }
                                                        $values[$id] = '';
                                                    }
                                                }
                                            }
                                        }
                                    }

                                    $file = (array) $this->app->getInput()->files->get('cb_' . $id, null, 'array');
                                    $uploadName = CastHelper::toString($file['name'] ?? '');

                                    if (trim(File::makeSafe($uploadName)) != '' && CastHelper::toInt($file['size'] ?? 0) > 0) {

                                        $filename = trim(File::makeSafe($uploadName));
                                        $infile = $filename;

                                        $src = CastHelper::toString($file['tmp_name'] ?? '');
                                        $dest = '';
                                        $tmp_dest = '';
                                        $tmp_upload_field_dir = '';
                                        $tmp_upload_dir = '';

                                        if (isset($the_upload_fields[$id]['options']->upload_directory) && $the_upload_fields[$id]['options']->upload_directory != '') {
                                            $tmp_upload_field_dir = $the_upload_fields[$id]['options']->upload_directory;
                                            $tmp_dest = $tmp_upload_field_dir;
                                        } else if ($data->upload_directory != '') {
                                            $tmp_upload_dir = $data->upload_directory;
                                            $tmp_dest = $tmp_upload_dir;
                                        }

                                        if (isset($the_upload_fields[$id]['options']->upload_directory) && $the_upload_fields[$id]['options']->upload_directory != '') {

                                            $dest = str_replace(array('{CBSite}', '{cbsite}'), JPATH_SITE, $the_upload_fields[$id]['options']->upload_directory);
                                        } else if ($data->upload_directory != '') {

                                            $dest = str_replace(array('{CBSite}', '{cbsite}'), JPATH_SITE, $data->upload_directory);
                                        }

                                        // create dest path by tokens
                                        $dest = $this->createPathByTokens($dest, $names);

                                        $msg = '';
                                        $uploaded = false;

                                        // FILE SIZE TEST

                                        if ($dest != '' && isset($the_upload_fields[$id]['options']->max_filesize) && $the_upload_fields[$id]['options']->max_filesize > 0) {

                                            $val = $the_upload_fields[$id]['options']->max_filesize;
                                            $val = trim($val);
                                            $last = strtolower($val[strlen($val) - 1]);
                                            $val = (int) $val;
                                            switch ($last) {
                                                case 'g':
                                                    $val *= 1024;
                                                case 'm':
                                                    $val *= 1024;
                                                case 'k':
                                                    $val *= 1024;
                                            }

                                            if ($file['size'] > $val) {
                                                $msg = Text::_('COM_CONTENTBUILDERNG_FILESIZE_EXCEEDED') . ' ' . $the_upload_fields[$id]['options']->max_filesize . 'b';
                                            }
                                        }

                                        // FILE EXT TEST

                                        if ($dest != '') {

                                            $configuredExtensions = isset($the_upload_fields[$id]['options']->allowed_file_extensions)
                                                ? (string) $the_upload_fields[$id]['options']->allowed_file_extensions
                                                : '';

                                            // Deny by default: an unconfigured field used to accept ANY
                                            // extension, including .php, into a web-reachable directory.
                                            $allowed = $configuredExtensions !== ''
                                                ? array_values(array_filter(array_map(
                                                    'trim',
                                                    explode(',', strtolower($configuredExtensions))
                                                )))
                                                : self::DEFAULT_ALLOWED_UPLOAD_EXTENSIONS;

                                            $ext = strtolower(File::getExt($filename));

                                            if (!in_array($ext, $allowed, true)) {
                                                $msg = Text::_('COM_CONTENTBUILDERNG_FILE_EXTENSION_NOT_ALLOWED');
                                            }

                                            // Joomla's executable blacklist, applied to EVERY dot
                                            // segment so "shell.php.pdf" is rejected too. Deliberately
                                            // not MediaHelper::canUpload(): that also enforces
                                            // com_media's own narrow extension policy, which would
                                            // reject legitimate uploads (docx, zip, svg...).
                                            if ($msg === '' && self::hasExecutableExtension($filename)) {
                                                $msg = Text::_('COM_CONTENTBUILDERNG_FILE_EXTENSION_NOT_ALLOWED');
                                            }
                                        }

                                        // UPLOAD

                                        if ($dest != '' && $msg == '') {

                                            // limit file's name size
                                            $ext = strtolower(File::getExt($filename));
                                            $stripped = File::stripExt($filename);
                                            // in some apache configurations unknown file extensions could lead to security risks
                                            // because it will try to find an executable extensions within the chain of dots. So we simply remove them.
                                            $filename = str_replace(array(' ', '.'), '_', $stripped) . '.' . $ext;

                                            $maxnamesize = 100;
                                            if (function_exists('mb_strlen')) {
                                                if (mb_strlen($filename) > $maxnamesize) {
                                                    $filename = mb_substr($filename, mb_strlen($filename) - $maxnamesize);
                                                }
                                            } else {
                                                if (strlen($filename) > $maxnamesize) {
                                                    $filename = substr($filename, strlen($filename) - $maxnamesize);
                                                }
                                            }

                                            // take care of existing filenames
                                            if (file_exists($dest . '/' . $filename)) {
                                                $filename = md5(mt_rand(0, mt_getrandmax()) . time()) . '_' . $filename;
                                            }

                                            // create pseudo security index.html
                                            if (!file_exists($dest . '/index.html')) {
                                                File::write($dest . '/index.html', $buffer = '');
                                            }

                                            if (count($_items)) {
                                                $files_to_delete = array();

                                                foreach ($_items as $_item) {
                                                    if ($_item->recElementId == $the_upload_fields[$id]['reference_id']) {
                                                        $_value = $_item->recValue;
                                                        $cbFiles = explode("\n", str_replace("\r", '', $_value));
                                                        foreach ($cbFiles as $cbFile) {
                                                            if (strpos(strtolower($cbFile), '{cbsite}') === 0) {
                                                                $cbFile = str_replace(array('{cbsite}', '{CBSite}'), array(JPATH_SITE, JPATH_SITE), $cbFile);
                                                            }
                                                            $files_to_delete[] = $cbFile;
                                                        }
                                                        break;
                                                    }
                                                }
                                                foreach ($files_to_delete as $file_to_delete) {
                                                    if (ContentbuilderngHelper::is_internal_path($file_to_delete) && file_exists($file_to_delete)) {
                                                        File::delete($file_to_delete);
                                                    }
                                                }
                                            }

                                            // final upload file moving
                                            if (!ContentbuilderngHelper::is_internal_path($dest)) {
                                                $uploaded = false;
                                                $msg = Text::_('COM_CONTENTBUILDERNG_UPLOAD_FAILED');
                                            } else {
                                                $uploaded = File::upload($src, $dest . '/' . $filename, false);
                                            }

                                            if (!$uploaded) {
                                                $msg = Text::_('COM_CONTENTBUILDERNG_UPLOAD_FAILED');
                                            }
                                        }

                                        if ($dest == '' || $uploaded !== true) {
                                            $this->app->getInput()->set('cb_submission_failed', 1);
                                            $this->app->enqueueMessage($msg . ' (' . $infile . ')', 'error');
                                            $the_upload_fields[$id]['value'] = '';
                                        } else {
                                            if (strpos(strtolower($tmp_dest), '{cbsite}') === 0) {
                                                $dest = str_replace(array(JPATH_SITE, JPATH_SITE), array('{cbsite}', '{CBSite}'), $dest);
                                            }
                                            $values[$id] = $dest . '/' . $filename;
                                            $the_upload_fields[$id]['value'] = $values[$id];
                                        }

                                        $the_upload_fields[$id]['orig_value'] = File::makeSafe($uploadName);
                                    }

                                    if (trim($the_upload_fields[$id]['custom_validation_script'] ?? '')) {
                                        $msg = self::customValidate(trim($the_upload_fields[$id]['custom_validation_script'] ?? ''), $the_upload_fields[$id], array_merge($the_upload_fields, $the_fields, $the_html_fields), $this->app->getInput()->getCmd('record_id', 0), $data->form, isset($values[$id]) ? $values[$id] : '');
                                        $msg = trim($msg);
                                        if (!empty($msg)) {
                                            $this->app->getInput()->set('cb_submission_failed', 1);
                                            $this->enqueueFieldValidationMessage(
                                                $the_upload_fields[$id],
                                                trim($msg)
                                            );
                                        }
                                    }

                                    $results = $this->validateField(
                                        $the_upload_fields[$id],
                                        array_merge($the_upload_fields, $the_fields, $the_html_fields),
                                        (int) $this->app->getInput()->getCmd('record_id', 0),
                                        $data->form,
                                        isset($values[$id]) ? $values[$id] : ''
                                    );

                                    $all_errors = implode('', $results);
                                    if (!empty($all_errors)) {
                                        if (isset($values[$id]) && ContentbuilderngHelper::is_internal_path($values[$id]) && file_exists(CastHelper::toString($values[$id]))) {
                                            File::delete($values[$id]);
                                        }
                                        $this->app->getInput()->set('cb_submission_failed', 1);
                                        foreach ($results as $result) {
                                            $result = trim($result);
                                            if (!empty($result)) {
                                                $this->enqueueFieldValidationMessage(
                                                    $the_upload_fields[$id],
                                                    $result
                                                );
                                            }
                                        }
                                    }
                                }
                            } else if (isset($the_fields[$id])) {
                                $the_fields[$id]['name'] = $name;
                                $the_fields[$id]['value'] = $value;
                            }
                        }
                    }

                    foreach ($names as $id => $name) {

                        if ($noneditable_fields == null || !in_array($id, $noneditable_fields)) {

                            if (isset($the_upload_fields[$id]) && $id == $the_upload_fields[$id]['reference_id']) {
                                // nothing, done above already
                            } else {
                                if (!$this->app->getInput()->post->exists('cb_' . $id)) {
                                    continue;
                                }

                                $f = null;
                                $value = null;

                                if (isset($the_html_fields[$id])) {
                                    $value = $this->app->getInput()->post->get('cb_' . $id, '', 'html');
                                    $f = $the_html_fields[$id];
                                    $the_html_fields[$id]['value'] = $value;
                                }

                                if (isset($the_failed_registration_fields[$id])) {
                                    $value = $this->app->getInput()->post->get('cb_' . $id, '', 'raw');
                                    $f = $the_failed_registration_fields[$id];
                                    $the_failed_registration_fields[$id]['value'] = $value;
                                }

                                if (isset($the_fields[$id])) {
                                    $isGroupField = $data->form->isGroup($id);
                                    if ($isGroupField) {
                                        $groupValue = $this->app->getInput()->post->get('cb_' . $id, [], 'array');
                                        if (!is_array($groupValue)) {
                                            $groupValue = array($groupValue);
                                        }
                                        $groupValue = $this->sanitizeGroupSubmissionValues($groupValue);
                                        $value = array_values(array_filter($groupValue, static fn($v) => $v !== null && $v !== '' && $v !== 'cbGroupMark'));
                                    } elseif (isset($the_fields[$id]['options']->allow_raw) && $the_fields[$id]['options']->allow_raw) {
                                        $value = $this->app->getInput()->post->get('cb_' . $id, '', $this->allowRawInputFilter());
                                    } else if (isset($the_fields[$id]['options']->allow_html) && $the_fields[$id]['options']->allow_html) {
                                        $value = $this->app->getInput()->post->get('cb_' . $id, '', 'html');
                                    } else {
                                        $value = $this->app->getInput()->post->get('cb_' . $id, '', 'raw');
                                    }
                                    if (!$isGroupField && isset($the_fields[$id]['options']->format, $the_fields[$id]['options']->transfer_format)) {
                                        $value = ContentbuilderngHelper::convertDate(CastHelper::toString($value), $the_fields[$id]['options']->format, $the_fields[$id]['options']->transfer_format);
                                    }
                                    $f = $the_fields[$id];
                                    $the_fields[$id]['value'] = $value;
                                }

                                if ($f !== null) {

                                    if (trim($f['custom_validation_script'] ?? '')) {
                                        $msg = self::customValidate(trim($f['custom_validation_script'] ?? ''), $f, array_merge($the_upload_fields, $the_fields, $the_html_fields), $this->app->getInput()->getCmd('record_id', 0), $data->form, $value);
                                        $msg = trim($msg);
                                        if (!empty($msg)) {
                                            $this->app->getInput()->set('cb_submission_failed', 1);
                                            $this->enqueueFieldValidationMessage($f, trim($msg));
                                        }
                                    }

                                    $results = $this->validateField(
                                        $f,
                                        array_merge($the_upload_fields, $the_fields, $the_html_fields),
                                        (int) $this->app->getInput()->getCmd('record_id', 0),
                                        $data->form,
                                        $value
                                    );

                                    $all_errors = implode('', $results);
                                    $values[$id] = $value;
                                    if (!empty($all_errors)) {
                                        $this->app->getInput()->set('cb_submission_failed', 1);
                                        foreach ($results as $result) {
                                            $result = trim($result);
                                            if (!empty($result)) {
                                                $this->enqueueFieldValidationMessage($f, $result);
                                            }
                                        }
                                    } else {

                                        \Joomla\CMS\Plugin\PluginHelper::importPlugin('contentbuilderng_form_elements', (string) $f['type']);

                                        $dispatcher = $this->app->getDispatcher();
                                        $eventResult = $dispatcher->dispatch(
                                            'onAfterValidationSuccess',
                                            new \Joomla\CMS\Event\GenericEvent(
                                                'onAfterValidationSuccess',
                                                array($f, $m = array_merge($the_upload_fields, $the_fields, $the_html_fields), $this->app->getInput()->getCmd('record_id', 0), $data->form, $value)
                                            )
                                        );
                                        $plugin_validations = array_values((array) $eventResult->getArgument('result'));
                                        $dispatcher->clearListeners('onAfterValidationSuccess');

                                        if (!empty($plugin_validations)) {
                                            $form_elements_objects[] = $plugin_validations[0];
                                        }
                                    }
                                }
                            }
                        }
                    }

                    $requiredElementIds = method_exists($data->form, 'getRequiredElementIds')
                        ? (array) $data->form->getRequiredElementIds()
                        : [];
                    $allEditableFields = $the_upload_fields + $the_fields + $the_html_fields;
                    $isExistingRecord = $this->app->getInput()->getInt('record_id', 0) > 0;

                    foreach ($requiredElementIds as $requiredElementId) {
                        $requiredElementId = (string) $requiredElementId;

                        // Sparse edit submissions intentionally omit fields
                        // that are not rendered or not editable. Their stored
                        // value must remain untouched instead of being treated
                        // as an empty required value.
                        if (!array_key_exists($requiredElementId, $values) && $isExistingRecord) {
                            continue;
                        }

                        $requiredValue = $values[$requiredElementId] ?? null;
                        $hasRequiredValue = is_array($requiredValue)
                            ? array_filter($requiredValue, static fn($value) => $value !== null && trim(CastHelper::toString($value)) !== '' && $value !== 'cbGroupMark') !== []
                            : $requiredValue !== null && trim(CastHelper::toString($requiredValue)) !== '';

                        if ($hasRequiredValue) {
                            continue;
                        }

                        $requiredField = $allEditableFields[$requiredElementId] ?? [
                            'label' => $names[$requiredElementId] ?? '',
                            'name' => $names[$requiredElementId] ?? '',
                        ];
                        $this->app->getInput()->set('cb_submission_failed', 1);
                        $this->enqueueFieldValidationMessage(
                            $requiredField,
                            Text::_('COM_CONTENTBUILDERNG_STORAGE_REQUIRED_VALUE')
                        );
                    }

                    $varcharElementSizes = method_exists($data->form, 'getVarcharElementSizes')
                        ? (array) $data->form->getVarcharElementSizes()
                        : [];

                    foreach ($varcharElementSizes as $varcharElementId => $varcharMaximumLength) {
                        $varcharElementId = (string) $varcharElementId;

                        if (!array_key_exists($varcharElementId, $values)) {
                            continue;
                        }

                        $varcharValue = $values[$varcharElementId];
                        $varcharLength = is_scalar($varcharValue)
                            ? (function_exists('mb_strlen')
                                ? mb_strlen((string) $varcharValue, 'UTF-8')
                                : strlen((string) $varcharValue))
                            : PHP_INT_MAX;

                        if ($varcharLength <= (int) $varcharMaximumLength) {
                            continue;
                        }

                        $varcharField = $allEditableFields[$varcharElementId] ?? [
                            'label' => $names[$varcharElementId] ?? '',
                            'name' => $names[$varcharElementId] ?? '',
                        ];
                        $this->app->getInput()->set('cb_submission_failed', 1);
                        $this->enqueueFieldValidationMessage(
                            $varcharField,
                            Text::sprintf(
                                'COM_CONTENTBUILDERNG_STORAGE_VARCHAR_LENGTH',
                                (int) $varcharMaximumLength
                            )
                        );
                    }

                    $integerElementIds = method_exists($data->form, 'getIntegerElementIds')
                        ? (array) $data->form->getIntegerElementIds()
                        : [];

                    foreach ($integerElementIds as $integerElementId) {
                        $integerElementId = (string) $integerElementId;
                        $integerValue = $values[$integerElementId] ?? null;

                        if ($integerValue === null || (is_scalar($integerValue) && trim((string) $integerValue) === '')) {
                            continue;
                        }

                        if (StorageColumnTypeHelper::isValidIntegerValue($integerValue)) {
                            continue;
                        }

                        $integerField = $allEditableFields[$integerElementId] ?? [
                            'label' => $names[$integerElementId] ?? '',
                            'name' => $names[$integerElementId] ?? '',
                        ];
                        $this->app->getInput()->set('cb_submission_failed', 1);
                        $this->enqueueFieldValidationMessage(
                            $integerField,
                            Text::_('COM_CONTENTBUILDERNG_STORAGE_INTEGER_VALUE')
                        );
                    }

                    $decimalElementIds = method_exists($data->form, 'getDecimalElementIds')
                        ? (array) $data->form->getDecimalElementIds()
                        : [];

                    foreach ($decimalElementIds as $decimalElementId) {
                        $decimalElementId = (string) $decimalElementId;
                        $decimalValue = $values[$decimalElementId] ?? null;

                        if ($decimalValue === null || (is_scalar($decimalValue) && trim((string) $decimalValue) === '')) {
                            continue;
                        }

                        if (
                            is_scalar($decimalValue)
                            && preg_match('/^[+-]?(?:\d{1,11}(?:\.\d{1,4})?|\.\d{1,4})$/D', trim((string) $decimalValue))
                        ) {
                            continue;
                        }

                        $decimalField = $allEditableFields[$decimalElementId] ?? [
                            'label' => $names[$decimalElementId] ?? '',
                            'name' => $names[$decimalElementId] ?? '',
                        ];
                        $this->app->getInput()->set('cb_submission_failed', 1);
                        $this->enqueueFieldValidationMessage(
                            $decimalField,
                            Text::_('COM_CONTENTBUILDERNG_STORAGE_DECIMAL_VALUE')
                        );
                    }

                    $booleanElementIds = method_exists($data->form, 'getBooleanElementIds')
                        ? (array) $data->form->getBooleanElementIds()
                        : [];

                    foreach ($booleanElementIds as $booleanElementId) {
                        $booleanElementId = (string) $booleanElementId;
                        $booleanValue = $values[$booleanElementId] ?? null;

                        if ($booleanValue === null || $booleanValue === '' || $booleanValue === 0 || $booleanValue === 1 || $booleanValue === '0' || $booleanValue === '1') {
                            continue;
                        }

                        $booleanField = $allEditableFields[$booleanElementId] ?? [
                            'label' => $names[$booleanElementId] ?? '',
                            'name' => $names[$booleanElementId] ?? '',
                        ];
                        $this->app->getInput()->set('cb_submission_failed', 1);
                        $this->enqueueFieldValidationMessage(
                            $booleanField,
                            Text::_('COM_CONTENTBUILDERNG_STORAGE_BOOLEAN_VALUE')
                        );
                    }

                    $temporalElementTypes = method_exists($data->form, 'getTemporalElementTypes')
                        ? (array) $data->form->getTemporalElementTypes()
                        : [];

                    foreach ($temporalElementTypes as $temporalElementId => $temporalType) {
                        $temporalElementId = (string) $temporalElementId;
                        $temporalValue = trim(CastHelper::toString($values[$temporalElementId] ?? ''));

                        if ($temporalValue === '') {
                            continue;
                        }

                        if (StorageColumnTypeHelper::isValidTemporalValue($temporalValue, $temporalType)) {
                            continue;
                        }

                        $temporalField = $allEditableFields[$temporalElementId] ?? [
                            'label' => $names[$temporalElementId] ?? '',
                            'name' => $names[$temporalElementId] ?? '',
                        ];
                        $this->app->getInput()->set('cb_submission_failed', 1);
                        $this->enqueueFieldValidationMessage(
                            $temporalField,
                            Text::_($temporalType === 'datetime'
                                ? 'COM_CONTENTBUILDERNG_STORAGE_DATETIME_VALUE'
                                : 'COM_CONTENTBUILDERNG_STORAGE_DATE_VALUE')
                        );
                    }

                    $dispatcher = $this->app->getDispatcher();
                    $submit_before_result = $dispatcher->dispatch('onBeforeSubmit', new \Joomla\CMS\Event\GenericEvent('onBeforeSubmit', array($this->app->getInput()->getCmd('record_id', 0), $data->form, $values)));

                    if ($this->app->getInput()->get('cb_submission_failed', 0, 'string')) {
                        $session->set('com_contentbuilderng.' . $this->_id . '.cb_failed_values', $values);
                        return $this->app->getInput()->getCmd('record_id', 0);
                    }

                    $record_return = $data->form->saveRecord($this->app->getInput()->getCmd('record_id', 0), $values);

                    foreach ($form_elements_objects as $form_elements_object) {
                        if ($form_elements_object instanceof FormElementAfterValidationInterface) {
                            $form_elements_object->onSaveRecord($record_return);
                        }
                    }

                    if ($data->act_as_registration && $record_return) {

                        $meta = $data->form->getRecordMetadata($record_return);

                        if (!$data->registration_bypass_plugin || $meta->created_id) {

                            $user_id = $this->register(
                                '',
                                '',
                                '',
                                (int) $meta->created_id,
                                $this->app->getInput()->post->get('cb_' . ($the_name_field['reference_id'] ?? ''), '', 'raw'),
                                $this->app->getInput()->post->get('cb_' . ($the_username_field['reference_id'] ?? ''), '', 'raw'),
                                $this->app->getInput()->post->get('cb_' . ($the_email_field['reference_id'] ?? ''), '', 'raw'),
                                $this->app->getInput()->post->get('cb_' . ($the_password_field['reference_id'] ?? ''), '', 'raw')
                            );

                            if (intval($user_id) > 0) {

                                $session->set('com_contentbuilderng.cb_last_record_user_id', $user_id);

                                $data->form->saveRecordUserData(
                                    $record_return,
                                    $user_id,
                                    $this->app->getInput()->post->get('cb_' . ($the_name_field['reference_id'] ?? ''), '', 'raw'),
                                    $this->app->getInput()->post->get('cb_' . ($the_username_field['reference_id'] ?? ''), '', 'raw')
                                );
                            } else {

                                // rollback upon registration problems
                                $data->form->clearDirtyRecordUserData($record_return);

                                throw new \Exception(Text::_('COM_CONTENTBUILDERNG_REGISTRATION_FAILED'));
                            }
                        } else {

                            $bypass = new \stdClass();
                            $verification_name = str_replace(array(';', '___', '|'), '-', trim($data->registration_bypass_verification_name) ? trim($data->registration_bypass_verification_name) : $data->title);
                            $verify_view = trim($data->registration_bypass_verify_view) ? trim($data->registration_bypass_verify_view) : $data->id;
                            $bypass->text = $orig_text = '{CBVerify plugin: ' . $data->registration_bypass_plugin . '; verification-name: ' . $verification_name . '; verify-view: ' . $verify_view . '; ' . str_replace(array("\r", "\n"), '', $data->registration_bypass_plugin_params) . '}';
                            $params = new \stdClass();

                            PluginHelper::importPlugin('content', 'contentbuilderng_verify');

                            $dispatcher = $this->app->getDispatcher();
                            $bypass_result = $dispatcher->dispatch('onPrepareContent', new \Joomla\CMS\Event\GenericEvent('onPrepareContent', array(&$bypass, &$params)));

                            $verification_id = '';

                            if ($bypass->text != $orig_text) {
                                $verification_id = md5(uniqid('', true) . mt_rand(0, mt_getrandmax()) . (int) ($this->app->getIdentity()->id ?? 0));
                            }

                            $user_id = $this->register(
                                $data->registration_bypass_plugin,
                                $verification_name,
                                $verification_id,
                                (int) $meta->created_id,
                                $this->app->getInput()->post->get('cb_' . ($the_name_field['reference_id'] ?? ''), '', 'raw'),
                                $this->app->getInput()->post->get('cb_' . ($the_username_field['reference_id'] ?? ''), '', 'raw'),
                                $this->app->getInput()->post->get('cb_' . ($the_email_field['reference_id'] ?? ''), '', 'raw'),
                                $this->app->getInput()->post->get('cb_' . ($the_password_field['reference_id'] ?? ''), '', 'raw')
                            );

                            if (intval($user_id) > 0) {

                                $session->set('com_contentbuilderng.cb_last_record_user_id', $user_id);

                                $data->form->saveRecordUserData(
                                    $record_return,
                                    $user_id,
                                    $this->app->getInput()->post->get('cb_' . ($the_name_field['reference_id'] ?? ''), '', 'raw'),
                                    $this->app->getInput()->post->get('cb_' . ($the_username_field['reference_id'] ?? ''), '', 'raw')
                                );
                            } else {

                                // rollback upon registration problems
                                $data->form->clearDirtyRecordUserData($record_return);

                                throw new \Exception(Text::_('COM_CONTENTBUILDERNG_REGISTRATION_FAILED'));
                            }

                            if ($bypass->text != $orig_text) {

                                $_now = (new Date());

                                $verificationSessionKey = 'com_contentbuilderng.verify.' . $data->registration_bypass_plugin . $verification_name;
                                $setup = $session->get($verificationSessionKey, '');
                                $session->remove($verificationSessionKey);
                                $___now = $_now->toSql();

                                $db = $this->getDatabase();
                                $query = $db->getQuery(true)
                                    ->insert($db->quoteName('#__contentbuilderng_verifications'))
                                    ->columns($db->quoteName([
                                        'verification_hash',
                                        'start_date',
                                        'verification_data',
                                        'user_id',
                                        'plugin',
                                        'ip',
                                        'setup',
                                        'client',
                                    ]))
                                    ->values(implode(', ', [
                                        $db->quote($verification_id),
                                        $db->quote($___now),
                                        $db->quote('type=registration&'),
                                        (string) (int) $user_id,
                                        $db->quote((string) $data->registration_bypass_plugin),
                                        $db->quote(CastHelper::toString($_SERVER['REMOTE_ADDR'] ?? '')),
                                        $db->quote(CastHelper::toString($setup)),
                                        $this->app->isClient('administrator') ? '1' : '0',
                                    ]));
                                $db->setQuery($query);
                                $this->getDatabase()->execute();
                            }
                        }
                    }

                    if ($this->frontend && !$this->app->getInput()->getCmd('record_id', 0) && $record_return && !$this->app->getInput()->getString('return', '')) {

                        if ($data->force_login) {
                            if (!(int) ($this->app->getIdentity()->id ?? 0)) {
                                $this->app->getInput()->set('return', base64_encode(Route::_('index.php?option=com_users&view=login&Itemid=' . $this->app->getInput()->getInt('Itemid', 0), false)));
                            } else {
                                $this->app->getInput()->set('return', base64_encode(Route::_('index.php?option=com_users&view=profile&Itemid=' . $this->app->getInput()->getInt('Itemid', 0), false)));
                            }
                        } else if (trim($data->force_url)) {
                            $this->app->getInput()->set('ContentbuilderngHelper::cbinternalCheck', 0);
                            $this->app->getInput()->set('return', base64_encode(trim($data->force_url)));
                        }
                    }

                    if ($record_return) {

                        $sef = '';
                        $ignore_lang_code = '*';
                        if ($data->default_lang_code_ignore) {
                            $db = $this->getDatabase();
                            $langSef = trim($this->app->getInput()->getCmd('lang', ''));
                            $query = $db->getQuery(true)
                                ->select($db->quoteName('lang_code'))
                                ->from($db->quoteName('#__languages'))
                                ->where($db->quoteName('published') . ' = 1')
                                ->where($db->quoteName('sef') . ' = :sef')
                                ->bind(':sef', $langSef);
                            $db->setQuery($query);
                            $ignore_lang_code = $db->loadResult();
                            if (!$ignore_lang_code) {
                                $ignore_lang_code = '*';
                            }

                            $sef = trim($this->app->getInput()->getCmd('lang', ''));
                            if ($ignore_lang_code == '*') {
                                $sef = '';
                            }
                        } else {
                            $db = $this->getDatabase();
                            $defaultLangCode = (string) $data->default_lang_code;
                            $query = $db->getQuery(true)
                                ->select($db->quoteName('sef'))
                                ->from($db->quoteName('#__languages'))
                                ->where($db->quoteName('published') . ' = 1')
                                ->where($db->quoteName('lang_code') . ' = :langCode')
                                ->bind(':langCode', $defaultLangCode);
                            $db->setQuery($query);
                            $sef = $db->loadResult();
                        }

                        $language = $data->default_lang_code_ignore ? $ignore_lang_code : $data->default_lang_code;

                        $db = $this->getDatabase();
                        $query = $db->getQuery(true)
                            ->select($db->quoteName(['id', 'edited']))
                            ->from($db->quoteName('#__contentbuilderng_records'));
                        $this->applyRecordKeyConditions($query, (string) $data->type, (string) $data->form->getReferenceId(), (string) $record_return);
                        $db->setQuery($query);
                        $res = $db->loadAssoc();
                        $last_update = (new Date());
                        $last_update = $last_update->toSql();

                        if (!is_array($res)) {

                            $is_future = 0;
                            $created_up = (new Date());
                            $created_up = $created_up->toSql();

                            if (intval($data->default_publish_up_days) != 0) {
                                $is_future = 1;
                                $date = (new Date((string) strtotime('now +' . intval($data->default_publish_up_days) . ' days')));
                                $created_up = $date->toSql();
                            }
                            $created_down = null;
                            if (intval($data->default_publish_down_days) != 0) {
                                $date = (new Date((string) strtotime($created_up . ' +' . intval($data->default_publish_down_days) . ' days')));
                                $created_down = $date->toSql();
                            }
                            $db = $this->getDatabase();
                            $query = $db->getQuery(true)
                                ->insert($db->quoteName('#__contentbuilderng_records'))
                                ->columns($db->quoteName([
                                    'session_id',
                                    'type',
                                    'last_update',
                                    'is_future',
                                    'lang_code',
                                    'sef',
                                    'published',
                                    'record_id',
                                    'reference_id',
                                    'publish_up',
                                    'publish_down',
                                ]))
                                ->values(implode(', ', [
                                    $db->quote((string) $session->getId()),
                                    $db->quote((string) $data->type),
                                    $db->quote($last_update),
                                    (string) $is_future,
                                    $db->quote((string) $language),
                                    $db->quote(trim((string) $sef)),
                                    (string) (int) ($data->auto_publish && !$is_future),
                                    $db->quote((string) $record_return),
                                    $db->quote((string) $data->form->getReferenceId()),
                                    $db->quote($created_up),
                                    !empty($created_down) ? $db->quote($created_down) : 'NULL',
                                ]));
                            $db->setQuery($query);
                            try {
                                $this->getDatabase()->execute();
                            } catch (\Throwable $e) {
                                if (!DuplicateKeyViolationHelper::isDuplicateKeyViolation($e)) {
                                    throw $e;
                                }
                            }
                        } else {
                            $db = $this->getDatabase();
                            $languageValue = (string) $language;
                            $sefValue = trim((string) ($sef ?? ''));
                            $query = $db->getQuery(true)
                                ->update($db->quoteName('#__contentbuilderng_records'))
                                ->set($db->quoteName('last_update') . ' = :lastUpdate')
                                ->set($db->quoteName('lang_code') . ' = :langCode')
                                ->set($db->quoteName('sef') . ' = :sef')
                                ->set($db->quoteName('edited') . ' = ' . $db->quoteName('edited') . ' + 1')
                                ->bind(':lastUpdate', $last_update)
                                ->bind(':langCode', $languageValue)
                                ->bind(':sef', $sefValue);
                            $this->applyRecordKeyConditions($query, (string) $data->type, (string) $data->form->getReferenceId(), (string) $record_return);
                            $db->setQuery($query);
                            $db->execute();
                        }
                    }
                } else {

                    $record_return = $this->app->getInput()->getCmd('record_id', 0);
                }

                $isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();
                $publishedOnly = $this->shouldRestrictToPublishedOnly($data, $isAdminPreview);

                $data->items = $data->form->getRecord(
                    $record_return,
                    $publishedOnly,
                    $this->frontend ? $this->getEffectiveOwnershipUserId((bool) $data->own_only_fe) : $this->getEffectiveOwnershipUserId((bool) $data->own_only),
                    true
                );

                $data_email_items = $data->form->getRecord($record_return, false, -1, true);

                $data->labels = $data->form->getElementLabels();
                $ids = array();
                foreach ($data->labels as $reference_id => $label) {
                    $ids[] = $this->getDatabase()->quote($reference_id);
                }
                $data->labels = array();
                if (count($ids)) {
                    $db = $this->getDatabase();
                    $query = $db->getQuery(true)
                        ->select([$db->quoteName('label'), $db->quoteName('reference_id')])
                        ->from($db->quoteName('#__contentbuilderng_elements'))
                        ->where($db->quoteName('form_id') . ' = ' . (int)$this->_id)
                        ->where($db->quoteName('reference_id') . ' IN (' . implode(',', $ids) . ')')
                        ->where($db->quoteName('published') . ' = 1')
                        ->order($db->quoteName('ordering'));
                    $db->setQuery($query);
                    $rows = $db->loadAssocList();
                    $ids = array();
                    foreach ($rows as $row) {
                        $ids[] = $row['reference_id'];
                    }
                }

                $article_id = 0;

                // creating the article
                if ($data->create_articles && count($data->items)) {

                    $data->page_title = $data->use_view_name_as_title ? $data->name : $data->form->getPageTitle();

                    //if(!count($data->items)){
                    //     throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_RECORD_NOT_FOUND'), 404);
                    //}

                    $db = $this->getDatabase();
                    $formIdValue = (int) $this->_id;
                    $recordReturnValue = (string) $record_return;
                    $query = $db->getQuery(true)
                        ->select('articles.' . $db->quoteName('id'))
                        ->from($db->quoteName('#__contentbuilderng_articles', 'articles'))
                        ->join('INNER', $db->quoteName('#__content', 'content'), 'content.id = articles.article_id')
                        ->where('(content.state = 1 OR content.state = 0)')
                        ->where('articles.form_id = :formId')
                        ->where('articles.record_id = :recordId')
                        ->bind(':formId', $formIdValue, ParameterType::INTEGER)
                        ->bind(':recordId', $recordReturnValue);
                    $db->setQuery($query);
                    $article = $db->loadResult();

                    $config = array();
                    if ($article) {
                        $config = (array) $this->app->getInput()->post->get('Form', [], 'array');
                    }

                    $permissionService = PermissionService::createFromRuntimeContext();
                    $full = $this->frontend ? $permissionService->authorizeFe('fullarticle') : $permissionService->authorize('fullarticle');
                    $article_id = $this->getComponent()->getContainer()->get(ArticleService::class)->createArticle($this->_id, (int) $record_return, $data->items, $ids, $data->title_field, $data->form->getRecordMetadata($record_return), $config, $full, $this->frontend ? $data->limited_article_options_fe : $data->limited_article_options, $this->app->getInput()->get('cb_category_id', null, 'string'));

                    if (isset($form_elements_objects)) {
                        foreach ($form_elements_objects as $form_elements_object) {
                            if ($form_elements_object instanceof FormElementAfterValidationInterface) {
                                $form_elements_object->onSaveArticle(CastHelper::toInt($article_id));
                            }
                        }
                    }
                }

                // required to determine blocked users in system plugin
                if ($data->act_as_registration && isset($user_id) && intval($user_id) > 0) {
                    $db = $this->getDatabase();
                    $userIdValue = (int) $user_id;
                    $formIdValue = (int) $this->_id;
                    $recordReturnValue = (string) $record_return;
                    $query = $db->getQuery(true)
                        ->insert($db->quoteName('#__contentbuilderng_registered_users'))
                        ->columns($db->quoteName(['user_id', 'form_id', 'record_id']))
                        ->values(':userId, :formId, :recordId')
                        ->bind(':userId', $userIdValue, ParameterType::INTEGER)
                        ->bind(':formId', $formIdValue, ParameterType::INTEGER)
                        ->bind(':recordId', $recordReturnValue);
                    $db->setQuery($query);
                    try {
                        $db->execute();
                    } catch (\Throwable $e) {
                        if (!DuplicateKeyViolationHelper::isDuplicateKeyViolation($e)) {
                            throw $e;
                        }
                    }
                }

                if (!$data->edit_by_type) {

                    $cleanedValues = array();
                    foreach ($values as $rawvalue) {
                        if (is_array($rawvalue)) {
                            if (isset($rawvalue[0]) && $rawvalue[0] == 'cbGroupMark') {
                                unset($rawvalue[0]);
                                $cleanedValues[] = array_values($rawvalue);
                            } else {
                                $cleanedValues[] = $rawvalue;
                            }
                        } else {
                            $cleanedValues[] = $rawvalue;
                        }
                    }

                    $dispatcher = $this->app->getDispatcher();
                    $submit_after_result = $dispatcher->dispatch('onAfterSubmit', new \Joomla\CMS\Event\GenericEvent('onAfterSubmit', array($record_return, $article_id, $data->form, $cleanedValues)));

                    foreach ($fields as $actionField) {
                        if (trim((string) ($actionField['custom_action_script'] ?? ''))) {
                            self::customAction(trim((string) $actionField['custom_action_script']), $record_return, $article_id, $data->form, $actionField, $fields, $cleanedValues);
                        }
                    }

                    if ((!$this->app->getInput()->getCmd('record_id', 0) && $data->email_notifications) || ($this->app->getInput()->getCmd('record_id', 0) && $data->email_update_notifications)) {
                        $from = $MailFrom = CastHelper::toString($this->app->get('mailfrom'));
                        $fromname = CastHelper::toString($this->app->get('fromname'));

                        $mailer = $this->createMailer();

                        $email_admin_template = '';
                        $email_template = '';

                        // admin email
                        if (trim($data->email_admin_recipients)) {

                            // sender
                            if (trim($data->email_admin_alternative_from)) {
                                foreach ($data->items as $item) {
                                    $data->email_admin_alternative_from = str_replace('{' . $item->recName . '}', ContentbuilderngHelper::cbinternal($item->recValue), $data->email_admin_alternative_from);
                                }
                                $from = $data->email_admin_alternative_from;
                            }

                            if (trim($data->email_admin_alternative_fromname)) {
                                foreach ($data->items as $item) {
                                    $data->email_admin_alternative_fromname = str_replace('{' . $item->recName . '}', ContentbuilderngHelper::cbinternal($item->recValue), $data->email_admin_alternative_fromname);
                                }
                                $fromname = $data->email_admin_alternative_fromname;
                            }

                            $mailer->setSender(array(trim($MailFrom), trim($fromname)));
                            $mailer->addReplyTo($from, $fromname);

                            // recipients
                            foreach ($data->items as $item) {
                                $data->email_admin_recipients = str_replace('{' . $item->recName . '}', ContentbuilderngHelper::cbinternal($item->recValue), $data->email_admin_recipients);
                            }

                            $recipients_checked_admin = array();
                            $recipients_admin = explode(';', $data->email_admin_recipients);

                            foreach ($recipients_admin as $recipient_admin) {
                                if (ContentbuilderngHelper::isEmail(trim($recipient_admin))) {
                                    $recipients_checked_admin[] = trim($recipient_admin);
                                }
                            }

                            $main_recipient = '';

                            if (count($recipients_checked_admin) > 0) {
                                $main_recipient = $recipients_checked_admin[0];
                                unset($recipients_checked_admin[0]);
                                $empty_array = array();
                                // fixing indexes
                                $recipients_checked_admin = array_merge($recipients_checked_admin, $empty_array);
                                // sending all the others
                                $mailer->addBCC($recipients_checked_admin);
                            }

                            $mailer->addRecipient($main_recipient);

                            $recipients_checked_admin = array_merge(array($main_recipient), $recipients_checked_admin);

                            $email_admin_template = $this->templateRenderService->getEmailTemplate($this->_id, $record_return, $data_email_items, $ids, true);

                            // subject
                            $subject_admin = Text::_('COM_CONTENTBUILDERNG_EMAIL_RECORD_RECEIVED');
                            if (trim($data->email_admin_subject)) {
                                foreach ($data->items as $item) {
                                    $data->email_admin_subject = str_replace('{' . $item->recName . '}', ContentbuilderngHelper::cbinternal($item->recValue), $data->email_admin_subject);
                                }
                                $subject_admin = $data->email_admin_subject;
                                $subject_admin = str_replace(array('{RECORD_ID}', '{record_id}'), (string) $record_return, $subject_admin);
                                $subject_admin = str_replace(array('{USER_ID}', '{user_id}'), (string) $this->app->getIdentity()?->id, $subject_admin);
                                $subject_admin = str_replace(array('{USERNAME}', '{username}'), (string) $this->app->getIdentity()?->username, $subject_admin);
                                $subject_admin = str_replace(array('{USER_FULL_NAME}', '{user_full_name}'), (string) $this->app->getIdentity()?->name, $subject_admin);
                                $subject_admin = str_replace(array('{EMAIL}', '{email}'), (string) $this->app->getIdentity()?->email, $subject_admin);
                                $subject_admin = str_replace(array('{VIEW_NAME}', '{view_name}'), $data->name, $subject_admin);
                                $subject_admin = str_replace(array('{VIEW_ID}', '{view_id}'), (string) $this->_id, $subject_admin);
                                $subject_admin = str_replace(array('{IP}', '{ip}'), CastHelper::toString($_SERVER['REMOTE_ADDR'] ?? ''), $subject_admin);
                            }

                            $mailer->setSubject(CastHelper::toString($subject_admin));

                            // attachments
                            foreach ($data->items as $item) {
                                $data->email_admin_recipients_attach_uploads = str_replace('{' . $item->recName . '}', $item->recValue, $data->email_admin_recipients_attach_uploads);
                            }

                            $attachments_admin = explode(';', $data->email_admin_recipients_attach_uploads);

                            $attached_admin = array();
                            foreach ($attachments_admin as $attachment_admin) {
                                $attachment_admin = explode("\n", str_replace("\r", "", trim($attachment_admin)));
                                foreach ($attachment_admin as $att_admin) {
                                    if (strpos(strtolower($att_admin), '{cbsite}') === 0) {
                                        $att_admin = str_replace(array('{cbsite}', '{CBSite}'), array(JPATH_SITE, JPATH_SITE), $att_admin);
                                    }
                                    // Only plain documents inside the site: a field value must not attach configuration.php.
                                    if (DeliverableFileHelper::isDeliverable(trim($att_admin))) {
                                        $attached_admin[] = trim($att_admin);
                                    }
                                }
                            }

                            $mailer->addAttachment($attached_admin);

                            $mailer->isHTML($data->email_admin_html);
                            $mailer->setBody($email_admin_template);

                            if (count($recipients_checked_admin)) {

                                $send = $mailer->Send();

                                if ($send !== true) {
                                    $this->app->enqueueMessage(Text::sprintf('COM_CONTENTBUILDERNG_EMAIL_SEND_ERROR', $mailer->ErrorInfo), 'error');
                                }
                            }

                            $mailer->ClearAddresses();
                            $mailer->ClearAllRecipients();
                            $mailer->ClearAttachments();
                        }

                        // public email
                        if (trim($data->email_recipients)) {

                            // sender
                            if (trim($data->email_alternative_from)) {
                                foreach ($data->items as $item) {
                                    $data->email_alternative_from = str_replace('{' . $item->recName . '}', ContentbuilderngHelper::cbinternal($item->recValue), $data->email_alternative_from);
                                }
                                $from = $data->email_alternative_from;
                            }

                            if (trim($data->email_alternative_fromname)) {
                                foreach ($data->items as $item) {
                                    $data->email_alternative_fromname = str_replace('{' . $item->recName . '}', ContentbuilderngHelper::cbinternal($item->recValue), $data->email_alternative_fromname);
                                }
                                $fromname = $data->email_alternative_fromname;
                            }

                            $mailer->setSender(array(trim($MailFrom), trim($fromname)));
                            $mailer->addReplyTo($from, $fromname);

                            // recipients
                            foreach ($data->items as $item) {
                                $data->email_recipients = str_replace('{' . $item->recName . '}', ContentbuilderngHelper::cbinternal($item->recValue), $data->email_recipients);
                            }

                            $recipients_checked = array();
                            $recipients = explode(';', $data->email_recipients);

                            foreach ($recipients as $recipient) {
                                if (ContentbuilderngHelper::isEmail($recipient)) {
                                    $recipients_checked[] = $recipient;
                                }
                            }

                            $main_recipient = '';

                            if (count($recipients_checked) > 0) {
                                $main_recipient = $recipients_checked[0];
                                unset($recipients_checked[0]);
                                $empty_array = array();
                                // fixing indexes
                                $recipients_checked_admin = array_merge($recipients_checked, $empty_array);
                                // sending all the others
                                $mailer->addBCC($recipients_checked);
                            }

                            $mailer->addRecipient($main_recipient);

                            $recipients_checked = array_merge(array($main_recipient), $recipients_checked);

                            $email_template = $this->templateRenderService->getEmailTemplate($this->_id, $record_return, $data_email_items, $ids, false);

                            // subject
                            $subject = Text::_('COM_CONTENTBUILDERNG_EMAIL_RECORD_RECEIVED');
                            if (trim($data->email_subject)) {
                                foreach ($data->items as $item) {
                                    $data->email_subject = str_replace('{' . $item->recName . '}', ContentbuilderngHelper::cbinternal($item->recValue), $data->email_subject);
                                }
                                $subject = $data->email_subject;
                                $subject = str_replace(array('{RECORD_ID}', '{record_id}'), (string) $record_return, $subject);
                                $subject = str_replace(array('{USER_ID}', '{user_id}'), (string) $this->app->getIdentity()?->id, $subject);
                                $subject = str_replace(array('{USERNAME}', '{username}'), (string) $this->app->getIdentity()?->username, $subject);
                                $subject = str_replace(array('{EMAIL}', '{email}'), (string) $this->app->getIdentity()?->email, $subject);
                                $subject = str_replace(array('{USER_FULL_NAME}', '{user_full_name}'), (string) $this->app->getIdentity()?->name, $subject);
                                $subject = str_replace(array('{VIEW_NAME}', '{view_name}'), $data->name, $subject);
                                $subject = str_replace(array('{VIEW_ID}', '{view_id}'), (string) $this->_id, $subject);
                                $subject = str_replace(array('{IP}', '{ip}'), CastHelper::toString($_SERVER['REMOTE_ADDR'] ?? ''), $subject);
                            }

                            $mailer->setSubject(CastHelper::toString($subject));

                            // attachments
                            foreach ($data->items as $item) {
                                $data->email_recipients_attach_uploads = str_replace('{' . $item->recName . '}', $item->recValue, $data->email_recipients_attach_uploads);
                            }

                            $attachments = explode(';', $data->email_recipients_attach_uploads);

                            $attached = array();
                            foreach ($attachments as $attachment) {
                                $attachment = explode("\n", str_replace("\r", "", trim($attachment)));
                                foreach ($attachment as $att) {
                                    if (strpos(strtolower($att), '{cbsite}') === 0) {
                                        $att = str_replace(array('{cbsite}', '{CBSite}'), array(JPATH_SITE, JPATH_SITE), $att);
                                    }
                                    if (DeliverableFileHelper::isDeliverable(trim($att))) {
                                        $attached[] = trim($att);
                                    }
                                }
                            }

                            $mailer->addAttachment($attached);

                            $mailer->isHTML($data->email_html);
                            $mailer->setBody($email_template);

                            if (count($recipients_checked)) {

                                $send = $mailer->Send();

                                if ($send !== true) {
                                    $this->app->enqueueMessage(Text::sprintf('COM_CONTENTBUILDERNG_EMAIL_SEND_ERROR', $mailer->ErrorInfo), 'error');
                                }
                            }

                            $mailer->ClearAddresses();
                            $mailer->ClearAllRecipients();
                            $mailer->ClearAttachments();
                        }
                    }
                }

                return $record_return;
            }
        }

        $this->cleanComponentCaches();

        return false;
    }

    private function register(
        string $bypass_plugin,
        string $bypass_verification_name,
        string $verification_id,
        int $user_id,
        mixed $the_name_field,
        mixed $the_username_field,
        mixed $the_email_field,
        mixed $the_password_field
    ): int|false
    {
        if ($the_name_field === null || $the_email_field === null || $the_password_field === null || $the_username_field === null) {
            return 0;
        }

        $the_name_field = CastHelper::toString($the_name_field);
        $the_username_field = CastHelper::toString($the_username_field);
        $the_email_field = CastHelper::toString($the_email_field);
        $the_password_field = CastHelper::toString($the_password_field);

        if ($user_id) {
            $pw = '';
            if (!empty($the_password_field)) {
                $crypt = UserHelper::hashPassword($the_password_field);
                $pw = $crypt;
            }

            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__users'))
                ->set($db->quoteName('name') . ' = ' . $db->quote($the_name_field))
                ->set($db->quoteName('username') . ' = ' . $db->quote($the_username_field))
                ->set($db->quoteName('email') . ' = ' . $db->quote($the_email_field));
            if (!empty($pw)) {
                $query->set($db->quoteName('password') . ' = ' . $db->quote($pw));
            }
            $query->where($db->quoteName('id') . ' = ' . (int)$user_id);
            $db->setQuery($query);
            $db->execute();

            return $user_id;
        }

        // else execute the registration
        $this->app->getLanguage()->load('com_users', JPATH_SITE);

        $params = ComponentHelper::getParams('com_users');

        // A view must not open the registration that com_users closed, unless the
        // current user may create users anyway (as in Joomla's own user manager).
        if (CastHelper::toInt($params->get('allowUserRegistration', 0)) !== 1 && !$this->app->getIdentity()?->authorise('core.create', 'com_users')) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');

            return false;
        }

        // Initialise the table with User.
        $user = new User;
        $data = array();
        $data['activation'] = '';
        $data['block'] = 0;

        // Prepare the data for the user object.
        $data['email'] = $the_email_field;
        $data['password'] = $the_password_field;
        $data['password_clear'] = $the_password_field;
        $data['name'] = $the_name_field;
        $data['username'] = $the_username_field;
        $data['groups'] = array($params->get('new_usertype'));
        $useractivation = $params->get('useractivation');

        // Check if the user needs to activate their account.
        if (($useractivation == 1) || ($useractivation == 2)) {
            $data['activation'] = ApplicationHelper::getHash(UserHelper::genRandomPassword());
            $data['block'] = 1;
        }

        // Bind the data.
        if (!$user->bind($data)) {
            $this->app->enqueueMessage(
                Text::sprintf('COM_USERS_REGISTRATION_BIND_FAILED', Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED')),
                'error'
            );
            return false;
        }

        // Load the users plugin group.
        PluginHelper::importPlugin('user');

        // Store the data.
        if (!$user->save()) {
            $this->app->enqueueMessage(
                Text::sprintf('COM_USERS_REGISTRATION_SAVE_FAILED', Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED')),
                'error'
            );
            return false;
        }

        $db = $this->getDatabase();
        $query = $db->getQuery(true);

        // Compile the notification mail values.
        $data['name'] = $user->name;
        $data['email'] = $user->email;
        $data['username'] = $user->username;
        $data['activation'] = $user->activation;
        if (!isset($data['password_clear'])) {
            $data['password_clear'] = (string) $the_password_field;
        }

        $data['fromname'] = CastHelper::toString($this->app->get('fromname'));
        $data['mailfrom'] = CastHelper::toString($this->app->get('mailfrom'));
        $data['sitename'] = CastHelper::toString($this->app->get('sitename'));
        $data['siteurl'] = Uri::root();

        // Handle account activation/confirmation emails.
        if ($useractivation == 2) {
            // Set the link to confirm the user email.
            $uri = Uri::getInstance();
            $base = $uri->toString(array('scheme', 'user', 'pass', 'host', 'port'));
            $data['activate'] = $base . Route::_('index.php?option=com_users&task=registration.activate&token=' . $data['activation'], false);

            $emailSubject = Text::_('COM_USERS_EMAIL_ACCOUNT_DETAILS');
            $emailSubject = str_replace('{NAME}', $data['name'], $emailSubject);
            $emailSubject = str_replace('{SITENAME}', $data['sitename'], $emailSubject);

            $siteurl = $data['siteurl'] . 'index.php?option=com_users&task=registration.activate&token=' . $data['activation'];
            if ($bypass_plugin) {
                $siteurl = $data['siteurl'] . 'index.php?option=com_contentbuilderng&view=verify&plugin=' . urlencode($bypass_plugin) . '&verification_name=' . urlencode($bypass_verification_name) . '&token=' . $data['activation'] . '&verification_id=' . $verification_id . '&format=raw';
            }

            $emailBody = Text::_('COM_USERS_EMAIL_REGISTERED_WITH_ADMIN_ACTIVATION_BODY');
            $emailBody = str_replace('{NAME}', $data['name'], $emailBody);
            $emailBody = str_replace('{SITENAME}', $data['sitename'], $emailBody);
            $emailBody = str_replace('{ACTIVATE}', $siteurl, $emailBody);
            $emailBody = str_replace('{SITEURL}', $data['siteurl'], $emailBody);
            $emailBody = str_replace('{USERNAME}', $data['username'], $emailBody);
            $emailBody = str_replace('{PASSWORD_CLEAR}', $data['password_clear'], $emailBody);
        } else if ($useractivation == 1) {
            // Set the link to activate the user account.
            $uri = Uri::getInstance();
            $base = $uri->toString(array('scheme', 'user', 'pass', 'host', 'port'));
            $data['activate'] = $base . Route::_('index.php?option=com_users&task=registration.activate&token=' . $data['activation'], false);

            $emailSubject = Text::_('COM_USERS_EMAIL_ACCOUNT_DETAILS');
            $emailSubject = str_replace('{NAME}', $data['name'], $emailSubject);
            $emailSubject = str_replace('{SITENAME}', $data['sitename'], $emailSubject);

            $siteurl = $data['siteurl'] . 'index.php?option=com_users&task=registration.activate&token=' . $data['activation'];
            if ($bypass_plugin) {
                $siteurl = $data['siteurl'] . 'index.php?option=com_contentbuilderng&view=verify&plugin=' . urlencode($bypass_plugin) . '&verification_name=' . urlencode($bypass_verification_name) . '&token=' . $data['activation'] . '&verification_id=' . $verification_id . '&format=raw';
            }

            $emailBody = Text::_('COM_USERS_EMAIL_REGISTERED_WITH_ACTIVATION_BODY');
            $emailBody = str_replace('{NAME}', $data['name'], $emailBody);
            $emailBody = str_replace('{SITENAME}', $data['sitename'], $emailBody);
            $emailBody = str_replace('{ACTIVATE}', $siteurl, $emailBody);
            $emailBody = str_replace('{SITEURL}', $data['siteurl'], $emailBody);
            $emailBody = str_replace('{USERNAME}', $data['username'], $emailBody);
            $emailBody = str_replace('{PASSWORD_CLEAR}', $data['password_clear'], $emailBody);
        } else {

            $emailSubject = Text::_('COM_USERS_EMAIL_ACCOUNT_DETAILS');
            $emailSubject = str_replace('{NAME}', $data['name'], $emailSubject);
            $emailSubject = str_replace('{SITENAME}', $data['sitename'], $emailSubject);

            $emailBody = Text::_('COM_USERS_EMAIL_REGISTERED_BODY');
            $emailBody = str_replace('{NAME}', $data['name'], $emailBody);
            $emailBody = str_replace('{SITENAME}', $data['sitename'], $emailBody);
            $emailBody = str_replace('{SITEURL}', $data['siteurl'], $emailBody);
        }

        // Send the registration email.
        $return = false;

        try {
            $return = $this->createMailer()->sendMail($data['mailfrom'], $data['fromname'], $data['email'], $emailSubject, $emailBody);
        } catch (\Exception $e) {
        }

        // Send Notification mail to administrators
        if (($params->get('useractivation') < 2) && ($params->get('mail_to_admin') == 1)) {

            $emailSubject = Text::_('COM_USERS_EMAIL_ACCOUNT_DETAILS');
            $emailSubject = str_replace('{NAME}', $data['name'], $emailSubject);
            $emailSubject = str_replace('{SITENAME}', $data['sitename'], $emailSubject);

            $emailBodyAdmin = Text::_('COM_USERS_EMAIL_REGISTERED_NOTIFICATION_TO_ADMIN_BODY');
            $emailBodyAdmin = str_replace('{NAME}', $data['name'], $emailBodyAdmin);
            $emailBodyAdmin = str_replace('{USERNAME}', $data['username'], $emailBodyAdmin);
            $emailBodyAdmin = str_replace('{SITEURL}', $data['siteurl'], $emailBodyAdmin);

            // Get all admin users
            $query->clear()
                ->select($db->quoteName(array('name', 'email', 'sendEmail')))
                ->from($db->quoteName('#__users'))
                ->where($db->quoteName('sendEmail') . ' = 1');

            $db->setQuery($query);

            try {
                $rows = $db->loadObjectList();
            } catch (\RuntimeException $e) {
                Logger::exception($e, ['context' => 'edit_model_admin_recipients']);
                $this->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_ERROR_DATABASE_GENERIC'), 'error');
                return false;
            }

            // Send mail to all superadministrators id
            foreach ($rows as $row) {
                $return = $this->createMailer()->sendMail($data['mailfrom'], $data['fromname'], $row->email, $emailSubject, $emailBodyAdmin);

                // Check for an error.
                if ($return !== true) {
                    $this->app->enqueueMessage(Text::_('COM_USERS_REGISTRATION_ACTIVATION_NOTIFY_SEND_MAIL_FAILED'), 'error');
                    return false;
                }
            }
        }

        if ($useractivation == 0) {
            $this->app->enqueueMessage(Text::_('COM_USERS_REGISTRATION_SAVE_SUCCESS'));
        } elseif ($useractivation == 1) {
            $this->app->enqueueMessage(Text::_('COM_USERS_REGISTRATION_COMPLETE_ACTIVATE'));
        } else {
            $this->app->enqueueMessage(Text::_('COM_USERS_REGISTRATION_COMPLETE_VERIFY'));
        }

        // Check for an error.
        if ($return !== true) {

            $this->app->enqueueMessage(Text::_('COM_USERS_REGISTRATION_SEND_MAIL_FAILED'), 'error');

            // Send a system message to administrators receiving system mails
            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__users'))
                ->where($db->quoteName('block') . ' = 0')
                ->where($db->quoteName('sendEmail') . ' = 1');
            $db->setQuery($query);
            $sendEmail = $db->loadColumn();

            if (count($sendEmail) > 0) {
                $Date = new Date();
                $___Date = $Date->toSql();
                $query = $db->getQuery(true)
                    ->insert($db->quoteName('#__messages'))
                    ->columns($db->quoteName(['user_id_from', 'user_id_to', 'date_time', 'subject', 'message']));

                foreach ($sendEmail as $userid) {
                    $userId = (int) $userid;
                    $query->values(implode(', ', [
                        (string) $userId,
                        (string) $userId,
                        $db->quote($___Date),
                        $db->quote(Text::_('COM_USERS_MAIL_SEND_FAILURE_SUBJECT')),
                        $db->quote(Text::sprintf('COM_USERS_MAIL_SEND_FAILURE_BODY', $return, $data['username'])),
                    ]));
                }

                $db->setQuery($query);
                $db->execute();
            }
            return $user->id;
        }

        return $user->id;
    }

    /**
     * User id the delete must be restricted to, or null when the caller holds
     * an unrestricted (group-granted) delete right.
     *
     * Owner-scoped deletes are otherwise only enforced by the session
     * permission set; the row filter is the authoritative guard.
     */
    private function resolveDeleteOwnerRestriction(): ?int
    {
        $suffix = $this->frontend ? '_fe' : '';
        $formId = (int) $this->_id;
        $permissionService = PermissionService::createFromRuntimeContext();

        if ($permissionService->hasGroupGrant('delete', null, $suffix)) {
            return null;
        }

        $userId = (int) ($this->app->getIdentity()->id ?? 0);

        // No group grant and no identity: nothing may be deleted. -1 never
        // matches a real owner, so the row filter yields an empty set.
        return $userId > 0 ? $userId : -1;
    }

    /** @return void */
    function delete()
    {
        $items = array_map(CastHelper::toString(...), (array) $this->app->getInput()->get('cid', [], 'array'));
        if (empty($this->_data)) {
            $query = $this->_buildQuery();
            $this->_data = $this->_getList($query, 0, 1);

            if (!count($this->_data)) {
                throw new \Exception(Text::_('COM_CONTENTBUILDERNG_FORM_NOT_FOUND'), 404);
            }

            foreach ($this->_data as $data) {
                if (!$this->frontend) {
                    throw new \Exception(Text::_('COM_CONTENTBUILDERNG_RECORD_NOT_FOUND'), 404);
                }
                $data->form_id = $this->_id;
                if ($data->type && $data->reference_id) {
                    $data->form = FormSourceFactory::getForm($data->type, $data->reference_id);

                    if (!$data->form) {
                        throw new \Exception(Text::_('COM_CONTENTBUILDERNG_FORM_NOT_FOUND'), 404);
                    }

                    $res = $data->form->delete($items, $data->form_id, $this->resolveDeleteOwnerRestriction());
                    $cnt = count($items);
                    $new_items = array();
                    if ($res && $cnt) {
                        for ($i = 0; $i < $cnt; $i++) {
                            $new_items[] = (string) $items[$i];
                        }
                        $db = $this->getDatabase();
                        $formIdValue = (int) $this->_id;
                        $typeValue = (string) $data->type;
                        $referenceIdValue = (string) $data->form->getReferenceId();

                        $query = $db->getQuery(true)
                            ->delete($db->quoteName('#__contentbuilderng_list_records'))
                            ->where($db->quoteName('form_id') . ' = :formId')
                            ->whereIn($db->quoteName('record_id'), $new_items, ParameterType::STRING)
                            ->bind(':formId', $formIdValue, ParameterType::INTEGER);
                        $db->setQuery($query);
                        $db->execute();

                        $query = $db->getQuery(true)
                            ->delete($db->quoteName('#__contentbuilderng_records'))
                            ->where($db->quoteName('type') . ' = :type')
                            ->where($db->quoteName('reference_id') . ' = :referenceId')
                            ->whereIn($db->quoteName('record_id'), $new_items, ParameterType::STRING)
                            ->bind(':type', $typeValue)
                            ->bind(':referenceId', $referenceIdValue);
                        $db->setQuery($query);
                        $db->execute();
                        if ($data->delete_articles) {
                            $query = $db->getQuery(true)
                                ->select($db->quoteName('article_id'))
                                ->from($db->quoteName('#__contentbuilderng_articles'))
                                ->where($db->quoteName('type') . ' = :type')
                                ->where($db->quoteName('reference_id') . ' = :referenceId')
                                ->whereIn($db->quoteName('record_id'), $new_items, ParameterType::STRING)
                                ->bind(':type', $typeValue)
                                ->bind(':referenceId', $referenceIdValue);
                            $db->setQuery($query);
                            $articles = $db->loadColumn();

                            if (count($articles)) {
                                $article_items = array();
                                $article_ids = array();
                                foreach ($articles as $article) {
                                    $article_items[] = 'com_content.article.' . $article;
                                    $article_ids[] = $article;
                                    $table = new \Joomla\CMS\Table\Content($this->getDatabase());
                                    // Trigger the onContentBeforeDelete event.
                                    if ($table->load($article)) {
                                        $dispatcher = $this->app->getDispatcher();
                                        $event = new \Joomla\CMS\Event\Model\BeforeDeleteEvent('onContentBeforeDelete', [
                                            'context' => 'com_content.article',
                                            'subject' => $table,
                                        ]);
                                        $dispatcher->dispatch('onContentBeforeDelete', $event);
                                    }
                                    $articleIdValue = (int) $article;
                                    $query = $db->getQuery(true)
                                        ->delete($db->quoteName('#__content'))
                                        ->where($db->quoteName('id') . ' = :articleId')
                                        ->bind(':articleId', $articleIdValue, ParameterType::INTEGER);
                                    $db->setQuery($query);
                                    $db->execute();
                                    // Trigger the onContentAfterDelete event.
                                    $table->reset();
                                    $dispatcher = $this->app->getDispatcher();
                                    $event = new \Joomla\CMS\Event\Model\AfterDeleteEvent('onContentAfterDelete', [
                                        'context' => 'com_content.article',
                                        'subject' => $table,
                                    ]);
                                    $dispatcher->dispatch('onContentAfterDelete', $event);
                                }
                                $db = $this->getDatabase();
                                // Safe implode of quoted article asset names
                                $assetNames = array_map(function($item) use ($db) { return $db->quote($item); }, $article_items);
                                $query = $db->getQuery(true)
                                    ->delete($db->quoteName('#__assets'))
                                    ->where($db->quoteName('name') . ' IN (' . implode(',', $assetNames) . ')');
                                $db->setQuery($query);
                                $db->execute();

                                // Safe implode of integer article IDs
                                $safeArticleIds = array_map('intval', $article_ids);
                                $query = $db->getQuery(true)
                                    ->delete($db->quoteName('#__workflow_associations'))
                                    ->where($db->quoteName('item_id') . ' IN (' . implode(',', $safeArticleIds) . ')');
                                $db->setQuery($query);
                                $db->execute();

                            }
                        }

                        $query = $db->getQuery(true)
                            ->delete($db->quoteName('#__contentbuilderng_articles'))
                            ->where($db->quoteName('type') . ' = :type')
                            ->where($db->quoteName('reference_id') . ' = :referenceId')
                            ->whereIn($db->quoteName('record_id'), $new_items, ParameterType::STRING)
                            ->bind(':type', $typeValue)
                            ->bind(':referenceId', $referenceIdValue);
                        $db->setQuery($query);
                        $db->execute();
                    }
                }
            }
        }

        $this->cleanComponentCaches();
    }

    /** @return int */
    function change_list_states()
    {

        $typeref = $this->loadFormTypeReference();
        $reference_id = $typeref['reference_id'] ?? null;
        if (!$reference_id) {
            return 0;
        }

        $listState = $this->app->getInput()->getInt('list_state', 0);
        $items = array_map(CastHelper::toString(...), (array) $this->app->getInput()->get('cid', [], 'array'));
        if (!count($items)) {
            return 0;
        }

        $changedCount = 0;

        if ($listState < 0) {
            return 0;
        }

        $db = $this->getDatabase();
        $formIdValue = (int) $this->_id;

        if ($listState === 0) {
            $itemValues = $items;

            if (count($itemValues)) {
                $query = $db->getQuery(true)
                    ->select('COUNT(1)')
                    ->from($db->quoteName('#__contentbuilderng_list_records'))
                    ->where($db->quoteName('form_id') . ' = :formId')
                    ->whereIn($db->quoteName('record_id'), $itemValues, ParameterType::STRING)
                    ->bind(':formId', $formIdValue, ParameterType::INTEGER);
                $db->setQuery($query);
                $changedCount = (int) $db->loadResult();

                $query = $db->getQuery(true)
                    ->delete($db->quoteName('#__contentbuilderng_list_records'))
                    ->where($db->quoteName('form_id') . ' = :formId')
                    ->whereIn($db->quoteName('record_id'), $itemValues, ParameterType::STRING)
                    ->bind(':formId', $formIdValue, ParameterType::INTEGER);
                $db->setQuery($query);
                $db->execute();
            }

            return $changedCount;
        }

        // prevent from changing to an unpublished state
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'action']))
            ->from($db->quoteName('#__contentbuilderng_list_states'))
            ->where($db->quoteName('published') . ' = 1')
            ->where($db->quoteName('id') . ' = :listState')
            ->where($db->quoteName('form_id') . ' = :formId')
            ->bind(':listState', $listState, ParameterType::INTEGER)
            ->bind(':formId', $formIdValue, ParameterType::INTEGER);
        $db->setQuery($query);
        $res = $db->loadAssoc();
        if (!is_array($res)) {
            return 0;
        }

        PluginHelper::importPlugin('contentbuilderng_listaction', (string) $res['action']);

        $dispatcher = $this->app->getDispatcher();
        $eventResult = $dispatcher->dispatch('onBeforeAction', new \Joomla\CMS\Event\GenericEvent('onBeforeAction', array($this->_id, $items)));
        $results = array_map(CastHelper::toString(...), (array) $eventResult->getArgument('result'));
        $error = implode('', $results);

        if ($error) {
            $this->app->enqueueMessage($error);
        }

        $referenceIdValue = CastHelper::toString($reference_id);

        foreach ($items as $item) {
            $itemValue = (string) $item;
            $query = $db->getQuery(true)
                ->select($db->quoteName(['id', 'state_id']))
                ->from($db->quoteName('#__contentbuilderng_list_records'))
                ->where($db->quoteName('form_id') . ' = :formId')
                ->where($db->quoteName('record_id') . ' = :recordId')
                ->bind(':formId', $formIdValue, ParameterType::INTEGER)
                ->bind(':recordId', $itemValue);
            $db->setQuery($query);
            $res = $db->loadAssoc();
            if (!is_array($res)) {
                $query = $db->getQuery(true)
                    ->insert($db->quoteName('#__contentbuilderng_list_records'))
                    ->columns($db->quoteName(['state_id', 'form_id', 'record_id', 'reference_id']))
                    ->values(':listState, :formId, :recordId, :referenceId')
                    ->bind(':listState', $listState, ParameterType::INTEGER)
                    ->bind(':formId', $formIdValue, ParameterType::INTEGER)
                    ->bind(':recordId', $itemValue)
                    ->bind(':referenceId', $referenceIdValue);
                $db->setQuery($query);
                try {
                    $db->execute();
                } catch (\Throwable $e) {
                    if (!DuplicateKeyViolationHelper::isDuplicateKeyViolation($e)) {
                        throw $e;
                    }

                    // Another request won the race and inserted this row first: fall
                    // back to updating it to the state this request actually wanted,
                    // instead of silently dropping the requested change.
                    $existingStateQuery = $db->getQuery(true)
                        ->select($db->quoteName('state_id'))
                        ->from($db->quoteName('#__contentbuilderng_list_records'))
                        ->where($db->quoteName('form_id') . ' = :formId')
                        ->where($db->quoteName('record_id') . ' = :recordId')
                        ->bind(':formId', $formIdValue, ParameterType::INTEGER)
                        ->bind(':recordId', $itemValue);
                    $db->setQuery($existingStateQuery);
                    $existingStateId = $db->loadResult();

                    if ($existingStateId === null || (int) $existingStateId === $listState) {
                        continue;
                    }

                    $raceUpdateQuery = $db->getQuery(true)
                        ->update($db->quoteName('#__contentbuilderng_list_records'))
                        ->set($db->quoteName('state_id') . ' = :listState')
                        ->where($db->quoteName('form_id') . ' = :formId')
                        ->where($db->quoteName('record_id') . ' = :recordId')
                        ->bind(':listState', $listState, ParameterType::INTEGER)
                        ->bind(':formId', $formIdValue, ParameterType::INTEGER)
                        ->bind(':recordId', $itemValue);
                    $db->setQuery($raceUpdateQuery);
                    $db->execute();
                }
                $changedCount++;
            } else {
                if ((int) $res['state_id'] === $listState) {
                    continue;
                }
                $query = $db->getQuery(true)
                    ->update($db->quoteName('#__contentbuilderng_list_records'))
                    ->set($db->quoteName('state_id') . ' = :listState')
                    ->where($db->quoteName('form_id') . ' = :formId')
                    ->where($db->quoteName('record_id') . ' = :recordId')
                    ->bind(':listState', $listState, ParameterType::INTEGER)
                    ->bind(':formId', $formIdValue, ParameterType::INTEGER)
                    ->bind(':recordId', $itemValue);
                $db->setQuery($query);
                $db->execute();
                $changedCount++;
            }
        }

        $dispatcher = $this->app->getDispatcher();
        $eventResult = $dispatcher->dispatch('onAfterAction', new \Joomla\CMS\Event\GenericEvent('onAfterAction', array($this->_id, $items, $error)));
        $results = array_map(CastHelper::toString(...), (array) $eventResult->getArgument('result'));
        $error = implode('', $results);

        if ($error) {
            $this->app->enqueueMessage($error);
        }

        return $changedCount;
    }

    /** @return void */
    function change_list_language()
    {
        $typeref = $this->loadFormTypeReference();

        if ($typeref === null) {
            return;
        }

        $reference_id = CastHelper::toString($typeref['reference_id']);
        $type = CastHelper::toString($typeref['type']);

        $items = array_map(CastHelper::toString(...), (array) $this->app->getInput()->get('cid', [], 'array'));

        $db = $this->getDatabase();
        $listLanguage = (string) $this->app->getInput()->getString('list_language', '*');
        $query = $db->getQuery(true)
            ->select($db->quoteName('sef'))
            ->from($db->quoteName('#__languages'))
            ->where($db->quoteName('published') . ' = 1')
            ->where($db->quoteName('lang_code') . ' = :langCode')
            ->bind(':langCode', $listLanguage);
        $db->setQuery($query);
        $sef = (string) $db->loadResult();

        foreach ($items as $item) {
            $itemValue = (string) $item;
            $query = $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__contentbuilderng_records'));
            $this->applyRecordKeyConditions($query, $type, $reference_id, $itemValue);
            $db->setQuery($query);
            $res = $db->loadResult();
            if (!$res) {
                $query = $db->getQuery(true)
                    ->insert($db->quoteName('#__contentbuilderng_records'))
                    ->columns($db->quoteName(['type', 'lang_code', 'sef', 'record_id', 'reference_id']))
                    ->values(':type, :langCode, :sef, :recordId, :referenceId')
                    ->bind(':type', $type)
                    ->bind(':langCode', $listLanguage)
                    ->bind(':sef', $sef)
                    ->bind(':recordId', $itemValue)
                    ->bind(':referenceId', $reference_id);
                $db->setQuery($query);
                $db->execute();
            } else {
                $query = $db->getQuery(true)
                    ->update($db->quoteName('#__contentbuilderng_records'))
                    ->set($db->quoteName('sef') . ' = :sef')
                    ->set($db->quoteName('lang_code') . ' = :langCode')
                    ->bind(':sef', $sef)
                    ->bind(':langCode', $listLanguage);
                $this->applyRecordKeyConditions($query, $type, $reference_id, $itemValue);
                $db->setQuery($query);
                $db->execute();
            }

            $language = $this->app->getInput()->getString('list_language', '*');
            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__content', 'content'))
                ->innerJoin(
                    $db->quoteName('#__contentbuilderng_articles', 'articles')
                    . ' ON ' . $db->quoteName('content.id') . ' = ' . $db->quoteName('articles.article_id')
                )
                ->set($db->quoteName('content.language') . ' = ' . $db->quote($language))
                ->where($db->quoteName('content.state') . ' IN (0, 1)')
                ->where($db->quoteName('articles.type') . ' = ' . $db->quote($type))
                ->where($db->quoteName('articles.reference_id') . ' = ' . $db->quote($reference_id))
                ->where($db->quoteName('articles.record_id') . ' = ' . $db->quote((string) $item));
            $db->setQuery($query);
            $this->getDatabase()->execute();
        }

        $this->cleanComponentCaches();
    }

    /** @return int */
    function change_list_publish()
    {
        $storageId = (int) $this->app->getInput()->getInt('storage_id', 0);
        $typeref = null;

        if ((int) $this->_id > 0) {
            $typeref = $this->loadFormTypeReference();
        } elseif ($storageId > 0) {
            $typeref = [
                'reference_id' => $storageId,
                'type' => 'com_contentbuilderng',
            ];
        }

        if (!is_array($typeref) || !isset($typeref['reference_id'], $typeref['type'])) {
            return 0;
        }

        $reference_id = CastHelper::toString($typeref['reference_id']);
        $type = CastHelper::toString($typeref['type']);

        $items = array_map(CastHelper::toString(...), (array) $this->app->getInput()->get('cid', [], 'array'));
        if (!count($items)) {
            return 0;
        }

        $publish = $this->app->getInput()->getInt('list_publish', 0) ? 1 : 0;
        $changedCount = 0;

        $this->getDatabase()->setQuery("SET @ids := null");
        $this->getDatabase()->execute();

        $created_up = (new Date());
        $created_up = $created_up->toSql();

        $db = $this->getDatabase();
        $typeValue = (string) $type;
        $referenceIdValue = (string) $reference_id;

        foreach ($items as $item) {
            $itemValue = (string) $item;
            $query = $db->getQuery(true)
                ->select($db->quoteName(['id', 'publish_up', 'published']))
                ->from($db->quoteName('#__contentbuilderng_records'));
            $this->applyRecordKeyConditions($query, $typeValue, $referenceIdValue, $itemValue);
            $db->setQuery($query);
            $res = $db->loadAssoc();
            $currentPublished = is_array($res) ? (int) ($res['published'] ?? 0) : 0;
            if ($currentPublished !== $publish) {
                $changedCount++;
            }

            if (!is_array($res)) {
                $query = $db->getQuery(true)
                    ->insert($db->quoteName('#__contentbuilderng_records'))
                    ->columns($db->quoteName(['type', 'published', 'record_id', 'reference_id']))
                    ->values(':type, :published, :recordId, :referenceId')
                    ->bind(':type', $typeValue)
                    ->bind(':published', $publish, ParameterType::INTEGER)
                    ->bind(':recordId', $itemValue)
                    ->bind(':referenceId', $referenceIdValue);
                $db->setQuery($query);
                $db->execute();
            } else {
                $query = $db->getQuery(true)
                    ->update($db->quoteName('#__contentbuilderng_records'))
                    ->set($db->quoteName('is_future') . ' = 0')
                    ->set($db->quoteName('publish_up') . ' = ' . ($publish ? ':publishUp' : 'NULL'))
                    ->set($db->quoteName('publish_down') . ' = NULL')
                    ->set($db->quoteName('published') . ' = :published')
                    ->bind(':published', $publish, ParameterType::INTEGER);
                if ($publish) {
                    $query->bind(':publishUp', $created_up);
                }
                $this->applyRecordKeyConditions($query, $typeValue, $referenceIdValue, $itemValue);
                $db->setQuery($query);
                $db->execute();
            }

            $publishUpArticle = $publish
                ? $created_up
                : CastHelper::toString(is_array($res) ? $res['publish_up'] : $created_up);

            $query = $db->getQuery(true)
                ->update($db->quoteName('#__contentbuilderng_articles', 'articles'))
                ->innerJoin($db->quoteName('#__content', 'content'), 'content.id = articles.article_id')
                ->set('content.publish_up = :publishUp')
                ->set('content.publish_down = NULL')
                ->set('content.state = :state')
                ->where('articles.' . $db->quoteName('type') . ' = :type')
                ->where('articles.reference_id = :referenceId')
                ->where('articles.record_id = :recordId')
                ->where('(content.state = 0 OR content.state = 1)')
                ->bind(':publishUp', $publishUpArticle)
                ->bind(':state', $publish, ParameterType::INTEGER)
                ->bind(':type', $typeValue)
                ->bind(':referenceId', $referenceIdValue)
                ->bind(':recordId', $itemValue);
            $db->setQuery($query);
            $db->execute();
        }
        $this->getDatabase()->setQuery("SELECT @ids");
        $select_ids = $this->getDatabase()->loadResult();
        $affected_articles = [];
        if ($select_ids) {
            $affected_articles = explode(',', (string) $select_ids);
        }
        $this->cleanComponentCaches();

        // Trigger the onContentChangeState event.
        $dispatcher = $this->app->getDispatcher();
        $context = 'com_content.article';
        $value = $this->app->getInput()->getInt('list_publish', 0);
        $event = new \Joomla\CMS\Event\Model\AfterChangeStateEvent('onContentChangeState', [
            'context' => $context,
            'subject' => $affected_articles,
            'value' => $value,
        ]);
        $eventResult = $dispatcher->dispatch('onContentChangeState', $event);
        $result = $eventResult->getArgument('result') ?: [];

        return $changedCount;
    }

    /** @return array<mixed>|null */
    private function loadFormTypeReference(): ?array
    {
        $db = $this->getDatabase();
        $formIdValue = (int) $this->_id;
        $query = $db->getQuery(true)
            ->select($db->quoteName(['reference_id', 'type']))
            ->from($db->quoteName('#__contentbuilderng_forms'))
            ->where($db->quoteName('id') . ' = :formId')
            ->bind(':formId', $formIdValue, ParameterType::INTEGER);
        $db->setQuery($query);
        $row = $db->loadAssoc();

        return is_array($row) ? $row : null;
    }

    private function applyRecordKeyConditions(QueryInterface $query, string $type, string $referenceId, string $recordId): void
    {
        $db = $this->getDatabase();
        $query->where($db->quoteName('type') . ' = :cbType')
            ->where($db->quoteName('reference_id') . ' = :cbReferenceId')
            ->where($db->quoteName('record_id') . ' = :cbRecordId')
            ->bind(':cbType', $type)
            ->bind(':cbReferenceId', $referenceId)
            ->bind(':cbRecordId', $recordId);
    }

    private function userConflictExists(string $column, string $value, ?int $excludeId = null): bool
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select('COUNT(' . $db->quoteName('id') . ')')
            ->from($db->quoteName('#__users'))
            ->where($db->quoteName($column) . ' = :value')
            ->bind(':value', $value);

        if ($excludeId !== null) {
            $query->where($db->quoteName('id') . ' <> :excludeId')
                ->bind(':excludeId', $excludeId, ParameterType::INTEGER);
        }

        $db->setQuery($query);

        return (bool) $db->loadResult();
    }
}
