<?php

/**
 * @package     ContentBuilderNG
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @copyright   Copyright © 2024-2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

// No direct access
\defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Uri\Uri;
use CB\Component\Contentbuilderng\Administrator\Helper\RatingHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\Logger;
use CB\Component\Contentbuilderng\Administrator\Service\PermissionService;
use CB\Component\Contentbuilderng\Site\Helper\DebugPermissionHelper;
use CB\Component\Contentbuilderng\Site\Helper\NavigationLinkHelper;
use CB\Component\Contentbuilderng\Site\Helper\MenuParamHelper;
use CB\Component\Contentbuilderng\Site\Helper\PreviewColorModeHelper;
use CB\Component\Contentbuilderng\Site\Helper\PreviewLinkHelper;
use CB\Component\Contentbuilderng\Site\Helper\PreviewThemeHelper;
use CB\Component\Contentbuilderng\Site\Service\EmbeddedListActionFilterService;
use CB\Component\Contentbuilderng\Site\Service\EmbeddedListContextService;
use CB\Component\Contentbuilderng\Site\Service\EmbeddedListFieldFilterService;

$frontend = \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->isClient('site');
$permissionService = PermissionService::createFromRuntimeContext();
$getStateBadgeStyle = static function ($recordId, array $stateColors): string {
    $color = strtoupper(trim((string) ($stateColors[$recordId] ?? '')));
    $color = ltrim($color, '#');

    if ($color === '' || !preg_match('/^[0-9A-F]{6}$/', $color)) {
        return '';
    }

    $r = hexdec(substr($color, 0, 2));
    $g = hexdec(substr($color, 2, 2));
    $b = hexdec(substr($color, 4, 2));
    $brightness = (($r * 299) + ($g * 587) + ($b * 114)) / 1000;
    $textColor = $brightness >= 150 ? '#16324F' : '#FFFFFF';

    return 'background-color:#' . $color . ';color:' . $textColor . ';';
};

$edit_allowed = $frontend ? $permissionService->authorizeFe('edit') : $permissionService->authorize('edit');
$delete_allowed = $frontend ? $permissionService->authorizeFe('delete') : $permissionService->authorize('delete');
$rating_allowed = $frontend ? $permissionService->authorizeFe('rating') : $permissionService->authorize('rating');
$view_allowed = $frontend ? $permissionService->authorizeFe('view') : $permissionService->authorize('view');
$input = \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput();
$runtimeApp = \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication();
$detailsTopBarToggle = MenuParamHelper::resolveInputOrMenuToggle($runtimeApp, 'cb_show_details_top_bar', (int) ($this->cb_show_details_top_bar ?? 1));
$detailsBackButtonToggle = MenuParamHelper::resolveInputOrMenuToggle($runtimeApp, 'cb_show_details_back_button', (int) ($this->show_back_button ?? 1));
$showAuthorToggle = MenuParamHelper::resolveInputOrMenuToggle($runtimeApp, 'cb_show_author', (int) ($this->cb_show_author ?? 1));
$directStorageMode = !empty($this->direct_storage_mode);
$directStorageId = (int) ($this->direct_storage_id ?? 0);
$directStorageReadOnly = !empty($this->direct_storage_read_only);
if ($directStorageReadOnly) {
    $edit_allowed = false;
    $delete_allowed = false;
    $rating_allowed = false;
}

$list = (array) $input->get('list', [], 'array');
$listState = NavigationLinkHelper::resolveListState(
    \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication(),
    $list,
    (int) $input->getInt('id', 0),
    (string) $input->getCmd('layout', 'default'),
    (int) $input->getInt('Itemid', 0),
    $directStorageMode,
    $directStorageId
);
$listStart = (int) $listState['start'];
$listLimit = (int) $listState['limit'];
$listOrdering = (string) $listState['ordering'];
$listDirection = (string) $listState['direction'];
$listQuery = NavigationLinkHelper::buildListQuery($listStart, $listLimit, $listOrdering, $listDirection);
$embeddedListContext = (string) $input->getCmd('cblist_embed', '');
$isEmbeddedListRequest = EmbeddedListFieldFilterService::isEmbeddedRequest($embeddedListContext);
$embeddedListFields = $isEmbeddedListRequest
    ? trim((string) $input->getString('cblist_fields', ''))
    : '';
$embeddedListRawActions = $isEmbeddedListRequest
    ? trim((string) $input->getString('cblist_actions', ''))
    : '';
$embeddedListLimit = $isEmbeddedListRequest ? (string) $input->getInt('cblist_limit', 0) : '';
$embeddedListHidePagination = $isEmbeddedListRequest && $input->getBool('cblist_hide_pagination', false);
try {
    $cbListAllowedActions = EmbeddedListActionFilterService::parseActions($embeddedListRawActions);
} catch (\InvalidArgumentException) {
    // See list/default.php's identical guard: cblist_actions is plugin-
    // generated and pre-validated; only a hand-crafted request reaches
    // this branch. Fail open to "unrestricted" rather than a fatal error.
    $cbListAllowedActions = [];
}
$cbListActionAllowed = static fn(string $action): bool
    => EmbeddedListActionFilterService::isAllowed($action, $cbListAllowedActions);
$embeddedListParams = EmbeddedListContextService::parameters(
    $embeddedListContext,
    $embeddedListFields,
    $embeddedListRawActions,
    $embeddedListLimit,
    $embeddedListHidePagination ? '1' : ''
);
$embeddedListQuery = EmbeddedListContextService::buildQuery(
    $embeddedListContext,
    $embeddedListFields,
    $embeddedListRawActions,
    $embeddedListLimit,
    $embeddedListHidePagination ? '1' : ''
);

// {CBList actions="..."} is also an embedded-navigation firewall, not just
// a rendering filter: reaching this page requires 'detail' even if the
// visitor typed the URL directly rather than following a list link (the
// list already hides the link, but that alone doesn't stop a crafted URL
// carrying the same embedded context).
if ($isEmbeddedListRequest && !$cbListActionAllowed('detail')) {
    echo '<div class="alert alert-warning" role="alert">'
        . htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_CBLIST_ACTION_NOT_ENABLED'), ENT_QUOTES, 'UTF-8')
        . '</div>';

    return;
}
$previewQuery = '';
$previewHiddenFields = '';
$previewEnabled = $input->getBool('cb_preview', false);
$previewUntil = $input->getInt('cb_preview_until', 0);
$previewSig = (string) $input->getString('cb_preview_sig', '');
$previewActorId = $input->getInt('cb_preview_actor_id', 0);
$previewActorName = (string) $input->getString('cb_preview_actor_name', '');
$previewUserId = $input->getInt('cb_preview_user_id', 0);
$isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();
$currentUser = \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getIdentity();
$currentSessionLabel = trim((string) ($currentUser->name ?? ''));
if ($currentSessionLabel === '') {
    $currentSessionLabel = trim((string) ($currentUser->username ?? ''));
}
if ($currentSessionLabel === '') {
    $currentSessionLabel = Text::_('COM_CONTENTBUILDERNG_GUEST');
}
$previewActorLabel = trim($previewActorName);
if ($previewActorLabel === '' && $previewActorId > 0) {
    $previewActorLabel = '#' . $previewActorId;
}
$ownerUserId = $isAdminPreview && $previewActorId > 0
    ? $previewActorId
    : (int) ($currentUser->id ?? 0);
$ownerPermissionMatrix = $permissionService->getStoredPermissions(null, '_fe');
$ownerRuleSet = (array) ($ownerPermissionMatrix['own_fe'] ?? []);
$formInstance = $this->form ?? null;
$recordId = (string) $input->getCmd('record_id', 0);
$ownerEditAllowed = !$directStorageReadOnly
    && $ownerUserId > 0
    && !empty($ownerRuleSet['edit'])
    && is_object($formInstance)
    && method_exists($formInstance, 'isOwner')
    && $formInstance->isOwner($ownerUserId, $recordId);
$canEditRecord = !$directStorageReadOnly && ($edit_allowed || $ownerEditAllowed) && $cbListActionAllowed('edit');
$delete_allowed = $delete_allowed && $cbListActionAllowed('delete');
$rating_allowed = $rating_allowed && $cbListActionAllowed('rating');
$showPreviewSessionBadge = $isAdminPreview && $currentSessionLabel !== '' && $currentSessionLabel !== $previewActorLabel;
$showTopBar = $detailsTopBarToggle === 1;
$directStorageUnpublished = !empty($this->direct_storage_unpublished);
$showStateDisplay = (int) ($this->list_state ?? 0) === 1 && $recordId !== '' && $recordId !== '0' && $cbListActionAllowed('state');
$showRatingDisplay = (int) ($this->list_rating ?? 0) === 1 && (int) ($this->rating_slots ?? 0) > 0 && $recordId !== '' && $recordId !== '0' && $cbListActionAllowed('rating');
$currentStateTitle = trim((string) (($this->state_titles ?? [])[$recordId] ?? ''));
$currentStateBadgeStyle = $getStateBadgeStyle($recordId, (array) ($this->state_colors ?? []));
$adminReturnContext = trim((string) $input->getCmd('cb_admin_return', ''));
$adminReturnUrl = Uri::root() . 'administrator/index.php?option=com_contentbuilderng&task=form.edit&id=' . (int) $input->getInt('id', 0);
if ($directStorageMode && $directStorageId > 0) {
    $adminReturnUrl = Uri::root() . 'administrator/index.php?option=com_contentbuilderng&view=storage&layout=edit&id=' . $directStorageId;
}

if ($adminReturnContext === 'forms') {
    $adminReturnUrl = Uri::root() . 'administrator/index.php?option=com_contentbuilderng&view=forms';
}

$previewFormName = trim((string) ($this->form_name ?? ''));
$previewHeadingTitle = $isAdminPreview && $previewFormName !== ''
    ? $previewFormName
    : '';
if ($previewFormName === '') {
    $previewFormName = trim((string) ($this->page_title ?? ''));
}

if ($previewFormName === '') {
    $previewFormName = Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE');
}

$previewFormName = htmlspecialchars($previewFormName, ENT_QUOTES, 'UTF-8');
$previewConfigTabLabel = Text::sprintf('COM_CONTENTBUILDERNG_PREVIEW_CONFIG_TAB', Text::_('COM_CONTENTBUILDERNG_PREVIEW_TAB_CONTENT_TEMPLATE'));
$detailsTemplateMissing = $isAdminPreview && trim((string) ($this->tpl ?? '')) === '';
$previewFrontendPermissionHint = Text::sprintf(
    'COM_CONTENTBUILDERNG_PREVIEW_FRONTEND_PERMISSION_HINT',
    Text::_('COM_CONTENTBUILDERNG_PERM_VIEW'),
    Text::_('COM_CONTENTBUILDERNG_DISPLAY_FRONTEND')
);
$detailsScreenAdminUrl = Uri::root() . 'administrator/index.php?option=com_contentbuilderng&view=form&layout=edit&id=' . (int) $input->getInt('id', 0) . '&tab=tab3&force_view_tab=tab3';

if ($previewEnabled && $previewUntil > 0 && $previewSig !== '') {
    $previewQuery = PreviewLinkHelper::buildQuery(
        (int) $previewUntil,
        (int) $previewActorId,
        (string) $previewActorName,
        (int) $previewUserId,
        (string) $previewSig,
        (string) $adminReturnContext
    );
    $previewHiddenFields = PreviewLinkHelper::buildHiddenFields(
        (int) $previewUntil,
        (int) $previewActorId,
        (string) $previewActorName,
        (int) $previewUserId,
        (string) $previewSig,
        (string) $adminReturnContext
    );
}
$previewColorMode = PreviewColorModeHelper::resolve($input, $isAdminPreview || $directStorageMode);
$previewQuery = PreviewColorModeHelper::appendQuery($previewQuery, $previewColorMode);
$previewTheme = (string) ($this->preview_theme ?? '');
$previewQuery = PreviewThemeHelper::appendQuery($previewQuery, $previewTheme);
$previewHiddenFields = PreviewThemeHelper::appendHiddenField($previewHiddenFields, $previewTheme);

$printLink = Route::_('index.php?option=com_contentbuilderng&title=' . $input->get('title', '', 'string')
    . ($input->get('tmpl', '', 'string') != '' ? '&tmpl=' . $input->get('tmpl', '', 'string') : '')
    . ($input->get('layout', '', 'string') != '' ? '&layout=' . $input->get('layout', '', 'string') : '')
    . '&task=details.display&layout=print&tmpl=component&id=' . $input->getInt('id', 0)
    . '&record_id=' . $input->getCmd('record_id', 0)
    . $previewQuery);


$app = \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication();
/** @var CMSApplication $app */

$document = $app->getDocument();
$wa = $document->getWebAssetManager();

// Charge le manifeste joomla.asset.json du composant
$wa->getRegistry()->addExtensionRegistryFile('com_contentbuilderng');

$wa->useStyle('com_contentbuilderng.details');
if (!empty($this->debug_mode)) {
    $wa->useStyle('com_contentbuilderng.debug-panel');
}
$wa->useScript('com_contentbuilderng.contentbuilderng');
Text::script('COM_CONTENTBUILDERNG_CONFIRM_DELETE_MESSAGE');
PreviewColorModeHelper::registerAssets($wa, $previewColorMode);
?>

<?php if ($this->author)
    $document->setMetaData('author', $this->author); ?>

<?php if ($this->robots)
    $document->setMetaData('robots', $this->robots); ?>

<?php if ($this->rights)
    $document->setMetaData('rights', $this->rights); ?>

<?php if ($this->metakey)
    $document->setMetaData('keywords', $this->metakey); ?>

<?php if ($this->metadesc)
    $document->setMetaData('description', $this->metadesc); ?>

<?php if ($this->xreference)
    $document->setMetaData('xreference', $this->xreference); ?>

<?php
$themeCss = trim((string) ($this->theme_css ?? ''));
if ($themeCss !== '') {
    $wa->addInlineStyle($themeCss);
}

$themeJs = trim((string) ($this->theme_js ?? ''));
if ($themeJs !== '') {
    $wa->addInlineScript($themeJs);
}
?>
<form id="contentbuilderng-delete-form" action="<?php echo Route::_('index.php'); ?>" method="post" class="d-none">
    <input type="hidden" name="option" value="com_contentbuilderng">
    <input type="hidden" name="task" value="edit.delete">
    <input type="hidden" name="id" value="<?php echo $input->getInt('id', 0); ?>">
    <input type="hidden" name="cid[]" value="<?php echo (int) $recordId; ?>">
    <input type="hidden" name="Itemid" value="<?php echo $input->getInt('Itemid', 0); ?>">
    <input type="hidden" name="list[start]" value="<?php echo $listStart; ?>">
    <input type="hidden" name="list[limit]" value="<?php echo $listLimit; ?>">
    <input type="hidden" name="list[ordering]" value="<?php echo htmlspecialchars($listOrdering, ENT_QUOTES, 'UTF-8'); ?>">
    <input type="hidden" name="list[direction]" value="<?php echo htmlspecialchars($listDirection, ENT_QUOTES, 'UTF-8'); ?>">
    <?php if ($directStorageMode && $directStorageId > 0) : ?>
        <input type="hidden" name="storage_id" value="<?php echo $directStorageId; ?>">
    <?php endif; ?>
    <?php if ($input->getString('tmpl', '') !== '') : ?>
        <input type="hidden" name="tmpl" value="<?php echo htmlspecialchars($input->getString('tmpl', ''), ENT_QUOTES, 'UTF-8'); ?>">
    <?php endif; ?>
    <?php if ($input->getString('layout', '') !== '') : ?>
        <input type="hidden" name="layout" value="<?php echo htmlspecialchars($input->getString('layout', ''), ENT_QUOTES, 'UTF-8'); ?>">
    <?php endif; ?>
    <?php foreach ($embeddedListParams as $embeddedListName => $embeddedListValue) : ?>
        <input type="hidden" name="<?php echo htmlspecialchars($embeddedListName, ENT_QUOTES, 'UTF-8'); ?>" value="<?php echo htmlspecialchars($embeddedListValue, ENT_QUOTES, 'UTF-8'); ?>">
    <?php endforeach; ?>
    <?php echo $previewHiddenFields; ?>
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
<script>
    function contentbuilderng_delete() {
        var confirmed = confirm(Joomla.Text._('COM_CONTENTBUILDERNG_CONFIRM_DELETE_MESSAGE'));
        if (confirmed) {
            document.getElementById('contentbuilderng-delete-form').submit();
        }
    }
</script>
<div class="cbDetailsWrapper">

    <?php if (!empty($this->debug_mode)): ?>
        <div class="mb-3">
            <span class="badge text-bg-danger fs-6 px-3 py-2">
                <span class="fa-solid fa-bug me-1" aria-hidden="true"></span><?php echo Text::_('COM_CONTENTBUILDERNG_DEBUG_BADGE'); ?>
            </span>
            <span class="badge text-bg-secondary fs-6 px-3 py-2 ms-2">
                <span class="fa-solid fa-stopwatch me-1" aria-hidden="true"></span><?php echo Text::sprintf('COM_CONTENTBUILDERNG_DEBUG_RENDER_TIME', $this->render_time_ms); ?>
            </span>
        </div>
        <?php
        $debugPermissions = DebugPermissionHelper::resolvePermissions(
            $permissionService,
            Factory::getApplication(),
            (int) $input->getInt('id', 0),
            $frontend
        );
        $debugCbListActions = EmbeddedListActionFilterService::debugState(
            ['detail', 'edit', 'delete', 'state', 'rating', 'print'],
            $cbListAllowedActions
        );
        $debugFilters = [
            'record_id' => $recordId,
            'ordering' => $listOrdering,
            'direction' => $listDirection,
            'limit' => $listLimit,
            'start' => $listStart,
        ];
        $debugFields = [];
        $debugValidationsEnabled = (bool) ComponentHelper::getParams('com_contentbuilderng')->get('enable_validations', 1);
        $debugFormId = (int) $input->getInt('id', 0);
        if ($debugFormId > 0) {
            $debugDb = \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getDatabase();
            $debugFieldsQuery = $debugDb->getQuery(true)
                ->select([
                    $debugDb->quoteName('label'),
                    $debugDb->quoteName('reference_id'),
                    $debugDb->quoteName('type'),
                    $debugDb->quoteName('editable'),
                    $debugDb->quoteName('published'),
                    $debugDb->quoteName('validations'),
                    $debugDb->quoteName('custom_validation_script'),
                ])
                ->from($debugDb->quoteName('#__contentbuilderng_elements'))
                ->where($debugDb->quoteName('form_id') . ' = ' . $debugFormId)
                ->order($debugDb->quoteName('ordering'));
            $debugDb->setQuery($debugFieldsQuery);
            $debugFields = $debugDb->loadAssocList() ?: [];
        }
        if (!empty($this->debug_enable_logs)) {
            Logger::info('Frontend details debug request', [
                'formId' => (int) $input->getInt('id', 0),
                'recordId' => (string) $recordId,
            ]);
        }
        echo LayoutHelper::render('contentbuilderng.debug_panel', [
            'formId' => (int) $input->getInt('id', 0),
            'showCbRecordId' => !empty($this->debug_show_cb_id),
            'cbRecordId' => (int) ($this->cb_record_id ?? 0),
            'showPermissions' => !empty($this->debug_show_permissions),
            'permissions' => $debugPermissions,
            'cbListActions' => $debugCbListActions,
            'showFilters' => !empty($this->debug_show_filters),
            'filters' => $debugFilters,
            'showLogs' => !empty($this->debug_enable_logs) && !empty($this->debug_show_request_logs),
            'logs' => Logger::getRequestEntries(),
            'warnings' => $app->getSession()->get('com_contentbuilderng.debug.template_warnings', []),
            'fields' => $debugFields,
            'validationsEnabled' => $debugValidationsEnabled,
        ]);
        $app->getSession()->remove('com_contentbuilderng.debug.template_warnings');
        ?>
    <?php endif; ?>
    <?php if ($isAdminPreview || $directStorageMode): ?>
        <div class="alert alert-warning cbPreviewBanner d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <span>
                <span class="icon-eye icon-fw" aria-hidden="true"></span>
                <?php echo Text::_('COM_CONTENTBUILDERNG_PREVIEW_MODE') . ' - ' . Text::sprintf($directStorageMode ? 'COM_CONTENTBUILDERNG_PREVIEW_CURRENT_STORAGE' : 'COM_CONTENTBUILDERNG_PREVIEW_CURRENT_FORM', $previewFormName); ?>
                <?php echo LayoutHelper::render('contentbuilderng.preview_color_mode', ['mode' => $previewColorMode]); ?>
                <?php if ($isAdminPreview) : ?>
                    <?php echo LayoutHelper::render('contentbuilderng.preview_theme', ['theme' => $previewTheme, 'storedTheme' => (string) ($this->stored_theme ?? ''), 'themes' => PreviewThemeHelper::availableThemes()]); ?>
                <?php endif; ?>
                <?php if ($previewActorLabel !== ''): ?>
                    <span class="badge text-bg-secondary ms-2"><?php echo Text::sprintf('COM_CONTENTBUILDERNG_PREVIEW_ACTOR_BADGE', htmlspecialchars($previewActorLabel, ENT_QUOTES, 'UTF-8')); ?><?php echo $previewActorId > 0 ? ' (#' . (int) $previewActorId . ')' : ''; ?></span>
                <?php endif; ?>
                <?php if ($showPreviewSessionBadge): ?>
                    <span class="badge text-bg-secondary ms-1"><?php echo Text::sprintf('COM_CONTENTBUILDERNG_PREVIEW_SESSION_BADGE', htmlspecialchars($currentSessionLabel, ENT_QUOTES, 'UTF-8')); ?></span>
                <?php endif; ?>
                <?php if (!$directStorageMode) : ?>
                    <span class="cb-preview-config-help" title="<?php echo htmlspecialchars($previewConfigTabLabel, ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars($previewConfigTabLabel, ENT_QUOTES, 'UTF-8'); ?>" tabindex="0">
                        <span class="fa-solid fa-circle-question" aria-hidden="true"></span>
                    </span>
                <?php endif; ?>
                <br />
                <small class="d-inline-block mt-1">
                    <?php echo htmlspecialchars($previewFrontendPermissionHint, ENT_QUOTES, 'UTF-8'); ?>
                </small>
                <?php if ($isAdminPreview && $detailsTemplateMissing): ?>
                    <br />
                    <strong><?php echo Text::_('COM_CONTENTBUILDERNG_PREVIEW_DETAILS_TEMPLATE_MISSING'); ?></strong>
                <?php endif; ?>
            </span>
            <span class="d-inline-flex flex-wrap align-items-center gap-2">
                <?php if ($isAdminPreview && $detailsTemplateMissing): ?>
                    <a class="btn btn-sm btn-outline-warning" href="<?php echo htmlspecialchars($detailsScreenAdminUrl, ENT_QUOTES, 'UTF-8'); ?>">
                        <span class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></span>
                        <?php echo Text::_('COM_CONTENTBUILDERNG_PREVIEW_OPEN_DETAIL_SCREEN'); ?>
                    </a>
                <?php endif; ?>
                <a class="btn btn-sm btn-outline-secondary" href="<?php echo htmlspecialchars($adminReturnUrl, ENT_QUOTES, 'UTF-8'); ?>" data-cb-close-preview>
                    <span class="fa-solid fa-xmark me-1" aria-hidden="true"></span>
                    <?php echo Text::_('COM_CONTENTBUILDERNG_CLOSE_PREVIEW'); ?>
                </a>
            </span>
        </div>
    <?php endif; ?>
    <?php if ($directStorageMode && $directStorageUnpublished): ?>
        <div class="alert alert-warning mb-3">
            <?php echo Text::_('COM_CONTENTBUILDERNG_PREVIEW_UNPUBLISHED_STORAGE_NOTICE'); ?>
        </div>
    <?php endif; ?>

    <?php
    $prevRecordId = property_exists($this, 'prev_record_id') ? (int) $this->prev_record_id : 0;
    $nextRecordId = property_exists($this, 'next_record_id') ? (int) $this->next_record_id : 0;
    $prevRecordStart = property_exists($this, 'prev_record_start') ? (int) $this->prev_record_start : 0;
    $nextRecordStart = property_exists($this, 'next_record_start') ? (int) $this->next_record_start : 0;
    $currentRecordLabel = trim((string) $input->getCmd('record_id', ''));
    $showCurrentRecordLabel = !in_array($currentRecordLabel, ['', '0'], true);
    $showCurrentRecordLabel = $showCurrentRecordLabel && (int) ($this->show_id_column ?? 0) === 1;
    $headingTitle = (string) ($this->page_title ?? '');
    if ($previewHeadingTitle !== '') {
        $headingTitle = $previewHeadingTitle;
    }
    if ($currentRecordLabel !== '') {
        foreach ([': ' . $currentRecordLabel, ' &raquo; ' . $currentRecordLabel] as $idSuffix) {
            if (str_ends_with($headingTitle, $idSuffix)) {
                $headingTitle = substr($headingTitle, 0, -strlen($idSuffix));
                break;
            }
        }
    }
    $detailsBaseParams = [
        'option' => 'com_contentbuilderng',
        'title' => $input->get('title', '', 'string'),
        'task' => 'details.display',
        $directStorageMode ? 'storage_id' : 'id' => $directStorageMode ? $directStorageId : $input->getInt('id', 0),
        'Itemid' => $input->getInt('Itemid', 0),
    ] + $embeddedListParams;
    $detailsTmpl = \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string');
    if ($detailsTmpl !== '') {
        $detailsBaseParams['tmpl'] = $detailsTmpl;
    }
    $detailsLayout = \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string');
    if ($detailsLayout !== '') {
        $detailsBaseParams['layout'] = $detailsLayout;
    }
    $detailsNavBaseLink = NavigationLinkHelper::buildRouteLink($detailsBaseParams, $previewQuery);
    $detailsPrevHref = $prevRecordId > 0
        ? Route::_(
            NavigationLinkHelper::buildHref(
                $detailsNavBaseLink,
                $prevRecordId,
                $prevRecordStart,
                $listLimit,
                $listOrdering,
                $listDirection
            )
        )
        : '';
    $detailsNextHref = $nextRecordId > 0
        ? Route::_(
            NavigationLinkHelper::buildHref(
                $detailsNavBaseLink,
                $nextRecordId,
                $nextRecordStart,
                $listLimit,
                $listOrdering,
                $listDirection
            )
        )
        : '';

    $showCloseButton = $this->show_back_button && $detailsBackButtonToggle === 1;
    $detailsListParams = $detailsBaseParams;
    $detailsListParams['view'] = 'list';
    $detailsListParams['task'] = 'list.display';
    $detailsListParams['list'] = [
        'start' => $listStart,
        'limit' => $listLimit,
        'ordering' => $listOrdering,
        'direction' => $listDirection,
    ];
    $closeListLink = Route::_(
        NavigationLinkHelper::buildRouteLink($detailsListParams, $previewQuery)
    );
    $showActionToolbar = (
        ($detailsBackButtonToggle === 1 && $this->show_back_button)
        || $delete_allowed
        || $canEditRecord
        || ($showTopBar && (($this->print_button && $cbListActionAllowed('print')) || $prevRecordId > 0 || $nextRecordId > 0 || $showCloseButton))
    );
    $showAuditTrail = $showAuthorToggle === 1;

    $createdOnText = '';
    if (!empty($this->created)) {
        $createdOnText = Text::_('COM_CONTENTBUILDERNG_CREATED_ON') . ' ' . HTMLHelper::_('date', $this->created, Text::_('DATE_FORMAT_LC5'));
    }

    $createdByText = '';
    if (!empty($this->created_by)) {
        $createdByText = Text::_('COM_CONTENTBUILDERNG_BY') . ' ' . htmlspecialchars((string) $this->created_by, ENT_QUOTES, 'UTF-8');
    }

    $modifiedOnText = '';
    if (!empty($this->modified)) {
        $modifiedOnText = Text::_('COM_CONTENTBUILDERNG_LAST_UPDATED_ON') . ' ' . HTMLHelper::_('date', $this->modified, Text::_('DATE_FORMAT_LC5'));
    }

    $modifiedByText = '';
    if (!empty($this->modified_by)) {
        $modifiedByText = Text::_('COM_CONTENTBUILDERNG_BY') . ' ' . htmlspecialchars((string) $this->modified_by, ENT_QUOTES, 'UTF-8');
    }

    $createdTrailText = trim($createdOnText . (($createdOnText !== '' && $createdByText !== '') ? ' ' : '') . $createdByText);
    $modifiedTrailText = trim($modifiedOnText . (($modifiedOnText !== '' && $modifiedByText !== '') ? ' ' : '') . $modifiedByText);
    ?>

    <?php
    if ($this->show_page_heading && $headingTitle !== '') {
    ?>
        <?php if ((int) ($this->show_title_breadcrumb ?? 1) === 1) : ?>
            <h1 class="h3 mb-4 cbPageBreadcrumb">
                <a class="cbPageBreadcrumbLink text-decoration-none" href="<?php echo $closeListLink; ?>">
                    <?php echo $this->escape($headingTitle); ?>
                </a>
                <span class="text-muted mx-1" aria-hidden="true">&rsaquo;</span>
                <span class="text-muted"><?php echo Text::_('COM_CONTENTBUILDERNG_BREADCRUMB_DETAILS'); ?></span>
            </h1>
        <?php else : ?>
            <h1 class="h3 mb-4">
                <?php echo $this->escape($headingTitle); ?>
            </h1>
        <?php endif; ?>
    <?php
    }
    ?>
    <?php echo $this->event->afterDisplayTitle; ?>

    <?php
    ob_start();
    ?>
    <?php if ($showTopBar && $this->print_button && $cbListActionAllowed('print')): ?>
        <a
            class="d-none d-sm-inline-flex align-items-center gap-1 btn btn-sm btn-outline-secondary cbButton cbPrintButton"
            href="<?php echo $printLink; ?>"
            target="_blank"
            rel="noopener"
            title="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_DETAILS_PRINT_TOOLTIP'), ENT_QUOTES, 'UTF-8'); ?>">
            <span class="fa-solid fa-print" aria-hidden="true"></span>
            <?php echo Text::_('JGLOBAL_PRINT'); ?>
        </a>
    <?php endif; ?>

    <?php if ($canEditRecord) : ?>
        <?php
        // En mode storage direct, garder storage_id (et non le vrai id de
        // #__contentbuilderng_forms résolu à l'affichage) pour que edit.display
        // redétecte bien isDirectStorageMode et valide la signature preview.
        $detailsEditIdParam = $directStorageMode
            ? '&storage_id=' . $directStorageId
            : '&id=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('id', 0);
        ?>
        <a class="btn btn-sm btn-outline-secondary cbButton cbEditButton"
            href="<?php echo Route::_('index.php?option=com_contentbuilderng&task=edit.display' . $detailsEditIdParam . '&record_id=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getCmd('record_id', 0) . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') != '' ? '&tmpl=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') : '') . '&Itemid=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('Itemid', 0) . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') != '' ? '&layout=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') : '') . ($listQuery !== '' ? '&' . $listQuery : '') . $embeddedListQuery . $previewQuery); ?>"
            title="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_DETAILS_EDIT_TOOLTIP'), ENT_QUOTES, 'UTF-8'); ?>">
            <span class="fa-solid fa-pen me-1" aria-hidden="true"></span>
            <?php echo Text::_('COM_CONTENTBUILDERNG_EDIT'); ?>
        </a>
    <?php endif; ?>
    <?php
    $detailsToolbarExtraHtml = ob_get_clean();
    $buttons = $showActionToolbar
        ? LayoutHelper::render(
            'contentbuilderng.action_toolbar',
            [
                'toolbarClass' => 'mb-3',
                'currentRecordLabel' => $currentRecordLabel,
                'showCurrentRecordLabel' => $showTopBar && $showCurrentRecordLabel,
                'prevRecordId' => $showTopBar ? $prevRecordId : 0,
                'nextRecordId' => $showTopBar ? $nextRecordId : 0,
                'prevHref' => $showTopBar ? $detailsPrevHref : '',
                'nextHref' => $showTopBar ? $detailsNextHref : '',
                'navBaseLink' => $showTopBar ? $detailsNavBaseLink : '',
                'extraHtml' => $detailsToolbarExtraHtml,
                'showDelete' => $delete_allowed,
                'deleteTitle' => Text::_('COM_CONTENTBUILDERNG_DELETE'),
                'deleteTooltip' => Text::_('COM_CONTENTBUILDERNG_DETAILS_DELETE_TOOLTIP'),
                'showClose' => $showCloseButton,
                'closeTitle' => Text::_('COM_CONTENTBUILDERNG_BACK'),
                'closeTooltip' => Text::_('COM_CONTENTBUILDERNG_DETAILS_BACK_TOOLTIP'),
                'closeHref' => $closeListLink,
                'prevTooltip' => Text::_('COM_CONTENTBUILDERNG_DETAILS_PREVIOUS_TOOLTIP'),
                'nextTooltip' => Text::_('COM_CONTENTBUILDERNG_DETAILS_NEXT_TOOLTIP'),
            ],
            JPATH_COMPONENT_SITE . '/layouts'
        )
        : '';

    if ($showTopBar) {
    ?>
        <div class="cb-clear-right"></div>
    <?php
        if ($buttons !== '') {
            echo str_replace('class="cbToolBar ', 'class="cbToolBar cbToolBar--top ', $buttons);
        }
    }
    ?>

    <div class="cbDetailsBody">
        <?php echo $this->event->beforeDisplayContent; ?>
        <?php echo $this->toc ?>
        <?php if ($showStateDisplay || $showRatingDisplay) : ?>
            <div class="cbDetailsMeta d-flex flex-wrap align-items-start gap-4 mb-3">
                <?php if ($showStateDisplay) : ?>
                    <div class="cbDetailState d-flex align-items-center gap-2">
                        <div class="form-label fw-semibold mb-0"><?php echo Text::_('COM_CONTENTBUILDERNG_EDIT_STATE'); ?></div>
                        <?php if ($currentStateTitle !== '') : ?>
                            <span class="badge rounded-pill" style="<?php echo htmlspecialchars($currentStateBadgeStyle, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars($currentStateTitle, ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        <?php else : ?>
                            <span class="text-muted"><?php echo Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE'); ?></span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($showRatingDisplay) : ?>
                    <div class="cbDetailRating d-flex align-items-center gap-2">
                        <div class="form-label fw-semibold mb-0"><?php echo Text::_('COM_CONTENTBUILDERNG_PERM_RATING'); ?></div>
                        <?php echo RatingHelper::getRating((int) $input->getInt('id', 0), (int) $recordId, (float) ($this->rating ?? 0), (int) ($this->rating_slots ?? 0), $input->getCmd('lang', ''), $rating_allowed, (int) ($this->rating_count ?? 0), (int) ($this->rating_sum ?? 0)); ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php echo $this->tpl ?>
        <?php echo $this->event->afterDisplayContent; ?>
    </div>


    <?php if ($showAuditTrail && ($createdTrailText !== '' || $modifiedTrailText !== '')) : ?>
        <div class="cbAuditTrail mt-2 mb-3">
            <?php if ($createdTrailText !== '') : ?>
                <span class="small created-by"><?php echo $createdTrailText; ?></span>
            <?php endif; ?>
            <?php if ($modifiedTrailText !== '') : ?>
                <span class="small created-by"><?php echo $modifiedTrailText; ?></span>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php
    if (MenuParamHelper::resolveInputOrMenuToggle($runtimeApp, 'cb_show_details_bottom_bar', (int) ($this->cb_show_details_bottom_bar ?? 0)) === 1) {
        if ($buttons !== '') {
            echo str_replace('class="cbToolBar ', 'class="cbToolBar cbToolBar--bottom ', $buttons);
        }
    ?>
        <div class="cb-clear-right"></div>
    <?php
    }
    ?>

</div>
