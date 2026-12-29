<?php

/**
 * ContentBuilder NG initialisation.
 *
 * Component initialization.
 *
 * @package     Extension
 * @author      Xavier DANO
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 * @link        https://breezingforms-ng.vcmb.fr
 * @since       6.0.0  Joomla 6 rewrite.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

// administrator/src/Extension/ContentbuilderngComponent.php

namespace CB\Component\Contentbuilderng\Administrator\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Categories\CategoryServiceInterface;
use Joomla\CMS\Categories\CategoryServiceTrait;
use Joomla\CMS\Extension\BootableExtensionInterface;
use Joomla\CMS\Component\Router\RouterServiceInterface;
use Joomla\CMS\Component\Router\RouterServiceTrait;
use Joomla\CMS\Extension\MVCComponent;
use Joomla\CMS\HTML\HTMLRegistryAwareTrait;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\Database\DatabaseInterface;
use Psr\Container\ContainerInterface;
use LogicException;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;


/**
 * The $registry and $categoryFactory properties belong to the Joomla traits
 * and are injected by the service provider, not by a constructor.
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
final class ContentbuilderngComponent extends MVCComponent implements BootableExtensionInterface, RouterServiceInterface, CategoryServiceInterface
{
    use CategoryServiceTrait;
    use HTMLRegistryAwareTrait;
    use RouterServiceTrait;

    private ?ContainerInterface $container = null;

    #[\Override]
    public function boot(ContainerInterface $container): void
    {
        $this->container = $container;
        // CMSApplicationInterface has no key in Joomla's global container (see the
        // note in libraries/src/Service/Provider/Session.php); services/provider.php
        // binds it in the component container before boot() runs, so it is
        // resolvable here. DatabaseInterface delegates to the global container.
        $app = $container->get(CMSApplicationInterface::class);
        if (!$app instanceof CMSWebApplicationInterface) {
            throw new LogicException('ContentBuilder NG can only boot behind the site or administrator web application.');
        }
        /** @var DatabaseInterface $db */
        $db = $container->get(DatabaseInterface::class);
        RuntimeContextHelper::initialize($app, $db);

        // Charge les langues du core (lib_joomla) pour avoir les clés JLIB_*/J* traduites.
        $app->getLanguage()->load('lib_joomla', JPATH_ADMINISTRATOR, null, true);

        $app->getLanguage()->load(
            'com_contentbuilderng',
            JPATH_ADMINISTRATOR . '/components/com_contentbuilderng',
            null,
            true
        );
    }

    public function getContainer(): ContainerInterface
    {
        if ($this->container === null) {
            throw new LogicException('Component container has not been booted yet.');
        }

        return $this->container;
    }

    /** Table the category manager counts the views of. */
    protected function getTableNameForSection(?string $section = null): string
    {
        return 'contentbuilderng_forms';
    }

    protected function getStateColumnForSection(?string $section = null): string
    {
        return 'published';
    }
}
