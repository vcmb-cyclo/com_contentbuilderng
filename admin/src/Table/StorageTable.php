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
use Joomla\Database\DatabaseDriver;

class StorageTable extends Table
{
    /** @var mixed */
    public $id = 0;
    /** @var mixed */
    public $name = '';
    /** @var mixed */
    public $title = '';
    /** @var mixed */
    public $bytable = 0;
    /** @var mixed */
    public $ordering = 0;
    /** @var mixed */
    public $created = null;
    /** @var mixed */
    public $modified = null;
    /** @var mixed */
    public $created_by = '';
    /** @var mixed */
    public $modified_by = '';
    /** @var mixed */
    public $published = 0;

    /**
     * Constructor
     *
     * @param DatabaseDriver $db Database connector object
     */
    public function __construct(DatabaseDriver $db)
    {
        parent::__construct('#__contentbuilderng_storages', 'id', $db);

        // Joomla attend un champ "state" pour publish/unpublish au lieu de "published"
        $this->setColumnAlias('state', 'published');
    }
}
