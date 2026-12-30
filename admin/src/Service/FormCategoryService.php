<?php

/**
 * ContentBuilder NG - views filed in Joomla categories.
 *
 * @package     ContentBuilder NG
 * @author      Xavier DANO
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Category;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;

/**
 * Files the views (#__contentbuilderng_forms) in Joomla categories. No view is
 * ever deleted, and a filed view is only moved when its category is gone.
 *
 * The installer requires this file on its own: keep it free of other classes
 * of the component.
 */
final class FormCategoryService
{
    public const EXTENSION = 'com_contentbuilderng';

    private const TABLE = '#__contentbuilderng_forms';

    /** Former free-text values that only meant "no category". */
    private const UNCATEGORISED_TAGS = ['', 'default'];

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /**
     * The requested category when it belongs to the component, else a published
     * one, Uncategorised first; 0 when the site has none.
     */
    public function resolve(int $catid): int
    {
        $db = $this->db;
        $extension = self::EXTENSION;
        $fallback = 'uncategorised';
        $order = 'CASE WHEN ' . $db->quoteName('id') . ' = :requested THEN 0 WHEN '
            . $db->quoteName('alias') . ' = :fallback THEN 1 ELSE 2 END';
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__categories'))
            ->where($db->quoteName('extension') . ' = :extension')
            ->where('(' . $db->quoteName('id') . ' = :catid OR ' . $db->quoteName('published') . ' = 1)')
            ->order($order)
            ->order($db->quoteName('lft'))
            ->bind(':extension', $extension)
            ->bind(':catid', $catid, ParameterType::INTEGER)
            ->bind(':requested', $catid, ParameterType::INTEGER)
            ->bind(':fallback', $fallback);
        $found = array_map('intval', $db->setQuery($query)->loadColumn() ?: []);

        return $found[0] ?? 0;
    }

    /** @return list<array{alias: string, title: string}> */
    public function exportPath(int $catid): array
    {
        $path = [];
        $seen = [];

        while ($catid > 1) {
            if (isset($seen[$catid])) {
                throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_INVALID_DATA'));
            }

            $seen[$catid] = true;
            $query = $this->db->createQuery()
                ->select($this->db->quoteName(['parent_id', 'alias', 'title']))
                ->from($this->db->quoteName('#__categories'))
                ->where($this->db->quoteName('id') . ' = ' . $catid)
                ->where($this->db->quoteName('extension') . ' = ' . $this->db->quote(self::EXTENSION));
            $row = $this->db->setQuery($query)->loadAssoc();

            if (!is_array($row)) {
                return [];
            }

            array_unshift($path, ['alias' => (string) $row['alias'], 'title' => (string) $row['title']]);
            $catid = (int) $row['parent_id'];
        }

        return $path;
    }

    /**
     * Resolve portable category paths, or the tags carried by older exports.
     * Source-site numeric category IDs must never be copied to the target.
     *
     * @param array<mixed> $rows
     * @return list<array<mixed>>
     */
    public function remapImportedForms(array $rows): array
    {
        $mapped = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $parentId = 1;
            $path = $row['_category_path'] ?? [];

            if (!is_array($path)) {
                throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_INVALID_DATA'));
            }

            foreach ($path as $part) {
                if (
                    !is_array($part) || !is_string($part['alias'] ?? null) || !is_string($part['title'] ?? null)
                    || trim($part['alias']) === '' || trim($part['title']) === ''
                ) {
                    throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_INVALID_DATA'));
                }

                $parentId = $this->findOrCreate($part['alias'], $part['title'], $parentId);
            }

            $row['catid'] = $parentId > 1
                ? $parentId
                : $this->categoryForTag(trim(CastHelper::toString($row['tag'] ?? '')), Text::_('JGLOBAL_UNCATEGORISED'));
            unset($row['_category_path']);
            $mapped[] = $row;
        }

        return $mapped;
    }

    private function categoryForTag(string $tag, string $uncategorisedTitle): int
    {
        if (\in_array(strtolower($tag), self::UNCATEGORISED_TAGS, true)) {
            return $this->findOrCreate('uncategorised', $uncategorisedTitle);
        }

        // Distinct legacy tags can have the same slug (e.g. "Team A" / "Team-A").
        $alias = substr(OutputFilter::stringURLSafe($tag), 0, 180) . '-' . substr(hash('sha256', $tag), 0, 16);

        return $this->findOrCreate($alias, $tag);
    }

    /**
     * Files the views that have no category yet under a category named after
     * their former tag. Views without a meaningful tag go to "Uncategorised".
     */
    public function fileByTag(string $uncategorisedTitle): void
    {
        $db = $this->db;
        $default = $this->findOrCreate('uncategorised', $uncategorisedTitle);
        $query = $db->createQuery()
            ->select('DISTINCT ' . $db->quoteName('tag'))
            ->from($db->quoteName(self::TABLE))
            ->where($db->quoteName('catid') . ' = 0');

        foreach ($db->setQuery($query)->loadColumn() ?: [] as $tag) {
            $tag = trim((string) $tag);
            $category = $this->categoryForTag($tag, $uncategorisedTitle);

            $update = $db->createQuery()
                ->update($db->quoteName(self::TABLE))
                ->set($db->quoteName('catid') . ' = ' . $category)
                ->where($db->quoteName('catid') . ' = 0')
                ->where('TRIM(' . $db->quoteName('tag') . ') = :tag')
                ->bind(':tag', $tag);
            $db->setQuery($update)->execute();
        }

        // Tags that only differ by case or by surrounding spaces end up in the default one.
        $db->setQuery(
            $db->createQuery()
                ->update($db->quoteName(self::TABLE))
                ->set($db->quoteName('catid') . ' = ' . $default)
                ->where($db->quoteName('catid') . ' = 0')
        )->execute();
    }

    /** Moves the views of deleted categories to "Uncategorised". */
    public function refileOrphans(string $uncategorisedTitle): void
    {
        $db = $this->db;
        $default = $this->findOrCreate('uncategorised', $uncategorisedTitle);
        $categories = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__categories'))
            ->where($db->quoteName('extension') . ' = ' . $db->quote(self::EXTENSION));
        $query = $db->createQuery()
            ->update($db->quoteName(self::TABLE))
            ->set($db->quoteName('catid') . ' = ' . $default)
            // 0 is left to the filing by tag.
            ->where($db->quoteName('catid') . ' > 0')
            ->where($db->quoteName('catid') . ' NOT IN (' . (string) $categories . ')');
        $db->setQuery($query)->execute();
    }

    /** The id of the category with this alias, created at the root when missing. */
    private function findOrCreate(string $alias, string $title, int $parentId = 1): int
    {
        $db = $this->db;
        $extension = self::EXTENSION;
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__categories'))
            ->where($db->quoteName('extension') . ' = :extension')
            ->where($db->quoteName('alias') . ' = :alias')
            ->where($db->quoteName('parent_id') . ' = :parentId')
            ->bind(':extension', $extension)
            ->bind(':alias', $alias)
            ->bind(':parentId', $parentId, ParameterType::INTEGER);
        $id = (int) $db->setQuery($query)->loadResult();

        if ($id > 0) {
            return $id;
        }

        $category = new Category($db);
        $category->setLocation($parentId, 'last-child');
        $data = [
            'extension' => $extension,
            'title' => $title,
            'alias' => $alias,
            'description' => '',
            'published' => 1,
            'access' => 1,
            'params' => '{}',
            'metadata' => '{}',
            'language' => '*',
        ];

        if (
            !$category->bind($data) || !$category->check() || !$category->store()
            || !$category->rebuildPath($category->id)
        ) {
            throw new \RuntimeException('Unable to create the category "' . $alias . '".');
        }

        return (int) $category->id;
    }
}
