<?php

/**
 * @package     ContentBuilderNG
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
*/

namespace CB\Component\Contentbuilderng\Site\Controller;

// No direct access
\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\Database\DatabaseInterface;
use CB\Component\Contentbuilderng\Site\Helper\MenuParamHelper;
use CB\Component\Contentbuilderng\Site\Helper\PreviewLinkHelper;
use CB\Component\Contentbuilderng\Site\Helper\PreviewThemeHelper;
use CB\Component\Contentbuilderng\Site\Model\EditModel;
use CB\Component\Contentbuilderng\Site\Service\EmbeddedListContextService;
use CB\Component\Contentbuilderng\Site\Service\EmbeddedListActionFilterService;
use CB\Component\Contentbuilderng\Administrator\Extension\ContentbuilderngComponent;
use CB\Component\Contentbuilderng\Administrator\Service\DirectStorageFormProvisioningService;
use CB\Component\Contentbuilderng\Administrator\Service\PermissionService;
use CB\Component\Contentbuilderng\Administrator\Controller\Traits\SafeErrorMessageTrait;
use CB\Component\Contentbuilderng\Administrator\Helper\Logger;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\ListLimitHelper;

class ListController extends BaseController
{
    use SafeErrorMessageTrait;

    private function getDatabase(): DatabaseInterface
    {
        return RuntimeContextHelper::getDatabase();
    }

    private function getPermissionService(): PermissionService
    {
        return PermissionService::createFromRuntimeContext();
    }

    private function getDirectStorageFormProvisioningService(): DirectStorageFormProvisioningService
    {
        $component = RuntimeContextHelper::getApplication()->bootComponent('com_contentbuilderng');

        if (!$component instanceof ContentbuilderngComponent) {
            throw new \RuntimeException('Unexpected component instance');
        }

        return $component->getContainer()->get(DirectStorageFormProvisioningService::class);
    }

    /**
     * Recomputes the permission set for the form and the records this request
     * actually targets.
     *
     * These list actions used to authorise straight off the session, i.e.
     * against whatever form/record the *previous* page had armed — letting a
     * user act on records they never had rights on.
     */
    private function armPermissionsForSelection(): void
    {
        $formId = (int) $this->input->getInt('id', 0);
        $storageId = (int) $this->input->getInt('storage_id', 0);

        // Direct-storage mode dispatches with storage_id and no form id; the
        // permissions still have to be computed against the backing form, as
        // display() does.
        if ($formId <= 0 && $storageId > 0) {
            $formId = (int) $this->getDirectStorageFormProvisioningService()->resolveOrCreateFormId($storageId);
        }

        $items = array_values(
            array_filter(
                array_map(CastHelper::toInt(...), (array) $this->input->get('cid', [], 'array')),
                static fn(int $id): bool => $id > 0
            )
        );

        $this->getPermissionService()->setPermissions($formId, $items, '_fe');
    }

    public function delete(): void
    {
        $this->assertConstrainedAction('delete');
        if (!$this->checkToken('post', false)) {
            throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
        }

        $this->armPermissionsForSelection();

        $this->getPermissionService()->checkPermissions(
            'delete',
            Text::_('COM_CONTENTBUILDERNG_PERMISSIONS_DELETE_NOT_ALLOWED'),
            '_fe'
        );

        $selectedItems = array_values(
            array_filter(
                array_map(CastHelper::toInt(...), (array) $this->input->get('cid', [], 'array')),
                static fn(int $id): bool => $id > 0
            )
        );

        if ($selectedItems === []) {
            $state = $this->resolveListState();
            $previewQuery = $this->buildPreviewQuery();
            $link = Route::_(
                'index.php?option=com_contentbuilderng&task=list.display&id='
                . $this->input->getInt('id', 0)
                . '&list[limit]=' . $state['limit']
                . '&list[start]=' . $state['start']
                . '&list[ordering]=' . $state['ordering']
                . '&list[direction]=' . $state['direction']
                . $previewQuery
                . $this->buildEmbeddedListQuery()
                . '&Itemid=' . $this->input->getInt('Itemid', 0),
                false
            );
            $this->setRedirect($link, Text::_('JERROR_NO_ITEMS_SELECTED'), 'warning');

            return;
        }

        /** @var EditModel|null $model */
        $model = $this->getModel('Edit', 'Site', ['ignore_request' => true])
            ?: $this->getModel('Edit', 'Contentbuilderng', ['ignore_request' => true]);
        if (!$model) {
            throw new \RuntimeException('EditModel not found');
        }

        if (method_exists($model, 'setIds')) {
            $model->setIds(
                $this->input->getInt('id', 0),
                (int) $this->input->getCmd('record_id', 0)
            );
        }

        $ok = true;
        try {
            // The model may not return a strict boolean; treat "no exception" as success.
            $model->delete();
        } catch (\Throwable $e) {
            $ok = false;
            $this->app->enqueueMessage($this->safeErrorMessage($e), 'warning');
        }

        if ($ok) {
            $deletedCount = count($selectedItems);
            $msg = Text::plural('COM_CONTENTBUILDERNG_N_ITEMS_DELETED', $deletedCount);
        } else {
            $msg = Text::_('COM_CONTENTBUILDERNG_ERROR');
        }
        $type = $ok ? 'message' : 'warning';

        // Clear record context to avoid redirects back to a deleted record.
        $this->input->set('record_id', 0);
        $this->app->getInput()->set('record_id', 0);

        $state = $this->resolveListState();
        $previewQuery = $this->buildPreviewQuery();
        $link = Route::_(
            'index.php?option=com_contentbuilderng&task=list.display&id='
            . $this->input->getInt('id', 0)
            . '&list[limit]=' . $state['limit']
            . '&list[start]=' . $state['start']
            . '&list[ordering]=' . $state['ordering']
            . '&list[direction]=' . $state['direction']
            . $previewQuery
            . $this->buildEmbeddedListQuery()
            . '&Itemid=' . $this->input->getInt('Itemid', 0),
            false
        );

        $this->setRedirect($link, $msg, $type);
    }

    public function state(): void
    {
        if (!$this->checkToken('post', false)) {
            throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
        }

        $this->armPermissionsForSelection();

        $this->getPermissionService()->checkPermissions(
            'state',
            Text::_('COM_CONTENTBUILDERNG_PERMISSIONS_STATE_CHANGE_NOT_ALLOWED'),
            '_fe'
        );

        /** @var EditModel|null $model */
        $model = $this->getModel('Edit', 'Site', ['ignore_request' => true])
            ?: $this->getModel('Edit', 'Contentbuilderng', ['ignore_request' => true]);
        if (!$model) {
            throw new \RuntimeException('EditModel not found');
        }

        if (method_exists($model, 'setIds')) {
            $model->setIds(
                $this->input->getInt('id', 0),
                (int) $this->input->getCmd('record_id', 0)
            );
        }

        $selectedItems = array_values(
            array_unique(
                array_filter(
                    array_map(static fn($id): string => trim(CastHelper::toString($id)), (array) $this->input->get('cid', [], 'array')),
                    static fn(string $id): bool => $id !== ''
                )
            )
        );

        if ($selectedItems === []) {
            $state = $this->resolveListState();
            $previewQuery = $this->buildPreviewQuery();
            $link = Route::_(
                'index.php?option=com_contentbuilderng&task=list.display&id='
                . $this->input->getInt('id', 0)
                . '&list[limit]=' . $state['limit']
                . '&list[start]=' . $state['start']
                . '&list[ordering]=' . $state['ordering']
                . '&list[direction]=' . $state['direction']
                . $previewQuery
                . $this->buildEmbeddedListQuery()
                . '&Itemid=' . $this->input->getInt('Itemid', 0),
                false
            );
            $this->setRedirect($link, Text::_('JERROR_NO_ITEMS_SELECTED'), 'warning');

            return;
        }

        $this->input->set('cid', $selectedItems);
        $this->app->getInput()->set('cid', $selectedItems);

        $changedCount = (int) $model->change_list_states();
        $message = Text::plural('COM_CONTENTBUILDERNG_N_STATES_CHANGED', $changedCount);

        $state = $this->resolveListState();
        $previewQuery = $this->buildPreviewQuery();
        $link = Route::_(
            'index.php?option=com_contentbuilderng&task=list.display&id='
            . $this->input->getInt('id', 0)
            . '&list[limit]=' . $state['limit']
            . '&list[start]=' . $state['start']
            . '&list[ordering]=' . $state['ordering']
            . '&list[direction]=' . $state['direction']
            . $previewQuery
            . $this->buildEmbeddedListQuery()
            . '&Itemid=' . $this->input->getInt('Itemid', 0),
            false
        );
        $this->setRedirect($link, $message, 'message');
    }

    public function publish(): void
    {
        $this->assertConstrainedAction('publish');
        if (!$this->checkToken('post', false)) {
            throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
        }

        $this->armPermissionsForSelection();

        $this->getPermissionService()->checkPermissions(
            'publish',
            Text::_('COM_CONTENTBUILDERNG_PERMISSIONS_PUBLISHING_NOT_ALLOWED'),
            '_fe'
        );

        /** @var EditModel|null $model */
        $model = $this->getModel('Edit', 'Site', ['ignore_request' => true])
            ?: $this->getModel('Edit', 'Contentbuilderng', ['ignore_request' => true]);
        if (!$model) {
            throw new \RuntimeException('EditModel not found');
        }

        if (method_exists($model, 'setIds')) {
            $model->setIds(
                $this->input->getInt('id', 0),
                (int) $this->input->getCmd('record_id', 0)
            );
        }

        $selectedItems = array_values(
            array_unique(
                array_filter(
                    array_map(static fn($id): string => trim(CastHelper::toString($id)), (array) $this->input->get('cid', [], 'array')),
                    static fn(string $id): bool => $id !== ''
                )
            )
        );

        if ($selectedItems === []) {
            $state = $this->resolveListState();
            $previewQuery = $this->buildPreviewQuery();
            $link = Route::_(
                'index.php?option=com_contentbuilderng&task=list.display&id='
                . $this->input->getInt('id', 0)
                . '&list[limit]=' . $state['limit']
                . '&list[start]=' . $state['start']
                . '&list[ordering]=' . $state['ordering']
                . '&list[direction]=' . $state['direction']
                . $previewQuery
                . $this->buildEmbeddedListQuery()
                . '&Itemid=' . $this->input->getInt('Itemid', 0),
                false
            );
            $this->setRedirect($link, Text::_('JERROR_NO_ITEMS_SELECTED'), 'warning');

            return;
        }

        $this->input->set('cid', $selectedItems);
        $this->app->getInput()->set('cid', $selectedItems);

        $changedCount = (int) $model->change_list_publish();

        $msg = $this->input->getInt('list_publish', 0)
            ? Text::_('COM_CONTENTBUILDERNG_LIST_STATES_PUBLISHED')
            : Text::_('COM_CONTENTBUILDERNG_UNPUBLISHED');
        $msg .= ' (' . $changedCount . ')';

        $state = $this->resolveListState();
        $previewQuery = $this->buildPreviewQuery();
        $link = Route::_(
            'index.php?option=com_contentbuilderng&task=list.display&id='
            . $this->input->getInt('id', 0)
            . '&list[limit]=' . $state['limit']
            . '&list[start]=' . $state['start']
            . '&list[ordering]=' . $state['ordering']
            . '&list[direction]=' . $state['direction']
            . $previewQuery
            . $this->buildEmbeddedListQuery()
            . '&Itemid=' . $this->input->getInt('Itemid', 0),
            false
        );
        $this->setRedirect($link, $msg, 'message');
    }

    private function assertConstrainedAction(string $action): void
    {
        if (
            !EmbeddedListActionFilterService::isRequestAllowed(
                (string) $this->input->getCmd('cblist_embed', ''),
                (string) $this->input->getString('cblist_actions', ''),
                $action
            )
        ) {
            throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_MENU_ACTION_DISABLED'), 403);
        }
    }

    /** @param array<mixed> $urlparams */
    #[\Override]
    public function display($cachable = false, $urlparams = [])
    {
        /** @var SiteApplication $app */
        $app = $this->app;
        $storageId = $this->input->getInt('storage_id', 0);
        $isDirectStorageMode = $storageId > 0 && $this->input->getInt('id', 0) <= 0;

        $suffix = '_fe';

        // 1) d'abord depuis l'URL
        $formId   = $this->input->getInt('id', 0);
        $recordId = $this->input->getInt('record_id', 0);

        if ($isDirectStorageMode) {
            // Liste directe d'un storage : résout (ou crée à la volée, avec ses
            // éléments et ses templates par défaut) le #__contentbuilderng_forms
            // lié, pour que les permissions soient calculées comme pour un
            // formulaire classique (au lieu de dépendre d'un état de session laissé
            // par un précédent affichage Edit/Details/List).
            try {
                $formId = $this->getDirectStorageFormProvisioningService()->resolveOrCreateFormId($storageId);
            } catch (\Throwable $e) {
                Logger::exception($e, [
                    'context' => 'direct_storage_form_provisioning',
                    'storage_id' => $storageId,
                ]);

                $noEditableFieldsMessage = Text::_('COM_CONTENTBUILDERNG_THEME_NO_EDITABLE_ELEMENTS');
                $messageKey = $e->getMessage() === $noEditableFieldsMessage
                    ? 'COM_CONTENTBUILDERNG_DIRECT_STORAGE_NO_EDITABLE_FIELDS'
                    : 'COM_CONTENTBUILDERNG_DIRECT_STORAGE_PROVISIONING_ERROR';
                $app->enqueueMessage(Text::_($messageKey), 'error');

                return $this;
            }
        } elseif (!$formId) {
            // 2) sinon depuis les params du menu actif
            $menu = $app->getMenu()->getActive();
            if ($menu) {
                $formId = CastHelper::toInt(MenuParamHelper::getMenuParam($menu->getParams(), 'form_id', 0));
            }
        }

        // Keep both input bags aligned for downstream model/view access.
        // (En mode storage direct, ListModel détermine lui-même son
        // directStorageMode via storage_id/id : ne pas y écrire le formId
        // résolu ici, sous peine de le faire basculer sur le chemin
        // "formulaire classique" et de perdre le rendu de la liste.)
        if (!$isDirectStorageMode) {
            $this->input->set('id', $formId);
            $app->getInput()->set('id', $formId);
        }

        if ($recordId) {
            $this->input->set('record_id', $recordId);
            $app->getInput()->set('record_id', $recordId);
        }

        // Contexte CB correct pour cette page
        $app->getInput()->set('view', 'list');

        $isAdminPreview = $storageId > 0
            ? $this->isValidAdminPreviewRequest(0, $storageId)
            : $this->isValidAdminPreviewRequest($formId);
        \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::set($isAdminPreview ? $formId : null);
        if ($isDirectStorageMode && $isAdminPreview) {
            $this->getPermissionService()->setStoragePreviewPermissions($storageId, $suffix);
        } else {
            $this->getPermissionService()->setPermissions($formId, $recordId, $suffix);
        }
        if ($isAdminPreview && !$isDirectStorageMode) {
            $this->enqueueUnpublishedPreviewNotice($formId);
        }
        if (!$isAdminPreview && $this->input->getBool('cb_preview', false)) {
            // Lien de prévisualisation présent mais invalide/expiré : prévenir
            // plutôt que de perdre silencieusement le bandeau "Prévisualisation".
            $app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_PREVIEW_LINK_EXPIRED'), 'warning');
        }
        if (!$isAdminPreview) {
            $this->getPermissionService()->checkPermissions(
                'listaccess',
                Text::_('COM_CONTENTBUILDERNG_PERMISSIONS_LISTACCESS_NOT_ALLOWED'),
                $suffix
            );
        }

        // Piloter le rendu via l'input Joomla
        $layout = $this->input->getCmd('layout', null);
        $this->input->set('layout', ($layout === 'latest') ? null : $layout);

        return parent::display($cachable, $urlparams);
    }

    /** @return array<string, int|string> */
    private function resolveListState(): array
    {
        /** @var SiteApplication $app */
        $app = $this->app;
        $option = 'com_contentbuilderng';
        $list = (array) $this->input->get('list', [], 'array');
        $configuredLimit = $this->getConfiguredListLimit();
        $explicitLimitRequest = MenuParamHelper::hasExplicitListLimitRequest($app);

        $limit = $explicitLimitRequest && array_key_exists('limit', $list)
            ? ListLimitHelper::normalizeRuntimeValue($list['limit'], $configuredLimit)
            : $configuredLimit;

        if ($explicitLimitRequest && array_key_exists('start', $list)) {
            $start = max(0, CastHelper::toInt($list['start']));
        } else {
            $start = 0;
        }

        $ordering = isset($list['ordering']) ? preg_replace('/[^A-Za-z0-9_\\.]/', '', CastHelper::toString($list['ordering'])) : '';
        if ($ordering === '') {
            $ordering = CastHelper::toString($app->getUserState($option . '.formsd_filter_order', ''));
        }

        $direction = isset($list['direction']) ? strtolower(CastHelper::toString($list['direction'])) : '';
        if ($direction === '') {
            $direction = CastHelper::toString($app->getUserState($option . '.formsd_filter_order_Dir', ''));
        }
        if ($ordering === '' && isset($list['fullordering'])) {
            $parts = preg_split('/\s+/', trim(CastHelper::toString($list['fullordering'])));
            $ordering = isset($parts[0]) ? preg_replace('/[^A-Za-z0-9_\\.]/', '', (string) $parts[0]) : '';
            $direction = isset($parts[1]) ? strtolower((string) $parts[1]) : $direction;
        }

        return [
            'limit' => (int) $limit,
            'start' => (int) $start,
            'ordering' => (string) $ordering,
            'direction' => (string) $direction,
        ];
    }

    private function getConfiguredListLimit(): int
    {
        /** @var SiteApplication $app */
        $app = $this->app;

        return MenuParamHelper::getConfiguredListLimit($app, (int) $this->input->getInt('id', 0));
    }

    /**
     * Validates a short-lived preview signature generated in admin toolbar.
     */
    private function isValidAdminPreviewRequest(int $formId, int $storageId = 0): bool
    {
        if (($formId < 1 && $storageId < 1) || !$this->input->getBool('cb_preview', false)) {
            return false;
        }

        $until = (int) $this->input->getInt('cb_preview_until', 0);
        $sig   = (string) $this->input->getString('cb_preview_sig', '');
        $actorId = (int) $this->input->getInt('cb_preview_actor_id', 0);
        $actorName = trim((string) $this->input->getString('cb_preview_actor_name', ''));

        if ($until < time() || $sig === '') {
            return false;
        }

        $secret = CastHelper::toString($this->app->get('secret'));
        if ($secret === '') {
            return false;
        }

        $userId = (int) $this->input->getInt('cb_preview_user_id', 0);
        if ($userId < 1) {
            return false;
        }

        $targets = [];
        if ($formId > 0) {
            $targets[] = (string) $formId;
        }
        if ($storageId > 0) {
            $targets[] = 'storage:' . $storageId;
        }

        foreach ($targets as $target) {
            $payload = PreviewLinkHelper::buildPayload($target, $until, $actorId, $actorName, $userId);
            if (hash_equals(hash_hmac('sha256', $payload, $secret), $sig)) {
                $this->input->set('cb_preview_actor_id', $actorId);
                $this->input->set('cb_preview_actor_name', $actorName);
                $this->app->getInput()->set('cb_preview_actor_id', $actorId);
                $this->app->getInput()->set('cb_preview_actor_name', $actorName);
                return true;
            }
        }

        return false;
    }

    /**
     * Shows the warning once per preview link when the form is unpublished.
     */
    private function enqueueUnpublishedPreviewNotice(int $formId): void
    {
        if ($formId < 1 || $this->isFormPublished($formId)) {
            return;
        }

        $until = (int) $this->input->getInt('cb_preview_until', 0);
        $sig = (string) $this->input->getString('cb_preview_sig', '');
        $noticeKey = 'com_contentbuilderng.preview_notice.' . hash('sha256', $formId . '|' . $until . '|' . $sig);
        /** @var SiteApplication $app */
        $app = $this->app;
        $session = $app->getSession();

        if ($session->get($noticeKey, false)) {
            return;
        }

        $this->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_PREVIEW_UNPUBLISHED_NOTICE'), 'warning');
        $session->set($noticeKey, true);
    }

    private function isFormPublished(int $formId): bool
    {
        try {
            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->select($db->quoteName('published'))
                ->from($db->quoteName('#__contentbuilderng_forms'))
                ->where($db->quoteName('id') . ' = ' . (int) $formId);
            $db->setQuery($query);
            $published = $db->loadResult();
        } catch (\Throwable $e) {
            return true;
        }

        return (int) $published === 1;
    }

    private function buildEmbeddedListQuery(): string
    {
        $query = EmbeddedListContextService::buildQuery(
            (string) $this->input->getCmd('cblist_embed', ''),
            (string) $this->input->getString('cblist_fields', ''),
            (string) $this->input->getString('cblist_actions', ''),
            (string) $this->input->getInt('cblist_limit', 0),
            $this->input->getBool('cblist_hide_pagination', false) ? '1' : ''
        );

        $title = trim((string) $this->input->getString('cblist_title', ''));

        return $title === '' ? $query : $query . '&cblist_title=' . rawurlencode($title);
    }

    private function buildPreviewQuery(): string
    {
        if (!$this->input->getBool('cb_preview', false)) {
            return '';
        }

        $until = (int) $this->input->getInt('cb_preview_until', 0);
        $sig = trim((string) $this->input->getString('cb_preview_sig', ''));
        if ($until <= 0 || $sig === '') {
            return '';
        }

        $actorId = (int) $this->input->getInt('cb_preview_actor_id', 0);
        $actorName = trim((string) $this->input->getString('cb_preview_actor_name', ''));
        $userId = (int) $this->input->getInt('cb_preview_user_id', 0);
        $adminReturn = trim((string) $this->input->getCmd('cb_admin_return', ''));

        $query = PreviewLinkHelper::buildQuery($until, $actorId, $actorName, $userId, $sig, $adminReturn);
        $theme = PreviewThemeHelper::resolve($this->input, true);

        return PreviewThemeHelper::appendQuery($query, $theme);
    }
}
