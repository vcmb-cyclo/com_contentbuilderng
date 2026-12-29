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

namespace CB\Component\Contentbuilderng\Administrator\Table;

// No direct access
\defined('_JEXEC') or die('Restricted access');
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseInterface;

class StorageFieldsTable extends Table
{
    /**
     * Primary Key
     *
     * @var int
     */
    public $id = null;

    /** @var mixed */
    public $storage_id = 0;

    /** @var mixed */
    public $name = '';

    /** @var mixed */
    public $title = '';

    /** @var mixed */
    public $sql_type = 'text';

    /** @var mixed */
    public $field_size = null;

    /** @var mixed */
    public $required = 0;

    /** @var mixed */
    public $is_group = 0;

    /** @var mixed */
    public $group_definition = "Label 1;value1\nLabel 2;value2\nLabel 3;value3";

    /** @var mixed */
    public $ordering = 0;

    /** @var mixed */
    public $published = 1;

    /**
     * Constructor
     *
     * @param DatabaseInterface $db Database connector object
     */
    public function __construct(DatabaseInterface $db)
    {
        parent::__construct('#__contentbuilderng_storage_fields', 'id', $db);

        // Joomla attend un champ "state" pour publish/unpublish au lieu de "published"
        $this->setColumnAlias('state', 'published');
    }
}
