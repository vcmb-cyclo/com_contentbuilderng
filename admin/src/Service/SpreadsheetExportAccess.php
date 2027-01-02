<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Administrator\Service;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\Logger;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use CB\Component\Contentbuilderng\Site\Helper\MenuListConfigurationHelper;
use CB\Component\Contentbuilderng\Site\Service\EmbeddedListActionFilterService;
use CB\Component\Contentbuilderng\Site\Service\EmbeddedListFieldFilterService;
use CB\Component\Contentbuilderng\Site\Service\MenuDataFilterService;
use Joomla\CMS\Language\Text;

\defined('_JEXEC') or die;

final class SpreadsheetExportAccess
{
    private const SESSION_KEY = 'com_contentbuilderng.xlsx';

    private static function allowed(int $id): bool
    {
        $app = RuntimeContextHelper::getApplication();
        $input = $app->getInput();
        if (
            !$app->isClient('site')
            || $id < 1 || $input->getBool('cb_preview') || PreviewContext::active()
            || $input->getCmd('cb_new_show_export') === 'no'
            || !EmbeddedListActionFilterService::isRequestAllowed(
                (string) $input->getCmd('cblist_embed', ''),
                (string) $input->getString('cblist_actions', ''),
                'export'
            )
        ) {
            return false;
        }

        $permissions = PermissionService::createFromRuntimeContext();
        $permissions->setPermissions($id, 0, '_fe');

        return $permissions->checkPermissions('listaccess', '', '_fe', true)
            && $permissions->checkPermissions('export', '', '_fe', true);
    }

    /** @return array<string, int|string|bool> */
    private static function scope(int $id): array
    {
        $app = RuntimeContextHelper::getApplication();
        $itemId = $app->getInput()->getInt('Itemid', 0);
        $item = $itemId ? $app->getMenu()?->getItem($itemId) : null;

        return [
            'view' => $id,
            'user' => (int) ($app->getIdentity()->id ?? 0),
            'item' => $itemId,
            'menu' => $item ? hash('sha256', (string) $item->getParams()) : '',
        ];
    }

    /** Null hides the button, an empty string disables it. */
    public static function button(int $id, bool $hasRows, object $form): ?string
    {
        if (!self::allowed($id)) {
            return null;
        }

        if (!$hasRows || self::columns($id, $form) === []) {
            return '';
        }

        // Bind the menu and embedded list restrictions to the session, not the download URL.
        $app = RuntimeContextHelper::getApplication();
        $input = $app->getInput();
        $params = [];
        $names = ['cb_new_list_menu', 'cb_menu_search_fields', 'cb_menu_export_fields',
            'cb_menu_published_fields', MenuDataFilterService::INPUT_NAME, 'cblist_embed',
            'cblist_fields', 'cblist_actions', 'cblist_limit', 'cblist_sort', 'cblist_dir'];
        foreach ($names as $name) {
            $params[$name] = CastHelper::toString($input->get($name, '', 'raw'));
        }

        $session = $app->getSession();
        $contexts = (array) $session->get(self::SESSION_KEY, []);
        $context = [self::scope($id), $params];
        $token = array_search($context, $contexts, true);
        if (!is_string($token)) {
            $token = bin2hex(random_bytes(16));
        }
        unset($contexts[$token]);
        $contexts[$token] = $context;
        $session->set(self::SESSION_KEY, array_slice($contexts, -64, null, true));

        return $token;
    }

    public static function requireAccess(int $id): void
    {
        $app = RuntimeContextHelper::getApplication();
        $input = $app->getInput();
        $contexts = (array) $app->getSession()->get(self::SESSION_KEY, []);
        $context = $contexts[$input->getCmd('cb_export_context', '')] ?? null;
        if (!is_array($context) || ($context[0] ?? null) !== self::scope($id) || !is_array($context[1] ?? null)) {
            self::deny($id);
        }

        foreach ($context[1] as $key => $value) {
            if (!is_string($key) || !is_string($value)) {
                self::deny($id);
            }
            $input->set($key, $value);
        }
        if (!self::allowed($id)) {
            self::deny($id);
        }
    }

    /** @return list<array{reference_id: int|string, label: string, order_type: string}> */
    public static function columns(int $id, object $form): array
    {
        $db = RuntimeContextHelper::getDatabase();
        $input = RuntimeContextHelper::getApplication()->getInput();
        $query = $db->createQuery()
            ->select($db->quoteName(['reference_id', 'label', 'order_type']))
            ->from($db->quoteName('#__contentbuilderng_elements'))
            ->where($db->quoteName('form_id') . ' = ' . $id)
            ->where($db->quoteName('published') . ' = 1')
            ->where($db->quoteName('export_include') . ' = 1')
            ->where($db->quoteName('type') . ' <> ' . $db->quote('hidden'))
            ->order($db->quoteName('ordering'));
        /** @var array<int|string,array{reference_id:int|string,label:string,order_type:string}> $rows */
        $rows = $db->setQuery($query)->loadAssocList('reference_id');
        if (!method_exists($form, 'getElementLabels') || !method_exists($form, 'getElementNames')) {
            return [];
        }
        $ids = array_keys(array_intersect_key($rows, $form->getElementLabels()));
        $newMenuCustomColumns = $input->getInt('cb_new_list_menu') === 1;
        if ($newMenuCustomColumns) {
            $ids = MenuListConfigurationHelper::selectElementsInMenuOrder($ids, (string) $input->getString('cb_menu_export_fields', ''));
            $ids = MenuListConfigurationHelper::filterSearchableElements($ids, (string) $input->getString('cb_menu_published_fields', ''));
        }
        $fields = trim((string) $input->getString('cblist_fields', ''));
        if (!$newMenuCustomColumns && $fields !== '' && EmbeddedListFieldFilterService::isEmbeddedRequest((string) $input->getCmd('cblist_embed', ''))) {
            $match = EmbeddedListFieldFilterService::matchFieldSelectors($ids, (array) $form->getElementNames(), $fields);
            $ids = array_intersect($match['columns'], $ids);
        }

        return array_values(array_map(static fn ($ref) => $rows[$ref], $ids));
    }

    public static function deny(int $id): never
    {
        Logger::warning('XLSX denied', ['view' => $id, 'user' => (int) (RuntimeContextHelper::getApplication()->getIdentity()->id ?? 0), 'rows' => 0]);
        throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_NOT_EXPORTABLE_ERROR'), 403);
    }
}
