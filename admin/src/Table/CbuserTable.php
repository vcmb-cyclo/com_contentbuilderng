<?php

/**
 * @package     ContentBuilderNG
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
*/

namespace CB\Component\Contentbuilderng\Administrator\Table;

// No direct access
\defined('_JEXEC') or die('Restricted access');
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseDriver;

class CbuserTable extends Table
{
    /** @var mixed */
    public $id = 0;
    /** @var mixed */
    public $userid = 0;
    /** @var mixed */
    public $form_id = 0;
    /** @var mixed */
    public $records = 0;
    /** @var mixed */
    public $published = 1;
    /** @var mixed */
    public $verified_view = 0;
    /** @var mixed */
    public $verification_date_view = null;
    /** @var mixed */
    public $verified_new = 0;
    /** @var mixed */
    public $verification_date_new = null;
    /** @var mixed */
    public $verified_edit = 0;
    /** @var mixed */
    public $verification_date_edit = null;
    /** @var mixed */
    public $limit_add = 0;
    /** @var mixed */
    public $limit_edit = 0;

    /**
     * Constructor
     *
     * @param DatabaseDriver $db Database connector object
     */
    public function __construct(DatabaseDriver $db)
    {
        parent::__construct('#__contentbuilderng_users', 'id', $db);

        // Joomla attend un champ "state" pour publish/unpublish au lieu de "published"
        $this->setColumnAlias('state', 'published');
    }
}
