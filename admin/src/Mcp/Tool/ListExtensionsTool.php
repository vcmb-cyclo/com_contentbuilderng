<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Mcp\Tool;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\User\User;

/** Lists the plugins shipped with ContentBuilder NG, as the Extensions screen of the dashboard does. */
final class ListExtensionsTool extends AbstractTool
{
    protected const string ACTION = 'core.admin';

    /** @param \Closure(): list<array<string, mixed>> $plugins The #__extensions rows of the plugins of the dashboard. */
    public function __construct(private readonly \Closure $plugins)
    {
    }

    #[\Override]
    public function name(): string
    {
        return 'cbng_list_extensions';
    }

    #[\Override]
    public function title(): string
    {
        return 'List extensions';
    }

    #[\Override]
    public function description(): string
    {
        return 'Lists the ContentBuilder NG plugins installed on the site, in the order of the Extensions screen of the dashboard, '
            . 'with their id, group, element, version and whether they are enabled. Needs the administration right on the component.';
    }

    #[\Override]
    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
    }

    #[\Override]
    public function call(array $arguments, User $user): array
    {
        $plugins = [];

        foreach (($this->plugins)() as $row) {
            $manifest = json_decode(CastHelper::toString($row['manifest_cache'] ?? ''), true);
            $plugins[] = [
                'id' => CastHelper::toInt($row['extension_id'] ?? 0),
                'group' => CastHelper::toString($row['folder'] ?? ''),
                'element' => CastHelper::toString($row['element'] ?? ''),
                'version' => is_array($manifest) ? CastHelper::toString($manifest['version'] ?? '') : '',
                'enabled' => CastHelper::toInt($row['enabled'] ?? 0) === 1,
            ];
        }

        return ['total' => count($plugins), 'plugins' => $plugins];
    }
}
