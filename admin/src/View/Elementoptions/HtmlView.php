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

namespace CB\Component\Contentbuilderng\Administrator\View\Elementoptions;

// No direct access
\defined('_JEXEC') or die('Restricted access');

ini_set('display_errors', 1);
// error_reporting(E_ALL);

use Joomla\CMS\Uri\Uri;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use CB\Component\Contentbuilderng\Administrator\Model\ElementoptionsModel;
use CB\Component\Contentbuilderng\Administrator\View\Contentbuilderng\HtmlView as BaseHtmlView;

class HtmlView extends BaseHtmlView
{
    /** @var mixed */
    public $validations;
    /** @var mixed */
    public $element;
    /** @var mixed */
    public $group_definition;

    public string $sourceEditableType = 'text';
    /** @var array<mixed> */
    public array $sourceGroupDefaultValues = [];

    public bool $closeWindow = false;

    #[\Override]
    public function display($tpl = null)
    {
        // Get data from the model
        /** @var ElementoptionsModel $model */
        $model = $this->getModel();
        $element = $model->getData();
        $validations = $model->getValidationRules();
        $this->validations = $validations;
        $this->element = $element;
        $this->sourceEditableType = $model->getSourceEditableType();
        $this->sourceGroupDefaultValues = $model->getSourceGroupDefaultValues();
        $groupdef = $model->getGroupDefinition();
        $this->group_definition = $groupdef;
        $this->closeWindow = RuntimeContextHelper::getApplication()->getInput()->getInt('close', 0) === 1;
        parent::display($tpl);
    }
}
