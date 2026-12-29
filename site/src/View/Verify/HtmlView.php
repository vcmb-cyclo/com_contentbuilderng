<?php

/**
 * ContentBuilder NG Verify view.
 *
 * Verify view of the site interface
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

namespace CB\Component\Contentbuilderng\Site\View\Verify;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;

class HtmlView extends BaseHtmlView
{
    /** @var mixed */
    protected $state;

    #[\Override]
    public function display($tpl = null): void
    {
        $this->state = $this->getModel()->getState();

        parent::display($tpl);
    }
}
