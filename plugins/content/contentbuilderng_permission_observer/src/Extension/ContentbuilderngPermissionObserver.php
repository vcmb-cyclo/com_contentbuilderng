<?php

/**
 * @version 6.0
 * @package ContentBuilder NG Permission observer
 * @copyright (C) 2011 by Markus Bopp
 * @copyright   Copyright © 2026 XDA+GIL
 * @license Released under the terms of the GNU General Public License
 **/

namespace CB\Plugin\Content\ContentbuilderngPermissionObserver\Extension;

/** ensure this file is being included by a parent file */
\defined('_JEXEC') or die('Direct Access to this location is not allowed.');

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use CB\Component\Contentbuilderng\Administrator\Service\PermissionService;
use CB\Component\Contentbuilderng\Administrator\Helper\FormSourceFactory;
final class ContentbuilderngPermissionObserver extends CMSPlugin implements SubscriberInterface
{
    /** @return array<string, string> */
    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return ['onContentPrepare' => 'onContentPrepare'];
    }



    /**
     * @param mixed $article
     * @param mixed $context
     * @param mixed $limitstart
     * @param mixed $params
     * @return bool
     */
    public function onContentPrepare($context = '', $article = null, $params = null, $limitstart = 0)
    {
        if ($context instanceof \Joomla\Event\EventInterface) {
            $event = $context;
            $eventContext = $event->getArgument('context');
            $context = is_string($eventContext) ? $eventContext : '';
            $article = $event->getArgument('subject') ?? $event->getArgument('article') ?? $event->getArgument('item');
            $params = $event->getArgument('params') ?? $params;
            $page = ($event->getArgument('page') ?? $event->getArgument('limitstart') ?? $limitstart);
            $limitstart = is_numeric($page) ? (int) $page : 0;
        }

        /** @var \stdClass|null $article Joomla passes a table or a plain object, both used as property bags. */

        if (isset($article->id) && $article->id) {
            $frontend = true;
            if (Factory::getApplication()->isClient('administrator')) {
                $frontend = false;
            }

            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $permQuery = $db->getQuery(true)
                ->select([
                    $db->quoteName('form.reference_id'),
                    $db->quoteName('article.record_id'),
                    $db->quoteName('article.form_id'),
                    $db->quoteName('form.type'),
                    $db->quoteName('form.published_only'),
                    $db->quoteName('form.own_only'),
                    $db->quoteName('form.own_only_fe'),
                ])
                ->from($db->quoteName('#__contentbuilderng_articles', 'article'))
                ->join('INNER', $db->quoteName('#__contentbuilderng_forms', 'form')
                    . ' ON ' . $db->quoteName('form.id') . ' = ' . $db->quoteName('article.form_id'))
                ->where($db->quoteName('form.published') . ' = 1')
                ->where($db->quoteName('article.article_id') . ' = ' . $db->quote($article->id));
            $db->setQuery($permQuery);
            $data = $db->loadAssoc();
            if (!is_array($data) || empty($data['type']) || !array_key_exists('reference_id', $data)) {
                return true;
            }

            $form = FormSourceFactory::getForm((string) $data['type'], (string) $data['reference_id']);

            if (!$form || !$form->exists) {
                return true;
            }

            if (!(Factory::getApplication()->getInput()->get('option', '', 'string') == 'com_contentbuilderng' && Factory::getApplication()->getInput()->get('controller', '', 'string') == 'edit')) {
                // com_contentbuilderng's language files are extension-scoped only
                // (no copy under the global site/administrator language
                // directory), so load('com_contentbuilderng') with no explicit
                // base path looks in the wrong place and silently fails,
                // rendering the permission message below as its raw key.
                $componentBasePath = ($frontend ? JPATH_SITE : JPATH_ADMINISTRATOR) . '/components/com_contentbuilderng';
                Factory::getApplication()->getLanguage()->load('com_contentbuilderng', $componentBasePath);
                (PermissionService::createFromRuntimeContext())->setPermissions($data['form_id'], $data['record_id'], $frontend ? '_fe' : '');

                if (Factory::getApplication()->getInput()->getCmd('view') == 'article') {
                    (PermissionService::createFromRuntimeContext())->checkPermissions('view', Text::_('COM_CONTENTBUILDERNG_PERMISSIONS_VIEW_NOT_ALLOWED'), $frontend ? '_fe' : '');
                } else {
                    if ($frontend) {
                        if (!(PermissionService::createFromRuntimeContext())->authorizeFe('view')) {
                            $article->text = Text::_('COM_CONTENTBUILDERNG_PERMISSIONS_VIEW_NOT_ALLOWED');
                        }
                    } else {
                        if (!(PermissionService::createFromRuntimeContext())->authorize('view')) {
                            $article->text = Text::_('COM_CONTENTBUILDERNG_PERMISSIONS_VIEW_NOT_ALLOWED');
                        }
                    }
                }
            }
        }
        return true;
    }
}
