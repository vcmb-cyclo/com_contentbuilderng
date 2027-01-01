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

namespace CB\Component\Contentbuilderng\Administrator\View\User;

// No direct access
\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\BreadcrumbHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Application\CMSApplicationInterface;
use CB\Component\Contentbuilderng\Administrator\View\Contentbuilderng\HtmlView as BaseHtmlView;
use CB\Component\Contentbuilderng\Administrator\Model\UserModel;

class HtmlView extends BaseHtmlView
{
    /** @var \stdClass|null */
    public $subject;

    private function getApp(): CMSApplicationInterface
    {
        return RuntimeContextHelper::getApplication();
    }

    #[\Override]
    public function display($tpl = null)
    {
        /** @var UserModel $model */
        $model = $this->getModel();
        $subject = $model->getData();
        $this->subject = $subject;
        $app = $this->getApp();
        $formId = $app->getInput()->getInt('form_id', 0);
        $subjectLabel = trim((string) ($subject->name ?? ''));

        if ($subjectLabel === '') {
            $subjectLabel = trim((string) ($subject->username ?? ''));
        }

        if ($subjectLabel === '') {
            $subjectLabel = '#' . (int) ($subject->id ?? 0);
        }

        $title = Text::_('COM_CONTENTBUILDERNG') . ' › ';

        if ($formId > 0) {
            $title .= BreadcrumbHelper::link(Text::_('COM_CONTENTBUILDERNG_ABOUT_CONFIG_SECTION_FORMS'), 'index.php?option=com_contentbuilderng&view=forms')
                . ' › ' . BreadcrumbHelper::link('#' . $formId, 'index.php?option=com_contentbuilderng&task=form.edit&id=' . $formId)
                . ' › ';
        }

        $title .= BreadcrumbHelper::link(
            Text::_('COM_CONTENTBUILDERNG_USERS'),
            'index.php?option=com_contentbuilderng&view=users' . ($formId > 0 ? '&form_id=' . $formId : '')
        )
            . ' › ' . $subjectLabel;

        ToolbarHelper::title($title, 'users');
        ToolbarHelper::saveGroup(
            [
                ['apply', 'users.apply', 'JTOOLBAR_APPLY'],
                ['save', 'users.save', 'JTOOLBAR_SAVE'],
            ],
            'btn-success'
        );
        ToolbarHelper::cancel('users.cancel', 'JTOOLBAR_CLOSE');
        parent::display($tpl);
    }
}
