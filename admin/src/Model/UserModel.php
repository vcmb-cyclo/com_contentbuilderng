<?php

/**
 * @package     ContentBuilderNG
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 * @link        https://breezingforms-ng.vcmb.fr
 * @since       6.0.0  Joomla 6 rewrite.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Model;

// No direct access
\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use CB\Component\Contentbuilderng\Administrator\Extension\ContentbuilderngComponent;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;

class UserModel extends BaseDatabaseModel
{
    /** @var int */
    protected $_id;
    /** @var \stdClass|null */
    protected $_data;

    /** @var int */
    private $_form_id = 0;

    private function getComponent(): ContentbuilderngComponent
    {
        $component = RuntimeContextHelper::getApplication()->bootComponent('com_contentbuilderng');

        if (!$component instanceof ContentbuilderngComponent) {
            throw new \RuntimeException('Unexpected component instance');
        }

        return $component;
    }

    private function getApp(): CMSApplicationInterface
    {
        return $this->getComponent()->getContainer()->get(CMSApplicationInterface::class);
    }

    private function getInput(): \Joomla\Input\Input
    {
        return $this->getApp()->getInput();
    }

    private function getCurrentFormId(): int
    {
        return (int) $this->getInput()->getInt('form_id', 0);
    }

    /** @return array<mixed> */
    private function getSelectedUserIds(): array
    {
        $items = array_map(CastHelper::toInt(...), (array) $this->getInput()->post->get('cid', [], 'array'));
        return $items;
    }

    private function ensureContentbuilderngUserRow(int $formId, int $userId): void
    {
        if ($formId <= 0 || $userId <= 0) {
            return;
        }

        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__contentbuilderng_users'))
            ->where($db->quoteName('form_id') . ' = ' . (int)$formId)
            ->where($db->quoteName('userid') . ' = ' . (int)$userId);
        $db->setQuery($query);
        if (!$db->loadResult()) {
            $query = $db->getQuery(true)
                ->insert($db->quoteName('#__contentbuilderng_users'))
                ->columns([$db->quoteName('form_id'), $db->quoteName('userid'), $db->quoteName('published')])
                ->values((int)$formId . ', ' . (int)$userId . ', 1');
            $db->setQuery($query);
            $db->execute();
        }
    }

    /** @param array<string, mixed> $config */
    public function __construct(array $config = [])
    {
        parent::__construct($config);

        $input = $this->getInput();
        $this->setIds($input->getInt('joomla_userid', 0), $input->getInt('form_id', 0));
    }

    /*
     * MAIN DETAILS AREA
     */

    public function setIds(int $id, int $form_id): void
    {
        // Set id and wipe data
        $this->_id = $id;
        $this->_form_id = $form_id;
        $this->_data = null;
    }

    /** @return string */
    private function buildQuery()
    {
        return 'Select users.*, contentbuilderng_users.limit_edit, contentbuilderng_users.limit_add, contentbuilderng_users.id As cb_id, contentbuilderng_users.form_id, contentbuilderng_users.verification_date_edit, contentbuilderng_users.verification_date_new, contentbuilderng_users.verification_date_view, contentbuilderng_users.verified_view, contentbuilderng_users.verified_new, contentbuilderng_users.verified_edit, contentbuilderng_users.records, contentbuilderng_users.published From #__users As users Left Join #__contentbuilderng_users As contentbuilderng_users On ( users.id = contentbuilderng_users.userid And contentbuilderng_users.form_id = ' . $this->getCurrentFormId() . ' ) Where users.id = ' . $this->_id;
    }

    /** @return void */
    public function setListVerifiedView()
    {
        $items = $this->getSelectedUserIds();
        if (count($items)) {
            foreach ($items as $cid) {
                $this->ensureContentbuilderngUserRow($this->getCurrentFormId(), CastHelper::toInt($cid));
            }

            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__contentbuilderng_users'))
                ->set($db->quoteName('verified_view') . ' = 1')
                ->where($db->quoteName('form_id') . ' = ' . (int)$this->_form_id)
                ->where($db->quoteName('userid') . ' IN (' . implode(',', array_map(CastHelper::toInt(...), $items)) . ')');
            $db->setQuery($query);
            $db->execute();
        }
    }

    /** @return void */
    public function setListNotVerifiedView()
    {
        $items = $this->getSelectedUserIds();
        if (count($items)) {
            foreach ($items as $cid) {
                $this->ensureContentbuilderngUserRow($this->getCurrentFormId(), CastHelper::toInt($cid));
            }

            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__contentbuilderng_users'))
                ->set($db->quoteName('verified_view') . ' = 0')
                ->where($db->quoteName('form_id') . ' = ' . (int)$this->_form_id)
                ->where($db->quoteName('userid') . ' IN (' . implode(',', array_map(CastHelper::toInt(...), $items)) . ')');
            $db->setQuery($query);
            $db->execute();
        }
    }

    /** @return void */
    public function setListVerifiedNew()
    {
        $items = $this->getSelectedUserIds();
        if (count($items)) {
            foreach ($items as $cid) {
                $this->ensureContentbuilderngUserRow($this->getCurrentFormId(), CastHelper::toInt($cid));
            }

            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__contentbuilderng_users'))
                ->set($db->quoteName('verified_new') . ' = 1')
                ->where($db->quoteName('form_id') . ' = ' . (int)$this->_form_id)
                ->where($db->quoteName('userid') . ' IN (' . implode(',', array_map(CastHelper::toInt(...), $items)) . ')');
            $db->setQuery($query);
            $db->execute();
        }
    }

    /** @return void */
    public function setListNotVerifiedNew()
    {
        $items = $this->getSelectedUserIds();
        if (count($items)) {
            foreach ($items as $cid) {
                $this->ensureContentbuilderngUserRow($this->getCurrentFormId(), CastHelper::toInt($cid));
            }

            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__contentbuilderng_users'))
                ->set($db->quoteName('verified_new') . ' = 0')
                ->where($db->quoteName('form_id') . ' = ' . (int)$this->_form_id)
                ->where($db->quoteName('userid') . ' IN (' . implode(',', array_map(CastHelper::toInt(...), $items)) . ')');
            $db->setQuery($query);
            $db->execute();
        }
    }

    /** @return void */
    public function setListVerifiedEdit()
    {
        $items = $this->getSelectedUserIds();
        if (count($items)) {
            foreach ($items as $cid) {
                $this->ensureContentbuilderngUserRow($this->getCurrentFormId(), CastHelper::toInt($cid));
            }

            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__contentbuilderng_users'))
                ->set($db->quoteName('verified_edit') . ' = 1')
                ->where($db->quoteName('form_id') . ' = ' . (int)$this->_form_id)
                ->where($db->quoteName('userid') . ' IN (' . implode(',', array_map(CastHelper::toInt(...), $items)) . ')');
            $db->setQuery($query);
            $db->execute();
        }
    }

    /** @return void */
    public function setListNotVerifiedEdit()
    {
        $items = $this->getSelectedUserIds();
        if (count($items)) {
            foreach ($items as $cid) {
                $this->ensureContentbuilderngUserRow($this->getCurrentFormId(), CastHelper::toInt($cid));
            }

            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__contentbuilderng_users'))
                ->set($db->quoteName('verified_edit') . ' = 0')
                ->where($db->quoteName('form_id') . ' = ' . (int)$this->_form_id)
                ->where($db->quoteName('userid') . ' IN (' . implode(',', array_map(CastHelper::toInt(...), $items)) . ')');
            $db->setQuery($query);
            $db->execute();
        }
    }

    /** @return \stdClass|null */
    public function getData()
    {
        // Lets load the data if it doesn't already exist
        if (empty($this->_data)) {
            $query = $this->buildQuery();
            $this->getDatabase()->setQuery($query);
            $this->_data = $this->getDatabase()->loadObject();

            if ($this->_data && $this->_data->published === null) {
                $this->_data->published = 1;
            }

            return $this->_data;
        }
        return null;
    }

    /** @return bool */
    public function store()
    {
        $insert = 0;
        $input = $this->getInput();
        $formId = $this->getCurrentFormId();
        $joomlaUserId = (int) $input->getInt('joomla_userid', 0);
        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__contentbuilderng_users'))
            ->where($db->quoteName('form_id') . ' = ' . (int)$formId)
            ->where($db->quoteName('userid') . ' = ' . (int)$joomlaUserId);
        $db->setQuery($query);
        if (!$db->loadResult() && $formId && $joomlaUserId) {
            $query = $db->getQuery(true)
                ->insert($db->quoteName('#__contentbuilderng_users'))
                ->columns([$db->quoteName('form_id'), $db->quoteName('userid'), $db->quoteName('published')])
                ->values((int)$formId . ', ' . (int)$joomlaUserId . ', 1');
            $db->setQuery($query);
            $this->getDatabase()->execute();
            $insert = $this->getDatabase()->insertid();
        }

        $data = (array) $input->post->getArray();

        if (!$insert) {
            $data['id'] = CastHelper::toInt($data['cb_id']);
        } else {
            $data['id'] = $insert;
        }

        $data['userid'] = $data['joomla_userid'];


        $data['verified_view'] = $input->getInt('verified_view', 0);
        $data['verified_new'] = $input->getInt('verified_new', 0);
        $data['verified_edit'] = $input->getInt('verified_edit', 0);
        $data['published'] = $input->getInt('published', 0);

        // Both limits are empty in the form until the user has a record for this view.
        $data['limit_add'] = $input->getInt('limit_add', 0);
        $data['limit_edit'] = $input->getInt('limit_edit', 0);

        // An empty date field means "no verification date".
        foreach (['verification_date_view', 'verification_date_new', 'verification_date_edit'] as $dateColumn) {
            if (($data[$dateColumn] ?? '') === '') {
                $data[$dateColumn] = null;
            }
        }

        $row = $this->getTable('Cbuser');

        // Load first: storing null dates must not reset the columns missing from the form.
        if (!$row->load($data['id']) || !$row->bind($data)) {
            return false;
        }

        if (!$row->check()) {
            return false;
        }

        $storeRes = $row->store(true);

        if (!$storeRes) {
            return false;
        }

        return true;
    }
}
