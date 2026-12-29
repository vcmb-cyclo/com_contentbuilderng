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
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\File;
use Joomla\CMS\Environment\Browser;
use CB\Component\Contentbuilderng\Administrator\Helper\PhpTemplateHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;

class contentbuilderng_com_breezingformsng
{
    private const SYSTEM_FIELD_RECORD_ID = -1001;
    private const SYSTEM_FIELD_VIEWED = -1002;
    private const SYSTEM_FIELD_EXPORTED = -1003;
    private const SYSTEM_FIELD_ARCHIVED = -1004;
    private const SYSTEM_FIELD_DOUBLE_OPT_IN = -1005;
    private const SYSTEM_FIELD_CREATED = -1006;
    private const SYSTEM_FIELD_CREATED_BY = -1007;
    private const SYSTEM_FIELD_MODIFIED_USER_ID = -1008;
    private const SYSTEM_FIELD_MODIFIED = -1009;
    private const SYSTEM_FIELD_MODIFIED_BY = -1010;
    private const SYSTEM_FIELD_PAYMENT_TRANSACTION_ID = -1011;
    private const SYSTEM_FIELD_PAYMENT_TRANSACTION_DATE = -1012;
    private const SYSTEM_FIELD_PAYMENT_TEST_ACCOUNT = -1013;
    private const SYSTEM_FIELD_PAYMENT_DOWNLOAD_TRIES = -1014;
    private const SYSTEM_FIELD_BROWSER = -1015;
    private const SYSTEM_FIELD_SUBMITTED = -1016;
    private const SYSTEM_FIELD_OPSYS = -1017;
    private const SYSTEM_FIELD_USER_ID = -1018;
    private const SYSTEM_FIELD_USERNAME = -1019;
    private const SYSTEM_FIELD_USER_FULL_NAME = -1020;
    private const SYSTEM_FIELD_FORM_ID = -1021;
    private const SYSTEM_FIELD_FORM_TITLE = -1022;
    private const SYSTEM_FIELD_FORM_NAME = -1023;

    /** @var \stdClass|null */
    public $properties = null;
    /** @var list<array<string, float|int|string|null>> */
    public $elements = [];
    /** @var int */
    private $total = 0;
    /** @var array<string, bool>|null */
    private ?array $recordColumns = null;
    /** @var list<array<string, float|int|string|null>>|null */
    private ?array $sortableElements = null;
    /** @var bool */
    public $exists = false;

    /** @return array<int, array<string, string>> */
    public static function getSystemFieldDefinitions(): array
    {
        return [
            self::SYSTEM_FIELD_RECORD_ID => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_RECORD_ID'),
                'name'        => 'bf_record_id',
                'type'        => 'UNSIGNED',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_RECORD_ID_DESC'),
            ],
            self::SYSTEM_FIELD_VIEWED => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_VIEWED'),
                'name'        => 'bf_viewed',
                'type'        => 'UNSIGNED',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_VIEWED_DESC'),
            ],
            self::SYSTEM_FIELD_EXPORTED => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_EXPORTED'),
                'name'        => 'bf_exported',
                'type'        => 'UNSIGNED',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_EXPORTED_DESC'),
            ],
            self::SYSTEM_FIELD_ARCHIVED => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_ARCHIVED'),
                'name'        => 'bf_archived',
                'type'        => 'UNSIGNED',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_ARCHIVED_DESC'),
            ],
            self::SYSTEM_FIELD_DOUBLE_OPT_IN => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_DOUBLE_OPT_IN'),
                'name'        => 'bf_double_opt_in',
                'type'        => 'UNSIGNED',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_DOUBLE_OPT_IN_DESC'),
            ],
            self::SYSTEM_FIELD_BROWSER => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_BROWSER'),
                'name'        => 'bf_browser',
                'type'        => 'CHAR',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_BROWSER_DESC'),
            ],
            self::SYSTEM_FIELD_SUBMITTED => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_SUBMITTED'),
                'name'        => 'bf_submitted',
                'type'        => 'DATETIME',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_SUBMITTED_DESC'),
            ],
            self::SYSTEM_FIELD_OPSYS => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_OPSYS'),
                'name'        => 'bf_opsys',
                'type'        => 'CHAR',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_OPSYS_DESC'),
            ],
            self::SYSTEM_FIELD_USER_ID => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_USER_ID'),
                'name'        => 'bf_user_id',
                'type'        => 'UNSIGNED',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_USER_ID_DESC'),
            ],
            self::SYSTEM_FIELD_USERNAME => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_USERNAME'),
                'name'        => 'bf_username',
                'type'        => 'CHAR',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_USERNAME_DESC'),
            ],
            self::SYSTEM_FIELD_USER_FULL_NAME => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_USER_FULL_NAME'),
                'name'        => 'bf_user_full_name',
                'type'        => 'CHAR',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_USER_FULL_NAME_DESC'),
            ],
            self::SYSTEM_FIELD_CREATED => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_CREATED'),
                'name'        => 'bf_created',
                'type'        => 'DATETIME',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_CREATED_DESC'),
            ],
            self::SYSTEM_FIELD_CREATED_BY => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_CREATED_BY'),
                'name'        => 'bf_created_by',
                'type'        => 'CHAR',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_CREATED_BY_DESC'),
            ],
            self::SYSTEM_FIELD_MODIFIED_USER_ID => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_MODIFIED_USER_ID'),
                'name'        => 'bf_modified_user_id',
                'type'        => 'UNSIGNED',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_MODIFIED_USER_ID_DESC'),
            ],
            self::SYSTEM_FIELD_MODIFIED => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_MODIFIED'),
                'name'        => 'bf_modified',
                'type'        => 'DATETIME',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_MODIFIED_DESC'),
            ],
            self::SYSTEM_FIELD_MODIFIED_BY => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_MODIFIED_BY'),
                'name'        => 'bf_modified_by',
                'type'        => 'CHAR',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_MODIFIED_BY_DESC'),
            ],
            self::SYSTEM_FIELD_PAYMENT_TRANSACTION_ID => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_PAYMENT_TRANSACTION_ID'),
                'name'        => 'bf_payment_transaction_id',
                'type'        => 'CHAR',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_PAYMENT_TRANSACTION_ID_DESC'),
            ],
            self::SYSTEM_FIELD_PAYMENT_TRANSACTION_DATE => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_PAYMENT_TRANSACTION_DATE'),
                'name'        => 'bf_payment_transaction_date',
                'type'        => 'DATETIME',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_PAYMENT_TRANSACTION_DATE_DESC'),
            ],
            self::SYSTEM_FIELD_PAYMENT_TEST_ACCOUNT => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_PAYMENT_TEST_ACCOUNT'),
                'name'        => 'bf_payment_test_account',
                'type'        => 'UNSIGNED',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_PAYMENT_TEST_ACCOUNT_DESC'),
            ],
            self::SYSTEM_FIELD_PAYMENT_DOWNLOAD_TRIES => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_PAYMENT_DOWNLOAD_TRIES'),
                'name'        => 'bf_payment_download_tries',
                'type'        => 'UNSIGNED',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_PAYMENT_DOWNLOAD_TRIES_DESC'),
            ],
            self::SYSTEM_FIELD_FORM_ID => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_FORM_ID'),
                'name'        => 'bf_form_id',
                'type'        => 'UNSIGNED',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_FORM_ID_DESC'),
            ],
            self::SYSTEM_FIELD_FORM_TITLE => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_FORM_TITLE'),
                'name'        => 'bf_form_title',
                'type'        => 'CHAR',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_FORM_TITLE_DESC'),
            ],
            self::SYSTEM_FIELD_FORM_NAME => [
                'label'       => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_FORM_NAME'),
                'name'        => 'bf_form_name',
                'type'        => 'CHAR',
                'description' => Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_FORM_NAME_DESC'),
            ],
        ];
    }

    /** @return array<string> */
    public static function getSystemFieldLabels(): array
    {
        $labels = [];

        foreach (self::getSystemFieldDefinitions() as $referenceId => $definition) {
            $labels[(string) $referenceId] = (string) $definition['label'];
        }

        return $labels;
    }

    /** @param mixed $referenceId */
    public static function isSystemFieldReferenceId($referenceId): bool
    {
        return isset(self::getSystemFieldDefinitions()[CastHelper::toInt($referenceId)]);
    }

    /** @param list<string> $columnNames */
    private function getFirstRecordColumnSelect(array $columnNames, string $fallbackSql): string
    {
        foreach ($columnNames as $columnName) {
            if ($this->hasRecordColumn($columnName)) {
                return 'r.' . $columnName;
            }
        }

        return $fallbackSql;
    }

    private function getSystemFieldSelectExpression(int $referenceId): string
    {
        return match ($referenceId) {
            self::SYSTEM_FIELD_RECORD_ID => 'r.id',
            self::SYSTEM_FIELD_VIEWED => $this->buildRecordColumnSelect('viewed', '0'),
            self::SYSTEM_FIELD_EXPORTED => $this->buildRecordColumnSelect('exported', '0'),
            self::SYSTEM_FIELD_ARCHIVED => $this->getArchivedRecordSelect(),
            self::SYSTEM_FIELD_DOUBLE_OPT_IN => $this->getFirstRecordColumnSelect(['double_opt_in', 'double_optin', 'double_opted_in', 'opt_in', 'opted_in', 'opted', 'verified'], '0'),
            self::SYSTEM_FIELD_BROWSER => $this->buildRecordColumnSelect('browser', "''"),
            self::SYSTEM_FIELD_SUBMITTED => $this->buildRecordColumnSelect('submitted', "''"),
            self::SYSTEM_FIELD_OPSYS => $this->buildRecordColumnSelect('opsys', "''"),
            self::SYSTEM_FIELD_USER_ID => $this->buildRecordColumnSelect('user_id', '0'),
            self::SYSTEM_FIELD_USERNAME => $this->buildRecordColumnSelect('username', "''"),
            self::SYSTEM_FIELD_USER_FULL_NAME => $this->buildRecordColumnSelect('user_full_name', "''"),
            self::SYSTEM_FIELD_CREATED => $this->buildRecordColumnSelect('created', "''"),
            self::SYSTEM_FIELD_CREATED_BY => $this->buildRecordColumnSelect('created_by', "''"),
            self::SYSTEM_FIELD_MODIFIED_USER_ID => $this->buildRecordColumnSelect('modified_user_id', '0'),
            self::SYSTEM_FIELD_MODIFIED => $this->buildRecordColumnSelect('modified', 'NULL'),
            self::SYSTEM_FIELD_MODIFIED_BY => $this->buildRecordColumnSelect('modified_by', "''"),
            self::SYSTEM_FIELD_PAYMENT_TRANSACTION_ID => $this->getFirstRecordColumnSelect(['paypal_tx_id', 'paypal_transaction_id', 'transaction_id', 'payment_transaction_id'], "''"),
            self::SYSTEM_FIELD_PAYMENT_TRANSACTION_DATE => $this->getFirstRecordColumnSelect(['paypal_payment_date', 'paypal_transaction_date', 'transaction_date', 'payment_transaction_date'], "''"),
            self::SYSTEM_FIELD_PAYMENT_TEST_ACCOUNT => $this->getFirstRecordColumnSelect(['paypal_testaccount', 'paypal_test_account', 'testaccount', 'test_account', 'payment_testaccount'], '0'),
            self::SYSTEM_FIELD_PAYMENT_DOWNLOAD_TRIES => $this->getFirstRecordColumnSelect(['paypal_download_tries', 'paypal_download_attempts', 'download_tries', 'download_attempts', 'payment_download_tries'], '0'),
            self::SYSTEM_FIELD_FORM_ID => (string) (int) $this->property('id'),
            self::SYSTEM_FIELD_FORM_TITLE => RuntimeContextHelper::getDatabase()->quote($this->property('title')),
            self::SYSTEM_FIELD_FORM_NAME => RuntimeContextHelper::getDatabase()->quote($this->property('name')),
            default => "''",
        };
    }

    private function getSystemFieldValue(int $referenceId, object $record): string
    {
        $fieldValue = static function (object $row, array $names, string $default = ''): string {
            foreach ($names as $name) {
                if (property_exists($row, $name)) {
                    return (string) ($row->$name ?? $default);
                }
            }

            return $default;
        };

        return match ($referenceId) {
            self::SYSTEM_FIELD_RECORD_ID => (string) ($record->id ?? ''),
            self::SYSTEM_FIELD_VIEWED => $fieldValue($record, ['viewed'], '0'),
            self::SYSTEM_FIELD_EXPORTED => $fieldValue($record, ['exported'], '0'),
            self::SYSTEM_FIELD_ARCHIVED => property_exists($record, 'state')
                ? ((int) $record->state === 2 ? '1' : '0')
                : $fieldValue($record, ['archived'], '0'),
            self::SYSTEM_FIELD_DOUBLE_OPT_IN => $fieldValue($record, ['double_opt_in', 'double_optin', 'double_opted_in', 'opt_in', 'opted_in', 'opted', 'verified'], '0'),
            self::SYSTEM_FIELD_BROWSER => $fieldValue($record, ['browser']),
            self::SYSTEM_FIELD_SUBMITTED => $fieldValue($record, ['submitted']),
            self::SYSTEM_FIELD_OPSYS => $fieldValue($record, ['opsys']),
            self::SYSTEM_FIELD_USER_ID => $fieldValue($record, ['user_id'], '0'),
            self::SYSTEM_FIELD_USERNAME => $fieldValue($record, ['username']),
            self::SYSTEM_FIELD_USER_FULL_NAME => $fieldValue($record, ['user_full_name']),
            self::SYSTEM_FIELD_CREATED => $fieldValue($record, ['created']),
            self::SYSTEM_FIELD_CREATED_BY => $fieldValue($record, ['created_by']),
            self::SYSTEM_FIELD_MODIFIED_USER_ID => $fieldValue($record, ['modified_user_id'], '0'),
            self::SYSTEM_FIELD_MODIFIED => $fieldValue($record, ['modified']),
            self::SYSTEM_FIELD_MODIFIED_BY => $fieldValue($record, ['modified_by']),
            self::SYSTEM_FIELD_PAYMENT_TRANSACTION_ID => $fieldValue($record, ['paypal_tx_id', 'paypal_transaction_id', 'transaction_id', 'payment_transaction_id']),
            self::SYSTEM_FIELD_PAYMENT_TRANSACTION_DATE => $fieldValue($record, ['paypal_payment_date', 'paypal_transaction_date', 'transaction_date', 'payment_transaction_date']),
            self::SYSTEM_FIELD_PAYMENT_TEST_ACCOUNT => $fieldValue($record, ['paypal_testaccount', 'paypal_test_account', 'testaccount', 'test_account', 'payment_testaccount'], '0'),
            self::SYSTEM_FIELD_PAYMENT_DOWNLOAD_TRIES => $fieldValue($record, ['paypal_download_tries', 'paypal_download_attempts', 'download_tries', 'download_attempts', 'payment_download_tries'], '0'),
            self::SYSTEM_FIELD_FORM_ID => (string) (int) $this->property('id'),
            self::SYSTEM_FIELD_FORM_TITLE => $this->property('title'),
            self::SYSTEM_FIELD_FORM_NAME => $this->property('name'),
            default => '',
        };
    }

    /** @return array<int, array<string, string>> */
    private function getConfiguredSystemFieldDefinitions(): array
    {
        $contentbuilderFormId = (int) RuntimeContextHelper::getApplication()->getInput()->getInt('id', 0);

        if ($contentbuilderFormId <= 0) {
            return [];
        }

        $definitions = self::getSystemFieldDefinitions();
        $db = RuntimeContextHelper::getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName('reference_id'))
            ->from($db->quoteName('#__contentbuilderng_elements'))
            ->where($db->quoteName('form_id') . ' = ' . $contentbuilderFormId)
            ->where($db->quoteName('reference_id') . ' < 0')
            ->where($db->quoteName('published') . ' = 1')
            ->order($db->quoteName('ordering'));
        $db->setQuery($query);
        $configuredReferenceIds = array_map(CastHelper::toInt(...), (array) $db->loadColumn());

        $configured = [];
        foreach ($configuredReferenceIds as $referenceId) {
            if (isset($definitions[$referenceId])) {
                $configured[$referenceId] = $definitions[$referenceId];
            }
        }

        return $configured;
    }

    private static function normalizeGroupValueForMatch(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = str_replace(
            ["\u{00A0}", "\u{2018}", "\u{2019}", "\u{201B}", "\u{2032}", "\u{0060}", "\u{00B4}"],
            [' ', "'", "'", "'", "'", "'", "'"],
            $value
        );
        $value = strtr($value, [
            "A\u{0300}" => 'À',
            "A\u{0301}" => 'Á',
            "A\u{0302}" => 'Â',
            "A\u{0308}" => 'Ä',
            "C\u{0327}" => 'Ç',
            "E\u{0300}" => 'È',
            "E\u{0301}" => 'É',
            "E\u{0302}" => 'Ê',
            "E\u{0308}" => 'Ë',
            "I\u{0300}" => 'Ì',
            "I\u{0301}" => 'Í',
            "I\u{0302}" => 'Î',
            "I\u{0308}" => 'Ï',
            "O\u{0300}" => 'Ò',
            "O\u{0301}" => 'Ó',
            "O\u{0302}" => 'Ô',
            "O\u{0308}" => 'Ö',
            "U\u{0300}" => 'Ù',
            "U\u{0301}" => 'Ú',
            "U\u{0302}" => 'Û',
            "U\u{0308}" => 'Ü',
            "Y\u{0308}" => 'Ÿ',
            "a\u{0300}" => 'à',
            "a\u{0301}" => 'á',
            "a\u{0302}" => 'â',
            "a\u{0308}" => 'ä',
            "c\u{0327}" => 'ç',
            "e\u{0300}" => 'è',
            "e\u{0301}" => 'é',
            "e\u{0302}" => 'ê',
            "e\u{0308}" => 'ë',
            "i\u{0300}" => 'ì',
            "i\u{0301}" => 'í',
            "i\u{0302}" => 'î',
            "i\u{0308}" => 'ï',
            "o\u{0300}" => 'ò',
            "o\u{0301}" => 'ó',
            "o\u{0302}" => 'ô',
            "o\u{0308}" => 'ö',
            "u\u{0300}" => 'ù',
            "u\u{0301}" => 'ú',
            "u\u{0302}" => 'û',
            "u\u{0308}" => 'ü',
            "y\u{0308}" => 'ÿ',
        ]);

        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * Returns the canonical configured values selected by the submitted group.
     *
     * Submitted values are normalized only for comparison. Persisting the
     * configured value keeps one stable representation in BreezingForms and
     * prevents equivalent values from accumulating on successive edits.
     * @param array<mixed> $groupDefinition
     * @param array<mixed> $submittedValues
     * @return list<string>
     */
    private static function getSelectedGroupValues(array $groupDefinition, array $submittedValues): array
    {
        $selectedLookup = [];

        foreach ($submittedValues as $submittedValue) {
            $normalized = self::normalizeGroupValueForMatch(trim(CastHelper::toString($submittedValue)));

            if ($normalized !== '') {
                $selectedLookup[$normalized] = true;
            }
        }

        $selectedValues = [];

        foreach (array_keys($groupDefinition) as $configuredValue) {
            $configuredValue = trim((string) $configuredValue);

            if (
                $configuredValue !== ''
                && isset($selectedLookup[self::normalizeGroupValueForMatch($configuredValue)])
            ) {
                $selectedValues[] = $configuredValue;
            }
        }

        return array_values(array_unique($selectedValues));
    }

    /** @return array<string, int|string> */
    private function getEffectiveActor(): array
    {
        $app = RuntimeContextHelper::getApplication();
        $input = $app->getInput();
        $identity = $app->getIdentity();
        $actorId = (int) ($identity->id ?? 0);
        $actorName = trim((string) ($identity->name ?? ''));
        $actorUsername = trim((string) ($identity->username ?? ''));

        if (\CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active()) {
            $previewActorId = (int) $input->getInt('cb_preview_actor_id', 0);
            $previewActorName = trim((string) $input->getString('cb_preview_actor_name', ''));

            if ($previewActorId > 0) {
                $actorId = $previewActorId;
            }

            if ($previewActorName !== '') {
                $actorName = $previewActorName;

                if ($actorUsername === '') {
                    $actorUsername = $previewActorName;
                }
            }
        }

        if ($actorName === '') {
            $actorName = $actorUsername;
        }

        if ($actorUsername === '') {
            $actorUsername = $actorName;
        }

        if ($actorName === '') {
            $actorName = $actorId > 0 ? 'user#' . $actorId : 'guest';
        }

        if ($actorUsername === '') {
            $actorUsername = $actorName;
        }

        return [
            'id' => $actorId,
            'name' => $actorName,
            'username' => $actorUsername,
        ];
    }

    /**
     * @param mixed $id
     * @param mixed $published
     */
    function __construct($id, $published = true)
    {
        $db = RuntimeContextHelper::getDatabase();

        // FormSourceFactory::getForm() caches instances per (type,
        // referenceId), so this constructor still runs once per distinct
        // form processed in a request — a page listing many
        // com_breezingformsng forms (audit tooling, bulk exports) re-ran
        // this SET SESSION once per form even though it only needs setting
        // once per connection. A static guard makes it run at most once
        // per request regardless of how many forms are instantiated.
        static $sessionConfigured = false;

        if (!$sessionConfigured) {
            $db->setQuery("SET SESSION group_concat_max_len = 9999999");
            $db->execute();
            $sessionConfigured = true;
        }

        $formQuery = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__facileforms_forms'))
            ->where($db->quoteName('id') . ' = ' . CastHelper::toInt($id))
            ->order($db->quoteName('ordering'));
        if ($published) {
            $formQuery->where($db->quoteName('published') . ' = 1');
        }
        $db->setQuery($formQuery);
        $this->properties = $db->loadObject();
        if ($this->properties instanceof \stdClass) {
            $this->exists = true;
            $excludedTypes = [
                'Sofortueberweisung', 'PayPal', 'Static Text/HTML', 'Rectangle', 'Image',
                'Tooltip', 'Query List', 'Icon', 'Graphic Button', 'Regular Button',
                'Unknown', 'Summarize', 'ReCaptcha',
            ];
            $elemQuery = $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__facileforms_elements'))
                ->where($db->quoteName('type') . ' NOT IN (' . implode(',', array_map([$db, 'quote'], $excludedTypes)) . ')')
                ->where($db->quoteName('form') . ' = ' . CastHelper::toInt($id))
                ->where($db->quoteName('published') . ' = 1')
                ->where($db->quoteName('logging') . ' = 1')
                ->order($db->quoteName('ordering'));
            $db->setQuery($elemQuery);
            $this->elements = array_values($db->loadAssocList() ?: []);
            $elements = array();

            $radio_buttons = array();
            foreach ($this->elements as $element) {
                if (!isset($radio_buttons[(string) $element['name']])) {
                    $radio_buttons[(string) $element['name']] = true;
                    $elements[] = $element;
                }
            }

            $this->elements = $elements;
        }
    }

    /** @return void */
    public function synchRecords(?int $contentbuilderngFormId = null)
    {

        if (!$this->properties instanceof \stdClass) return;

        $db = RuntimeContextHelper::getDatabase();
        $formId = (int) $this->property('id');
        $syncQuery = $db->getQuery(true)
            ->select([
                $db->quoteName('r.id', 'record_id'),
                'MAX(' . $db->quoteName('f.auto_publish') . ') AS ' . $db->quoteName('auto_publish'),
            ])
            ->from($db->quoteName('#__facileforms_records', 'r'))
            ->join('INNER', $db->quoteName('#__contentbuilderng_forms', 'f') . ' ON ' . $db->quoteName('f.reference_id') . ' = ' . $db->quoteName('r.form'))
            ->join('LEFT', $db->quoteName('#__contentbuilderng_records', 'cr') . ' ON ('
                . $db->quoteName('r.form') . ' = ' . $formId . ' AND '
                . $db->quoteName('cr.type') . ' = ' . $db->quote('com_breezingformsng') . ' AND '
                . $db->quoteName('cr.reference_id') . ' = ' . $db->quoteName('r.form') . ' AND '
                . $db->quoteName('cr.record_id') . ' = ' . $db->quoteName('r.id') . ')')
            ->where($db->quoteName('f.type') . ' = ' . $db->quote('com_breezingformsng'))
            ->where($db->quoteName('f.reference_id') . ' = ' . $formId)
            ->where($db->quoteName('r.form') . ' = ' . $db->quoteName('f.reference_id'))
            ->where($db->quoteName('cr.record_id') . ' IS NULL')
            ->group($db->quoteName('r.id'));

        if ($contentbuilderngFormId !== null && $contentbuilderngFormId > 0) {
            $syncQuery->where($db->quoteName('f.id') . ' = ' . (int) $contentbuilderngFormId);
        }

        $db->setQuery($syncQuery);

        $records = $db->loadAssocList() ?: [];

        // The outer query already LEFT JOINs #__contentbuilderng_records and
        // filters on cr.record_id IS NULL, so a per-row existence re-check
        // before inserting was always a no-op. One set-based INSERT ...
        // IGNORE replaces what was 2N queries (N existence checks + N
        // inserts) with 1 — IGNORE rather than a plain multi-row INSERT
        // because InnoDB aborts the whole statement (dropping every row in
        // the batch, not just the offending one) if a single row loses a
        // race against a concurrent request to the unique key on
        // (type, reference_id, record_id).
        if ($records) {
            $rows = [];

            foreach ($records as $record) {
                $reference_id = (int) ($record['record_id'] ?? 0);
                if ($reference_id < 1) {
                    continue;
                }

                $rows[] = '(' . implode(',', [
                    $db->quote('com_breezingformsng'),
                    $reference_id,
                    $formId,
                    !empty($record['auto_publish']) ? 1 : 0,
                ]) . ')';
            }

            if ($rows !== []) {
                $db->setQuery(
                    'INSERT IGNORE INTO ' . $db->quoteName('#__contentbuilderng_records')
                    . ' (' . $db->quoteName('type') . ', ' . $db->quoteName('record_id') . ', '
                    . $db->quoteName('reference_id') . ', ' . $db->quoteName('published') . ')'
                    . ' VALUES ' . implode(',', $rows)
                );
                $db->execute();
            }
        }
    }

    /**
     * @param mixed $form_id
     * @param mixed $user_id
     * @return string
     */
    public static function getNumRecordsQuery($form_id, $user_id)
    {
        // "id" est qualifié par le nom de table : cette requête est imbriquée
        // comme sous-requête scalaire dans le SELECT d'une requête plus large
        // qui joint d'autres tables ayant elles aussi une colonne "id" —
        // MySQL considère alors "id" non qualifié comme ambigu.
        return 'Select count(`#__facileforms_records`.`id`) From #__facileforms_records Where form = ' . CastHelper::toInt($form_id) . ' And user_id = ' . CastHelper::toInt($user_id);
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
        $formId = (int) $this->property('id');
        $valueQuery = $db->getQuery(true)
            ->select('DISTINCT ' . $db->quoteName('s.value'))
            ->from($db->quoteName('#__facileforms_subrecords', 's'))
            ->join('INNER', $db->quoteName('#__facileforms_records', 'r') . ' ON ' . $db->quoteName('r.id') . ' = ' . $db->quoteName('s.record'))
            ->where($db->quoteName('r.form') . ' = ' . $formId)
            ->where($db->quoteName('s.element') . ' = ' . CastHelper::toInt($element_id))
            ->where($db->quoteName('s.value') . ' <> ' . $db->quote(''))
            ->order($db->quoteName('s.value'));
        if ($ownerId >= 0) {
            $valueQuery->where($db->quoteName('r.user_id') . ' = ' . $ownerId);
        }
        if ($publishedOnly) {
            $published = $db->getQuery(true)
                ->select($db->quoteName('record_id'))
                ->from($db->quoteName('#__contentbuilderng_records'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('com_breezingformsng'))
                ->where($db->quoteName('reference_id') . ' = ' . $formId)
                ->where($db->quoteName('published') . ' = 1');
            $valueQuery->where($db->quoteName('r.id') . ' IN (' . $published . ')');
        }
        if ($where_field !== '' && $where !== '') {
            $valueQuery->join('INNER', $db->quoteName('#__facileforms_subrecords', 'f')
                . ' ON ' . $db->quoteName('f.record') . ' = ' . $db->quoteName('r.id'))
                ->where($db->quoteName('f.element') . ' = ' . CastHelper::toInt($where_field))
                ->where($db->quoteName('f.value') . ' = ' . $db->quote(CastHelper::toString($where)));
        }
        $db->setQuery($valueQuery);
        return $db->loadColumn();
    }

    /** @return array<mixed> */
    public function getAllElements()
    {
        $db = RuntimeContextHelper::getDatabase();
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__facileforms_elements'))
            ->where($db->quoteName('form') . ' = ' . (int) $this->property('id'))
            ->where($db->quoteName('published') . ' = 1')
            ->order($db->quoteName('ordering'));
        $db->setQuery($query);
        $e = $db->loadAssocList();
        $elements = array();
        $fakeNames = ['bfFakeName', 'bfFakeName2', 'bfFakeName3', 'bfFakeName4', 'bfFakeName5', 'bfFakeName6'];
        if ($e) {
            foreach ($e as $element) {
                if (!in_array($element['name'], $fakeNames, true)) {
                    $elements[(string) $element['id']] = $element['name'];
                }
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
            ->from($db->quoteName('#__facileforms_elements'))
            ->where($db->quoteName('form') . ' = ' . (int) $this->property('id'))
            ->order($db->quoteName('ordering'));
        $db->setQuery($query);
        $e = $db->loadAssocList();
        $elements = array();
        $fakeNames = ['bfFakeName', 'bfFakeName2', 'bfFakeName3', 'bfFakeName4', 'bfFakeName5', 'bfFakeName6'];
        if ($e) {
            foreach ($e as $element) {
                if (!in_array($element['name'], $fakeNames, true)) {
                    $elements[] = $element;
                }
            }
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

        $metaQuery = $db->getQuery(true)
            ->select($db->quoteName(['metakey', 'metadesc', 'author', 'robots', 'rights', 'xreference', 'edited', 'last_update']))
            ->from($db->quoteName('#__contentbuilderng_records'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('com_breezingformsng'))
            ->where($db->quoteName('reference_id') . ' = ' . $db->quote($this->property('id')))
            ->where($db->quoteName('record_id') . ' = ' . $db->quote(CastHelper::toString($record_id)));
        $db->setQuery($metaQuery);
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

        try {
            $recordQuery = $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__facileforms_records'))
                ->where($db->quoteName('id') . ' = ' . CastHelper::toInt($record_id));
            $db->setQuery($recordQuery);
            $obj = $db->loadObject();
        } catch (\Exception $e) {
            $obj = null;
        }

        $data->created_id = 0;
        $data->created = '';
        $data->created_by = '';
        $data->modified_id = 0;
        $data->modified = '';
        $data->modified_by = '';
        if ($obj) {
            $createdBy = trim((string) ($obj->created_by ?? ''));
            if ($createdBy === '') {
                $legacyCreatedBy = trim((string) ($obj->user_full_name ?? ''));
                if ($legacyCreatedBy !== '-' && $legacyCreatedBy !== '') {
                    $createdBy = $legacyCreatedBy;
                }
            }

            $data->created_id = (int) ($obj->user_id ?? 0);
            $data->created = (string) (($obj->created ?? '') !== '' ? $obj->created : ($obj->submitted ?? ''));
            $data->created_by = $createdBy;
            $data->modified_id = (int) ($obj->modified_user_id ?? 0);
            $data->modified = (string) ($obj->modified ?? '');
            $data->modified_by = trim((string) ($obj->modified_by ?? ''));
        }

        // Fallback: use CB tracking information when record has been edited.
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
        if (!$this->properties instanceof \stdClass) return array();
        $db = RuntimeContextHelper::getDatabase();

        /////////////
        // we need all elements, so they will be searchable through having
        $fakeNames = ['bfFakeName', 'bfFakeName2', 'bfFakeName3', 'bfFakeName4', 'bfFakeName5', 'bfFakeName6'];
        $elemsQuery = $db->getQuery(true)
            ->select($db->quoteName(['id', 'title', 'name', 'type']))
            ->from($db->quoteName('#__facileforms_elements'))
            ->where($db->quoteName('form') . ' = ' . (int) $this->property('id'))
            ->where($db->quoteName('published') . ' = 1')
            ->where($db->quoteName('name') . ' NOT IN (' . implode(',', array_map([$db, 'quote'], $fakeNames)) . ')');
        $db->setQuery($elemsQuery);
        $elements = $db->loadAssocList();
        /////////////

        /////////////
        // Swapping rows to columns
        $groupTypes = ['Radio Group', 'Radio Button', 'Checkbox Group', 'Checkbox', 'Select List'];
        $selectors = '';
        foreach ($elements as $element) {
            $isGroupType = in_array($element['type'], $groupTypes, true);

            if ($element['type'] == 'Radio Button' || $element['type'] == 'Checkbox') {
                $selectors .= "GROUP_CONCAT( DISTINCT ( Case When s.`name` = " . $db->quote((string) $element['name']) . " Then s.`value` End ) Order By s.`id` SEPARATOR ', ' ) As `col{$element['id']}Value`,";
            } else {
                $selectors .= "GROUP_CONCAT( DISTINCT ( Case When s.`element` = '{$element['id']}' Then s.`value` End ) Order By s.`id` SEPARATOR ', ' ) As `col{$element['id']}Value`,";
            }

            // Group-type elements also get a raw, unambiguously-separated value:
            // the display column above joins multiple selections with ', ', which
            // collides with option values that themselves contain a comma.
            if ($isGroupType) {
                // SEPARATOR requires a string literal, not an expression like CHAR(31):
                // quote() renders it as a proper escaped literal containing the byte.
                $rawSeparator = $db->quote(chr(31));

                if ($element['type'] == 'Radio Button' || $element['type'] == 'Checkbox') {
                    $selectors .= "GROUP_CONCAT( DISTINCT ( Case When s.`name` = " . $db->quote((string) $element['name']) . " Then s.`value` End ) Order By s.`id` SEPARATOR {$rawSeparator} ) As `col{$element['id']}Raw`,";
                } else {
                    $selectors .= "GROUP_CONCAT( DISTINCT ( Case When s.`element` = '{$element['id']}' Then s.`value` End ) Order By s.`id` SEPARATOR {$rawSeparator} ) As `col{$element['id']}Raw`,";
                }
            }
        }
        $selectors = rtrim($selectors, ',');
        ////////////

        $db->setQuery("
            Select
                " . ($selectors ? $selectors . ',' : '') . "
                joined_records.rating_sum / joined_records.rating_count As colRating,
                joined_records.rating_count As colRatingCount,
                joined_records.rating_sum As colRatingSum
            From
                #__facileforms_subrecords As s,
                #__facileforms_records As r
                Left Join #__contentbuilderng_records As joined_records On ( joined_records.`type` = 'com_breezingformsng' And joined_records.record_id = r.id And joined_records.reference_id = r.form ) 
                
            Where
                r.id = " . $db->quote(CastHelper::toInt($record_id)) . " And
                joined_records.`type` = 'com_breezingformsng'
                " . (!$show_all_languages ? " And ( joined_records.sef = " . $db->quote(RuntimeContextHelper::getApplication()->getInput()->getCmd('lang', '')) . " Or joined_records.sef = '' Or joined_records.sef is Null ) " : '') . "
                " . ($show_all_languages ? " And ( joined_records.id is Null Or joined_records.id Is Not Null ) " : '') . "
                " . (CastHelper::toInt($own_only) > -1 ? ' And r.user_id=' . CastHelper::toInt($own_only) . ' ' : '') . "
                " . ($published_only ? " And joined_records.published = 1 " : '') . "
            And
                r.form = " . $this->property('id') . "
            And
                s.record = r.id
            And
                " . $this->getActiveRecordCondition() . "
            Group By s.record
        ");

        $out = array();
        $colValues = null;
        try {
            $colValues = $db->loadAssoc();
        } catch (\Exception $e) {
        }

        if ($colValues) {
            $i = 0;
            foreach ($elements as $element) {
                $out[$i] = new \stdClass();
                $out[$i]->recElementId = $element['id'];
                $out[$i]->recTitle = $element['title'];
                $out[$i]->recName = $element['name'];
                $out[$i]->recType = $element['type'];
                $out[$i]->recRating = $colValues['colRating'];
                $out[$i]->recRatingCount = $colValues['colRatingCount'];
                $out[$i]->recRatingSum = $colValues['colRatingSum'];
                $out[$i]->recValue = '';
                if (isset($colValues['col' . $element['id'] . 'Value'])) {
                    $out[$i]->recValue = $colValues['col' . $element['id'] . 'Value'];
                }
                if (isset($colValues['col' . $element['id'] . 'Raw'])) {
                    $rawValue = (string) $colValues['col' . $element['id'] . 'Raw'];
                    $out[$i]->recValues = $rawValue === '' ? [] : array_values(array_filter(
                        array_map('trim', explode("\x1F", $rawValue)),
                        static fn(string $v): bool => $v !== ''
                    ));
                }
                $i++;
            }

            $recordQuery = $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__facileforms_records'))
                ->where($db->quoteName('id') . ' = ' . CastHelper::toInt($record_id))
                ->where($db->quoteName('form') . ' = ' . (int) $this->property('id'));
            $db->setQuery($recordQuery);
            $recordRow = $db->loadObject();

            if (is_object($recordRow)) {
                foreach ($this->getConfiguredSystemFieldDefinitions() as $referenceId => $definition) {
                    $out[$i] = new \stdClass();
                    $out[$i]->recElementId = (int) $referenceId;
                    $out[$i]->recTitle = $definition['label'];
                    $out[$i]->recName = $definition['name'];
                    $out[$i]->recType = 'System';
                    $out[$i]->recRating = $colValues['colRating'];
                    $out[$i]->recRatingCount = $colValues['colRatingCount'];
                    $out[$i]->recRatingSum = $colValues['colRatingSum'];
                    $out[$i]->recValue = $this->getSystemFieldValue((int) $referenceId, $recordRow);
                    $i++;
                }
            }
        }
        return $out;
    }

    /**
     * Build a validated multi-column order using the source expressions.
     *
     * @param array<string, string> $expressions
     * @param array<string, float|int|string|null> $types
     * @param list<string> $systemKeys
     * @param \stdClass|null $form
     */
    private static function buildMultiOrderClause(
        string $order,
        string $directions,
        array $expressions,
        array $types,
        array $systemKeys,
        ?object $form
    ): string {
        $keys = explode('|', $order);
        if (count($keys) < 2) {
            return '';
        }

        $directionValues = explode('|', strtolower($directions));
        $parts = [];
        foreach ($keys as $index => $key) {
            if (!isset($types[$key]) && !in_array($key, $systemKeys, true)) {
                return '';
            }
            if ($key === 'colRating' && $form !== null && $form->rating_slots == 1) {
                $key = 'colRatingCount';
            }
            $expression = $expressions[$key] ?? match ($key) {
                'colState' => 'COALESCE(list.state_id, 0)',
                'colPublished' => 'joined_records.published',
                'colLanguage' => 'joined_records.lang_code',
                default => '`' . $key . '`',
            };
            $parts[] = $expression . (($directionValues[$index] ?? 'asc') === 'desc' ? ' DESC' : ' ASC');
        }

        return implode(', ', $parts);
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

        $db = RuntimeContextHelper::getDatabase();

        /////////////
        // we need all elements, so they will be searchable through having
        $elements = $this->getSortableElements();
        /////////////

        /////////////
        // Swapping rows to columns
        $selectors = '';
        $bottom = '';
        $force = '';
        $orderExpressions = array();
        $requestedOrderKeys = explode('|', $order);
        $radio_buttons = array();

        foreach ($elements as $element) {
            $colKey = 'col' . $element['id'];
            $needsSelector = !in_array($element['id'], $ids) || in_array($colKey, $requestedOrderKeys, true);
            // We still need the column in SELECT when it is used for ordering.
            if ($needsSelector) {

                /// CASTING FOR BEING ABLE TO SORT THE WAY DEDIRED
                // In BreezingForms, we have to cast on selection level, since casting in order by is not allowed
                $cast_open = '';
                $cast_close = '';

                if (isset($order_types[$colKey])) {
                    switch ($order_types[$colKey]) {
                        case 'CHAR':
                            $cast_open = 'Cast(';
                            $cast_close = ' As Char) ';
                            break;
                        case 'DATETIME':
                            $cast_open = 'Cast(';
                            $cast_close = ' As Datetime) ';
                            break;
                        case 'DATE':
                            $cast_open = 'Cast(';
                            $cast_close = ' As Date) ';
                            break;
                        case 'TIME':
                            $cast_open = 'Cast(';
                            $cast_close = ' As Time) ';
                            break;
                        case 'UNSIGNED':
                            $cast_open = 'Cast(';
                            $cast_close = ' As Unsigned) ';
                            break;
                        case 'DECIMAL':
                            $cast_open = 'Cast(';
                            $cast_close = ' As Decimal(64,2)) ';
                            break;
                    }
                }
                if ($element['type'] == 'Checkbox' || $element['type'] == 'Checkbox Group' || $element['type'] == 'Select List') {
                    $baseExpr = "GROUP_CONCAT( DISTINCT ( Case When s.`name` = " . $db->quote((string) $element['name']) . " Then s.`value` End ) Order By s.`id` SEPARATOR ', ' )";
                } else {
                    $baseExpr = "max( case when s.`element` = '{$element['id']}' then s.`value` end )";
                }
                $orderExpressions[$colKey] = $cast_open . $baseExpr . $cast_close;
                if (in_array($element['id'], $ids)) {
                    continue;
                }
                $forcefield = false;
                if (isset($force_filter[(string) $element['id']])) {
                    $forcefield = true;
                }
                if ($element['type'] == 'Checkbox' || $element['type'] == 'Checkbox Group' || $element['type'] == 'Select List') {
                    $radio_buttons[(string) $element['id']] = $element['name'];
                    if (!$forcefield) {
                        $bottom .= $orderExpressions[$colKey] . " As `col{$element['id']}`,";
                    } else {
                        $force .= $orderExpressions[$colKey] . " As `col{$element['id']}`,";
                    }
                } else {
                    if (!$forcefield) {
                        $bottom .= $orderExpressions[$colKey] . " As `col{$element['id']}`,";
                    } else {
                        $force .= $orderExpressions[$colKey] . " As `col{$element['id']}`,";
                    }
                }
            }
        }

        // We want the visible ids on top, so they will be shown as supposed, as the list view will filter out the hidden ones
        foreach ($ids as $id) {
            $id = CastHelper::toInt($id);

            if (!isset($act_as_registration[$id])) {
                if (self::isSystemFieldReferenceId($id)) {
                    $systemExpression = $this->getSystemFieldSelectExpression($id);
                    $selectors .= $systemExpression . " As `col$id`,";
                    $orderExpressions['col' . $id] = $systemExpression;
                    continue;
                }

                /// CASTING FOR BEING ABLE TO SORT THE WAY DEDIRED
                // In BreezingForms, we have to cast on selection level, since casting in order by is not allowed
                $cast_open = '';
                $cast_close = '';

                if (isset($order_types['col' . $id])) {
                    switch ($order_types['col' . $id]) {
                        case 'CHAR':
                            $cast_open = 'Cast(';
                            $cast_close = ' As Char) ';
                            break;
                        case 'DATETIME':
                            $cast_open = 'Cast(';
                            $cast_close = ' As Datetime) ';
                            break;
                        case 'DATE':
                            $cast_open = 'Cast(';
                            $cast_close = ' As Date) ';
                            break;
                        case 'TIME':
                            $cast_open = 'Cast(';
                            $cast_close = ' As Time) ';
                            break;
                        case 'UNSIGNED':
                            $cast_open = 'Cast(';
                            $cast_close = ' As Unsigned) ';
                            break;
                        case 'DECIMAL':
                            $cast_open = 'Cast(';
                            $cast_close = ' As Decimal(64,2)) ';
                            break;
                    }
                }

                $type = '';
                $name = '';
                foreach ($elements as $element) {
                    if ($element['id'] == $id) {
                        $type = $element['type'];
                        $name = $element['name'];
                        break;
                    }
                }

                if ($type == 'Checkbox' || $type == 'Checkbox Group' || $type == 'Select List') {
                    $selectors .= $cast_open . "GROUP_CONCAT( DISTINCT ( Case When s.`name` = " . $db->quote((string) $name) . " Then s.`value` End ) Order By s.`id` SEPARATOR ', ' )" . $cast_close . " As `col$id`,";
                } else {
                    $selectors .= $cast_open . "max( case when s.`element` = '" . CastHelper::toInt($id) . "' then s.`value` end )" . $cast_close . " As `col$id`,";
                }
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

        $selectors = $selectors . $force . ($filter ? $bottom : '');
        $selectors = rtrim($selectors, ',');
        ////////////

        ///////////////
        // preparing the search, since we have a key/value storage, we must search by HAVING
        $strlen = 0;
        if (function_exists('mb_strlen')) {
            $strlen = mb_strlen($filter);
        } else {
            $strlen = strlen($filter);
        }

        $search = '';
        if ($filter && $strlen > 0 && $strlen <= 1000) {
            $length = count($searchable_elements);
            $search .= "( (colRecord = " . $db->quote($filter) . ") Or ";
            $search .= " ( (r.user_full_name = " . $db->quote($filter) . ") ) ";
            if ($strlen > 1) {
                foreach ($searchable_elements as $searchable_element) {
                    if (empty($form->filter_exact_match)) {

                        $limited = explode('|', str_replace(' ', '|', $filter));
                        $limited_count = count($limited);
                        $limited_count = $limited_count > 10 ? 10 : $limited_count;
                        for ($x = 0; $x < $limited_count; $x++) {
                            $search .= " Or (`col" . CastHelper::toInt($searchable_element) . "` Like " . $db->quote('%' . $limited[$x] . '%') . ") ";
                        }
                    } else {
                        $search .= " Or (`col" . CastHelper::toInt($searchable_element) . "` Like " . $db->quote('%' . $filter . '%') . ") ";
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
            $search = ' HAVING (' . $search . ') ';
        }
        //////////////////

        $validOrderKeys = ['colRecord', 'colState', 'colPublished', 'colLanguage', 'colRating', 'colArticleId', 'colAuthor', 'colLastModification'];
        $isValidInitialOrder = static function ($value) use ($validOrderKeys): bool {
            return $value === -1
                || $value === '-1'
                || (is_string($value) && preg_match('/^col-?\d+$/', $value))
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
        $multiOrderClause = self::buildMultiOrderClause($order, $order_Dir, $orderExpressions, $order_types, $validOrderKeys, $form);
        $orderExpr = '';
        $orderKey = '';
        if ($order && !isset($order_types[$order]) && !in_array($order, $validOrderKeys, true)) {
            $order = '';
        }
        if ($order) {
            $orderKey = ($order === 'colRating' && $form !== null && $form->rating_slots == 1)
                ? 'colRatingCount'
                : $order;
            if (isset($orderExpressions[$orderKey])) {
                $orderExpr = $orderExpressions[$orderKey];
            } else {
                switch ($orderKey) {
                    case 'colState':
                        // Sorting by state id is more stable than the title (often NULL).
                        $orderExpr = 'COALESCE(list.state_id, 0)';
                        break;
                    case 'colPublished':
                        $orderExpr = 'joined_records.published';
                        break;
                    case 'colLanguage':
                        $orderExpr = 'joined_records.lang_code';
                        break;
                    default:
                        $orderExpr = '`' . $orderKey . '`';
                        break;
                }
            }
        }

        $orderTail = $order ? (strtolower($order_Dir) == 'asc' ? 'asc' : 'desc') : '';
        $secondaryOrder = ($orderKey === 'colState') ? ', colRecord asc' : '';

        $cbFormId = (int) ($form->id ?? 0);
        if ($cbFormId <= 0) {
            $cbFormId = (int) $this->property('id');
        }

        $modifiedExpr = $this->buildRecordColumnSelect('modified', 'NULL');
        $createdExpr = $this->buildRecordColumnSelect('created', 'NULL');
        $submittedExpr = $this->buildRecordColumnSelect('submitted', 'NULL');
        $initialOrder1Expr = $init_order_by == -1 || $init_order_by == 0
            ? 'colRecord'
            : (isset($orderExpressions[$init_order_by]) ? $orderExpressions[$init_order_by] : '`' . $init_order_by . '`');
        $initialOrder2Expr = $init_order_by2 == -1 || $init_order_by2 == 0
            ? 'colRecord'
            : (isset($orderExpressions[$init_order_by2]) ? $orderExpressions[$init_order_by2] : '`' . $init_order_by2 . '`');
        $initialOrder3Expr = $init_order_by3 == -1 || $init_order_by3 == 0
            ? 'colRecord'
            : (isset($orderExpressions[$init_order_by3]) ? $orderExpressions[$init_order_by3] : '`' . $init_order_by3 . '`');
        $initialOrderDirection1 = strtolower((string) ($form->initial_order_dir ?? ($order_Dir ?: 'asc'))) === 'asc' ? 'asc' : 'desc';
        $initialOrderDirection2 = strtolower((string) ($form->initial_order_dir2 ?? $initialOrderDirection1)) === 'asc' ? 'asc' : 'desc';
        $initialOrderDirection3 = strtolower((string) ($form->initial_order_dir3 ?? $initialOrderDirection1)) === 'asc' ? 'asc' : 'desc';
        $foundRowsClause = $calculateTotal ? 'SQL_CALC_FOUND_ROWS' : '';


        $db->setQuery("
            Select
                $foundRowsClause
                joined_records.published As colPublished,
                joined_records.lang_code As colLanguage,
                list.state_id As colStateId,
                list_states.title As colState,
                s.record As colRecord,
                joined_records.rating_sum / joined_records.rating_count As colRating,
                joined_records.rating_count As colRatingCount,
                joined_records.rating_sum As colRatingSum,
                joined_records.rand_date As colRand,
                " . ($selectors ? $selectors . ',' : '') . "
                joined_articles.article_id As colArticleId,
                r.user_full_name As colAuthor,
                COALESCE(
                    NULLIF(" . $modifiedExpr . ", '0000-00-00 00:00:00'),
                    NULLIF(joined_records.last_update, '0000-00-00 00:00:00'),
                    NULLIF(" . $createdExpr . ", '0000-00-00 00:00:00'),
                    NULLIF(" . $submittedExpr . ", '0000-00-00 00:00:00')
                ) As colLastModification
            From
                (
                    #__facileforms_subrecords As s,
                    #__facileforms_records As r,
                    #__contentbuilderng_records As joined_records
                )
                
                Left Join (
                    #__contentbuilderng_articles As joined_articles,
                    #__contentbuilderng_forms As forms,
                    #__content As content
                ) On (
                    joined_articles.`type` = 'com_breezingformsng' And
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
                    list.form_id = " . $cbFormId . " And
                    list.record_id = r.id
                )
                Left Join #__contentbuilderng_list_states As list_states On (
                    list_states.id = list.state_id
                )
                Where
                " . (CastHelper::toInt($published) == 0 ? "(joined_records.published Is Null Or joined_records.published = 0) And" : "") . "
                " . (CastHelper::toInt($published) == 1 ? "joined_records.published = 1 And" : "") . "
                " . ($record_id ? ' r.id = ' . $db->quote(CastHelper::toString($record_id)) . ' And ' : '') . "
                r.form = " . $this->property('id') . " And
                " . ($article_category_filter > -1 ? ' content.catid = ' . CastHelper::toInt($article_category_filter) . ' And ' : '') . "
                joined_records.reference_id = r.form And
                joined_records.record_id = r.id And
                joined_records.`type` = 'com_breezingformsng'

                " . (!$show_all_languages ? " And ( joined_records.sef = " . $db->quote(RuntimeContextHelper::getApplication()->getInput()->getCmd('lang', '')) . " Or joined_records.sef = '' Or joined_records.sef is Null ) " : '') . "
                " . ($show_all_languages ? " And ( joined_records.id is Null Or joined_records.id Is Not Null ) " : '') . "
                " . ($lang_code !== null ? " And joined_records.lang_code = " . $db->quote($lang_code) : '') . "
                " . (CastHelper::toInt($own_only) > -1 ? ' And r.user_id=' . CastHelper::toInt($own_only) . ' ' : '') . "
                " . (CastHelper::toInt($state) > 0 ? " And list.state_id = " . CastHelper::toInt($state) : "") . "
                " . ($published_only ? " And joined_records.published = 1 " : '') . "
                
            And
                s.record = r.id
            And
                " . $this->getActiveRecordCondition() . "
            Group By s.record $search " . ($multiOrderClause !== '' ? " Order By " . $multiOrderClause : ($order ? " Order By " . $orderExpr . " " : ' Order By ' . $initialOrder1Expr . ' ' . $initialOrderDirection1 . ', ' . $initialOrder2Expr . ' ' . $initialOrderDirection2 . ', ' . $initialOrder3Expr . ' ' . $initialOrderDirection3 . ' ')) . " " . $orderTail . $secondaryOrder . "
        ", $limitstart, $limit);

        try {
            $return = $db->loadObjectList();
        } catch (\RuntimeException $e) {
            echo "<br/>" . $e->getMessage();
            exit;
        }

        if ($calculateTotal) {
            $db->setQuery('SELECT FOUND_ROWS();');
            $this->total = (int) $db->loadResult();
        }
        return $return;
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
                if (
                    $element['name'] != 'bfFakeName'  &&
                    $element['name'] != 'bfFakeName2' &&
                    $element['name'] != 'bfFakeName3' &&
                    $element['name'] != 'bfFakeName4' &&
                    $element['name'] != 'bfFakeName5' &&
                    $element['name'] != 'bfFakeName6'
                ) {
                    $elements[(string) $element['id']] = $element['title'] . ' (' . $element['name'] . ')';
                }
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
                if (
                    $element['name'] != 'bfFakeName'  &&
                    $element['name'] != 'bfFakeName2' &&
                    $element['name'] != 'bfFakeName3' &&
                    $element['name'] != 'bfFakeName4' &&
                    $element['name'] != 'bfFakeName5' &&
                    $element['name'] != 'bfFakeName6'
                ) {
                    $elements[(string) $element['id']] = (string) $element['name'];
                }
            }
        }

        foreach (self::getSystemFieldDefinitions() as $referenceId => $definition) {
            $elements[(string) $referenceId] = (string) $definition['name'];
        }

        return $elements;
    }

    /** @return array<int|string, string> */
    public function getElementLabels()
    {
        $elements = array();
        if ($this->elements) {
            foreach ($this->elements as $element) {
                if (
                    $element['name'] != 'bfFakeName'  &&
                    $element['name'] != 'bfFakeName2' &&
                    $element['name'] != 'bfFakeName3' &&
                    $element['name'] != 'bfFakeName4' &&
                    $element['name'] != 'bfFakeName5' &&
                    $element['name'] != 'bfFakeName6'
                ) {
                    $elements[(string) $element['id']] = (string) $element['title'];
                }
            }
        }

        foreach (self::getSystemFieldDefinitions() as $referenceId => $definition) {
            $elements[(string) $referenceId] = (string) $definition['label'];
        }

        return $elements;
    }

    /** @return array<string, string> */
    public function getEditableElementTypes(): array
    {
        $types = array();

        if ($this->elements) {
            foreach ($this->elements as $element) {
                $referenceId = CastHelper::toString($element['id'] ?? '');
                if ($referenceId === '') {
                    continue;
                }

                switch (CastHelper::toString($element['type'] ?? '')) {
                    case 'Radio Group':
                        $types[$referenceId] = 'radiogroup';
                        break;
                    case 'Select List':
                        $types[$referenceId] = 'select';
                        break;
                    case 'Checkbox Group':
                        $types[$referenceId] = 'checkboxgroup';
                        break;
                    default:
                        $types[$referenceId] = 'text';
                }
            }
        }

        return $types;
    }

    public function shouldSynchronizeSourceDefaultEditableTypes(): bool
    {
        return true;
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
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'title', 'name']))
            ->from($db->quoteName('#__facileforms_forms'))
            ->where($db->quoteName('published') . ' = 1')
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
            ->select($db->quoteName(['type', 'flag1']))
            ->from($db->quoteName('#__facileforms_elements'))
            ->where($db->quoteName('id') . ' = ' . CastHelper::toInt($element_id));
        $db->setQuery($query);
        $result = $db->loadAssoc();
        if (is_array($result)) {
            switch ($result['type']) {
                case 'Radio Group':
                case 'Radio Button':
                case 'Checkbox Group':
                case 'Checkbox':
                case 'Select List':
                    return true;
            }
        }

        return false;
    }

    /**
     * @param mixed $element_id
     * @return array<string>
     */
    public function getGroupDefinition($element_id)
    {
        $return = array();
        $db = RuntimeContextHelper::getDatabase();
        $q1 = $db->getQuery(true)
            ->select($db->quoteName('data2'))
            ->from($db->quoteName('#__facileforms_elements'))
            ->where($db->quoteName('type') . ' NOT IN (' . $db->quote('Radio Button') . ',' . $db->quote('Checkbox') . ')')
            ->where($db->quoteName('id') . ' = ' . CastHelper::toInt($element_id));
        $db->setQuery($q1);
        $result = $db->loadResult();
        if ($result) {

            $result = self::execPHP($result);

            $lines = explode("\n", str_replace("\r", '', $result));
            foreach ($lines as $line) {
                $cols = explode(";", $line);
                if (count($cols) == 3) {
                    $return[$cols[2]] = $cols[1];
                }
            }
            return $return;
        } else {
            $nameQuery = $db->getQuery(true)
                ->select($db->quoteName('name'))
                ->from($db->quoteName('#__facileforms_elements'))
                ->where($db->quoteName('id') . ' = ' . CastHelper::toInt($element_id));
            $db->setQuery($nameQuery);
            $name = $db->loadResult();
            if ($name) {
                $valuesQuery = $db->getQuery(true)
                    ->select($db->quoteName('data1'))
                    ->from($db->quoteName('#__facileforms_elements'))
                    ->where($db->quoteName('type') . ' IN (' . $db->quote('Radio Button') . ',' . $db->quote('Checkbox') . ')')
                    ->where($db->quoteName('name') . ' = ' . $db->quote(trim((string) $name)));
                $db->setQuery($valuesQuery);
                $values = $db->loadColumn();

                foreach ($values as $value) {
                    $return[(string) $value] = '';
                }
            }

            return $return;
        }
    }

    /**
     * Return the exact values marked as selected in a BreezingForms group.
     *
     * The third data2 column is allowed to be empty. Keeping that empty value
     * is essential: a definition such as "1;No;" represents a selected radio
     * option whose submitted value is intentionally empty.
     * @param mixed $element_id
     * @return list<string>
     */
    public function getGroupDefaultValues($element_id): array
    {
        $db = RuntimeContextHelper::getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName('data2'))
            ->from($db->quoteName('#__facileforms_elements'))
            ->where($db->quoteName('type') . ' NOT IN (' . $db->quote('Radio Button') . ',' . $db->quote('Checkbox') . ')')
            ->where($db->quoteName('id') . ' = ' . CastHelper::toInt($element_id));
        $db->setQuery($query);
        $definition = (string) $db->loadResult();

        if ($definition === '') {
            return [];
        }

        $defaults = [];
        $definition = self::execPHP($definition);

        foreach (explode("\n", str_replace("\r", '', $definition)) as $line) {
            $columns = explode(';', $line);

            if (count($columns) !== 3 || (int) trim((string) $columns[0]) !== 1) {
                continue;
            }

            $defaults[] = trim((string) $columns[2]);
        }

        return array_values(array_unique($defaults));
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
        $db = RuntimeContextHelper::getDatabase();
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__facileforms_records'))
            ->set($db->quoteName('user_id') . ' = ' . CastHelper::toInt($user_id))
            ->set($db->quoteName('username') . ' = ' . $db->quote(CastHelper::toString($username)))
            ->set($db->quoteName('user_full_name') . ' = ' . $db->quote(CastHelper::toString($fullname)))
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
            ->delete($db->quoteName('#__facileforms_records'))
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
        if (!$record_id) {
            $username = '-';
            $user_full_name = '-';
            if ((int) (RuntimeContextHelper::getApplication()->getIdentity()->id ?? 0) > 0) {
                $username = (string) (RuntimeContextHelper::getApplication()->getIdentity()->username ?? '');
                $user_full_name = (string) (RuntimeContextHelper::getApplication()->getIdentity()->name ?? '');
            }
            $now = (new Date())->toSql();
            $actor = $this->getEffectiveActor();

            $insertQuery = $db->getQuery(true)
                ->insert($db->quoteName('#__facileforms_records'))
                ->columns($db->quoteName(['submitted', 'form', 'title', 'name', 'ip', 'browser', 'opsys', 'user_id', 'username', 'user_full_name']))
                ->values(implode(',', [
                    $db->quote($now),
                    $db->quote($this->property('id')),
                    $db->quote($this->property('title')),
                    $db->quote($this->property('name')),
                    $db->quote(CastHelper::toString($_SERVER['REMOTE_ADDR'])),
                    $db->quote(Browser::getInstance()->getAgentString()),
                    $db->quote(Browser::getInstance()->getPlatform()),
                    (int) $actor['id'],
                    $db->quote((string) $actor['username']),
                    $db->quote((string) $actor['name']),
                ]));
            $db->setQuery($insertQuery);
            $db->execute();
            $insert_id = CastHelper::toInt($db->insertid());
        } else {
            // Keep BF audit columns in sync when an existing record is edited via CB.
            $actor = $this->getEffectiveActor();
            $modifierId = (int) $actor['id'];
            $modifierName = (string) $actor['name'];

            try {
                $updateQuery = $db->getQuery(true)
                    ->update($db->quoteName('#__facileforms_records'))
                    ->set($db->quoteName('modified_user_id') . ' = ' . $db->quote($modifierId))
                    ->set($db->quoteName('modified') . ' = ' . $db->quote((new Date())->toSql()))
                    ->set($db->quoteName('modified_by') . ' = ' . $db->quote($modifierName))
                    ->where($db->quoteName('id') . ' = ' . $db->quote(CastHelper::toString($record_id)));
                $db->setQuery($updateQuery);
                $db->execute();
            } catch (\Throwable $e) {
                // Backward compatibility: older BF schemas may not have these audit columns.
            }
        }
        foreach ($cleaned_values as $id => $value) {
            $isGroup = $this->isGroup($id);

            if (!is_array($value) && !$isGroup) {
                $elemInfoQuery = $db->getQuery(true)
                    ->select($db->quoteName(['title', 'name', 'type']))
                    ->from($db->quoteName('#__facileforms_elements'))
                    ->where($db->quoteName('id') . ' = ' . (int) $id);
                $db->setQuery($elemInfoQuery);
                $the_element = $db->loadAssoc();
                if ($insert_id) {
                    $subInsert = $db->getQuery(true)
                        ->insert($db->quoteName('#__facileforms_subrecords'))
                        ->columns($db->quoteName(['record', 'value', 'element', 'title', 'name', 'type']))
                        ->values(implode(',', [
                            CastHelper::toInt($insert_id),
                            $db->quote(CastHelper::toString($value)),
                            $db->quote($id),
                            $db->quote($the_element['title'] ?? null),
                            $db->quote($the_element['name'] ?? null),
                            $db->quote($the_element['type'] ?? null),
                        ]));
                    $db->setQuery($subInsert);
                    $db->execute();
                } else {
                    $subDelete = $db->getQuery(true)
                        ->delete($db->quoteName('#__facileforms_subrecords'))
                        ->where($db->quoteName('element') . ' = ' . $db->quote($id))
                        ->where($db->quoteName('record') . ' = ' . (int) $record_id);
                    $db->setQuery($subDelete);
                    $db->execute();
                    $subInsert = $db->getQuery(true)
                        ->insert($db->quoteName('#__facileforms_subrecords'))
                        ->columns($db->quoteName(['record', 'value', 'element', 'title', 'name', 'type']))
                        ->values(implode(',', [
                            (int) $record_id,
                            $db->quote(CastHelper::toString($value)),
                            $db->quote($id),
                            $db->quote($the_element['title'] ?? null),
                            $db->quote($the_element['name'] ?? null),
                            $db->quote($the_element['type'] ?? null),
                        ]));
                    $db->setQuery($subInsert);
                    $db->execute();
                }
            } else {
                if ($insert_id) {
                    $record_id = $insert_id;
                }
                // assuming comma seperated value if defined as group but no array based group value given
                if ($isGroup && !is_array($value)) {
                    $ex = explode(',', CastHelper::toString($value));
                    $value = array();
                    foreach ($ex as $content) {
                        $value[] = trim($content);
                    }
                }
                $value = array_values(array_filter(
                    array_map(static fn($item): string => trim(CastHelper::toString($item)), (array) $value),
                    static fn(string $item): bool => $item !== '' && $item !== 'cbGroupMark'
                ));
                $groupdef = $this->getGroupDefinition($id);
                $selectedGroupValues = self::getSelectedGroupValues($groupdef, $value);
                $elemInfoQuery2 = $db->getQuery(true)
                    ->select($db->quoteName(['title', 'name', 'type']))
                    ->from($db->quoteName('#__facileforms_elements'))
                    ->where($db->quoteName('id') . ' = ' . (int) $id);
                $db->setQuery($elemInfoQuery2);
                $the_element = $db->loadAssoc();

                $replaceQuery = $db->getQuery(true)
                    ->delete($db->quoteName('#__facileforms_subrecords'))
                    ->where($db->quoteName('record') . ' = ' . CastHelper::toInt($record_id));

                if (in_array((string) ($the_element['type'] ?? ''), ['Radio Button', 'Checkbox'], true)) {
                    $replaceQuery->where($db->quoteName('name') . ' = ' . $db->quote($the_element['name'] ?? null));
                } else {
                    $replaceQuery->where($db->quoteName('element') . ' = ' . (int) $id);
                }

                $db->setQuery($replaceQuery);
                $db->execute();

                if ($selectedGroupValues !== []) {
                    $insertQuery = $db->getQuery(true)
                        ->insert($db->quoteName('#__facileforms_subrecords'))
                        ->columns($db->quoteName(['value', 'record', 'element', 'title', 'name', 'type']));

                    foreach ($selectedGroupValues as $groupValue) {
                        $insertQuery->values(implode(',', [
                            $db->quote($groupValue),
                            CastHelper::toInt($record_id),
                            (int) $id,
                            $db->quote($the_element['title'] ?? null),
                            $db->quote($the_element['name'] ?? null),
                            $db->quote($the_element['type'] ?? null),
                        ]));
                    }

                    $db->setQuery($insertQuery);
                    $db->execute();
                }
            }
        }

        if ($insert_id) {
            return $insert_id;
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
        if (count($items)) {
            // Defence in depth: an owner-scoped delete right must also be
            // enforced by the row filter, not only by the session permission
            // set. Narrow the id list to rows the user actually owns first, so
            // the subrecord/file cleanup below cannot touch foreign records.
            if ($restrictToUserId !== null) {
                $ownedQuery = $db->getQuery(true)
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__facileforms_records'))
                    ->where($db->quoteName('id') . ' IN (' . implode(',', $items) . ')')
                    ->where($db->quoteName('user_id') . ' = ' . (int) $restrictToUserId);
                $db->setQuery($ownedQuery);
                $items = array_map(CastHelper::toInt(...), (array) $db->loadColumn());

                if ($items === []) {
                    return true;
                }
            }

            $idList = implode(',', $items);
            $delRecords = $db->getQuery(true)
                ->delete($db->quoteName('#__facileforms_records'))
                ->where($db->quoteName('id') . ' IN (' . $idList . ')');
            $db->setQuery($delRecords);
            $db->execute();
            $filesQuery = $db->getQuery(true)
                ->select($db->quoteName('value'))
                ->from($db->quoteName('#__facileforms_subrecords'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('File Upload'))
                ->where($db->quoteName('record') . ' IN (' . $idList . ')');
            $db->setQuery($filesQuery);
            $files = $db->loadColumn();

            foreach ($files as $file) {
                $_values = explode("\n", (string) $file);
                foreach ($_values as $_value) {
                    if (strpos(strtolower($_value), '{cbsite}') === 0) {
                        $_value = str_replace(array('{cbsite}', '{CBSite}'), array(JPATH_SITE, JPATH_SITE), $_value);
                    }
                    if (file_exists($_value)) {
                        File::delete($_value);
                    }
                }
            }
            $delSubs = $db->getQuery(true)
                ->delete($db->quoteName('#__facileforms_subrecords'))
                ->where($db->quoteName('record') . ' IN (' . $idList . ')');
            $db->setQuery($delSubs);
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
        $db = RuntimeContextHelper::getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__facileforms_records'))
            ->where($db->quoteName('id') . ' = ' . CastHelper::toInt($record_id))
            ->where($db->quoteName('user_id') . ' = ' . CastHelper::toInt($user_id));
        $db->setQuery($query);
        return $db->loadResult() !== null ? true : false;
    }

    /** @return array<mixed> */
    private function getRecordColumns(): array
    {
        if ($this->recordColumns !== null) {
            return $this->recordColumns;
        }

        try {
            $columns = RuntimeContextHelper::getDatabase()->getTableColumns('#__facileforms_records', false);
        } catch (\Throwable $e) {
            $columns = [];
        }

        $normalized = [];
        foreach ((array) $columns as $columnName => $_definition) {
            $normalized[strtolower((string) $columnName)] = true;
        }

        $this->recordColumns = $normalized;

        return $this->recordColumns;
    }

    private function hasRecordColumn(string $columnName): bool
    {
        return isset($this->getRecordColumns()[strtolower($columnName)]);
    }

    /**
     * BreezingForms NG keeps the status of a record in the Joomla `state`
     * column (1 published, 2 archived, -2 trashed). Versions released before
     * its records trash use the `archived` flag instead. Both schemas are
     * supported on purpose, the column present in the table decides.
     */
    private function usesRecordStateColumn(): bool
    {
        return $this->hasRecordColumn('state');
    }

    private function getActiveRecordCondition(): string
    {
        return $this->usesRecordStateColumn() ? 'r.state = 1' : 'r.archived = 0';
    }

    private function getArchivedRecordSelect(): string
    {
        return $this->usesRecordStateColumn() ? '(r.state = 2)' : 'r.archived';
    }

    private function buildRecordColumnSelect(string $columnName, string $fallbackSql): string
    {
        if ($this->hasRecordColumn($columnName)) {
            return 'r.' . $columnName;
        }

        return $fallbackSql;
    }
}
