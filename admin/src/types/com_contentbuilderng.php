<?php

/**
 * @package     ContentBuilderNG
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 * @copyright   Copyright © 2026 XDA+GIL
 */

namespace CB\Component\Contentbuilderng\Administrator\types;

// No direct access
\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Date\Date;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Filesystem\File;
use CB\Component\Contentbuilderng\Administrator\Helper\PackedDataHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\PhpTemplateHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\StorageColumnTypeHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\StorageSystemFieldHelper;

class contentbuilderng_com_contentbuilderng
{
    /** @var \stdClass|null */
    public $properties = null;
    /** @var list<array<string, float|int|string|null>> */
    public $elements = [];
    /** @var mixed */
    public $view_elements = null;
    /** @var int */
    private $total = 0;
    /** @var bool|string */
    private $bytable = false;
    /** @var array<string, bool>|null */
    private ?array $sourceColumns = null;
    /** @var list<array<string, float|int|string|null>>|null */
    private ?array $sortableElements = null;
    /** @var bool */
    public $exists = false;
    /** @var int */
    public $form_id = 0;

    private static function decodeStoredDisplayValue(mixed $value): mixed
    {
        return is_string($value)
            ? html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')
            : $value;
    }


    /**
     * @param mixed $id
     * @param mixed $published
     */
    function __construct($id, $published = true)
    {
        $db = RuntimeContextHelper::getDatabase();
        $this->form_id = CastHelper::toInt($id);
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__contentbuilderng_storages'))
            ->where($db->quoteName('id') . ' = ' . CastHelper::toInt($id))
            ->order($db->quoteName('ordering'));
        if ($published) {
            $query->where($db->quoteName('published') . ' = 1');
        }
        $db->setQuery($query);
        $this->properties = $db->loadObject();
        if ($this->properties instanceof \stdClass) {
            $this->exists = true;
            $this->bytable = (int) $this->property('bytable') > 0 ? '' : '#__';

            $query = $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__contentbuilderng_storage_fields'))
                ->where($db->quoteName('storage_id') . ' = ' . CastHelper::toInt($id))
                ->where('COALESCE(' . $db->quoteName('published') . ', 1) = 1')
                ->order($db->quoteName('ordering'));
            $db->setQuery($query);
            $this->elements = array_values($db->loadAssocList() ?: []);
        }
    }

    /** @return void */
    public function synchRecords(?int $contentbuilderngFormId = null)
    {
        if (!$this->properties instanceof \stdClass)
            return;

        $db = RuntimeContextHelper::getDatabase();
        $rawTableName = $this->bytable . $this->property('name');

        // Une table externe (ex. Joomla #__user_profiles) peut ne pas avoir
        // de colonne "id" du tout : rien à synchroniser dans ce cas plutôt
        // qu'une requête en échec ("Unknown column 'r.id'").
        $columns = $db->getTableColumns($rawTableName, false);
        if (!array_key_exists('id', $columns)) {
            return;
        }

        $tableName = $db->quoteName($rawTableName);
        $subQuery = $db->getQuery(true)
            ->select($db->quoteName('cr.record_id'))
            ->from($db->quoteName('#__contentbuilderng_records', 'cr'))
            ->where($db->quoteName('cr.type') . ' = ' . $db->quote('com_contentbuilderng'))
            ->where($db->quoteName('cr.reference_id') . ' = ' . (int) $this->property('id'))
            ->where($db->quoteName('cr.record_id') . ' = ' . $db->quoteName('r.id'));
        $query = $db->getQuery(true)
            ->select($db->quoteName('r.id'))
            ->from($tableName . ' AS ' . $db->quoteName('r'))
            ->where($db->quoteName('r.id') . ' NOT IN (' . $subQuery . ')');
        $syncBatchSize = 500;
        $query->setLimit($syncBatchSize);

        do {
            $db->setQuery($query);
            $reference_ids = $db->loadColumn();

            if (!is_array($reference_ids) || $reference_ids === []) {
                break;
            }

            $rows = [];
            foreach ($reference_ids as $reference_id) {
                $rows[] = "(" . implode(",", [
                    $db->quote("com_contentbuilderng"),
                    (int) $reference_id,
                    (int) $this->property('id'),
                ]) . ")";
            }

            $db->setQuery(
                "INSERT IGNORE INTO " . $db->quoteName("#__contentbuilderng_records")
                . " (" . $db->quoteName("type") . ", " . $db->quoteName("record_id") . ", " . $db->quoteName("reference_id") . ")"
                . " VALUES " . implode(",", $rows)
            );
            $db->execute();
        } while (count($reference_ids) === $syncBatchSize);
    }

    /**
     * @param mixed $form_id
     * @param mixed $user_id
     * @return string
     */
    public static function getNumRecordsQuery($form_id, $user_id)
    {
        $db = RuntimeContextHelper::getDatabase();
        $query = $db->getQuery(true)
            ->select([$db->quoteName('name'), $db->quoteName('bytable')])
            ->from($db->quoteName('#__contentbuilderng_storages'))
            ->where($db->quoteName('id') . ' = ' . CastHelper::toInt($form_id));
        $db->setQuery($query);
        $res = $db->loadAssoc();
        if (is_array($res)) {
            $bytable = (int) $res['bytable'] > 0 ? '' : '#__';
            $tableName = $bytable . (string) $res['name'];
            $columns = $db->getTableColumns($tableName, false);

            if (!array_key_exists('user_id', $columns) || !array_key_exists('id', $columns)) {
                return 'SELECT 0';
            }

            // "id" est qualifié par le nom de table : cette requête est
            // imbriquée comme sous-requête scalaire dans le SELECT d'une
            // requête plus large qui joint d'autres tables ayant elles aussi
            // une colonne "id" (forms, contentbuilderng_records...) — MySQL
            // considère alors "id" non qualifié comme ambigu.
            return 'SELECT COUNT(' . $db->quoteName($tableName) . '.' . $db->quoteName('id') . ') FROM ' . $db->quoteName($tableName)
                . ' WHERE ' . $db->quoteName($tableName) . '.' . $db->quoteName('user_id') . ' = ' . CastHelper::toInt($user_id);
        }
        return '';
    }

    private function property(string $name): string
    {
        return $this->properties instanceof \stdClass ? CastHelper::toString($this->properties->{$name} ?? '') : '';
    }

    /**
     * @param mixed $element_id
     * @param mixed $where
     * @param mixed $where_field
     * @return mixed
     */
    public function getUniqueValues(
        $element_id,
        $where_field = '',
        $where = '',
        int $ownerId = -1,
        bool $publishedOnly = false
    ) {
        $db = RuntimeContextHelper::getDatabase();
        $fieldQuery = $db->getQuery(true)
            ->select($db->quoteName('name'))
            ->from($db->quoteName('#__contentbuilderng_storage_fields'))
            ->where($db->quoteName('id') . ' = ' . CastHelper::toInt($element_id))
            ->where($db->quoteName('storage_id') . ' = ' . (int) $this->property('id'))
            ->where('COALESCE(' . $db->quoteName('published') . ', 1) = 1')
            ->order($db->quoteName('ordering'));
        $db->setQuery($fieldQuery);
        $name = $db->loadResult();
        $whereName = '';
        if ($where_field != '' && $where != '') {
            $whereFieldQuery = $db->getQuery(true)
                ->select($db->quoteName('name'))
                ->from($db->quoteName('#__contentbuilderng_storage_fields'))
                ->where($db->quoteName('id') . ' = ' . CastHelper::toInt($where_field))
                ->where($db->quoteName('storage_id') . ' = ' . (int) $this->property('id'))
                ->where('COALESCE(' . $db->quoteName('published') . ', 1) = 1')
                ->order($db->quoteName('ordering'));
            $db->setQuery($whereFieldQuery);
            $whereName = (string) $db->loadResult();
        }
        if ($name) {
            $tableName = $db->quoteName($this->bytable . $this->property('name'));
            $fieldName = $db->quoteName((string) $name);
            $query = $db->getQuery(true)
                ->select('DISTINCT ' . $fieldName)
                ->from($tableName)
                ->where($fieldName . ' <> ' . $db->quote(''))
                ->order($fieldName);

            if ($ownerId >= 0) {
                $query->where($db->quoteName('user_id') . ' = ' . $ownerId);
            }
            if ($publishedOnly) {
                $published = $db->getQuery(true)
                    ->select($db->quoteName('record_id'))
                    ->from($db->quoteName('#__contentbuilderng_records'))
                    ->where($db->quoteName('type') . ' = ' . $db->quote('com_contentbuilderng'))
                    ->where($db->quoteName('reference_id') . ' = ' . (int) $this->property('id'))
                    ->where($db->quoteName('published') . ' = 1');
                $query->where($db->quoteName('id') . ' IN (' . $published . ')');
            }
            if ($whereName !== '') {
                $query->where($db->quoteName($whereName) . ' = ' . $db->quote(CastHelper::toString($where)));
            }

            $db->setQuery($query);
            return $db->loadColumn();
        }
        return array();
    }

    /** @return array<mixed> */
    public function getAllElements()
    {
        $db = RuntimeContextHelper::getDatabase();
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__contentbuilderng_storage_fields'))
            ->where($db->quoteName('storage_id') . ' = ' . (int) $this->property('id'))
            ->where('COALESCE(' . $db->quoteName('published') . ', 1) = 1')
            ->order($db->quoteName('ordering'));
        $db->setQuery($query);
        $e = $db->loadAssocList();
        $elements = array();
        if ($e) {
            foreach ($e as $element) {
                $elements[(string) $element['id']] = $element['name'];
            }
        }
        return $elements;
    }

    /** @return list<array<string, float|int|string|null>> */
    private function getSortableElements(): array
    {
        if ($this->sortableElements !== null) {
            return $this->sortableElements;
        }

        $db = RuntimeContextHelper::getDatabase();
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__contentbuilderng_storage_fields'))
            ->where($db->quoteName('storage_id') . ' = ' . (int) $this->property('id'))
            ->order($db->quoteName('ordering'));
        $db->setQuery($query);
        $rows = $db->loadAssocList() ?: [];

        $elements = [];
        foreach ($rows as $element) {
            $name = (string) ($element['name'] ?? '');
            if ($name === '' || !$this->hasSourceColumn($name)) {
                continue;
            }

            $elements[] = $element;
        }

        $this->sortableElements = $elements;

        return $this->sortableElements;
    }

    /** @return int|string */
    public function getReferenceId()
    {
        if ($this->properties) {
            return $this->property('id');
        }
        return 0;
    }

    /** @return string */
    public function getTitle()
    {
        if ($this->properties) {
            return $this->property('title') . ' (' . $this->property('name') . ')';
        }
        return '';
    }

    /**
     * @param mixed $record_id
     * @return \stdClass
     */
    public function getRecordMetadata($record_id)
    {
        $data = new \stdClass();
        $db = RuntimeContextHelper::getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName(['metakey', 'metadesc', 'author', 'robots', 'rights', 'xreference', 'edited', 'last_update']))
            ->from($db->quoteName('#__contentbuilderng_records'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('com_contentbuilderng'))
            ->where($db->quoteName('reference_id') . ' = ' . $db->quote($this->property('id')))
            ->where($db->quoteName('record_id') . ' = ' . $db->quote(CastHelper::toString($record_id)));
        $db->setQuery($query);
        $metadata = $db->loadObject();

        $data->metadesc = '';
        $data->metakey = '';
        $data->author = '';
        $data->rights = '';
        $data->robots = '';
        $data->xreference = '';
        $data->last_update = '';
        $data->edited = 0;
        if ($metadata) {
            $data->metadesc = $metadata->metadesc;
            $data->metakey = $metadata->metakey;
            $data->author = $metadata->author;
            $data->rights = $metadata->rights;
            $data->robots = $metadata->robots;
            $data->xreference = $metadata->xreference;
            $data->last_update = (string) ($metadata->last_update ?? '');
            $data->edited = (int) ($metadata->edited ?? 0);
        }
        $obj = null;
        try {
            $recordQuery = $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName($this->bytable . $this->property('name')))
                ->where($db->quoteName('id') . ' = ' . CastHelper::toInt($record_id));
            $db->setQuery($recordQuery);
            $obj = $db->loadObject();
        } catch (\Exception $e) {

        }
        $data->created_id = 0;
        $data->created = '';
        $data->created_by = '';
        $data->modified_id = 0;
        $data->modified = '';
        $data->modified_by = '';
        if ($obj) {
            $data->created_id = (int) ($obj->user_id ?? 0);
            $data->created = (string) ($obj->created ?? '');
            $data->created_by = strpos((string) $this->bytable, '#__') !== 0 ? '' : (string) ($obj->created_by ?? '');
            $data->modified_id = (int) ($obj->modified_user_id ?? 0);
            $data->modified = (string) ($obj->modified ?? '');
            $data->modified_by = strpos((string) $this->bytable, '#__') !== 0 ? '' : (string) ($obj->modified_by ?? '');
        }

        // Fallback: if the storage table does not track modified fields,
        // rely on CB record tracker when at least one edit occurred.
        if (
            $data->modified === ''
            && (int) $data->edited > 0
            && $data->last_update !== ''
            && $data->last_update !== '0000-00-00 00:00:00'
        ) {
            $data->modified = $data->last_update;
        }
        return $data;
    }

    /**
     * @param mixed $own_only
     * @param mixed $published_only
     * @param mixed $record_id
     * @param mixed $show_all_languages
     * @return array<int, \stdClass>
     */
    public function getRecord(
        $record_id,
        $published_only = false,
        $own_only = -1,
        $show_all_languages = false
    ) {
        if (CastHelper::toInt($record_id) === 0) {
            $out = [];
            $i = 0;
            foreach ($this->elements as $element) {
                $out[$i] = new \stdClass();
                $out[$i]->recElementId = $element['id'];
                $out[$i]->recTitle = $element['title'];
                $out[$i]->recName = $element['name'];
                $out[$i]->recType = '';
                $out[$i]->recRating = 0;
                $out[$i]->recRatingCount = 0;
                $out[$i]->recRatingSum = 0;
                $out[$i]->recValue = '';
                $i++;
            }
            return $out;
        }

        $db = RuntimeContextHelper::getDatabase();
        $recordReference = $this->getRecordReferenceExpression();

        $i = 0;
        $elSize = count($this->elements);
        $selectors = '';
        foreach ($this->elements as $element) {
            $selectors .= "r." . $db->quoteName((string) $element['name']) . " As `col" . $element['id'] . "Value`" . ($i + 1 < $elSize ? ',' : '');
            $i++;
        }

        $db->setQuery("
            Select
                " . ($selectors ? $selectors . ',' : '') . "
                joined_records.rating_sum / joined_records.rating_count As colRating,
                joined_records.rating_count As colRatingCount,
                joined_records.rating_sum As colRatingSum
            From
                " . $db->quoteName($this->bytable . $this->property('name')) . " As r
                Left Join #__contentbuilderng_records As joined_records On ( joined_records.`type` = 'com_contentbuilderng' And joined_records.record_id = r.id And joined_records.reference_id = " . $recordReference . " ) 
                
            Where
                r.id = " . $db->quote(CastHelper::toInt($record_id)) . " And
                joined_records.`type` = 'com_contentbuilderng'
                " . (!$show_all_languages ? " And ( joined_records.sef = " . $db->quote(RuntimeContextHelper::getApplication()->getInput()->getCmd('lang', '')) . " Or joined_records.sef = '' Or joined_records.sef is Null ) " : '') . "
                " . ($show_all_languages ? " And ( joined_records.id is Null Or joined_records.id Is Not Null ) " : '') . "
                " . (CastHelper::toInt($own_only) > -1 ? ' And r.user_id=' . CastHelper::toInt($own_only) . ' ' : '') . "
                " . ($published_only ? " And joined_records.published = 1 " : '') . "
            And
                " . $recordReference . " = " . (int) $this->property('id') . "
        ");

        $out = array();
        $colValues = $db->loadAssoc();

        if ($colValues) {
            $i = 0;
            foreach ($this->elements as $element) {
                $out[$i] = new \stdClass();
                $out[$i]->recElementId = $element['id'];
                $out[$i]->recTitle = $element['title'];
                $out[$i]->recName = $element['name'];
                $out[$i]->recType = '';
                $out[$i]->recRating = $colValues['colRating'];
                $out[$i]->recRatingCount = $colValues['colRatingCount'];
                $out[$i]->recRatingSum = $colValues['colRatingSum'];
                $out[$i]->recValue = '';
                if (isset($colValues['col' . $element['id'] . 'Value'])) {
                    $out[$i]->recValue = self::decodeStoredDisplayValue(
                        $colValues['col' . $element['id'] . 'Value']
                    );
                }
                $i++;
            }
        }
        return $out;
    }

    /**
     * @param array<mixed> $act_as_registration
     * @param int $article_category_filter
     * @param mixed $calculateTotal
     * @param string $filter
     * @param array<int|string, array<string>> $force_filter
     * @param \stdClass|null $form
     * @param array<float|int|string|null> $ids
     * @param int|string $init_order_by
     * @param int|string $init_order_by2
     * @param int|string $init_order_by3
     * @param string|null $lang_code
     * @param int $limit
     * @param int $limitstart
     * @param string $order
     * @param string $order_Dir
     * @param array<string, float|int|string|null> $order_types
     * @param int $own_only
     * @param int $published
     * @param mixed $published_only
     * @param int|string $record_id
     * @param array<int|string> $searchable_elements
     * @param mixed $show_all_languages
     * @param int $state
     * @return array<\stdClass>
     */
    public function getListRecords(
        array $ids,
        $filter = '',
        $searchable_elements = array(),
        $limitstart = 0,
        $limit = 0,
        $order = '',
        $order_types = array(),
        $order_Dir = 'asc',
        $record_id = 0,
        $published_only = false,
        $own_only = -1,
        $state = 0,
        $published = -1,
        $init_order_by = -1,
        $init_order_by2 = -1,
        $init_order_by3 = -1,
        $force_filter = array(),
        $show_all_languages = false,
        $lang_code = null,
        $act_as_registration = array(),
        $form = null,
        $article_category_filter = -1,
        $calculateTotal = true
    ) {

        if (!count($ids)) {
            return array();
        }

        $ids = array_map(CastHelper::toString(...), $ids);

        $db = RuntimeContextHelper::getDatabase();

        $selectors = '';
        $bottom = '';
        $names = array();
        $allElements = $this->getSortableElements();
        foreach ($allElements as $element) {
            // filtering the ids above, we have them already, but we need all the other fields,
            // so we can search for their values from the fontend
            if (!in_array($element['id'], $ids)) {
                $bottom .= "r." . $db->quoteName((string) $element['name']) . " As `col" . $element['id'] . "`,";
            }
            $names[(string) $element['id']] = $element['name'];
        }

        // we want the visible ids on top, so they will be shown as supposed, as the list view will filter out the hidden ones
        foreach ($ids as $id) {
            if (!isset($act_as_registration[$id])) {
                if (!isset($names[$id])) {
                    continue;
                }

                $selectors .= "r." . $db->quoteName((string) $names[$id]) . " As `col" . $id . "`,";
            } else {
                switch ($act_as_registration[$id]) {
                    case 'registration_name_field':
                        $selectors .= "joined_users.`name` As `col" . $id . "`,";
                        break;
                    case 'registration_email_field':
                        $selectors .= "joined_users.`email` As `col" . $id . "`,";
                        break;
                    case 'registration_username_field':
                        $selectors .= "joined_users.`username` As `col" . $id . "`,";
                        break;
                }
            }
        }

        $selectors = rtrim($selectors . $bottom, ',');

        ///////////////
        // preparing the search
        $strlen = 0;
        if (function_exists('mb_strlen')) {
            $strlen = mb_strlen($filter);
        } else {
            $strlen = strlen($filter);
        }

        $search = '';
        if ($strlen > 0 && $strlen <= 1000) {
            $length = count($searchable_elements);
            $search .= "( (colRecord = " . $db->quote($filter) . ") ";
            $search .= " Or ( ( r.created_by Like " . $db->quote('%' . $filter . '%') . " ) ) ";
            $search .= " Or ( ( r.modified_by Like " . $db->quote('%' . $filter . '%') . " ) ) ";
            if ($strlen > 1) {
                foreach ($searchable_elements as $searchable_element) {
                    // TODO: how to deal with terms in this?
                    if (empty($form->filter_exact_match)) {
                        $limited = explode('|', str_replace(' ', '|', $filter));
                        $limited_count = count($limited);
                        $limited_count = $limited_count > 10 ? 10 : $limited_count;
                        for ($x = 0; $x < $limited_count; $x++) {
                            $search .= " Or (Replace(`col" . CastHelper::toInt($searchable_element) . "`,' ','') Like  " . $db->quote('%' . str_replace(' ', '', $limited[$x]) . '%') . ") ";
                        }
                    } else {
                        $search .= " Or (Replace(`col" . CastHelper::toInt($searchable_element) . "`,' ','') Like " . $db->quote('%' . str_replace(' ', '', $filter) . '%') . ") ";
                    }
                }
            }
            $search .= ' ) ';
        }

        foreach ($force_filter as $filter_record_id => $terms) {

            if ($cnt = count($terms)) {

                if ($search) {
                    $search .= ' And ';
                }

                $search .= '( ';

                if (count($terms) == 3 && strtolower($terms[0]) == '@range') {

                    $ex = explode('to', $terms[2]);

                    switch (trim(strtolower($terms[1]))) {
                        case 'number':
                            if (count($ex) == 2) {
                                if (trim($ex[0])) {
                                    $search .= '(Convert(Trim(`col' . CastHelper::toInt($filter_record_id) . '`),  Decimal) >= ' . $db->quote(trim($ex[0])) . ' And Convert(Trim(`col' . CastHelper::toInt($filter_record_id) . '`), Decimal) <= ' . $db->quote(trim($ex[1])) . ')';
                                } else {
                                    $search .= '(Convert(Trim(`col' . CastHelper::toInt($filter_record_id) . '`), Decimal) <= ' . $db->quote(trim($ex[1])) . ')';
                                }
                            } else if (count($ex) > 0) {
                                $search .= '(Convert(Trim(`col' . CastHelper::toInt($filter_record_id) . '`),  Decimal) >= ' . $db->quote(trim($ex[0])) . ' )';

                            }
                            break;
                        case 'date':
                            if (count($ex) == 2) {

                                //if(trim($ex[0])){
                                //    $search .= '(Convert(Trim(`col'.CastHelper::toInt($filter_record_id).'`),  Datetime) >= ' . $db->quote(trim($ex[0])) . ' And Convert(Trim(`col'.CastHelper::toInt($filter_record_id).'`), Datetime) <= ' . $db->quote(trim($ex[1])) . ')'; 
                                //}else{
                                //    $search .= '(Convert(Trim(`col'.CastHelper::toInt($filter_record_id).'`), Datetime) <= ' . $db->quote(trim($ex[1])) . ')'; 
                                //}

                                if (trim($ex[0])) {
                                    if ($db->quote(trim($ex[1])) == "''") {
                                        $search .= '(Convert(Trim(`col' . CastHelper::toInt($filter_record_id) . '`), Datetime) >= ' . $db->quote(trim($ex[0])) . ')';
                                    } else {
                                        $search .= '(Convert(Trim(`col' . CastHelper::toInt($filter_record_id) . '`), Datetime) >= ' . $db->quote(trim($ex[0])) . ' And Convert(Trim(`col' . CastHelper::toInt($filter_record_id) . '`), Datetime) <= ' . $db->quote(trim($ex[1])) . ')';
                                    }
                                } else {
                                    $search .= '(Convert(Trim(`col' . CastHelper::toInt($filter_record_id) . '`), Datetime) <= ' . $db->quote(trim($ex[1])) . ')';
                                }
                            } else if (count($ex) > 0) {
                                $search .= '(Convert(Trim(`col' . CastHelper::toInt($filter_record_id) . '`),  Datetime) >= ' . $db->quote(trim($ex[0])) . ' )';

                            }
                            break;
                    }

                } else if (count($terms) == 2 && strtolower($terms[0]) == '@match') {

                    $ex = explode(';', $terms[1]);
                    $size = count($ex);
                    $i = 0;
                    foreach ($ex as $groupval) {
                        $search .= ' ( Trim(`col' . CastHelper::toInt($filter_record_id) . '`) Like ' . $db->quote('%' . trim($groupval) . '%') . ' ) ';
                        if ($i + 1 < $size) {
                            $search .= ' Or ';
                        }
                        $i++;
                    }

                } else {
                    $i = 0;
                    foreach ($terms as $term) {
                        $pattern = str_replace('*', '%', trim($term));
                        $search .= 'Trim(`col' . CastHelper::toInt($filter_record_id) . '`) Like ' . $db->quote($pattern);
                        if ($i + 1 < $cnt) {
                            $search .= ' Or ';
                        }
                        $i++;
                    }
                }

                $search .= ')';
            }
        }

        if ($search) {
            $search = ' Having (' . $search . ') ';
        }
        //////////////////

        /// CASTING FOR BEING ABLE TO SORT THE WAY DEDIRED
        $multiOrderClause = "";
        $multiOrderKeys = $order === "" ? [] : explode('|', $order);
        if (count($multiOrderKeys) > 1) {
            $multiOrderDirections = $order_Dir === "" ? [] : explode('|', strtolower(CastHelper::toString($order_Dir)));
            $multiOrderParts = [];
            foreach ($multiOrderKeys as $index => $multiOrderKey) {
                if (!isset($order_types[$multiOrderKey]) && !in_array($multiOrderKey, ['colRecord', 'colState', 'colPublished', 'colLanguage', 'colRating', 'colArticleId', 'colAuthor', 'colLastModification'], true)) {
                    $multiOrderParts = [];
                    break;
                }
                $directionValue = ($multiOrderDirections[$index] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
                $multiOrderParts[] = '`' . $multiOrderKey . '` ' . $directionValue;
            }
            if ($multiOrderParts !== [] && count($multiOrderParts) === count($multiOrderKeys)) {
                $multiOrderClause = implode(', ', $multiOrderParts);
                $order = '';
            }
        }
        // Check the requested keys before they are turned into SQL expressions below.
        $validOrderKeys = ['colRecord', 'colState', 'colPublished', 'colLanguage', 'colRating', 'colArticleId', 'colAuthor', 'colLastModification'];
        $isValidInitialOrder = static function ($value) use ($validOrderKeys): bool {
            return $value === -1
                || $value === '-1'
                || $value === 0
                || $value === '0'
                || (is_string($value) && preg_match('/^col\d+$/', $value))
                || in_array($value, $validOrderKeys, true);
        };
        if (!$isValidInitialOrder($init_order_by)) {
            $init_order_by = -1;
        }
        if (!$isValidInitialOrder($init_order_by2)) {
            $init_order_by2 = -1;
        }
        if (!$isValidInitialOrder($init_order_by3)) {
            $init_order_by3 = -1;
        }
        // 0 means "no initial order", like -1.
        $init_order_by = in_array($init_order_by, [0, '0'], true) ? -1 : $init_order_by;
        $init_order_by2 = in_array($init_order_by2, [0, '0'], true) ? -1 : $init_order_by2;
        $init_order_by3 = in_array($init_order_by3, [0, '0'], true) ? -1 : $init_order_by3;
        if ($order && !isset($order_types[$order]) && !in_array($order, $validOrderKeys, true)) {
            $order = '';
        }
        $orderIsRatingCount = $order === 'colRating' && $form !== null && $form->rating_slots == 1;
        if (isset($order_types[$order])) {
            switch ($order_types[$order]) {
                case 'CHAR':
                    $order = " Cast(`" . $order . "` As Char) ";
                    break;
                case 'DATETIME':
                    $order = " Cast(`" . $order . "` As Datetime) ";
                    break;
                case 'DATE':
                    $order = " Cast(`" . $order . "` As Date) ";
                    break;
                case 'TIME':
                    $order = " Cast(`" . $order . "` As Time) ";
                    break;
                case 'UNSIGNED':
                    $order = " Cast(`" . $order . "` As Unsigned) ";
                    break;
                case 'DECIMAL':
                    $order = " Cast(`" . $order . "` As Decimal(64,5)) ";
                    break;
                default:
                    $order = " `" . $order . "` ";
            }
        } else if ($order) {
            $order = " `" . $order . "` ";
        }

        if (isset($order_types[$init_order_by]) && $init_order_by != -1) {
            switch ($order_types[$init_order_by]) {
                case 'CHAR':
                    $init_order_by = " Cast(`" . $init_order_by . "` As Char) ";
                    break;
                case 'DATETIME':
                    $init_order_by = " Cast(`" . $init_order_by . "` As Datetime) ";
                    break;
                case 'DATE':
                    $init_order_by = " Cast(`" . $init_order_by . "` As Date) ";
                    break;
                case 'TIME':
                    $init_order_by = " Cast(`" . $init_order_by . "` As Time) ";
                    break;
                case 'UNSIGNED':
                    $init_order_by = " Cast(`" . $init_order_by . "` As Unsigned) ";
                    break;
                case 'DECIMAL':
                    $init_order_by = " Cast(`" . $init_order_by . "` As Decimal(64,5)) ";
                    break;
                default:
                    $init_order_by = " `" . $init_order_by . "` ";
            }
        } else if ($init_order_by != -1) {
            $init_order_by = " `" . $init_order_by . "` ";
        }

        if ($init_order_by2 != -1) {
            $init_order_by2 = " `" . $init_order_by2 . "` ";
        }

        if ($init_order_by3 != -1) {
            $init_order_by3 = " `" . $init_order_by3 . "` ";
        }

        // SORT CASTING END

        $createdByExpr = $this->buildSourceColumnSelect('created_by', "''");
        $modifiedByExpr = $this->buildSourceColumnSelect('modified_by', "''");
        $createdExpr = $this->buildSourceColumnSelect('created', 'NULL');
        $modifiedExpr = $this->buildSourceColumnSelect('modified', 'NULL');
        $recordReference = $this->getRecordReferenceExpression();

        $selectClause = "
            joined_records.published As colPublished,
            joined_records.lang_code As colLanguage,
            joined_records.rating_sum / joined_records.rating_count As colRating,
            joined_records.rating_count As colRatingCount,
            joined_records.rating_sum As colRatingSum,
            joined_records.rand_date As colRand,
            r.id As colRecord,
            " . ($selectors ? $selectors . ',' : '') . "
            joined_articles.article_id As colArticleId,
            list_states.title As colState,
            " . $createdByExpr . " As colAuthor,
            " . $modifiedByExpr . " As colModifiedBy,
            COALESCE(
                NULLIF(" . $modifiedExpr . ", '0000-00-00 00:00:00'),
                NULLIF(joined_records.last_update, '0000-00-00 00:00:00'),
                NULLIF(" . $createdExpr . ", '0000-00-00 00:00:00')
            ) As colLastModification
        ";

        $fromClause = "
            From
                (
                    " . $db->quoteName($this->bytable . $this->property('name')) . " As r,
                    #__contentbuilderng_records As joined_records
                )
                Left Join (
                    #__contentbuilderng_articles As joined_articles,
                    #__contentbuilderng_forms As forms,
                    #__content As content
                ) On (
                    joined_articles.`type` = 'com_contentbuilderng' And
                    joined_articles.reference_id = " . $this->property('id') . " And
                    joined_records.reference_id = joined_articles.reference_id And
                    joined_records.record_id = joined_articles.record_id And
                    joined_records.`type` = joined_articles.`type` And
                    joined_articles.form_id = forms.id And
                    joined_articles.article_id = content.id And
                    (content.state = 1 Or content.state = 0)
                )
                " . (count($act_as_registration) ? '
                Left Join (
                    #__users As joined_users
                ) On (
                    r.user_id = joined_users.id
                )' : '') . "
                Left Join #__contentbuilderng_list_records As list On (
                    list.form_id = " . (int) $this->property('id') . " And
                    list.record_id = r.id
                )
                Left Join #__contentbuilderng_list_states As list_states On (
                    list_states.id = list.state_id
                )
            Where
                " . (CastHelper::toInt($published) == 0 ? "(joined_records.published Is Null Or joined_records.published = 0) And" : "") . "
                " . (CastHelper::toInt($published) == 1 ? "joined_records.published = 1 And" : "") . "
                " . ($record_id ? ' r.id = ' . $db->quote(CastHelper::toString($record_id)) . ' And ' : '') . "
                " . ($article_category_filter > -1 ? ' content.catid = ' . CastHelper::toInt($article_category_filter) . ' And ' : '') . "
                joined_records.reference_id = " . $recordReference . " And
                joined_records.record_id = r.id And
                joined_records.`type` = 'com_contentbuilderng'
                " . (!$show_all_languages ? " And ( joined_records.sef = " . $db->quote(RuntimeContextHelper::getApplication()->getInput()->getCmd('lang', '')) . " Or joined_records.sef = '' Or joined_records.sef is Null ) " : '') . "
                " . ($show_all_languages ? " And ( joined_records.id is Null Or joined_records.id Is Not Null ) " : '') . "
                " . ($lang_code !== null ? " And joined_records.lang_code = " . $db->quote($lang_code) : '') . "
                " . (CastHelper::toInt($own_only) > -1 ? ' And r.user_id=' . CastHelper::toInt($own_only) . ' ' : '') . "
                " . (CastHelper::toInt($state) > 0 ? " And list.state_id = " . CastHelper::toInt($state) : "") . "
                " . ($published_only ? " And joined_records.published = 1 " : '') . "
            Group By r.id $search
        ";

        $initialOrder1 = $init_order_by == -1 || $init_order_by == 0 ? 'colRecord' : $init_order_by;
        $initialOrder2 = $init_order_by2 == -1 || $init_order_by2 == 0 ? 'colRecord' : $init_order_by2;
        $initialOrder3 = $init_order_by3 == -1 || $init_order_by3 == 0 ? 'colRecord' : $init_order_by3;
        $orderDirection = $order_Dir ? (strtolower($order_Dir) == 'asc' ? 'asc' : 'desc') : 'asc';
        $initialOrderDirection1 = strtolower((string) ($form->initial_order_dir ?? $orderDirection)) === 'asc' ? 'asc' : 'desc';
        $initialOrderDirection2 = strtolower((string) ($form->initial_order_dir2 ?? $initialOrderDirection1)) === 'asc' ? 'asc' : 'desc';
        $initialOrderDirection3 = strtolower((string) ($form->initial_order_dir3 ?? $initialOrderDirection1)) === 'asc' ? 'asc' : 'desc';

        $orderClause = $multiOrderClause !== ""
            ? " Order By " . $multiOrderClause
            : ($order
                ? " Order By " . ($orderIsRatingCount ? 'colRatingCount' : $order) . " " . $orderDirection
                : " Order By " . $initialOrder1 . " " . $initialOrderDirection1 . ", " . $initialOrder2 . " " . $initialOrderDirection2 . ", " . $initialOrder3 . " " . $initialOrderDirection3);

        $db->setQuery("
            Select
                $selectClause
            $fromClause
            $orderClause
        ", $limitstart, $limit);

        $return = $db->loadObjectList();

        foreach ((array) $return as $record) {
            foreach ((array) $this->elements as $element) {
                $column = 'col' . CastHelper::toInt($element['id'] ?? 0);

                if ($column !== 'col0' && property_exists($record, $column)) {
                    $record->$column = self::decodeStoredDisplayValue($record->$column);
                }
            }
        }
        if ($calculateTotal) {
            $db->setQuery("
                Select Count(*) From (
                    Select
                        $selectClause
                    $fromClause
                ) As counted_records
            ");
            $this->total = (int) $db->loadResult();
        }
        return $return;
    }

    private function getRecordReferenceExpression(): string
    {
        return (int) $this->property('bytable') > 0
            ? (string) (int) $this->property('id')
            : 'r.storage_id';
    }

    /**
     * @param mixed $filter
     * @param array<mixed> $ids
     * @param mixed $searchable_elements
     * @return int
     */
    public function getListRecordsTotal(array $ids, $filter = '', $searchable_elements = array())
    {
        if (!count($ids)) {
            return 0;
        }
        return $this->total;
    }

    /** @return array<string> */
    public function getElements()
    {
        $elements = array();
        if ($this->elements) {
            foreach ($this->elements as $element) {
                $elements[(string) $element['id']] = $element['title'] . ' (' . $element['name'] . ')';
            }
        }
        return $elements;
    }

    /** @return array<int|string, string> */
    public function getElementNames()
    {
        $elements = array();
        if ($this->elements) {
            foreach ($this->elements as $element) {
                $elements[(string) $element['id']] = (string) $element['name'];
            }
        }
        return $elements;
    }

    /** @return array<int|string, string> */
    public function getElementLabels()
    {
        $elements = array();
        if ($this->elements) {
            foreach ($this->elements as $element) {
                $elements[(string) $element['id']] = (string) $element['title'];
            }
        }
        return $elements;
    }

    /**
     * Exposes native editable controls derived from the Storage SQL types.
     * TemplateRenderService uses this mapping even when an already-provisioned
     * direct-storage form still has the generic "text" element type.
     *
     * @return array<int|string,string>
     */
    public function getEditableElementTypes(): array
    {
        $types = [];

        foreach ((array) $this->elements as $element) {
            if (!empty($element['is_group'])) {
                continue;
            }

            $types[CastHelper::toString($element['id'])] = StorageColumnTypeHelper::editableElementType(isset($element['sql_type']) ? (string) $element['sql_type'] : null);
        }

        return $types;
    }

    /**
     * @return array<int|string,int>
     */
    public function getVarcharElementSizes(): array
    {
        $sizes = [];

        foreach ((array) $this->elements as $element) {
            if (
                empty($element['is_group'])
                && StorageColumnTypeHelper::normalize(isset($element['sql_type']) ? (string) $element['sql_type'] : null) === 'varchar'
            ) {
                $sizes[CastHelper::toString($element['id'])] = StorageColumnTypeHelper::normalizeSize(
                    'varchar',
                    $element['field_size'] ?? null
                ) ?? 255;
            }
        }

        return $sizes;
    }

    public function shouldSynchronizeEditableElementTypes(): bool
    {
        return true;
    }

    /**
     * @return array<int|string>
     */
    public function getRequiredElementIds(): array
    {
        $ids = [];

        foreach ((array) $this->elements as $element) {
            if (
                !empty($element['required'])
                && !StorageSystemFieldHelper::isSystemFieldName(CastHelper::toString($element['name'] ?? ''))
            ) {
                $ids[] = CastHelper::toString($element['id']);
            }
        }

        return $ids;
    }

    /**
     * @return array<int|string>
     */
    public function getIntegerElementIds(): array
    {
        $ids = [];

        foreach ((array) $this->elements as $element) {
            if (
                empty($element['is_group'])
                && StorageColumnTypeHelper::normalize(isset($element['sql_type']) ? (string) $element['sql_type'] : null) === 'int'
            ) {
                $ids[] = CastHelper::toString($element['id']);
            }
        }

        return $ids;
    }

    /**
     * @return array<int|string>
     */
    public function getDecimalElementIds(): array
    {
        $ids = [];

        foreach ((array) $this->elements as $element) {
            if (
                empty($element['is_group'])
                && StorageColumnTypeHelper::normalize(isset($element['sql_type']) ? (string) $element['sql_type'] : null) === 'decimal'
            ) {
                $ids[] = CastHelper::toString($element['id']);
            }
        }

        return $ids;
    }

    /**
     * @return array<int|string>
     */
    public function getBooleanElementIds(): array
    {
        $ids = [];

        foreach ((array) $this->elements as $element) {
            if (
                empty($element['is_group'])
                && StorageColumnTypeHelper::normalize(isset($element['sql_type']) ? (string) $element['sql_type'] : null) === 'boolean'
            ) {
                $ids[] = CastHelper::toString($element['id']);
            }
        }

        return $ids;
    }

    /**
     * @return array<int|string,string>
     */
    public function getTemporalElementTypes(): array
    {
        $types = [];

        foreach ((array) $this->elements as $element) {
            if (!empty($element['is_group'])) {
                continue;
            }

            $sqlType = StorageColumnTypeHelper::normalize(isset($element['sql_type']) ? (string) $element['sql_type'] : null);
            if (in_array($sqlType, ['date', 'datetime'], true)) {
                $types[CastHelper::toString($element['id'])] = $sqlType;
            }
        }

        return $types;
    }

    /** @return string|null */
    public function getPageTitle()
    {
        return $this->property('title');
    }

    /** @return array<string> */
    public static function getFormsList()
    {
        $list = array();
        $db = RuntimeContextHelper::getDatabase();
        // In administrator context, allow selecting unpublished storages too.
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'title', 'name']))
            ->from($db->quoteName('#__contentbuilderng_storages'))
            ->order($db->quoteName('ordering'));
        $db->setQuery($query);
        $rows = $db->loadAssocList();
        foreach ($rows as $row) {
            $list[(string) $row['id']] = $row['title'] . ' (' . $row['name'] . ')';
        }
        return $list;
    }

    /**
     *
     * NEW AS OF Content Builder
     * 
     * @param mixed $element_id
     * @return bool
     */

    public function isGroup($element_id)
    {
        $db = RuntimeContextHelper::getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName('is_group'))
            ->from($db->quoteName('#__contentbuilderng_storage_fields'))
            ->where($db->quoteName('id') . ' = ' . CastHelper::toInt($element_id));
        $db->setQuery($query);
        $result = $db->loadResult();

        if ($result) {
            return true;
        }

        return false;
    }

    /**
     * @param mixed $element_id
     * @return array<string, string>
     */
    public function getGroupDefinition($element_id)
    {
        $return = array();
        $db = RuntimeContextHelper::getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName('group_definition'))
            ->from($db->quoteName('#__contentbuilderng_storage_fields'))
            ->where($db->quoteName('id') . ' = ' . CastHelper::toInt($element_id));
        $db->setQuery($query);
        $result = $db->loadResult();
        if ($result) {

            $result = self::execPHP($result);

            $lines = explode("\n", str_replace("\r", '', $result));
            foreach ($lines as $line) {
                $line = trim((string) $line);
                if ($line === '') {
                    continue;
                }

                $cols = explode(";", $line, 2);
                if (count($cols) == 2) {
                    $label = trim((string) $cols[0]);
                    $value = trim((string) $cols[1]);
                    if ($value === '') {
                        continue;
                    }
                    $return[$value] = $label;
                }
            }
            return $return;
        }
        return array();
    }

    /** @param mixed $result */
    public static function execPhp($result): string
    {
        return PhpTemplateHelper::evaluate(CastHelper::toString($result));
    }

    /**
     * @param mixed $fullname
     * @param mixed $record_id
     * @param mixed $user_id
     * @param mixed $username
     * @return void
     */
    public function saveRecordUserData($record_id, $user_id, $fullname, $username)
    {
        if (CastHelper::toInt($user_id) <= 0) {
            return;
        }
        $db = RuntimeContextHelper::getDatabase();
        $query = $db->getQuery(true)
            ->update($db->quoteName($this->bytable . $this->property('name')))
            ->set($db->quoteName('user_id') . ' = ' . CastHelper::toInt($user_id))
            ->set($db->quoteName('created_by') . ' = ' . $db->quote(CastHelper::toString($fullname)))
            ->where($db->quoteName('id') . ' = ' . $db->quote(CastHelper::toString($record_id)));
        $db->setQuery($query);
        $db->execute();
    }

    /**
     * @param mixed $record_id
     * @return void
     */
    public function clearDirtyRecordUserData($record_id)
    {
        $db = RuntimeContextHelper::getDatabase();
        $query = $db->getQuery(true)
            ->delete($db->quoteName($this->bytable . $this->property('name')))
            ->where($db->quoteName('user_id') . ' = 0')
            ->where($db->quoteName('id') . ' = ' . $db->quote(CastHelper::toString($record_id)));
        $db->setQuery($query);
        $db->execute();
    }

    /**
     * @param array<mixed> $cleaned_values
     * @param mixed $record_id
     * @return int|string
     */
    public function saveRecord($record_id, array $cleaned_values)
    {
        $record_id = CastHelper::toInt($record_id);
        $db = RuntimeContextHelper::getDatabase();
        $insert_id = 0;
        $identity = RuntimeContextHelper::getApplication()->getIdentity();
        $user_id = (int) ($identity->id ?? 0);
        $username = trim((string) ($identity->username ?? ''));
        $user_full_name = trim((string) ($identity->name ?? ''));
        $names = array();
        $sqlTypeById = array();

        foreach ($this->elements as $element) {
            if (isset($cleaned_values[(string) $element['id']])) {
                $names[(string) $element['id']] = array('name' => $element['name'], 'value' => '');
                $sqlTypeById[(string) $element['id']] = StorageColumnTypeHelper::normalize(isset($element['sql_type']) ? (string) $element['sql_type'] : null);
            }
        }

        $input = RuntimeContextHelper::getApplication()->getInput();
        if (\CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active()) {
            $previewActorId = (int) $input->getInt('cb_preview_actor_id', 0);
            $previewActorName = trim((string) $input->getString('cb_preview_actor_name', ''));
            if ($previewActorId > 0) {
                $user_id = $previewActorId;
            }
            if ($previewActorName !== '') {
                $user_full_name = $previewActorName;
                if ($username === '') {
                    $username = $previewActorName;
                }
            }
        }

        if ($user_full_name === '') {
            $user_full_name = $username;
        }
        if ($user_full_name === '') {
            $user_full_name = 'guest';
        }
        if ($username === '') {
            $username = $user_full_name;
        }

        $date = (new Date());
        $now = $date->toSql();
        foreach ($cleaned_values as $id => $value) {
            $options = null;

            $outVal = '';

            $isGroup = $this->isGroup($id);

            if (!$isGroup) {

                if (is_array($value)) {
                    $value = implode(', ', array_map(CastHelper::toString(...), $value));
                }

                $outVal = CastHelper::toString($value);

            } else {

                $elemQuery = $db->getQuery(true)
                    ->select($db->quoteName('e') . '.*')
                    ->from($db->quoteName('#__contentbuilderng_elements', 'e'))
                    ->join('INNER', $db->quoteName('#__contentbuilderng_forms', 'f') . ' ON ' . $db->quoteName('e.form_id') . ' = ' . $db->quoteName('f.id'))
                    ->where($db->quoteName('e.reference_id') . ' = ' . $db->quote($id))
                    ->where($db->quoteName('f.reference_id') . ' = ' . $db->quote($this->form_id))
                    ->order($db->quoteName('e.ordering'));
                $db->setQuery($elemQuery);
                $element = $db->loadAssoc();

                //$options = null;

                if (isset($element['options'])) {
                    $options = PackedDataHelper::decodePackedData($element['options'], new \stdClass());
                    if (is_array($options)) {
                        $options = (object) $options;
                    }
                    if (!$options instanceof \stdClass) {
                        $options = new \stdClass();
                    }
                }

                $options ??= new \stdClass();

                if (!isset($options->seperator)) {

                    $options->seperator = ', ';
                }

                if (!is_array($value)) {
                    $ex = explode($options->seperator, CastHelper::toString($value));
                    $value = array();
                    foreach ($ex as $content) {
                        $value[] = trim($content);
                    }
                }
                $value = array_values(array_filter(array_map(static fn($v) => trim(CastHelper::toString($v)), (array) $value), static fn($v) => $v !== '' && $v !== 'cbGroupMark'));

                $groupdef = $this->getGroupDefinition($id);

                foreach ($groupdef as $groupval => $grouplabel) {
                    $groupval = trim((string) $groupval);
                    if ($groupval !== '' && in_array($groupval, $value, true)) {
                        $outVal .= $groupval . $options->seperator;
                    }
                }
            }

            if (!isset($options->seperator)) {
                $outVal = rtrim($outVal);
                $names[$id]['value'] = rtrim($outVal);
            } else {
                $outVal = rtrim($outVal);
                $names[$id]['value'] = rtrim($outVal, $options->seperator);
            }
            //$outVal = rtrim($outVal);

            //$names[$id]['value'] = rtrim($outVal,$options->seperator);
        }

        if (!$record_id) {

            $tableName = (string) ($this->bytable . $this->property('name'));
            $userIdValue = (string) $user_id;
            $userFullNameValue = (string) $user_full_name;
            $nowValue = (string) $now;

            $columns = ['created', 'user_id', 'created_by'];
            $placeholders = [':created', ':userId', ':createdBy'];
            $query = $db->getQuery(true)
                ->insert($db->quoteName($tableName))
                ->bind(':created', $nowValue)
                ->bind(':userId', $userIdValue)
                ->bind(':createdBy', $userFullNameValue);

            $bindValues = [];
            $i = 0;
            foreach ($names as $id => $keys) {
                $columns[] = CastHelper::toString($keys['name'] ?? '');
                $placeholders[] = ':fieldValue' . $i;
                $fieldValue = (string) $keys['value'];
                $isEmptyTypedValue = $fieldValue === ''
                    && in_array($sqlTypeById[$id] ?? '', ['date', 'datetime', 'int', 'decimal', 'boolean'], true);
                $bindValues[$i] = $isEmptyTypedValue ? null : $fieldValue;
                $query->bind(':fieldValue' . $i, $bindValues[$i], $isEmptyTypedValue ? ParameterType::NULL : ParameterType::STRING);
                $i++;
            }

            $query->columns($db->quoteName($columns))
                ->values(implode(', ', $placeholders));
            $db->setQuery($query);
            $db->execute();
            $record_id = CastHelper::toInt($db->insertid());

        } else {

            $tableName = (string) ($this->bytable . $this->property('name'));
            $userIdValue = (string) $user_id;
            $userFullNameValue = (string) $user_full_name;
            $nowValue = (string) $now;
            $recordIdValue = (int) $record_id;

            $query = $db->getQuery(true)
                ->update($db->quoteName($tableName))
                ->set($db->quoteName('modified') . ' = :modified')
                ->set($db->quoteName('modified_user_id') . ' = :userId')
                ->set($db->quoteName('modified_by') . ' = :modifiedBy')
                ->where($db->quoteName('id') . ' = :recordId')
                ->bind(':modified', $nowValue)
                ->bind(':userId', $userIdValue)
                ->bind(':modifiedBy', $userFullNameValue)
                ->bind(':recordId', $recordIdValue, ParameterType::INTEGER);

            $bindValues = [];
            $i = 0;
            foreach ($names as $id => $keys) {
                $fieldValue = (string) $keys['value'];
                $isEmptyTypedValue = $fieldValue === ''
                    && in_array($sqlTypeById[$id] ?? '', ['date', 'datetime', 'int', 'decimal', 'boolean'], true);
                $bindValues[$i] = $isEmptyTypedValue ? null : $fieldValue;
                $query->set($db->quoteName(CastHelper::toString($keys['name'] ?? '')) . ' = :fieldValue' . $i);
                $query->bind(':fieldValue' . $i, $bindValues[$i], $isEmptyTypedValue ? ParameterType::NULL : ParameterType::STRING);
                $i++;
            }

            $db->setQuery($query);
            $db->execute();
        }

        return $record_id;
    }

    /**
     * @param int|null $restrictToUserId When set, only rows owned by that user
     *                                   are deleted (owner-scoped permission).
     * @param mixed $form_id
     * @param mixed $items
     * @return bool
     */
    function delete($items, $form_id, ?int $restrictToUserId = null)
    {
        $db = RuntimeContextHelper::getDatabase();
        $items = is_array($items) ? array_values(array_map(CastHelper::toInt(...), $items)) : [];
        if (!$this->properties instanceof \stdClass || trim($this->property('name')) === '') {
            throw new \RuntimeException('Storage source is not available for delete action.');
        }
        $tableName = trim((string) ($this->bytable . $this->property('name')));
        if ($tableName === '') {
            throw new \RuntimeException('Storage table name is empty for delete action.');
        }

        // An owner-scoped permission cannot be enforced for a source without
        // an ownership column. Refuse the operation before upload cleanup or
        // any metadata cleanup in the caller can take place.
        if ($restrictToUserId !== null && !$this->hasSourceColumn('user_id')) {
            return false;
        }

        // Defence in depth: when the caller only holds an owner-scoped delete
        // right, narrow the id list to rows the user actually owns before any
        // file cleanup or row deletion touches them.
        if ($restrictToUserId !== null && count($items) && $this->hasSourceColumn('user_id')) {
            $ownedQuery = $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName($tableName))
                ->where($db->quoteName('id') . ' IN (' . implode(',', $items) . ')')
                ->where($db->quoteName('user_id') . ' = ' . (int) $restrictToUserId);
            $db->setQuery($ownedQuery);
            $items = array_map(CastHelper::toInt(...), (array) $db->loadColumn());
        }

        if (count($items)) {
            $refsQuery = $db->getQuery(true)
                ->select($db->quoteName('reference_id'))
                ->from($db->quoteName('#__contentbuilderng_elements'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('upload'))
                ->where($db->quoteName('form_id') . ' = ' . CastHelper::toInt($form_id));
            $db->setQuery($refsQuery);
            $refs = $db->loadColumn();

            if (count($refs)) {
                $namesQuery = $db->getQuery(true)
                    ->select($db->quoteName('name'))
                    ->from($db->quoteName('#__contentbuilderng_storage_fields'))
                    ->where($db->quoteName('id') . ' IN (' . implode(',', array_map('intval', $refs)) . ')');
                $db->setQuery($namesQuery);
                $names = $db->loadColumn();

                if (count($names)) {
                    $quotedNames = array_map(
                        static fn(string $name): string => $db->quoteName($name),
                        array_map('strval', $names)
                    );
                    if ($quotedNames !== []) {
                        $query = $db->getQuery(true)
                            ->select($quotedNames)
                            ->from($db->quoteName($tableName))
                            ->where($db->quoteName('id') . ' IN (' . implode(',', $items) . ')');
                        $db->setQuery($query);
                        $upload_fields = $db->loadAssocList();
                        $length = count($upload_fields);
                        for ($i = 0; $i < $length; $i++) {
                            foreach ($upload_fields[$i] as $_value) {
                                $_value = (string) $_value;
                                if (strpos(strtolower($_value), '{cbsite}') === 0) {
                                    $_value = str_replace(array('{cbsite}', '{CBSite}'), array(JPATH_SITE, JPATH_SITE), $_value);
                                }
                                if (file_exists($_value)) {
                                    File::delete($_value);
                                }
                            }
                        }
                    }
                }
            }
            $deleteQuery = $db->getQuery(true)
                ->delete($db->quoteName($tableName))
                ->where($db->quoteName('id') . ' IN (' . implode(',', $items) . ')');

            if ($restrictToUserId !== null && $this->hasSourceColumn('user_id')) {
                $deleteQuery->where($db->quoteName('user_id') . ' = ' . (int) $restrictToUserId);
            }

            $db->setQuery($deleteQuery);
            $db->execute();
        }
        return true;
    }

    /**
     * @param mixed $record_id
     * @param mixed $user_id
     * @return bool
     */
    function isOwner($user_id, $record_id)
    {
        if (CastHelper::toInt($user_id) <= 0 || !$this->hasSourceColumn('user_id')) {
            return false;
        }

        $db = RuntimeContextHelper::getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName($this->bytable . $this->property('name')))
            ->where($db->quoteName('id') . ' = ' . CastHelper::toInt($record_id))
            ->where($db->quoteName('user_id') . ' = ' . CastHelper::toInt($user_id));
        $db->setQuery($query);
        return $db->loadResult() !== null ? true : false;
    }

    /** @return array<mixed> */
    private function getSourceColumns(): array
    {
        if ($this->sourceColumns !== null) {
            return $this->sourceColumns;
        }

        $tableName = trim((string) ($this->bytable . $this->property('name')));
        if ($tableName === '') {
            $this->sourceColumns = [];
            return $this->sourceColumns;
        }

        try {
            $columns = RuntimeContextHelper::getDatabase()->getTableColumns($tableName, false);
        } catch (\Throwable $e) {
            $columns = [];
        }

        $normalized = [];
        foreach ((array) $columns as $columnName => $_definition) {
            $normalized[strtolower((string) $columnName)] = true;
        }

        $this->sourceColumns = $normalized;

        return $this->sourceColumns;
    }

    private function hasSourceColumn(string $columnName): bool
    {
        return isset($this->getSourceColumns()[strtolower($columnName)]);
    }

    private function buildSourceColumnSelect(string $columnName, string $fallbackSql): string
    {
        if ($this->hasSourceColumn($columnName)) {
            return 'r.' . $columnName;
        }

        return $fallbackSql;
    }
}
