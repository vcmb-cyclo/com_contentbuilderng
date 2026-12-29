<?php

/**
 * ContentBuilder NG Storage field controller.
 *
 * Handles actions for storage fields in the admin interface.
 *
 * @package     ContentBuilderNG
 * @subpackage  Administrator.Controller
 * @author      Xavier DANO
 * @copyright   Copyright © 2024–2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 * @link        https://breezingforms-ng.vcmb.fr
 * @since       6.0.0  Joomla 6 rewrite.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Controller;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Extension\ContentbuilderngComponent;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Language\Text;
use CB\Component\Contentbuilderng\Administrator\Service\StorageFieldService;

use CB\Component\Contentbuilderng\Administrator\Controller\Traits\ComponentAccessTrait;
use CB\Component\Contentbuilderng\Administrator\Controller\Traits\SafeErrorMessageTrait;

class StoragefieldController extends BaseController
{
    use ComponentAccessTrait;
    use SafeErrorMessageTrait;

    private function getApp(): CMSApplicationInterface
    {
        $app = $this->app;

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

    private function getStorageFieldService(): StorageFieldService
    {
        return $this->getComponent()->getContainer()->get(StorageFieldService::class);
    }

    public function add(): bool
    {
        $this->checkToken();

        $storageId = (int) $this->input->getInt('storage_id', 0);
        if (!$storageId) {
            $this->setRedirect(
                Route::_('index.php?option=com_contentbuilderng&view=storages', false),
                Text::_('COM_CONTENTBUILDERNG_ERROR_MISSING_STORAGE_ID'),
                'error'
            );
            return false;
        }

        // Les données peuvent venir en POST "jform" (recommandé) ou en POST direct.
        $jform = (array) $this->input->post->get('jform', [], 'array');

        $fieldname  = trim(CastHelper::toString($jform['fieldname'] ?? $this->input->post->getString('fieldname', '')));
        $fieldtitle = trim(CastHelper::toString($jform['fieldtitle'] ?? $this->input->post->getString('fieldtitle', '')));
        $isGroup    = CastHelper::toInt($jform['is_group'] ?? $this->input->post->getInt('is_group', 0));
        $groupDef   = CastHelper::toString($jform['group_definition'] ?? $this->input->post->getString('group_definition', ''));

        if ($fieldname === '') {
            $this->setRedirect(
                Route::_('index.php?option=com_contentbuilderng&task=storage.edit&id=' . $storageId, false),
                Text::_('COM_CONTENTBUILDERNG_FIELDNAME_REQUIRED'),
                'warning'
            );
            return false;
        }

        try {
            $this->getStorageFieldService()->addField($storageId, [
                'name'             => $fieldname,
                'title'            => $fieldtitle,
                'is_group'         => $isGroup,
                'group_definition' => $groupDef,
            ]);

            $this->setRedirect(
                Route::_('index.php?option=com_contentbuilderng&task=storage.edit&id=' . $storageId, false),
                Text::_('COM_CONTENTBUILDERNG_FIELD_ADDED'),
                'message'
            );
            return true;
        } catch (\Throwable $e) {
            $this->setRedirect(
                Route::_('index.php?option=com_contentbuilderng&task=storage.edit&id=' . $storageId, false),
                $this->safeErrorMessage($e),
                'error'
            );
            return false;
        }
    }
}
