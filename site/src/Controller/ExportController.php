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
use CB\Component\Contentbuilderng\Site\Helper\MenuParamHelper;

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
        $this->input->set('view', 'export');
        $this->input->set('format', 'raw');
        $this->input->set('layout', 'default');

        return parent::display();
    }
}
