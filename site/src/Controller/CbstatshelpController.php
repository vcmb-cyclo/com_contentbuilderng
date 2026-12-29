<?php

/**
 * @package     ContentBuilderNG
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Site\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\Controller\BaseController;

final class CbstatshelpController extends BaseController
{
    protected $default_view = 'cbstatshelp';

    /** @param array<mixed> $urlparams */
    #[\Override]
    public function display($cachable = false, $urlparams = [])
    {
        $this->input->set('view', $this->default_view);

        return parent::display($cachable, $urlparams);
    }
}
