<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Plugin\WebServices\Contentbuilderng\Extension;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Mcp\McpAvailability;
use Joomla\CMS\Event\Application\BeforeApiRouteEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use Joomla\Router\Route;

/**
 * Web services of ContentBuilder NG: the MCP endpoint, through which an AI
 * client (Claude Code, Codex...) works on the site with the Joomla API token
 * of a user, and that user's permissions. It is routed only when MCP is
 * enabled in the options of ContentBuilder NG.
 */
final class Contentbuilderng extends CMSPlugin implements SubscriberInterface
{
    public const MCP_ROUTE = 'v1/contentbuilderng/mcp';

    /**
     * @return array<string, string>
     */
    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return ['onBeforeApiRoute' => 'onBeforeApiRoute'];
    }

    public function onBeforeApiRoute(BeforeApiRouteEvent $event): void
    {
        // With MCP off in the options of ContentBuilder NG, the endpoint does not exist.
        if (!McpAvailability::isEnabled()) {
            return;
        }

        // Public for the API application: the MCP controller authenticates each request itself.
        $defaults = ['component' => 'com_contentbuilderng', 'format' => ['application/json'], 'public' => true];

        $event->getRouter()->addRoutes([
            new Route(['POST'], self::MCP_ROUTE, 'mcp.handle', [], $defaults),
            // A client may ask for a stream of server messages: it is told there is none.
            new Route(['GET', 'DELETE'], self::MCP_ROUTE, 'mcp.handle', [], ['format' => ['application/json', 'text/event-stream']] + $defaults),
        ]);
    }
}
