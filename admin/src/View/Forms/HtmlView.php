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

namespace CB\Component\Contentbuilderng\Administrator\View\Forms;

// No direct access
\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use CB\Component\Contentbuilderng\Site\Helper\PreviewLinkHelper;
use CB\Component\Contentbuilderng\Administrator\View\Contentbuilderng\HtmlView as BaseHtmlView;

class HtmlView extends BaseHtmlView
{
    /** @var mixed */
    public $ordering;
    /** @var mixed */
    public $tags;
    /** @var mixed */
    public $state;
    /** @var mixed */
    public $lists;
    /** @var mixed */
    public $items;
    /** @var mixed */
    public $pagination;
    /** @var mixed */
    public $previewLinks;

    private function getApp(): CMSApplicationInterface
    {
        $app = RuntimeContextHelper::getApplication();

        if (!$app instanceof CMSApplicationInterface) {
            throw new \RuntimeException('Unexpected application instance');
        }

        return $app;
    }

    #[\Override]
    public function display($tpl = null)
    {
        if ($this->getLayout() === 'help') {
            parent::display($tpl);
            return;
        }

        $wa = $this->document->getWebAssetManager();
        $wa->useScript('table.columns');
        $wa->getRegistry()->addExtensionRegistryFile('com_contentbuilderng');
        $wa->useScript('com_contentbuilderng.admin-ui');
        Text::script('COM_CONTENTBUILDERNG_CONFIRM_DELETE_ONE');
        Text::script('COM_CONTENTBUILDERNG_CONFIRM_DELETE_MANY');
        $wa->addInlineStyle(
            '.icon-logo_left{
                background-image:url(' . Uri::root(true) . '/media/com_contentbuilderng/images/logo_left.png);
                background-size:contain;
                background-repeat:no-repeat;
                background-position:center;
                display:inline-block;
                width:48px;
                height:48px;
                vertical-align:middle;
            }'
        );

        // Et pour le title, garde un identifiant cohérent :
        ToolbarHelper::title(
            Text::_('COM_CONTENTBUILDERNG') . ' › ' . Text::_('COM_CONTENTBUILDERNG_ABOUT_CONFIG_SECTION_FORMS')
            . ' <span class="fa-solid fa-file-lines ms-2" aria-hidden="true"></span>',
            'logo_left'
        );
        ToolbarHelper::addNew('form.add');
        ToolbarHelper::custom('forms.copy', 'copy', '', Text::_('COM_CONTENTBUILDERNG_COPY'));
        ToolbarHelper::editList('form.edit');

        /** @var \Joomla\CMS\Document\HtmlDocument $document */
        $document = $this->getDocument();
        $toolbar = $document->getToolbar('toolbar');

        $statusDropdown = $toolbar->dropdownButton('forms-status-group');
        $statusDropdown->text(Text::_('COM_CONTENTBUILDERNG_TOOLBAR_ACTIONS'));
        $statusDropdown->toggleSplit(false);
        $statusDropdown->icon('fa-solid fa-ellipsis');
        $statusDropdown->buttonClass('btn btn-action');
        $statusDropdown->listCheck(true);

        $statusChildToolbar = $statusDropdown->getChildToolbar();
        $statusChildToolbar->publish('forms.publish')->icon('fa-solid fa-check text-success')->listCheck(true);
        $statusChildToolbar->unpublish('forms.unpublish')->icon('fa-solid fa-circle-xmark text-danger')->listCheck(true);
        $statusChildToolbar->standardButton('debug_on')
            ->task('forms.debug_on')
            ->text('COM_CONTENTBUILDERNG_DEBUG_ON')
            ->icon('fa-solid fa-bug text-success')
            ->listCheck(true);
        $statusChildToolbar->standardButton('debug_off')
            ->task('forms.debug_off')
            ->text('COM_CONTENTBUILDERNG_DEBUG_OFF')
            ->icon('fa-solid fa-bug text-danger')
            ->listCheck(true);
        $statusChildToolbar->delete('forms.delete', 'JTOOLBAR_DELETE')
            ->message('JGLOBAL_CONFIRM_DELETE')
            ->listCheck(true);
        $configReturn = urlencode(base64_encode((string) Uri::getInstance()));
        ToolbarHelper::link(
            'index.php?option=com_config&view=component&component=com_contentbuilderng&return=' . $configReturn,
            'JTOOLBAR_OPTIONS',
            'options'
        );
        ToolbarHelper::help(
            'COM_CONTENTBUILDERNG_HELP_VIEWS_TITLE',
            false,
            Uri::base() . 'index.php?option=com_contentbuilderng&view=forms&layout=help&tmpl=component'
        );

        /** @var \CB\Component\Contentbuilderng\Administrator\Model\FormsModel $model */
        $model      = $this->getModel();
        /** @var array<int, object> $items */
        $items      = $model->getItems();
        $pagination = $model->getPagination();
        /** @var \Joomla\Registry\Registry $state */
        $state      = $model->getState();

        $tags = $model->getTags();

        $lists['order']      = CastHelper::toString($state->get('list.ordering', 'a.ordering'));
        $lists['order_Dir']  = CastHelper::toString($state->get('list.direction', 'ASC'));
        $lists['state']      = HTMLHelper::_('grid.state', CastHelper::toString($state->get('filter.state', '')));
        $lists['filter_state'] = CastHelper::toString($state->get('filter.state', ''));
        $lists['filter_search'] = CastHelper::toString($state->get('filter.search', ''));
        $lists['filter_tag'] = CastHelper::toString($state->get('filter.tag', ''));

        $ordering = ($lists['order'] === 'a.ordering' && strtoupper($lists['order_Dir']) === 'ASC');

        $this->ordering = $ordering;
        $this->tags = $tags;
        $this->state = $state;
        $this->lists = $lists;
        $this->items = $items;
        $this->pagination = $pagination;
        $this->previewLinks = $this->buildPreviewLinks($items);

        parent::display($tpl);
    }

    /**
     * @param array<int,object> $items
     * @return array<int,string>
     */
    private function buildPreviewLinks(array $items): array
    {
        $app = $this->getApp();
        $identity = $app->getIdentity();
        $secret = CastHelper::toString($app->get('secret'));

        if ($secret === '') {
            return [];
        }

        $previewUntil = time() + 600;
        $previewActorId = (int) ($app->getIdentity()->id ?? 0);
        $previewActorName = trim((string) ($app->getIdentity()->name ?? ''));

        if ($previewActorName === '') {
            $previewActorName = trim((string) ($app->getIdentity()->username ?? ''));
        }

        if ($previewActorName === '') {
            $previewActorName = 'administrator';
        }

        $links = [];

        foreach ($items as $item) {
            $formId = (int) ($item->id ?? 0);

            if ($formId < 1) {
                continue;
            }

            $previewUserId = (int) ($identity->id ?? 0);
            $previewPayload = PreviewLinkHelper::buildPayload((string) $formId, $previewUntil, $previewActorId, $previewActorName, $previewUserId);
            $previewSig = hash_hmac('sha256', $previewPayload, $secret);

            $links[$formId] = Route::link(
                'site',
                'index.php?option=com_contentbuilderng&view=list&id=' . $formId
                    . '&cb_preview=1'
                    . '&cb_preview_until=' . $previewUntil
                    . '&cb_preview_actor_id=' . $previewActorId
                    . '&cb_preview_actor_name=' . rawurlencode($previewActorName)
                    . '&cb_preview_user_id=' . $previewUserId
                    . '&cb_preview_sig=' . $previewSig
                    . '&cb_admin_return=forms',
                false,
                Route::TLS_IGNORE,
                true
            );
        }

        return $links;
    }
}
