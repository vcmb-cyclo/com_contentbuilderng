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

// No direct access
\defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Factory;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\ComponentHelper;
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

/** @var SiteApplication $app */
$app = \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication();
$frontend = $app->isClient('site');
$permissionService = PermissionService::createFromRuntimeContext();
$new_allowed = $frontend ? $permissionService->authorizeFe('new') : $permissionService->authorize('new');
$edit_allowed = $frontend ? $permissionService->authorizeFe('edit') : $permissionService->authorize('edit');
$delete_allowed = $frontend ? $permissionService->authorizeFe('delete') : $permissionService->authorize('delete');
$state_allowed = $frontend ? $permissionService->authorizeFe('state') : $permissionService->authorize('state');
$rating_allowed = $frontend ? $permissionService->authorizeFe('rating') : $permissionService->authorize('rating');
$view_allowed = $frontend ? $permissionService->authorizeFe('view') : $permissionService->authorize('view');
$fullarticle_allowed = $frontend ? $permissionService->authorizeFe('fullarticle') : $permissionService->authorize('fullarticle');
$isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();

$embeddedListContext = (string) $app->getInput()->getCmd('cblist_embed', '');
$isEmbeddedListRequest = EmbeddedListFieldFilterService::isEmbeddedRequest($embeddedListContext);
$embeddedListFields = $isEmbeddedListRequest
    ? trim((string) $app->getInput()->getString('cblist_fields', ''))
    : '';
$embeddedListRawActions = $isEmbeddedListRequest
    ? trim((string) $app->getInput()->getString('cblist_actions', ''))
    : '';
$embeddedListLimit = $isEmbeddedListRequest ? (string) $app->getInput()->getInt('cblist_limit', 0) : '';
$embeddedListHidePagination = $isEmbeddedListRequest && $app->getInput()->getBool('cblist_hide_pagination', false);
try {
    $cbListAllowedActions = EmbeddedListActionFilterService::parseActions($embeddedListRawActions);
} catch (\InvalidArgumentException) {
    // See list/default.php's identical guard.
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

$new_allowed = $new_allowed && $cbListActionAllowed('new');
$edit_allowed = $edit_allowed && $cbListActionAllowed('edit');
$delete_allowed = $delete_allowed && $cbListActionAllowed('delete');
$state_allowed = $state_allowed && $cbListActionAllowed('state');
$rating_allowed = $rating_allowed && $cbListActionAllowed('rating');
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

$input = $app->getInput();
$safeReturn = NavigationLinkHelper::encodeInternalReturn((string) $input->getString('return', ''));
$hasReturn = $safeReturn !== '';
$topBarToggle = MenuParamHelper::resolveInputOrMenuToggle($app, 'cb_show_top_bar', (int) ($this->cb_show_top_bar ?? 1));
$bottomBarToggle = MenuParamHelper::resolveInputOrMenuToggle($app, 'cb_show_bottom_bar', (int) ($this->cb_show_bottom_bar ?? 1));
$showAuthorToggle = MenuParamHelper::resolveInputOrMenuToggle($app, 'cb_show_author', (int) ($this->cb_show_author ?? 1));

$editBackButtonToggle = -1;
if ($frontend) {
    $editBackButtonToggle = MenuParamHelper::resolveInputOrMenuToggle($app, 'cb_show_details_back_button', (int) ($this->back_button ?? 1));
    if ($editBackButtonToggle >= 0) {
        $showBack = $editBackButtonToggle === 1 && !$hasReturn;
    }
}

$backToList = $input->getInt('backtolist', 0) === 1;
$jsBack = $input->getInt('jsback', 0) === 1;
$layout = $input->getString('layout', '');
$tmpl = $input->getString('tmpl', '');
$id = $input->getInt('id', 0);
$recordId = $input->getCmd('record_id', 0);

// This form is shared by both the create-new-record flow (no record_id) and
// the edit-existing-record flow (record_id > 0) — the embedded-navigation
// firewall (same principle as details/default.php: hiding a link doesn't
// stop a hand-typed URL) must check the action matching whichever flow this
// request actually is, not a single hardcoded action.
if (
    $isEmbeddedListRequest
    && !$cbListActionAllowed(in_array((string) $recordId, ['', '0'], true) ? 'new' : 'edit')
) {
    echo '<div class="alert alert-warning" role="alert">'
        . htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_CBLIST_ACTION_NOT_ENABLED'), ENT_QUOTES, 'UTF-8')
        . '</div>';

    return;
}

$itemId = $input->getInt('Itemid', 0);
$list = (array) $input->get('list', [], 'array');
$listState = NavigationLinkHelper::resolveListState(
    $app,
    $list,
    $id,
    $layout !== '' ? $layout : 'default',
    $itemId
);
$listStart = (int) $listState['start'];
$listLimit = (int) $listState['limit'];
$listOrdering = (string) $listState['ordering'];
$listDirection = (string) $listState['direction'];
$listQuery = NavigationLinkHelper::buildListQuery($listStart, $listLimit, $listOrdering, $listDirection);
$listHiddenFields = ''
    . '<input type="hidden" name="list[start]" value="' . (int) $listStart . '" />' . "\n"
    . '<input type="hidden" name="list[limit]" value="' . (int) $listLimit . '" />' . "\n"
    . '<input type="hidden" name="list[ordering]" value="' . htmlspecialchars($listOrdering, ENT_QUOTES, 'UTF-8') . '" />' . "\n"
    . '<input type="hidden" name="list[direction]" value="' . htmlspecialchars($listDirection, ENT_QUOTES, 'UTF-8') . '" />';
$previewHiddenFields = '';
$previewEnabled = $input->getBool('cb_preview', false);
$previewUntil = $input->getInt('cb_preview_until', 0);
$previewSig = $input->getString('cb_preview_sig', '');
$previewActorId = $input->getInt('cb_preview_actor_id', 0);
$previewActorName = (string) $input->getString('cb_preview_actor_name', '');
$previewUserId = $input->getInt('cb_preview_user_id', 0);
$currentUser = $app->getIdentity();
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
$showPreviewSessionBadge = $isAdminPreview && $currentSessionLabel !== '' && $currentSessionLabel !== $previewActorLabel;
$previewQuery = '';
$adminReturnContext = trim((string) $input->getCmd('cb_admin_return', ''));
$adminReturnDirectStorageId = $input->getInt('storage_id', 0);
$adminReturnUrl = $adminReturnDirectStorageId > 0
    ? Uri::root() . 'administrator/index.php?option=com_contentbuilderng&view=storage&layout=edit&id=' . $adminReturnDirectStorageId
    : Uri::root() . 'administrator/index.php?option=com_contentbuilderng&task=form.edit&id=' . (int) $id;
if ($adminReturnContext === 'forms') {
    $adminReturnUrl = Uri::root() . 'administrator/index.php?option=com_contentbuilderng&view=forms';
}
$previewFormName = trim((string) ($this->form_name ?? ''));
$pageHeadingTitle = trim((string) ($this->page_title ?? ''));
if ($isAdminPreview && $previewFormName !== '') {
    $pageHeadingTitle = $previewFormName;
}
if ($previewFormName === '') {
    $previewFormName = trim((string) ($this->page_title ?? ''));
}
if ($previewFormName === '') {
    $previewFormName = Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE');
}
$previewFormName = htmlspecialchars($previewFormName, ENT_QUOTES, 'UTF-8');
$previewConfigTabLabel = Text::sprintf('COM_CONTENTBUILDERNG_PREVIEW_CONFIG_TAB', Text::_('COM_CONTENTBUILDERNG_PREVIEW_TAB_EDITABLE_TEMPLATE'));
$editableTemplateMissing = !$this->editable_template_configured;
$previewFrontendPermissionKey = in_array((string) $recordId, ['', '0'], true)
    ? 'COM_CONTENTBUILDERNG_PERM_NEW'
    : 'COM_CONTENTBUILDERNG_PERM_EDIT';
$previewRequiredFrontendPermissionGranted = $previewFrontendPermissionKey === 'COM_CONTENTBUILDERNG_PERM_NEW'
    ? $new_allowed
    : $edit_allowed;
$previewFrontendPermissionWarning = Text::sprintf(
    'COM_CONTENTBUILDERNG_PREVIEW_FRONTEND_PERMISSION_MISSING',
    Text::_($previewFrontendPermissionKey)
);
$previewFrontendPermissionHint = Text::sprintf(
    'COM_CONTENTBUILDERNG_PREVIEW_FRONTEND_PERMISSION_HINT',
    Text::_($previewFrontendPermissionKey),
    Text::_('COM_CONTENTBUILDERNG_DISPLAY_FRONTEND')
);
$editScreenAdminUrl = $adminReturnDirectStorageId > 0
    ? Uri::root() . 'administrator/index.php?option=com_contentbuilderng&view=storage&layout=edit&id=' . $adminReturnDirectStorageId
    : Uri::root() . 'administrator/index.php?option=com_contentbuilderng&view=form&layout=edit&id=' . (int) $id . '&tab=tab5&force_view_tab=tab5';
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
$previewColorMode = PreviewColorModeHelper::resolve($input, $isAdminPreview);
$previewQuery = PreviewColorModeHelper::appendQuery($previewQuery, $previewColorMode);
$previewHiddenFields = PreviewColorModeHelper::appendHiddenField($previewHiddenFields, $previewColorMode);
$previewTheme = (string) ($this->preview_theme ?? '');
$previewQuery = PreviewThemeHelper::appendQuery($previewQuery, $previewTheme);
$previewHiddenFields = PreviewThemeHelper::appendHiddenField($previewHiddenFields, $previewTheme);

$directStorageId = $adminReturnDirectStorageId;
if ($directStorageId > 0) {
    // storage_id ne fait pas partie de l'URL d'action du formulaire (qui porte
    // désormais le vrai id du #__contentbuilderng_forms résolu à l'affichage) :
    // sans ce champ caché, la sauvegarde perdrait le contexte "storage direct"
    // et donc la validation de la signature de prévisualisation associée.
    $previewHiddenFields .= "\n" . '<input type="hidden" name="storage_id" value="' . (int) $directStorageId . '" />';
}

// En mode storage direct, $id porte le vrai form résolu à l'affichage :
// retomber sur "id=" ferait perdre le contexte storage_id sur la page
// suivante (isDirectStorageMode y redeviendrait faux), et donc la validation
// de la signature preview.
$idOrStorageIdParam = $directStorageId > 0 ? '&storage_id=' . $directStorageId : '&id=' . $id;

$detailsHref = Route::_(
    'index.php?option=com_contentbuilderng&task=details.display'
        . ($layout !== '' ? '&layout=' . $layout : '')
        . $idOrStorageIdParam
        . '&record_id=' . $recordId
        . ($tmpl !== '' ? '&tmpl=' . $tmpl : '')
        . '&Itemid=' . $itemId
        . ($listQuery !== '' ? '&' . $listQuery : '')
        . $embeddedListQuery
        . $previewQuery
);

$listHref = Route::_(
    'index.php?option=com_contentbuilderng&task=list.display'
        . ($layout !== '' ? '&layout=' . $layout : '')
        . $idOrStorageIdParam
        . ($listQuery !== '' ? '&' . $listQuery : '')
        . ($tmpl !== '' ? '&tmpl=' . $tmpl : '')
        . '&Itemid=' . $itemId
        . $embeddedListQuery
        . $previewQuery
);

$hasRecord = !in_array((string) $recordId, ['', '0'], true);
$currentRecordLabel = trim((string) $recordId);
$showCurrentRecordLabel = !in_array($currentRecordLabel, ['', '0'], true);
$showCurrentRecordLabel = $showCurrentRecordLabel && (int) ($this->show_id_column ?? 0) === 1;
$stateOptions = (array) ($this->states ?? []);
$currentStateId = (int) (($this->state_ids ?? [])[$recordId] ?? 0);
$currentStateTitle = trim((string) (($this->state_titles ?? [])[$recordId] ?? ''));
$currentStateBadgeStyle = $getStateBadgeStyle((string) $recordId, (array) ($this->state_colors ?? []));
$showStateControl = !$editableTemplateMissing && (int) ($this->list_state ?? 0) === 1 && count($stateOptions) > 0 && $hasRecord;
$showRatingControl = (int) ($this->list_rating ?? 0) === 1 && (int) ($this->rating_slots ?? 0) > 0 && $hasRecord;
$backHref = ($backToList || !$hasRecord) ? $listHref : $detailsHref;
if (!isset($showBack)) {
    $showBack = $this->back_button && !$hasReturn;
}
$prevRecordId = property_exists($this, 'prev_record_id') ? (int) $this->prev_record_id : 0;
$nextRecordId = property_exists($this, 'next_record_id') ? (int) $this->next_record_id : 0;
$prevRecordStart = property_exists($this, 'prev_record_start') ? (int) $this->prev_record_start : 0;
$nextRecordStart = property_exists($this, 'next_record_start') ? (int) $this->next_record_start : 0;
$editBaseParams = [
    'option' => 'com_contentbuilderng',
    'task' => 'edit.display',
    'Itemid' => $itemId,
];
// Même remarque que pour $idOrStorageIdParam plus haut : garder storage_id
// pour ne pas perdre le contexte "storage direct" sur la page suivante.
$editBaseParams[$directStorageId > 0 ? 'storage_id' : 'id'] = $directStorageId > 0 ? $directStorageId : $id;
if ($layout !== '') {
    $editBaseParams['layout'] = $layout;
}
if ($tmpl !== '') {
    $editBaseParams['tmpl'] = $tmpl;
}
if ($backToList) {
    $editBaseParams['backtolist'] = 1;
}
if ($jsBack) {
    $editBaseParams['jsback'] = 1;
}
if ($hasReturn) {
    $editBaseParams['return'] = $safeReturn;
}
$editNavBaseLink = NavigationLinkHelper::buildRouteLink($editBaseParams + [
    'list' => [
        'start' => $listStart,
        'limit' => $listLimit,
        'ordering' => $listOrdering,
        'direction' => $listDirection,
    ],
], $previewQuery);
$editPrevHref = $prevRecordId > 0
    ? Route::_(
        NavigationLinkHelper::buildHref(
            NavigationLinkHelper::buildRouteLink($editBaseParams, $previewQuery),
            $prevRecordId,
            $prevRecordStart,
            $listLimit,
            $listOrdering,
            $listDirection
        )
    )
    : '';
$editNextHref = $nextRecordId > 0
    ? Route::_(
        NavigationLinkHelper::buildHref(
            NavigationLinkHelper::buildRouteLink($editBaseParams, $previewQuery),
            $nextRecordId,
            $nextRecordStart,
            $listLimit,
            $listOrdering,
            $listDirection
        )
    )
    : '';
$showAuditTrail = $showAuthorToggle === 1;

$createdOnText = '';
if (!empty($this->created)) {
    $createdOnText = Text::_('COM_CONTENTBUILDERNG_CREATED_ON') . ' ' . HTMLHelper::_('date', $this->created, Text::_('DATE_FORMAT_LC2'));
}

$createdByText = '';
if (!empty($this->created_by)) {
    $createdByText = Text::_('COM_CONTENTBUILDERNG_BY') . ' ' . htmlspecialchars((string) $this->created_by, ENT_QUOTES, 'UTF-8');
}

$modifiedOnText = '';
if (!empty($this->modified)) {
    $modifiedOnText = Text::_('COM_CONTENTBUILDERNG_LAST_UPDATED_ON') . ' ' . HTMLHelper::_('date', $this->modified, Text::_('DATE_FORMAT_LC2'));
}

$modifiedByText = '';
if (!empty($this->modified_by)) {
    $modifiedByText = Text::_('COM_CONTENTBUILDERNG_BY') . ' ' . htmlspecialchars((string) $this->modified_by, ENT_QUOTES, 'UTF-8');
}

$createdTrailText = trim($createdOnText . (($createdOnText !== '' && $createdByText !== '') ? ' ' : '') . $createdByText);
$modifiedTrailText = trim($modifiedOnText . (($modifiedOnText !== '' && $modifiedByText !== '') ? ' ' : '') . $modifiedByText);

$auditTrailHtml = '';
if ($showAuditTrail && ($createdTrailText !== '' || $modifiedTrailText !== '')) {
    ob_start();
    ?>
    <div class="cbAuditTrail mt-2 mb-3">
        <?php if ($createdTrailText !== '') : ?>
            <span class="small created-by"><?php echo $createdTrailText; ?></span>
        <?php endif; ?>
        <?php if ($modifiedTrailText !== '') : ?>
            <span class="small created-by"><?php echo $modifiedTrailText; ?></span>
        <?php endif; ?>
    </div>
    <?php
    $auditTrailHtml = ob_get_clean();
}

$stateControlHtml = '';
if ($showStateControl) {
    ob_start();
    ?>
    <div class="cbEditStateControl mb-3">
        <label class="form-label fw-semibold<?php echo $state_allowed ? '' : ' me-2 mb-0'; ?>" for="cb-edit-state-select-<?php echo (int) $this->id; ?>">
            <?php echo Text::_('COM_CONTENTBUILDERNG_EDIT_STATE'); ?>
        </label>
        <?php if ($state_allowed) : ?>
            <div class="cbEditStateControlRow">
                <select
                    id="cb-edit-state-select-<?php echo (int) $this->id; ?>"
                    class="form-select"
                    name="list_state"
                    data-record-id="<?php echo (int) $recordId; ?>"
                    data-original-value="<?php echo (int) $currentStateId; ?>"
                    onchange="contentbuilderng_edit_state_single(this);">
                    <option value="0"></option>
                    <?php foreach ($stateOptions as $state) : ?>
                        <option
                            value="<?php echo (int) ($state['id'] ?? 0); ?>"
                            data-state-title="<?php echo htmlspecialchars((string) ($state['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                            data-state-color="<?php echo htmlspecialchars((string) ($state['color'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                            <?php echo (int) ($state['id'] ?? 0) === $currentStateId ? ' selected="selected"' : ''; ?>>
                            <?php echo htmlspecialchars((string) ($state['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <span
                    id="cb-edit-state-badge-<?php echo (int) $this->id; ?>"
                    class="badge rounded-pill cbEditStateBadge"
                    style="<?php echo htmlspecialchars($currentStateBadgeStyle, ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo htmlspecialchars($currentStateTitle, ENT_QUOTES, 'UTF-8'); ?>
                </span>
            </div>
        <?php else : ?>
            <?php if ($currentStateTitle !== '') : ?>
                <span class="badge rounded-pill" style="<?php echo htmlspecialchars($currentStateBadgeStyle, ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo htmlspecialchars($currentStateTitle, ENT_QUOTES, 'UTF-8'); ?>
                </span>
            <?php else : ?>
                <span class="text-muted"><?php echo Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE'); ?></span>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php
    $stateControlHtml = ob_get_clean();
}

$ratingControlHtml = '';
if ($showRatingControl) {
    ob_start();
    ?>
    <div class="cbEditRatingControl mb-3">
        <div class="form-label fw-semibold"><?php echo Text::_('COM_CONTENTBUILDERNG_PERM_RATING'); ?></div>
        <?php echo RatingHelper::getRating($id, (int) $recordId, (float) ($this->rating ?? 0), (int) ($this->rating_slots ?? 0), $input->getCmd('lang', ''), $rating_allowed, (int) ($this->rating_count ?? 0), (int) ($this->rating_sum ?? 0)); ?>
    </div>
    <?php
    $ratingControlHtml = ob_get_clean();
}

$wa = $app->getDocument()->getWebAssetManager();
$wa->useStyle('com_contentbuilderng.edit');
if (!empty($this->debug_mode)) {
    $wa->useStyle('com_contentbuilderng.debug-panel');
}
if (!empty($this->theme_css) || !empty($this->theme_js)) {
    $themeCss = trim((string) ($this->theme_css ?? ''));
    if ($themeCss !== '') {
        $wa->addInlineStyle($themeCss);
    }

    $themeJs = trim((string) ($this->theme_js ?? ''));
    if ($themeJs !== '') {
        $wa->addInlineScript($themeJs);
    }
}
PreviewColorModeHelper::registerAssets($wa, $previewColorMode);
?>
<form id="contentbuilderng-delete-form" action="<?php echo Route::_('index.php'); ?>" method="post" class="d-none">
    <input type="hidden" name="option" value="com_contentbuilderng">
    <input type="hidden" name="task" value="edit.delete">
    <input type="hidden" name="id" value="<?php echo (int) $id; ?>">
    <input type="hidden" name="cid[]" value="<?php echo (int) $recordId; ?>">
    <input type="hidden" name="Itemid" value="<?php echo (int) $itemId; ?>">
    <?php if ($input->getInt('storage_id', 0) > 0) : ?>
        <input type="hidden" name="storage_id" value="<?php echo $input->getInt('storage_id', 0); ?>">
    <?php endif; ?>
    <?php if ($tmpl !== '') : ?>
        <input type="hidden" name="tmpl" value="<?php echo htmlspecialchars($tmpl, ENT_QUOTES, 'UTF-8'); ?>">
    <?php endif; ?>
    <?php if ($layout !== '') : ?>
        <input type="hidden" name="layout" value="<?php echo htmlspecialchars($layout, ENT_QUOTES, 'UTF-8'); ?>">
    <?php endif; ?>
    <?php foreach ($embeddedListParams as $embeddedListName => $embeddedListValue) : ?>
        <input type="hidden" name="<?php echo htmlspecialchars($embeddedListName, ENT_QUOTES, 'UTF-8'); ?>" value="<?php echo htmlspecialchars($embeddedListValue, ENT_QUOTES, 'UTF-8'); ?>">
    <?php endforeach; ?>
    <?php echo $listHiddenFields; ?>
    <?php echo $previewHiddenFields; ?>
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
<script>
    function contentbuilderng_delete() {
        var confirmed = confirm('<?php echo Text::_('COM_CONTENTBUILDERNG_CONFIRM_DELETE_MESSAGE'); ?>');
        if (confirmed) {
            document.getElementById('contentbuilderng-delete-form').submit();
        }
    }

    if (typeof FF_SELECTED_DEBUG === "undefined") {
        var FF_SELECTED_DEBUG = false;
    }

    function ff_setSelected(name, value, checked) {
        if (checked === undefined) checked = true;
        if (value === undefined || value === null) value = "";
        value = String(value).trim();

        var el = null;
        if (typeof ff_getElementByName === "function") {
            try {
                el = ff_getElementByName(name);
            } catch (e) {
                el = null;
            }
        }
        if (!el) {
            var nodes = document.getElementsByName(name);
            if (nodes && nodes.length) el = nodes[0];
        }

        if (el && el.tagName === "SELECT") {
            return ff_setSelected_listNode(el, name, value);
        }
        if (el && el.element && el.element.tagName === "SELECT") {
            return ff_setSelected_listNode(el.element, name, value);
        }
        if (el && el[0] && el[0].tagName === "SELECT") {
            return ff_setSelected_listNode(el[0], name, value);
        }

        return ff_setSelected_groupBF(name, value, checked);
    }

    function ff_setSelected_listNode(selectEl, name, value) {
        var found = false;
        for (var i = 0; i < selectEl.options.length; i++) {
            if (String(selectEl.options[i].value) == value) {
                selectEl.selectedIndex = i;
                found = true;
                break;
            }
        }
        if (FF_SELECTED_DEBUG) {
            console.log("[BF] ff_setSelected SELECT name=" + name + " value=" + value + " found=" + found);
        }
        if (!found) return false;
        try {
            if (typeof selectEl.onchange === "function") selectEl.onchange();
            selectEl.dispatchEvent(new Event("change", {
                bubbles: true
            }));
        } catch (e) {}
        return true;
    }

    function ff_setSelected_groupBF(name, value, checked) {
        var htmlName = name;

        try {
            if (typeof ff_elements !== "undefined") {
                for (var i = 0; i < ff_elements.length; i++) {
                    if (ff_elements[i][2] == name) {
                        var e = typeof ff_getElementByIndex === "function" ? ff_getElementByIndex(i) : null;
                        if (e && e.name) htmlName = e.name;
                        break;
                    }
                }
            }
        } catch (e) {}

        var nodes = document.getElementsByName(htmlName);
        if ((!nodes || nodes.length === 0) && htmlName.slice(-2) !== "[]") {
            nodes = document.getElementsByName(htmlName + "[]");
            if (nodes && nodes.length > 0) htmlName = htmlName + "[]";
        }

        if (!nodes || nodes.length === 0) {
            if (FF_SELECTED_DEBUG) console.warn("[BF] ff_setSelected GROUP not found name=" + name + " htmlName=" + htmlName);
            return false;
        }

        var values = [value];
        if (value.indexOf(";") >= 0) values = value.split(/\s*;\s*/);
        else if (value.indexOf(",") >= 0) values = value.split(/\s*,\s*/);

        var done = false;

        for (var n = 0; n < nodes.length; n++) {
            var input = nodes[n];
            var v = String(input.value);

            if (input.type === "radio") {
                if (v == value) {
                    input.checked = checked;
                    done = true;
                    break;
                }
            } else if (input.type === "checkbox") {
                for (var k = 0; k < values.length; k++) {
                    if (v == String(values[k])) {
                        input.checked = checked;
                        done = true;
                        break;
                    }
                }
            }
        }

        if (FF_SELECTED_DEBUG) {
            console.log("[BF] ff_setSelected GROUP name=" + name + " htmlName=" + htmlName + " value=" + value + " done=" + done);
        }

        return done;
    }

    function ff_setChecked(name, value, checked) {
        var missingInputs = (name === undefined || name === null || value === undefined || value === null);
        if (checked === undefined) checked = true;
        if (value === undefined || value === null) value = "";
        if (name === undefined || name === null) name = "";
        name = String(name).trim();
        value = String(value).trim();

        var result = ff_setSelected_groupBF(name, value, checked);

        if (missingInputs) {
            console.warn("[BF] ff_setChecked called with undefined inputs", {
                name: name,
                value: value,
                checked: checked
            });
        } else if (!result) {
            console.warn("[BF] ff_setChecked element not found", {
                name: name,
                value: value
            });
        }

        return result;
    }

    var cbInitialEditFormState = "";
    var cbUnsavedChangesWarning = <?php echo json_encode(Text::_('COM_CONTENTBUILDERNG_UNSAVED_CHANGES_WARNING')); ?>;

    function cbShouldTrackFieldForDirtyState(field) {
        if (!field || field.disabled) {
            return false;
        }

        var type = (field.type || "").toLowerCase();
        if (type === "hidden" || type === "submit" || type === "button" || type === "reset" || type === "image") {
            return false;
        }

        var name = field.name || field.id || "";
        if (name === "") {
            return false;
        }

        return true;
    }

    function cbCaptureEditFormState(root) {
        if (!root) {
            return "";
        }

        var parts = [];
        var fields = root.querySelectorAll("input, select, textarea");
        for (var i = 0; i < fields.length; i++) {
            var field = fields[i];
            if (!cbShouldTrackFieldForDirtyState(field)) {
                continue;
            }

            var name = field.name || field.id || "";
            var tag = (field.tagName || "").toLowerCase();
            var type = (field.type || "").toLowerCase();

            if (type === "checkbox" || type === "radio") {
                parts.push(name + "=" + (field.checked ? "1" : "0"));
                continue;
            }

            if (tag === "select" && field.multiple) {
                var selected = [];
                for (var j = 0; j < field.options.length; j++) {
                    if (field.options[j].selected) {
                        selected.push(field.options[j].value);
                    }
                }
                parts.push(name + "=" + selected.join(","));
                continue;
            }

            parts.push(name + "=" + field.value);
        }

        return parts.join("&");
    }

    function cbHasUnsavedEditChanges(root) {
        return cbCaptureEditFormState(root) !== cbInitialEditFormState;
    }

    function cbAttachEditNavigationWarning() {
        var form = document.getElementById("adminForm");
        var wrapper = document.getElementById("cbEditableWrapper<?php echo (int) $this->id; ?>");
        var stateRoot = form || wrapper;
        if (!stateRoot) {
            return;
        }

        cbInitialEditFormState = cbCaptureEditFormState(stateRoot);
        window.addEventListener("load", function() {
            cbInitialEditFormState = cbCaptureEditFormState(stateRoot);
        });

        var navButtons = document.querySelectorAll(".cbPrevButton, .cbNextButton");
        for (var i = 0; i < navButtons.length; i++) {
            navButtons[i].addEventListener("click", function(event) {
                if (!cbHasUnsavedEditChanges(stateRoot)) {
                    return;
                }

                if (!confirm(cbUnsavedChangesWarning)) {
                    event.preventDefault();
                }
            });
        }
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", cbAttachEditNavigationWarning);
    } else {
        cbAttachEditNavigationWarning();
    }

    function cbColourStateSelectOptions() {
        var select = document.getElementById("cb-edit-state-select-<?php echo (int) $this->id; ?>");
        if (!select) {
            return;
        }

        for (var i = 0; i < select.options.length; i++) {
            var option = select.options[i];
            var stateColor = String(option.getAttribute("data-state-color") || "");

            if (!/^[0-9a-f]{6}$/i.test(stateColor.replace(/^#/, ""))) {
                continue;
            }

            var color = stateColor.replace(/^#/, "");
            var r = parseInt(color.substring(0, 2), 16);
            var g = parseInt(color.substring(2, 4), 16);
            var b = parseInt(color.substring(4, 6), 16);
            var brightness = ((r * 299) + (g * 587) + (b * 114)) / 1000;
            var textColor = brightness >= 150 ? "#16324F" : "#FFFFFF";

            // !important: Firefox drops a plain inline value on <option>,
            // overridden by its own UA stylesheet; Chrome honours it either way.
            option.style.setProperty("background-color", "#" + color, "important");
            option.style.setProperty("color", textColor, "important");
        }
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", cbColourStateSelectOptions);
    } else {
        cbColourStateSelectOptions();
    }

    function contentbuilderng_edit_state_single(select) {
        var form = document.getElementById("adminForm");
        if (!form || !select) {
            return;
        }

        var recordId = String(select.getAttribute("data-record-id") || "");
        if (recordId === "" || recordId === "0") {
            return;
        }

        var formData = new FormData(form);
        formData.set("task", "edit.state");
        formData.set("cb_ajax", "1");
        formData.set("list_state", String(select.value || "0"));
        formData.delete("cid[]");
        formData.append("cid[]", recordId);
        formData.set("boxchecked", "1");

        var originalValue = String(select.getAttribute("data-original-value") || "");
        var badge = document.getElementById("cb-edit-state-badge-<?php echo (int) $this->id; ?>");
        select.disabled = true;

        fetch(form.getAttribute("action") || window.location.href, {
            method: "POST",
            body: formData,
            credentials: "same-origin",
            headers: {
                "X-Requested-With": "XMLHttpRequest"
            }
        })
            .then(function(response) {
                return response.text().then(function(text) {
                    var payload = null;

                    try {
                        payload = JSON.parse(text);
                    } catch (error) {
                        payload = null;
                    }

                    if (!response.ok || !payload || payload.success !== true) {
                        throw new Error(payload && payload.message ? payload.message : <?php echo json_encode(Text::_('COM_CONTENTBUILDERNG_ERROR')); ?>);
                    }

                    select.setAttribute("data-original-value", String(select.value || "0"));
                    if (badge) {
                        var selectedOption = select.options[select.selectedIndex] || null;
                        var stateTitle = selectedOption ? String(selectedOption.getAttribute("data-state-title") || "") : "";
                        var stateColor = selectedOption ? String(selectedOption.getAttribute("data-state-color") || "") : "";
                        badge.textContent = stateTitle;
                        badge.style.cssText = "";

                        if (/^[0-9a-f]{6}$/i.test(stateColor)) {
                            var color = stateColor.replace(/^#/, "");
                            var r = parseInt(color.substring(0, 2), 16);
                            var g = parseInt(color.substring(2, 4), 16);
                            var b = parseInt(color.substring(4, 6), 16);
                            var brightness = ((r * 299) + (g * 587) + (b * 114)) / 1000;
                            var textColor = brightness >= 150 ? "#16324F" : "#FFFFFF";
                            badge.style.backgroundColor = "#" + color;
                            badge.style.color = textColor;
                        }
                    }
                    cbInitialEditFormState = cbCaptureEditFormState(form);
                });
            })
            .catch(function(error) {
                select.value = originalValue;
                window.alert(error && error.message ? error.message : <?php echo json_encode(Text::_('COM_CONTENTBUILDERNG_ERROR')); ?>);
            })
            .finally(function() {
                select.disabled = false;
            });
    }
</script>
<div class="cbEditableWrapper" id="cbEditableWrapper<?php echo $this->id; ?>">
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
            (int) $id,
            $frontend
        );
        $debugCbListActions = EmbeddedListActionFilterService::debugState(
            ['new', 'edit', 'delete', 'state', 'rating'],
            $cbListAllowedActions
        );
        $debugFilters = [
            'record_id' => $recordId,
            'ordering' => $listState['ordering'] ?? '',
            'direction' => $listState['direction'] ?? '',
            'limit' => $listState['limit'] ?? 0,
            'start' => $listState['start'] ?? 0,
        ];
        if (!empty($this->debug_enable_logs)) {
            Logger::info('Frontend edit debug request', [
                'formId' => (int) $id,
                'recordId' => (string) $recordId,
            ]);
        }
        $debugFields = [];
        $debugValidationsEnabled = (bool) ComponentHelper::getParams('com_contentbuilderng')->get('enable_validations', 1);
        if ($id > 0) {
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
                ->where($debugDb->quoteName('form_id') . ' = ' . (int) $id)
                ->order($debugDb->quoteName('ordering'));
            $debugDb->setQuery($debugFieldsQuery);
            $debugFields = $debugDb->loadAssocList() ?: [];
        }
        echo LayoutHelper::render('contentbuilderng.debug_panel', [
            'formId' => (int) $id,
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
    <?php if ($isAdminPreview): ?>
        <div class="alert alert-warning cbPreviewBanner d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <span>
                <span class="icon-eye icon-fw" aria-hidden="true"></span>
                <?php echo Text::_('COM_CONTENTBUILDERNG_PREVIEW_MODE') . ' - ' . Text::sprintf('COM_CONTENTBUILDERNG_PREVIEW_CURRENT_FORM', $previewFormName); ?>
                <?php echo LayoutHelper::render('contentbuilderng.preview_color_mode', ['mode' => $previewColorMode]); ?>
                <?php echo LayoutHelper::render('contentbuilderng.preview_theme', ['theme' => $previewTheme, 'storedTheme' => (string) ($this->stored_theme ?? ''), 'themes' => PreviewThemeHelper::availableThemes()]); ?>
                <?php if ($previewActorLabel !== ''): ?>
                    <span class="badge text-bg-secondary ms-2"><?php echo Text::sprintf('COM_CONTENTBUILDERNG_PREVIEW_ACTOR_BADGE', htmlspecialchars($previewActorLabel, ENT_QUOTES, 'UTF-8')); ?><?php echo $previewActorId > 0 ? ' (#' . (int) $previewActorId . ')' : ''; ?></span>
                <?php endif; ?>
                <?php if ($showPreviewSessionBadge): ?>
                    <span class="badge text-bg-secondary ms-1"><?php echo Text::sprintf('COM_CONTENTBUILDERNG_PREVIEW_SESSION_BADGE', htmlspecialchars($currentSessionLabel, ENT_QUOTES, 'UTF-8')); ?></span>
                <?php endif; ?>
                <span class="cb-preview-config-help" title="<?php echo htmlspecialchars($previewConfigTabLabel, ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars($previewConfigTabLabel, ENT_QUOTES, 'UTF-8'); ?>" tabindex="0">
                    <span class="fa-solid fa-circle-question" aria-hidden="true"></span>
                </span>
                <br />
                <small class="d-inline-block mt-1">
                    <?php echo htmlspecialchars($previewFrontendPermissionHint, ENT_QUOTES, 'UTF-8'); ?>
                </small>
                <?php if (!$previewRequiredFrontendPermissionGranted): ?>
                    <br />
                    <strong><?php echo htmlspecialchars($previewFrontendPermissionWarning, ENT_QUOTES, 'UTF-8'); ?></strong>
                <?php endif; ?>
                <?php if ($editableTemplateMissing): ?>
                    <br />
                    <strong><?php echo Text::_('COM_CONTENTBUILDERNG_PREVIEW_EDITABLE_TEMPLATE_MISSING'); ?></strong>
                <?php endif; ?>
            </span>
            <span class="d-inline-flex flex-wrap align-items-center gap-2">
                <?php if ($editableTemplateMissing): ?>
                    <a class="btn btn-sm btn-outline-warning" href="<?php echo htmlspecialchars($editScreenAdminUrl, ENT_QUOTES, 'UTF-8'); ?>">
                        <span class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></span>
                        <?php echo Text::_('COM_CONTENTBUILDERNG_PREVIEW_OPEN_EDIT_SCREEN'); ?>
                    </a>
                <?php endif; ?>
                <a class="btn btn-sm btn-outline-secondary" href="<?php echo $adminReturnUrl; ?>" data-cb-close-preview>
                    <span class="fa-solid fa-xmark me-1" aria-hidden="true"></span>
                    <?php echo Text::_('COM_CONTENTBUILDERNG_CLOSE_PREVIEW'); ?>
                </a>
            </span>
        </div>
    <?php endif; ?>
    <?php
    if ($this->show_page_heading && $pageHeadingTitle !== '') {
    ?>
        <?php if ((int) ($this->show_title_breadcrumb ?? 1) === 1) : ?>
            <h1 class="h3 mb-4 cbPageBreadcrumb">
                <a class="cbPageBreadcrumbLink text-decoration-none" href="<?php echo $listHref; ?>">
                    <?php echo $this->escape($pageHeadingTitle); ?>
                </a>
                <?php if (!$backToList && $hasRecord) : ?>
                    <span class="text-muted mx-1" aria-hidden="true">&rsaquo;</span>
                    <a class="cbPageBreadcrumbLink text-decoration-none" href="<?php echo $detailsHref; ?>">
                        <?php echo Text::_('COM_CONTENTBUILDERNG_BREADCRUMB_DETAILS'); ?>
                    </a>
                <?php endif; ?>
                <span class="text-muted mx-1" aria-hidden="true">&rsaquo;</span>
                <span class="text-muted"><?php echo Text::_('COM_CONTENTBUILDERNG_BREADCRUMB_EDIT'); ?></span>
            </h1>
        <?php else : ?>
            <h1 class="h3 mb-4">
                <?php echo $this->escape($pageHeadingTitle); ?>
            </h1>
        <?php endif; ?>
    <?php
    }
    ?>
    <?php echo  $this->event->afterDisplayTitle; ?>
    <?php
    ob_start();
    if ($this->record_id && $edit_allowed && $this->create_articles && $fullarticle_allowed) {
    ?>
        <button type="button" class="btn btn-sm btn-outline-secondary cbButton cbArticleSettingsButton" title="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_EDIT_ARTICLE_SETTINGS_TOOLTIP'), ENT_QUOTES, 'UTF-8'); ?>" onclick="var o=document.getElementById('cbArticleOptions');o.hidden=!o.hidden;"><span class="fa-solid fa-gear me-1" aria-hidden="true"></span><?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_ARTICLE_SETTINGS'); ?></button>
    <?php
    }
    if (($edit_allowed || $new_allowed) && !$this->edit_by_type && !$editableTemplateMissing) {
    ?>
        <button type="button" class="btn btn-sm btn-outline-secondary cbButton cbSaveButton" title="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_EDIT_SAVE_TOOLTIP'), ENT_QUOTES, 'UTF-8'); ?>" onclick="document.getElementById('contentbuilderng_task').value='edit.save';contentbuilderng.onSubmit();">
            <span class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></span>
            <?php echo trim($this->save_button_title) != '' ? htmlspecialchars($this->save_button_title, ENT_QUOTES, 'UTF-8') : Text::_('COM_CONTENTBUILDERNG_SAVE'); ?>
        </button>
    <?php
    }
    if ($this->record_id && $edit_allowed && $this->create_articles && $this->edit_by_type && $fullarticle_allowed) {
    ?>
        <button type="button" class="btn btn-sm btn-outline-secondary cbButton cbArticleSettingsButton" title="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_EDIT_APPLY_ARTICLE_SETTINGS_TOOLTIP'), ENT_QUOTES, 'UTF-8'); ?>" onclick="document.getElementById('contentbuilderng_task').value='edit.apply';contentbuilderng.onSubmit();">
            <span class="fa-solid fa-check me-1" aria-hidden="true"></span>
            <?php echo Text::_('COM_CONTENTBUILDERNG_APPLY_ARTICLE_SETTINGS'); ?>
        </button>
    <?php
    }
    $editToolbarExtraHtml = ob_get_clean();
    $buttons = LayoutHelper::render(
        'contentbuilderng.action_toolbar',
        [
            'toolbarClass' => 'mb-5',
            'currentRecordLabel' => $currentRecordLabel,
            'showCurrentRecordLabel' => $showCurrentRecordLabel,
            'prevRecordId' => $prevRecordId,
            'nextRecordId' => $nextRecordId,
            'prevHref' => $editPrevHref,
            'nextHref' => $editNextHref,
            'navBaseLink' => $editNavBaseLink,
            'prevTooltip' => Text::_('COM_CONTENTBUILDERNG_EDIT_PREVIOUS_TOOLTIP'),
            'nextTooltip' => Text::_('COM_CONTENTBUILDERNG_EDIT_NEXT_TOOLTIP'),
            'extraHtml' => $editToolbarExtraHtml,
            'showDelete' => $this->record_id && $delete_allowed,
            'deleteTitle' => Text::_('COM_CONTENTBUILDERNG_DELETE'),
            'deleteTooltip' => Text::_('COM_CONTENTBUILDERNG_EDIT_DELETE_TOOLTIP'),
            'showClose' => $showBack,
            'closeTitle' => Text::_('COM_CONTENTBUILDERNG_CANCEL'),
            'closeTooltip' => Text::_('COM_CONTENTBUILDERNG_EDIT_BACK_TOOLTIP'),
            'closeHref' => $jsBack ? '' : $backHref,
            'closeOnclick' => $jsBack ? 'history.back(-1);void(0);' : '',
        ],
        JPATH_COMPONENT_SITE . '/layouts'
    );

    if ($topBarToggle === 1) {
    ?>
    <?php
        echo str_replace('class="cbToolBar ', 'class="cbToolBar cbToolBar--top ', $buttons);
    }

    if ($this->create_articles && $fullarticle_allowed) {

        ?>
        <?php
        if (!$this->edit_by_type) {
        ?>
            <form class="form-horizontal mt-5 mb-5" name="adminForm" id="adminForm" onsubmit="return false;" action="<?php echo Route::_('index.php?option=com_contentbuilderng&task=edit.display' . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') != '' ? '&layout=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') : '') . '&id=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('id', 0) . '&record_id=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getCmd('record_id',  '') . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') != '' ? '&tmpl=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') : '') . '&Itemid=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('Itemid', 0) . ($listQuery !== '' ? '&' . $listQuery : '') . $embeddedListQuery); ?>" method="post" enctype="multipart/form-data">
            <?php
        }
            ?>
            <?php
            if ($this->edit_by_type) {
            ?>
                <form class="mt-5 mb-5" name="adminForm" id="adminForm" onsubmit="return false;" action="<?php echo Route::_('index.php?option=com_contentbuilderng&task=edit.display' . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') != '' ? '&layout=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') : '') . '&id=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('id', 0) . '&record_id=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getCmd('record_id',  '') . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') != '' ? '&tmpl=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') : '') . '&Itemid=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('Itemid', 0) . ($listQuery !== '' ? '&' . $listQuery : '') . $embeddedListQuery); ?>" method="post" enctype="multipart/form-data">
                <?php
            }
                ?>

                <div id="cbArticleOptions" hidden>

                    <fieldset class="border rounded p-3 mb-3">
                        <ul class="list-unstyled mb-0">
                            <li><?php echo $this->article_options->getLabel('alias'); ?>
                                <?php echo $this->article_options->getInput('alias'); ?></li>

                            <li><?php echo $this->article_options->getLabel('catid'); ?>
                                <?php echo $this->article_options->getInput('catid'); ?></li>

                            <li><?php echo $this->article_options->getLabel('access'); ?>
                                <?php echo $this->article_options->getInput('access'); ?></li>

                            <li><?php echo $this->article_options->getLabel('featured'); ?>
                                <?php echo $this->article_options->getInput('featured'); ?></li>

                            <li><?php echo $this->article_options->getLabel('language'); ?>
                                <?php echo $this->article_options->getInput('language'); ?></li>
                            <?php
                            if (!$this->limited_options) {
                            ?>
                                <li><?php echo $this->article_options->getLabel('id'); ?>
                                    <?php echo $this->article_options->getInput('id'); ?></li>
                            <?php
                            }
                            ?>
                        </ul>
                        <div class="clr"></div>
                    </fieldset>

                    <fieldset class="border rounded p-3 mb-3">
                        <ul class="list-unstyled mb-0">

                            <?php
                            if (!$this->limited_options && \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->isClient('administrator')) {
                            ?>
                                <li><?php echo $this->article_options->getLabel('created_by'); ?>
                                    <?php echo $this->article_options->getInput('created_by'); ?></li>

                            <?php
                            }
                            ?>
                            <li><?php echo $this->article_options->getLabel('created_by_alias'); ?>
                                <?php echo $this->article_options->getInput('created_by_alias'); ?></li>

                            <?php
                            if (!$this->limited_options) {
                            ?>
                                <li><?php echo $this->article_options->getLabel('created'); ?>
                                    <?php echo $this->article_options->getInput('created'); ?></li>
                            <?php
                            }
                            ?>

                            <li><?php echo $this->article_options->getLabel('publish_up'); ?>
                                <?php echo $this->article_options->getInput('publish_up'); ?></li>

                            <li><?php echo $this->article_options->getLabel('publish_down'); ?>
                                <?php echo $this->article_options->getInput('publish_down'); ?></li>
                            <?php
                            if (!$this->limited_options) {
                            ?>
                                <?php if ($this->article_settings->modified_by) : ?>
                                    <li><?php echo $this->article_options->getLabel('modified_by'); ?>
                                        <?php echo $this->article_options->getInput('modified_by'); ?></li>

                                    <li><?php echo $this->article_options->getLabel('modified'); ?>
                                        <?php echo $this->article_options->getInput('modified'); ?></li>
                                <?php endif; ?>

                                <?php if ($this->article_settings->version) : ?>
                                    <li><?php echo $this->article_options->getLabel('version'); ?>
                                        <?php echo $this->article_options->getInput('version'); ?></li>
                                <?php endif; ?>

                                <?php if ($this->article_settings->hits) : ?>
                                    <li><?php echo $this->article_options->getLabel('hits'); ?>
                                        <?php echo $this->article_options->getInput('hits'); ?></li>
                                <?php endif; ?>
                            <?php
                            }
                            ?>
                        </ul>
                    </fieldset>

                    <?php
                    if (!$this->limited_options) {
                    ?>
                        <?php $fieldSets = $this->article_options->getFieldsets('attribs'); ?>
                        <?php foreach ($fieldSets as $name => $fieldSet) : ?>
                            <?php if (!in_array($name, array('editorConfig', 'basic-limited'))) : ?>

                                <?php if (isset($fieldSet->description) && trim($fieldSet->description)) : ?>
                                    <p class="tip"><?php echo $this->escape(Text::_($fieldSet->description)); ?></p>
                                <?php endif; ?>
                                <fieldset class="border rounded p-3 mb-3">
                                    <ul class="list-unstyled mb-0">
                                        <?php foreach ($this->article_options->getFieldset($name) as $field) : ?>
                                            <li><?php echo $field->label; ?><?php echo $field->input; ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </fieldset>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php
                    }
                    ?>
                    <fieldset class="border rounded p-3 mb-3">
                        <?php echo $this->article_options->getLabel('metadesc'); ?>
                        <?php echo $this->article_options->getInput('metadesc'); ?>

                        <?php echo $this->article_options->getLabel('metakey'); ?>
                        <?php echo $this->article_options->getInput('metakey'); ?>
                        <?php
                        if (!$this->limited_options) {
                        ?>
                            <?php foreach ($this->article_options->getGroup('metadata') as $field): ?>
                                <?php if ($field->hidden): ?>
                                    <?php echo $field->input; ?>
                                <?php else: ?>
                                    <?php echo $field->label; ?>
                                    <?php echo $field->input; ?>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php
                        }
                        ?>
                    </fieldset>

                </div>
                <?php

                if (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') != '') {
                ?>
                    <input type="hidden" name="tmpl" value="<?php echo \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string'); ?>" />
                <?php
                }
                ?>
                <input type="hidden" name="Itemid" value="<?php echo \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('Itemid', 0); ?>" />
                <input type="hidden" name="task" id="contentbuilderng_task" value="edit.save" />
                <input type="hidden" name="backtolist" value="<?php echo \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('backtolist', 0); ?>" />
                <input type="hidden" name="return" value="<?php echo htmlspecialchars($safeReturn, ENT_QUOTES, 'UTF-8'); ?>" />
                <?php echo $listHiddenFields; ?>
                <?php echo $previewHiddenFields; ?>
                <?php echo HTMLHelper::_('form.token'); ?>
                <?php
                if ($this->edit_by_type) {
                ?>
                </form>
            <?php
                }
            ?>
            <?php echo $this->event->beforeDisplayContent; ?>
            <?php echo $this->toc ?>
            <?php echo $stateControlHtml; ?>
            <?php echo $ratingControlHtml; ?>
            <div class="cbEditableBody">
                <?php echo $this->tpl ?>
            </div>
            <?php echo $this->event->afterDisplayContent; ?>
            <?php echo $auditTrailHtml; ?>
            <?php
            if ($bottomBarToggle === 1) {

                echo str_replace('class="cbToolBar ', 'class="cbToolBar cbToolBar--bottom ', $buttons);
            ?>
            <?php
            }
            ?>
            <?php
            if (!$this->edit_by_type) {
            ?>
            </form>
        <?php
            }
        ?>
        <?php
    } else {
        if ($this->edit_by_type) {
        ?>
            <form class="mt-5" name="adminForm" id="adminForm" onsubmit="return false;" action="<?php echo Route::_('index.php?option=com_contentbuilderng&task=edit.display' . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') != '' ? '&layout=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') : '') . '&id=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('id', 0) . '&record_id=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getCmd('record_id',  '') . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') != '' ? '&tmpl=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') : '') . '&Itemid=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('Itemid', 0) . ($listQuery !== '' ? '&' . $listQuery : '') . $embeddedListQuery); ?>" method="post" enctype="multipart/form-data">
                <?php
                if (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') != '') {
                ?>
                    <input type="hidden" name="tmpl" value="<?php echo \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string'); ?>" />
                <?php
                }
                ?>
                <input type="hidden" name="Itemid" value="<?php echo \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('Itemid', 0); ?>" />
                <input type="hidden" name="task" id="contentbuilderng_task" value="edit.save" />
                <input type="hidden" name="backtolist" value="<?php echo \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('backtolist', 0); ?>" />
                <input type="hidden" name="return" value="<?php echo htmlspecialchars($safeReturn, ENT_QUOTES, 'UTF-8'); ?>" />
                <?php echo $listHiddenFields; ?>
                <?php echo $previewHiddenFields; ?>
                <?php echo HTMLHelper::_('form.token'); ?>
            </form>
            <?php echo $this->event->beforeDisplayContent; ?>
            <?php echo $this->toc ?>
            <?php echo $stateControlHtml; ?>
            <?php echo $ratingControlHtml; ?>
            <div class="cbEditableBody">
                <?php echo $this->tpl ?>
            </div>
            <?php echo $this->event->afterDisplayContent; ?>
            <?php echo $auditTrailHtml; ?>
            <?php
            if ($bottomBarToggle === 1) {

                echo str_replace('class="cbToolBar ', 'class="cbToolBar cbToolBar--bottom ', $buttons);
            ?>
            <?php
            }
            ?>
        <?php
        } else {
        ?>
            <form class="form-horizontal" name="adminForm" id="adminForm" onsubmit="return false;" action="<?php echo Route::_('index.php?option=com_contentbuilderng&task=edit.display' . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') != '' ? '&layout=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') : '') . '&id=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('id', 0) . '&record_id=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getCmd('record_id',  '') . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') != '' ? '&tmpl=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') : '') . '&Itemid=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('Itemid', 0) . ($listQuery !== '' ? '&' . $listQuery : '') . $embeddedListQuery); ?>" method="post" enctype="multipart/form-data">
                <?php echo $this->event->beforeDisplayContent; ?>
                <?php echo $this->toc ?>
                <?php echo $stateControlHtml; ?>
                <?php echo $ratingControlHtml; ?>
                <div class="cbEditableBody">
                    <?php echo $this->tpl ?>
                </div>
                <?php echo $this->event->afterDisplayContent; ?>
                <?php echo $auditTrailHtml; ?>
                <?php
                if (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') != '') {
                ?>
                    <input type="hidden" name="tmpl" value="<?php echo \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string'); ?>" />
                <?php
                }
                ?>
                <input type="hidden" name="Itemid" value="<?php echo \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('Itemid', 0); ?>" />
                <input type="hidden" name="task" id="contentbuilderng_task" value="edit.save" />
                <input type="hidden" name="backtolist" value="<?php echo \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('backtolist', 0); ?>" />
                <input type="hidden" name="return" value="<?php echo htmlspecialchars($safeReturn, ENT_QUOTES, 'UTF-8'); ?>" />
                <?php echo $listHiddenFields; ?>
                <?php echo $previewHiddenFields; ?>
                <?php echo HTMLHelper::_('form.token'); ?>
            </form>
            <?php
            if ($bottomBarToggle === 1) {

                echo str_replace('class="cbToolBar ', 'class="cbToolBar cbToolBar--bottom ', $buttons);
            ?>
            <?php
            }
            ?>
    <?php
        }
    }
    ?>
</div>
