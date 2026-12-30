<?php

/**
 * ContentBuilder NG Forms Model (List).
 *
 * Handles CRUD and publish state for form in the admin interface.
 *
 * @package     ContentBuilderNG
 * @subpackage  Administrator.Model
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @copyright   Copyright © 2024–2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 * @link        https://breezingforms-ng.vcmb.fr
 * @since       6.0.0  Joomla 6 rewrite.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Model;

// No direct access
\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\QueryInterface;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use CB\Component\Contentbuilderng\Administrator\Helper\FormSourceFactory;
use CB\Component\Contentbuilderng\Administrator\Extension\ContentbuilderngComponent;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use CB\Component\Contentbuilderng\Administrator\Model\FormModel;

class FormsModel extends ListModel
{
    private function getComponent(): ContentbuilderngComponent
    {
        $component = RuntimeContextHelper::getApplication()->bootComponent('com_contentbuilderng');

        if (!$component instanceof ContentbuilderngComponent) {
            throw new \RuntimeException('Unexpected component instance');
        }

        return $component;
    }

    private function getApp(): CMSApplication
    {
        $app = $this->getComponent()->getContainer()->get(CMSApplicationInterface::class);

        if (!$app instanceof CMSApplication) {
            throw new \RuntimeException('Unexpected application instance');
        }

        return $app;
    }

    /** @param array<string, mixed> $config */
    public function __construct(
        array $config = [],
        ?MVCFactoryInterface $factory = null
    ) {
        // IMPORTANT : on transmet factory/app/input à ListModel
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'a.id',
                'a.name',
                'category_title',
                'a.title',
                'a.type',
                'a.debug_mode',
                'a.published',
                'a.modified',
                'a.ordering'
            ];
        }

        parent::__construct($config, $factory);
    }

    #[\Override]
    protected function populateState($ordering = 'a.ordering', $direction = 'ASC')
    {
        $app = $this->getApp();

        // ✅ appels standard ListModel
        parent::populateState($ordering, $direction);

        // Joomla 6 admin lists post list[limit]; also accept the flat limit field.
        $list = $app->getInput()->get('list', [], 'array');
        if (is_array($list) && array_key_exists('limit', $list)) {
            $limit = (int) $list['limit'];
            $this->setState('list.limit', $limit);
            $app->setUserState($this->context . '.list.limit', $limit);
        } elseif ($app->getInput()->get('limit', null, 'raw') !== null) {
            $limit = CastHelper::toInt($app->getInput()->get('limit', 0, 'int'));
            $this->setState('list.limit', $limit);
            $app->setUserState($this->context . '.list.limit', $limit);
        }

        // ✅ tes filtres custom, mais stockés dans l’état
        // Les nombres du gestionnaire de catégories Joomla ouvrent cette liste avec filter[category_id] et filter[published].
        $categoriesLink = $app->getInput()->get('filter', [], 'array');
        if (is_array($categoriesLink) && isset($categoriesLink['category_id']) && $app->getInput()->get('filter_category', null) === null) {
            $app->getInput()->set('filter_category', (string) CastHelper::toInt($categoriesLink['category_id']));

            $linkedState = ['1' => 'P', '0' => 'U'][CastHelper::toString($categoriesLink['published'] ?? '')] ?? '';
            $app->setUserState($this->context . '.filter.state', $linkedState);
        }

        $filterState = $app->getUserStateFromRequest($this->context . '.filter.state', 'filter_state', '', 'cmd');
        $this->setState('filter.state', $filterState);

        $search = trim(CastHelper::toString($app->getUserStateFromRequest($this->context . '.filter.search', 'filter_search', '', 'string')));
        $this->setState('filter.search', $search);

        $input = $app->getInput();
        $user = $app->getIdentity();
        $profileKey = 'com_contentbuilderng.filter_category';

        $filterCategory = $app->getUserStateFromRequest($this->context . '.filter.category', 'filter_category', '', 'string');
        $hasRequestValue = $input->get('filter_category', null) !== null;

        if ($user && $user->id) {
            if ($hasRequestValue) {
                $this->saveUserProfileValue($user->id, $profileKey, CastHelper::toString($filterCategory));
            } elseif ($filterCategory === '') {
                $savedCategory = $this->loadUserProfileValue($user->id, $profileKey);
                if ($savedCategory !== '') {
                    $filterCategory = $savedCategory;
                    $app->setUserState($this->context . '.filter.category', $filterCategory);
                }
            }
        }

        $this->setState('filter.category', max(0, CastHelper::toInt($filterCategory)));
    }

    private function loadUserProfileValue(int $userId, string $profileKey): string
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName('profile_value'))
            ->from($db->quoteName('#__user_profiles'))
            ->where($db->quoteName('user_id') . ' = ' . (int) $userId)
            ->where($db->quoteName('profile_key') . ' = ' . $db->quote($profileKey))
            ->order($db->quoteName('ordering') . ' ASC');

        $query->setLimit(1);
        $db->setQuery($query);
        $value = $db->loadResult();

        if ($value === null) {
            return '';
        }

        $decoded = json_decode((string) $value, true);
        if (json_last_error() === JSON_ERROR_NONE && is_string($decoded)) {
            return $decoded;
        }

        return (string) $value;
    }

    private function saveUserProfileValue(int $userId, string $profileKey, string $value): void
    {
        $db = $this->getDatabase();

        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName('#__user_profiles'))
                ->where($db->quoteName('user_id') . ' = ' . (int) $userId)
                ->where($db->quoteName('profile_key') . ' = ' . $db->quote($profileKey))
        );
        $db->execute();

        $columns = ['user_id', 'profile_key', 'profile_value', 'ordering'];
        $values = [
            (int) $userId,
            $db->quote($profileKey),
            $db->quote((string) json_encode($value, JSON_UNESCAPED_SLASHES)),
            1,
        ];

        $db->setQuery(
            $db->getQuery(true)
                ->insert($db->quoteName('#__user_profiles'))
                ->columns(array_map([$db, 'quoteName'], $columns))
                ->values(implode(',', $values))
        );
        $db->execute();
    }

    #[\Override]
    protected function getListQuery(): QueryInterface
    {
        $db    = $this->getDatabase();
        $query = $db->getQuery(true);

        // Base query
        $query->select('a.*, ' . $db->quoteName('c.title') . ' AS ' . $db->quoteName('category_title'))
            ->from($db->quoteName('#__contentbuilderng_forms') . ' AS ' . $db->quoteName('a'))
            ->join('LEFT', $db->quoteName('#__categories', 'c') . ' ON ' . $db->quoteName('c.id') . ' = ' . $db->quoteName('a.catid'));

        // Published filter (filter.state : 'P' or 'U')
        $filterState = strtoupper(trim(CastHelper::toString($this->getState('filter.state'))));
        $isPublishedFilter = in_array($filterState, ['P', '1', 'PUBLISHED'], true);
        $isUnpublishedFilter = in_array($filterState, ['U', '0', 'UNPUBLISHED'], true);

        if ($isPublishedFilter || $isUnpublishedFilter) {
            $published = $isPublishedFilter ? 1 : 0;
            $query->where($db->quoteName('a.published') . ' = ' . (int) $published);
        }

        // Category filter.
        $filterCategory = CastHelper::toInt($this->getState('filter.category'));
        if ($filterCategory > 0) {
            $query->where($db->quoteName('a.catid') . ' = ' . $filterCategory);
        }

        // Text search (supports "id:123").
        $search = trim(CastHelper::toString($this->getState('filter.search')));
        if ($search !== '') {
            if (stripos($search, 'id:') === 0) {
                $id = (int) substr($search, 3);

                if ($id > 0) {
                    $query->where($db->quoteName('a.id') . ' = ' . $id);
                }
            } else {
                $token = $db->quote('%' . $db->escape($search, true) . '%', false);

                $query->where(
                    '('
                    . $db->quoteName('a.name') . ' LIKE ' . $token
                    . ' OR ' . $db->quoteName('c.title') . ' LIKE ' . $token
                    . ' OR ' . $db->quoteName('a.title') . ' LIKE ' . $token
                    . ')'
                );
            }
        }

        // Ordering
        $ordering  = CastHelper::toString($this->getState('list.ordering', 'a.ordering'));
        $direction = strtoupper(CastHelper::toString($this->getState('list.direction', 'ASC')));

        // Petite sécurité sur la direction
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'ASC';
        }

        // Optionnel : whitelist rapide des colonnes triables
        $allowedOrdering = ['a.id', 'a.name', 'category_title', 'a.title', 'a.type', 'a.debug_mode', 'a.published', 'a.created', 'a.modified', 'a.ordering'];
        if (!in_array($ordering, $allowedOrdering, true)) {
            $ordering = 'a.ordering';
        }

        $query->order($db->escape($ordering . ' ' . $direction));

        return $query;
    }

    /**
     * Adds a resolved source title for list rendering.
     * @return array<mixed>
     */
    #[\Override]
    public function getItems(): array
    {
        /** @var array<\stdClass>|false $items */
        $items = parent::getItems();

        if (!is_array($items)) {
            return [];
        }

        foreach ($items as $item) {
            $item->source_title = '';

            if (!empty($item->type) && !empty($item->reference_id)) {
                $form = FormSourceFactory::getForm((string) $item->type, (int) $item->reference_id);
                if ($form && !empty($form->exists) && method_exists($form, 'getTitle')) {
                    $item->source_title = trim((string) $form->getTitle());
                }
            }

            if ($item->source_title === '') {
                $item->source_title = trim((string) ($item->title ?? ''));
            }
        }

        return $items;
    }


    /**
     * Supprime plusieurs formulaires
     * Appelée automatiquement par AdminController
     * @param mixed $pks
     */
    public function delete($pks = null): bool
    {
        $pks = array_values(array_filter(array_map(CastHelper::toInt(...), (array) $pks)));
        if (!$pks) {
            return false;
        }

        $factory = $this->getComponent()->getMVCFactory();

        /** @var FormModel|null $formModel */
        $formModel = $factory->createModel('form', 'Administrator', ['ignore_request' => true]);

        if (!$formModel instanceof FormModel) {
            return false;
        }

        if (!$formModel->delete($pks)) {
            return false;
        }

        return true;
    }


    /*
     *
     * MAIN LIST AREA
     *
     */

    /**
     * Categories of the component, as options of the category filter.
     *
     * @return array<int, object>
     */
    public function getCategories(): array
    {
        /** @var array<int, object> $categories */
        $categories = HTMLHelper::_('category.options', 'com_contentbuilderng');

        return $categories;
    }
}
