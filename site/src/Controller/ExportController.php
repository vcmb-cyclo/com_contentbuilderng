<?php

/**
 * @package     ContentBuilderNG
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
*/

namespace CB\Component\Contentbuilderng\Site\Controller;

// No direct access
\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Application\SiteApplication;
use CB\Component\Contentbuilderng\Administrator\Service\PermissionService;
use CB\Component\Contentbuilderng\Site\Helper\MenuParamHelper;
use CB\Component\Contentbuilderng\Site\Helper\PreviewLinkHelper;

class ExportController extends BaseController
{
    /** @param array<mixed> $urlparams */
    #[\Override]
    public function display($cachable = false, $urlparams = []): static
    {
        if (!$this->app instanceof SiteApplication) {
            throw new \RuntimeException('Unexpected application instance');
        }

        $formId = (int) $this->input->getInt('id', 0);

        if ($formId === 0) {
            $item = $this->app->getMenu()->getActive();
            $formId = $item ? CastHelper::toInt(MenuParamHelper::getMenuParam($item->getParams(), 'form_id', 0)) : 0;
        }

        if ($formId < 1) {
            throw new \Exception(Text::_('COM_CONTENTBUILDERNG_FORM_NOT_FOUND'), 404);
        }

        $this->input->set('id', $formId);
        $this->app->getInput()->set('id', $formId);
        $isAdminPreview = $this->isValidAdminPreviewRequest($formId);
        \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::set($isAdminPreview ? $formId : null);

        if (!$isAdminPreview) {
            $permissions = PermissionService::createFromRuntimeContext();
            $permissions->setPermissions($formId, 0, '_fe');
            $permissions->checkPermissions(
                'listaccess',
                Text::_('COM_CONTENTBUILDERNG_PERMISSIONS_LISTACCESS_NOT_ALLOWED'),
                '_fe'
            );
        }

        $this->input->set('tmpl', $this->input->getWord('tmpl', null));
        $this->input->set('layout', $this->input->getWord('layout', null));
        $this->input->set('view', 'export');
        $this->input->set('format', 'raw');

        return parent::display();
    }

    private function isValidAdminPreviewRequest(int $formId): bool
    {
        if ($formId < 1 || !$this->input->getBool('cb_preview', false)) {
            return false;
        }

        $until = (int) $this->input->getInt('cb_preview_until', 0);
        $sig = trim((string) $this->input->getString('cb_preview_sig', ''));
        $actorId = (int) $this->input->getInt('cb_preview_actor_id', 0);
        $actorName = trim((string) $this->input->getString('cb_preview_actor_name', ''));
        $userId = (int) $this->input->getInt('cb_preview_user_id', 0);
        if ($userId < 1) {
            return false;
        }

        if ($until < time() || $sig === '') {
            return false;
        }

        $secret = CastHelper::toString($this->app->get('secret'));
        if ($secret === '') {
            return false;
        }

        $payload = PreviewLinkHelper::buildPayload((string) $formId, $until, $actorId, $actorName, $userId);

        if (hash_equals(hash_hmac('sha256', $payload, $secret), $sig)) {
            $this->input->set('cb_preview_actor_id', $actorId);
            $this->input->set('cb_preview_actor_name', $actorName);
            $this->app->getInput()->set('cb_preview_actor_id', $actorId);
            $this->app->getInput()->set('cb_preview_actor_name', $actorName);
            return true;
        }

        return false;
    }
}
