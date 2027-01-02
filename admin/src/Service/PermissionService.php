<?php

namespace CB\Component\Contentbuilderng\Administrator\Service;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\PackedDataHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use CB\Component\Contentbuilderng\Site\Helper\PreviewLinkHelper;

class PermissionService
{
    /**
     * Marks the form/record the stored permission set was computed for, so a
     * later request cannot reuse it against a different target.
     */
    private const CONTEXT_KEY = '__cb_context';

    /**
     * Request-scoped marker telling checkPermissions() which form scope the
     * permission set was just armed under.
     */
    private const SCOPE_INPUT_KEY = 'cb_permission_scope_form_id';

    public function __construct(
        private readonly CMSApplicationInterface $app,
        private readonly DatabaseInterface $db,
        private readonly FormResolverService $formResolverService,
    ) {
    }

    public static function createFromRuntimeContext(): self
    {
        $app = RuntimeContextHelper::getApplication();
        $db = RuntimeContextHelper::getDatabase();

        return new self($app, $db, new FormResolverService($app));
    }

    private function getApp(): CMSApplication
    {
        if (!$this->app instanceof CMSApplication) {
            throw new \RuntimeException('Unexpected application instance');
        }

        return $this->app;
    }

    private function getDatabase(): DatabaseInterface
    {
        return $this->db;
    }

    /** @return \Joomla\Input\Input */
    private function getInput()
    {
        return $this->getApp()->getInput();
    }

    private function getCurrentUserId(): int
    {
        return (int) ($this->getApp()->getIdentity()->id ?? 0);
    }

    /**
     * @return int[]
     */
    private function getEffectiveGroupIds(): array
    {
        $groupIds = array_map(CastHelper::toInt(...), Access::getGroupsByUser($this->getCurrentUserId()));

        if ($groupIds === []) {
            return [];
        }

        static $parentByGroupId = null;

        if ($parentByGroupId === null) {
            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->select([
                    $db->quoteName('id'),
                    $db->quoteName('parent_id'),
                ])
                ->from($db->quoteName('#__usergroups'));
            $db->setQuery($query);
            $rows = $db->loadAssocList() ?: [];

            $parentByGroupId = [];
            foreach ($rows as $row) {
                $groupId = (int) ($row['id'] ?? 0);
                if ($groupId < 1) {
                    continue;
                }

                $parentByGroupId[$groupId] = (int) ($row['parent_id'] ?? 0);
            }
        }

        $effectiveGroupIds = [];
        foreach ($groupIds as $groupId) {
            while ($groupId > 0 && !isset($effectiveGroupIds[$groupId])) {
                $effectiveGroupIds[$groupId] = true;
                $groupId = $parentByGroupId[$groupId] ?? 0;
            }
        }

        return array_map(CastHelper::toInt(...), array_keys($effectiveGroupIds));
    }

    /**
     * Session key holding a computed permission set.
     *
     * Scoped by form id on purpose: a single unscoped key let a permission set
     * computed for form A authorise an action targeting form B on a later
     * request (the caller only had to skip setPermissions()).
     */
    private function permissionKey(int $formId, string $suffix): string
    {
        return 'com_contentbuilderng.permissions' . $suffix . '.' . $formId;
    }

    /**
     * Scope checkPermissions() must look the stored set up under.
     *
     * Normally the request's form id, but direct-storage mode dispatches with
     * id=0 and resolves the backing form from storage_id — so setPermissions()
     * publishes the scope it actually used, and that wins.
     */
    private function requestScopeFormId(): int
    {
        $input = $this->getInput();
        $published = (int) $input->getInt(self::SCOPE_INPUT_KEY, -1);

        return $published >= 0 ? $published : (int) $input->getInt('id', 0);
    }

    /**
     * Record ids the *current* request is acting on, normalised for comparison.
     *
     * @return list<int>
     */
    private function requestRecordIds(): array
    {
        $input = $this->getInput();

        // A nested value is never part of the granted set, so it is refused instead of dropped.
        $ids = array_map(
            static fn(mixed $id): int => is_array($id) ? PHP_INT_MAX : CastHelper::toInt($id),
            (array) $input->get('cid', [], 'array')
        );
        $ids = array_values(array_filter($ids, static fn(int $id): bool => $id > 0));

        if ($ids === []) {
            $single = (int) $input->getInt('record_id', 0);

            if ($single > 0) {
                $ids = [$single];
            }
        }

        sort($ids);

        return $ids;
    }

    /**
     * @return list<int>
     */
    private static function normaliseRecordIds(mixed $recordId): array
    {
        $ids = is_array($recordId) ? $recordId : [$recordId];
        $ids = array_map(CastHelper::toInt(...), $ids);
        $ids = array_values(array_filter($ids, static fn(int $id): bool => $id > 0));

        sort($ids);

        return $ids;
    }

    /**
     * Refuses a permission set that was not computed for what this request is
     * actually touching.
     *
     * Without this, a caller that reads the session without calling
     * setPermissions() first (or that re-uses a set computed for another
     * record) authorises an action against the wrong target — the record-level
     * ownership branch below would validate the *previous* record id.
     *
     * @param array<mixed> $permissions
     */
    private function contextMatchesRequest(array $permissions, int $requestFormId): bool
    {
        $context = $permissions[self::CONTEXT_KEY] ?? null;

        if (!is_array($context)) {
            return false;
        }

        // Direct-storage mode dispatches without a form id; the key lookup has
        // already scoped the set in that case.
        if ($requestFormId > 0 && CastHelper::toInt($context['form_id'] ?? -1) !== $requestFormId) {
            return false;
        }

        // null means "any record of this scope" (signed admin storage preview).
        if (!array_key_exists('record_ids', $context) || $context['record_ids'] === null) {
            return true;
        }

        $requested = $this->requestRecordIds();

        if ($requested === []) {
            return true;
        }

        $granted = self::normaliseRecordIds($context['record_ids']);

        // Every record this request targets must have been part of the set.
        return array_diff($requested, $granted) === [];
    }

    /**
     * @param mixed $formId
     * @param mixed $recordId
     */
    public function setPermissions($formId, $recordId = 0, string $suffix = ''): void
    {
        /** @var CMSApplication $app */
        $app = $this->getApp();
        $session = $app->getSession();
        $key = $this->permissionKey(CastHelper::toInt($formId), $suffix);
        $this->getInput()->set(self::SCOPE_INPUT_KEY, CastHelper::toInt($formId));
        $isAdminPreview = $this->isSignedAdminPreviewRequest(CastHelper::toInt($formId)) || \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active(CastHelper::toInt($formId));
        $formPublishedClause = $isAdminPreview ? '' : ' And published = 1';

        $session->remove($key);

        $db = $this->getDatabase();

        $query = $db->getQuery(true)
            ->select([
                $db->quoteName('type'),
                $db->quoteName('reference_id'),
            ])
            ->from($db->quoteName('#__contentbuilderng_forms'))
            ->where($db->quoteName('id') . ' = ' . CastHelper::toInt($formId));
        if (!$isAdminPreview) {
            $query->where($db->quoteName('published') . ' = 1');
        }
        $db->setQuery($query);
        $type = $db->loadAssoc();

        // Contrat pour tout type de source custom (dans
        // JPATH_SITE . '/media/contentbuilderng/types/') qui implémente
        // getNumRecordsQuery(): la chaîne SQL brute renvoyée est injectée
        // telle quelle comme sous-requête scalaire dans le SELECT de la
        // requête plus bas, qui joint déjà #__contentbuilderng_forms,
        // #__contentbuilderng_users et éventuellement
        // #__contentbuilderng_records — toutes avec leur propre colonne "id".
        // Toute colonne référencée dans cette sous-requête (notamment "id")
        // DOIT être qualifiée par son nom de table, sinon MySQL peut la
        // résoudre de façon ambiguë contre les tables de la requête englobante
        // au lieu de la table de la sous-requête (cf. le correctif appliqué à
        // contentbuilderng_com_contentbuilderng::getNumRecordsQuery() et
        // contentbuilderng_com_breezingformsng::getNumRecordsQuery()).
        $numRecordsQuery = '';

        // The type is part of an included file path: letters, digits and underscores only.
        if (is_array($type) && preg_match('/^[A-Za-z0-9_]+$/', (string) $type['type']) === 1) {
            $referenceId = $type['reference_id'];
            $resolvedType = $type['type'];
            $_type = $resolvedType;

            if (file_exists(JPATH_ADMINISTRATOR . '/components/com_contentbuilderng/src/types/' . $resolvedType . '.php')) {
                require_once JPATH_ADMINISTRATOR . '/components/com_contentbuilderng/src/types/' . $resolvedType . '.php';
                $class = 'CB\\Component\\Contentbuilderng\\Administrator\\types\\contentbuilderng_' . $resolvedType;

                if (class_exists($class)) {
                    $numRecordsQuery = $class::getNumRecordsQuery($referenceId, $this->getCurrentUserId());
                }
            } elseif (file_exists(JPATH_SITE . '/media/contentbuilderng/types/' . $resolvedType . '.php')) {
                require_once JPATH_SITE . '/media/contentbuilderng/types/' . $resolvedType . '.php';
                $class = 'contentbuilderng_' . $resolvedType;

                if (class_exists($class)) {
                    $numRecordsQuery = $class::getNumRecordsQuery($referenceId, $this->getCurrentUserId());
                }
            }
        }

        $query = $db->getQuery(true)
            ->select([
                $db->quoteName('forms.config'),
                $db->quoteName('forms.verification_required_view'),
                $db->quoteName('forms.verification_required_new'),
                $db->quoteName('forms.verification_required_edit'),
                $db->quoteName('forms.verification_days_view'),
                $db->quoteName('forms.verification_days_new'),
                $db->quoteName('forms.verification_days_edit'),
                $db->quoteName('forms.verification_url_view'),
                $db->quoteName('forms.verification_url_new'),
                $db->quoteName('forms.verification_url_edit'),
                $db->quoteName('contentbuilderng_users.userid'),
                $db->quoteName('forms.limit_add'),
                $db->quoteName('forms.limit_edit'),
                ($numRecordsQuery ? '(' . $numRecordsQuery . ')' : "'0'") . ' AS ' . $db->quoteName('amount_records'),
                $db->quoteName('contentbuilderng_users.verified_view'),
                $db->quoteName('contentbuilderng_users.verified_new'),
                $db->quoteName('contentbuilderng_users.verified_edit'),
                $db->quoteName('contentbuilderng_users.verification_date_view'),
                $db->quoteName('contentbuilderng_users.verification_date_new'),
                $db->quoteName('contentbuilderng_users.verification_date_edit'),
                $db->quoteName('contentbuilderng_users.limit_add', 'user_limit_add'),
                $db->quoteName('contentbuilderng_users.limit_edit', 'user_limit_edit'),
                $db->quoteName('contentbuilderng_users.published'),
                ($recordId && !is_array($recordId)) ? $db->quoteName('contentbuilderng_records.edited') : "'0' AS " . $db->quoteName('edited'),
            ])
            ->from($db->quoteName('#__contentbuilderng_forms', 'forms'))
            ->join(
                'LEFT',
                $db->quoteName('#__contentbuilderng_users', 'contentbuilderng_users')
                . ' ON (' . $db->quoteName('contentbuilderng_users.form_id') . ' = ' . $db->quoteName('forms.id')
                . ' AND ' . $db->quoteName('contentbuilderng_users.userid') . ' = ' . $this->getCurrentUserId() . ')'
            )
            ->where($db->quoteName('forms.id') . ' = ' . CastHelper::toInt($formId));
        if ($recordId && !is_array($recordId)) {
            $query->join(
                'LEFT',
                $db->quoteName('#__contentbuilderng_records', 'contentbuilderng_records')
                . ' ON (' . $db->quoteName('contentbuilderng_records.type') . ' = ' . $db->quote(isset($_type) ? $_type : '')
                . ' AND ' . $db->quoteName('contentbuilderng_records.reference_id') . ' = ' . $db->quoteName('forms.reference_id')
                . ' AND ' . $db->quoteName('contentbuilderng_records.record_id') . ' = ' . $db->quote(CastHelper::toString($recordId)) . ')'
            );
        }
        if (!$isAdminPreview) {
            $query->where($db->quoteName('forms.published') . ' = 1');
        }
        $db->setQuery($query);
        $result = $db->loadAssoc();

        if (!is_array($result)) {
            $permissions = [
                'published' => false,
                'limit_edit' => false,
                'limit_add' => false,
                'verify_view' => false,
                'verify_new' => false,
                'verify_edit' => false,
                self::CONTEXT_KEY => [
                    'form_id'    => CastHelper::toInt($formId),
                    'record_ids' => self::normaliseRecordIds($recordId),
                ],
            ];
            $session->set($key, $permissions);

            return;
        }

        $config = PackedDataHelper::decodePackedData($result['config'] ?? '', [], true);

        if (!is_array($config)) {
            $config = [];
        }

        /** @var array<int|string, mixed> $permissions */
        $permissions = [];
        $permissions['published'] = true;

        if (($result['published'] ?? null) !== null && !(bool) $result['published']) {
            $permissions['published'] = false;
        }

        $permissions['limit_edit'] = true;

        if ((int) ($result['limit_edit'] ?? 0) > 0 && (int) ($result['user_limit_edit'] ?? 0) > 0 && (int) ($result['edited'] ?? 0) >= (int) ($result['user_limit_edit'] ?? 0)) {
            $permissions['limit_edit'] = false;
        } elseif ((int) ($result['limit_edit'] ?? 0) > 0 && (int) ($result['user_limit_edit'] ?? 0) <= 0 && (int) ($result['edited'] ?? 0) >= (int) ($result['limit_edit'] ?? 0)) {
            $permissions['limit_edit'] = false;
        }

        $permissions['limit_add'] = true;

        if ((int) ($result['limit_add'] ?? 0) > 0 && (int) ($result['user_limit_add'] ?? 0) > 0 && (int) ($result['amount_records'] ?? 0) >= (int) ($result['user_limit_add'] ?? 0)) {
            $permissions['limit_add'] = false;
        } elseif ((int) ($result['limit_add'] ?? 0) > 0 && (int) ($result['user_limit_add'] ?? 0) <= 0 && (int) ($result['amount_records'] ?? 0) >= (int) ($result['limit_add'] ?? 0)) {
            $permissions['limit_add'] = false;
        }

        $jdate = (new Date());
        $permissions['verify_view'] = $this->resolveVerificationPermission('view', $result, $jdate->toSql());
        $permissions['verify_new'] = $this->resolveVerificationPermission('new', $result, $jdate->toSql());
        $permissions['verify_edit'] = $this->resolveVerificationPermission('edit', $result, $jdate->toSql());

        $ownConfig = is_array($config['own' . $suffix] ?? null) ? $config['own' . $suffix] : [];
        $ownPermissions = [];

        foreach (['view', 'edit', 'delete', 'state', 'publish', 'fullarticle', 'language', 'rating', 'api', 'listaccess', 'new'] as $action) {
            if (!empty($ownConfig[$action])) {
                $ownPermissions[$action] = ['own' => true, 'form_id' => $formId, 'record_id' => $recordId];
            }
        }

        if ($ownPermissions !== []) {
            $permissions['own' . $suffix] = $ownPermissions;
        }

        $groups = $this->getEffectiveGroupIds();
        $groupsConfig = is_array($config['permissions' . $suffix] ?? null) ? $config['permissions' . $suffix] : [];

        foreach ($groups as $group) {
            $groupConfig = is_array($groupsConfig[$group] ?? null) ? $groupsConfig[$group] : [];
            $groupPermissions = [];

            foreach (['view', 'new', 'edit', 'delete', 'state', 'publish', 'fullarticle', 'language', 'rating', 'export', 'api', 'stats', 'listaccess'] as $action) {
                if ($action === 'export' && $suffix !== '_fe') {
                    continue;
                }
                if (!empty($groupConfig[$action])) {
                    $groupPermissions[$action] = true;
                }
            }

            if ($groupPermissions !== []) {
                $permissions[$group] = $groupPermissions;
            }
        }

        $permissions[self::CONTEXT_KEY] = [
            'form_id'    => CastHelper::toInt($formId),
            'record_ids' => self::normaliseRecordIds($recordId),
        ];

        $session->set($key, $permissions);
    }

    /**
     * @param string $action
     * @param string $errorMsg
     * @return mixed
     */
    public function checkPermissions($action, $errorMsg, string $suffix = '', bool $auth = false)
    {
        $allowed = false;
        /** @var CMSApplication $app */
        $app = $this->getApp();
        $session = $app->getSession();
        $currentSessionId = $session->getId();
        $requestFormId = $this->requestScopeFormId();
        $key = $this->permissionKey($requestFormId, $suffix);
        $permissions = (array) $session->get($key, []);

        if (!$this->contextMatchesRequest($permissions, $requestFormId)) {
            return $this->deny($errorMsg, $auth);
        }

        $publishedReturn = $permissions['published'] ?? false;

        if (!$publishedReturn) {
            return $this->deny($errorMsg, $auth);
        }

        if ($action === 'edit' && !($permissions['limit_edit'] ?? false)) {
            return $this->deny($errorMsg, $auth);
        }

        if ($action === 'new' && !($permissions['limit_add'] ?? false)) {
            return $this->deny($errorMsg, $auth);
        }

        if (in_array($action, ['edit', 'new', 'view', 'delete'], true)) {
            $myAction = $action === 'delete' ? 'edit' : $action;
            $verifyReturn = $permissions['verify_' . $myAction] ?? false;

            if ($verifyReturn !== true) {
                if ($verifyReturn === false) {
                    return $this->deny($errorMsg, $auth);
                }

                if (is_string($verifyReturn)) {
                    if ($auth) {
                        return false;
                    }

                    $app->redirect($verifyReturn);
                }
            }
        }

        $gids = $this->getEffectiveGroupIds();

        foreach ($permissions as $groupId => $groupAction) {
            if (is_array($groupAction) && !empty($groupAction[$action]) && in_array($groupId, $gids, true)) {
                $allowed = true;
                break;
            }
        }

        $ownPermissions = $permissions['own' . $suffix] ?? null;

        if (!$allowed && is_array($ownPermissions) && isset($ownPermissions[$action])) {
            $userReturn = $ownPermissions[$action];

            if (is_array($userReturn) && !empty($userReturn['own'])) {
                $db = $this->getDatabase();
                /** @var array<int, array<string, mixed>|null> $typeref */
                static $typeref = [];

                if (isset($typeref[CastHelper::toInt($userReturn['form_id'])]) && is_array($typeref[CastHelper::toInt($userReturn['form_id'])])) {
                    $typerefid = $typeref[CastHelper::toInt($userReturn['form_id'])];
                } else {
                    $query = $db->getQuery(true)
                        ->select([
                            $db->quoteName('type'),
                            $db->quoteName('reference_id'),
                        ])
                        ->from($db->quoteName('#__contentbuilderng_forms'))
                        ->where($db->quoteName('id') . ' = ' . CastHelper::toInt($userReturn['form_id']));
                    $db->setQuery($query);
                    $typerefid = $db->loadAssoc();
                    $typeref[CastHelper::toInt($userReturn['form_id'])] = $typerefid;
                }

                if (is_array($typerefid)) {
                    $form = $this->formResolverService->getForm($typerefid['type'], $typerefid['reference_id']);

                    if ($form && !isset($userReturn['record_id'])) {
                        $allowed = in_array($action, ['new', 'listaccess'], true);
                    } elseif (is_array($userReturn['record_id'])) {
                        foreach ($userReturn['record_id'] as $recid) {
                            $query = $db->getQuery(true)
                                ->select($db->quoteName('session_id'))
                                ->from($db->quoteName('#__contentbuilderng_records'))
                                ->where($db->quoteName('record_id') . ' = ' . $db->quote(CastHelper::toString($recid)))
                                ->where($db->quoteName('type') . ' = ' . $db->quote(CastHelper::toString($typerefid['type'])))
                                ->where($db->quoteName('reference_id') . ' = ' . $db->quote(CastHelper::toString($typerefid['reference_id'])));
                            $db->setQuery($query);
                            $sessionId = $db->loadResult();

                            if ($form && $sessionId != $currentSessionId && !$form->isOwner($this->getCurrentUserId(), $recid)) {
                                $allowed = false;
                                break;
                            }

                            $allowed = true;
                        }
                    } else {
                        $query = $db->getQuery(true)
                            ->select($db->quoteName('session_id'))
                            ->from($db->quoteName('#__contentbuilderng_records'))
                            ->where($db->quoteName('record_id') . ' = ' . $db->quote(CastHelper::toString($userReturn['record_id'])))
                            ->where($db->quoteName('type') . ' = ' . $db->quote(CastHelper::toString($typerefid['type'])))
                            ->where($db->quoteName('reference_id') . ' = ' . $db->quote(CastHelper::toString($typerefid['reference_id'])));
                        $db->setQuery($query);
                        $sessionId = $db->loadResult();

                        if (
                            $form
                            && (
                                (CastHelper::toString($userReturn['record_id']) === '0' || $userReturn['record_id'] == false)
                                    ? in_array($action, ['new', 'listaccess'], true)
                                    : ($sessionId == $currentSessionId || ($this->getCurrentUserId() > 0 && $form->isOwner($this->getCurrentUserId(), $userReturn['record_id'])))
                            )
                        ) {
                            $allowed = true;
                        }
                    }
                }
            }
        }

        if (!$allowed) {
            if ($auth) {
                return false;
            }

            $actionLabel = $action ?: 'action';
            $recordId = $this->getInput()->getInt('record_id', 0);
            $formId = $this->getInput()->getInt('id', 0);
            $details = [];

            if ($formId) {
                $details[] = 'formulaire #' . $formId;
            }

            if ($recordId) {
                $details[] = 'enregistrement #' . $recordId;
            }

            $context = $details ? ' (' . implode(', ', $details) . ')' : '';
            $fallbackMsg = 'Accès refusé : vous n’avez pas l’autorisation pour l’action "' . $actionLabel . '"' . $context . '.';
            $msg = trim((string) $errorMsg) !== '' ? $errorMsg : $fallbackMsg;
            $this->getApp()->enqueueMessage($msg, 'error');
            throw new NotAllowed($msg, 403);
        }

        return $auth ? true : $allowed;
    }

    /**
     * Raw permission set stored for a form, for callers that need to inspect
     * the "own" matrix rather than authorise a single action.
     *
     * Prefer authorize()/authorizeFe(); this exists because the list, details
     * and edit templates render per-row controls from the matrix directly.
     *
     * @param int|null $formId Null resolves the scope from the current request,
     *                         which is what callers almost always want (it also
     *                         handles direct-storage mode, where the request
     *                         carries storage_id instead of a form id).
     *
     * @return array<mixed>
     */
    public function getStoredPermissions(?int $formId = null, string $suffix = '_fe'): array
    {
        $formId ??= $this->requestScopeFormId();

        return (array) $this->getApp()->getSession()->get($this->permissionKey($formId, $suffix), []);
    }

    /**
     * True when the action is granted by one of the user's groups, i.e. it is
     * NOT limited to records the user owns.
     *
     * Lets write paths add an owner filter in SQL instead of trusting the
     * session set alone.
     */
    public function hasGroupGrant(string $action, ?int $formId = null, string $suffix = ''): bool
    {
        $permissions = $this->getStoredPermissions($formId, $suffix);
        $groupIds = $this->getEffectiveGroupIds();

        foreach ($permissions as $groupId => $groupActions) {
            if (!is_array($groupActions)) {
                continue;
            }

            if (!empty($groupActions[$action]) && in_array((int) $groupId, $groupIds, true)) {
                return true;
            }
        }

        return false;
    }

    /** @param string $action */
    public function authorize($action): bool
    {
        return (bool) $this->checkPermissions($action, '', '', true);
    }

    /** @param string $action */
    public function authorizeFe($action): bool
    {
        return (bool) $this->checkPermissions($action, '', '_fe', true);
    }

    public function setStoragePreviewPermissions(int $storageId, string $suffix = '_fe'): void
    {
        if ($storageId < 1) {
            return;
        }

        $app = $this->getApp();
        $session = $app->getSession();
        // Direct-storage preview dispatches with id=0, so the set is stored
        // under the same scope checkPermissions() will look it up with.
        $key = $this->permissionKey(0, $suffix);

        $permissions = [
            'published' => true,
            'limit_edit' => true,
            'limit_add' => true,
            'verify_view' => true,
            'verify_new' => true,
            'verify_edit' => true,
            'own' . $suffix => [
                'view' => ['own' => true, 'form_id' => 0, 'record_id' => 0],
                'new' => ['own' => true, 'form_id' => 0, 'record_id' => 0],
                'edit' => ['own' => true, 'form_id' => 0, 'record_id' => 0],
                'listaccess' => ['own' => true, 'form_id' => 0, 'record_id' => 0],
            ],
        ];

        foreach ($this->getEffectiveGroupIds() as $groupId) {
            $permissions[(int) $groupId] = [
                'view' => true,
                'new' => true,
                'edit' => true,
                'listaccess' => true,
                'stats' => true,
            ];
        }

        // The signed preview covers the whole storage, so no record allow-list
        // can be enumerated here: null marks the scope as record-agnostic.
        $permissions[self::CONTEXT_KEY] = [
            'form_id'    => 0,
            'record_ids' => null,
        ];

        $this->getInput()->set(self::SCOPE_INPUT_KEY, 0);
        $session->set($key, $permissions);
    }

    private function isSignedAdminPreviewRequest(int $formId): bool
    {
        $app = $this->getApp();
        $input = $app->getInput();

        if ($formId < 1 || !$input->getBool('cb_preview', false)) {
            return false;
        }

        $until = (int) $input->getInt('cb_preview_until', 0);
        $sig = trim((string) $input->getString('cb_preview_sig', ''));

        if ($until < time() || $sig === '') {
            return false;
        }

        $secret = CastHelper::toString($app->get('secret'));

        if ($secret === '') {
            return false;
        }

        $actorId = (int) $input->getInt('cb_preview_actor_id', 0);
        $actorName = trim((string) $input->getString('cb_preview_actor_name', ''));
        $userId = (int) $input->getInt('cb_preview_user_id', 0);
        if ($userId < 1) {
            return false;
        }

        $payload = PreviewLinkHelper::buildPayload((string) $formId, $until, $actorId, $actorName, $userId);

        return hash_equals(hash_hmac('sha256', $payload, $secret), $sig);
    }

    /**
     * @param array<mixed> $result
     * @return bool|string
     */
    private function resolveVerificationPermission(string $action, array $result, string $nowSql)
    {
        $permissionKey = 'verification_required_' . $action;

        if (empty($result[$permissionKey])) {
            return true;
        }

        $verificationDays = (float) CastHelper::toString($result['verification_days_' . $action] ?? 0);
        $days = $verificationDays * 86400;
        $date = !empty($result['verification_date_' . $action]) ? strtotime(CastHelper::toString($result['verification_date_' . $action])) : 0;
        $validUntil = $date + $days;
        $now = strtotime($nowSql);
        $verified = !empty($result['verified_' . $action]);
        $url = trim(CastHelper::toString($result['verification_url_' . $action] ?? ''));

        if ($verified && ($now < $validUntil || $verificationDays <= 0)) {
            return true;
        }

        return $url !== '' ? $url : false;
    }

    /** @return false */
    private function deny(string $errorMsg, bool $auth)
    {
        if ($auth) {
            return false;
        }

        $this->getApp()->enqueueMessage($errorMsg, 'error');
        throw new NotAllowed($errorMsg, 403);
    }
}
