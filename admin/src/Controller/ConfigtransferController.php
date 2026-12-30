<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Controller;

\defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;

use CB\Component\Contentbuilderng\Administrator\Controller\Traits\ComponentAccessTrait;

final class ConfigtransferController extends BaseController
{
    use ComponentAccessTrait;

    protected $default_view = 'configtransfer';

    private function getApp(): CMSApplicationInterface
    {
        $app = $this->app;

        if (!$app instanceof CMSApplicationInterface) {
            throw new \RuntimeException('Unexpected application instance');
        }

        return $app;
    }

    public function back(): void
    {
        $this->redirectToAbout();
    }

    public function export(): void
    {
        $this->redirectToWorkflow('export');
    }

    public function import(): void
    {
        $this->redirectToWorkflow('import');
    }

    private function redirectToWorkflow(string $mode): void
    {
        $app = $this->getApp();
        $user = $app->getIdentity();

        if (!$user?->authorise('core.admin', 'com_contentbuilderng')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $mode = in_array($mode, ['export', 'import'], true) ? $mode : 'export';
        $this->setRedirect(Route::_('index.php?option=com_contentbuilderng&view=configtransfer&mode=' . $mode, false));
    }

    private function redirectToAbout(): void
    {
        $app = $this->getApp();
        $user = $app->getIdentity();

        if (!$user?->authorise('core.admin', 'com_contentbuilderng')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $this->setRedirect(Route::_('index.php?option=com_contentbuilderng&view=dashboard', false));
    }
}
