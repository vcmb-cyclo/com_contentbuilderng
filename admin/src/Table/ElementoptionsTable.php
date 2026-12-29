<?php

/**
 * ContentBuilder NG Elementoptions table.
 *
 * Table description.
 *
 * @package     ContentBuilderNG
 * @subpackage  Administrator.Tables
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @copyright   Copyright © 2024–2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 * @link        https://breezingforms-ng.vcmb.fr
 * @since       6.0.0  Joomla 6 rewrite.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Table;

// No direct access
\defined('_JEXEC') or die('Restricted access');
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseInterface;

class ElementoptionsTable extends Table
{
    /**
     * Primary Key
     *
     * @var int
     */
    public $id = null;

    /** @var mixed */
    public $reference_id = null;

    /** @var mixed */
    public $type = '';

    /** @var mixed */
    public $change_type = '';

    /** @var mixed */
    public $options = null;

    /** @var mixed */
    public $custom_init_script = '';

    /** @var mixed */
    public $custom_action_script = '';

    /** @var mixed */
    public $custom_validation_script = '';

    /** @var mixed */
    public $validation_message = '';

    /** @var mixed */
    public $default_value = '';

    /** @var mixed */
    public $hint = '';

    /**
     * @var string
     */
    public $label = null;

    /** @var mixed */
    public $list_include = 1;

    /** @var mixed */
    public $export_include = 1;

    /** @var mixed */
    public $search_include = 0;

    /**
     * @var int
     */
    public $ordering = 0;

    /** @var mixed */
    public $linkable = 0;

    /** @var mixed */
    public $detail_include = 1;

    /** @var mixed */
    public $editable = 0;

    /** @var mixed */
    public $api_allowed = 0;

    /**
     * @var int
     */
    public $published = 1;

    /** @var mixed */
    public $item_wrapper = '';

    /** @var mixed */
    public $wordwrap = 0;

    /** @var mixed */
    public $order_type = '';

    /**
     * Constructor
     *
     * @param DatabaseInterface $db Database connector object
     */
    public function __construct(DatabaseInterface $db)
    {
        parent::__construct('#__contentbuilderng_elements', 'id', $db);


        // Joomla attend un champ "state" pour publish/unpublish au lieu de "published"
        $this->setColumnAlias('state', 'published');
    }
}
