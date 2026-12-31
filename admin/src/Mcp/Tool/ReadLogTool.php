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
use CB\Component\Contentbuilderng\Administrator\Mcp\ToolException;
use Joomla\CMS\User\User;

/** Reads the end of the ContentBuilder NG log, as the Log screen of the dashboard does. */
final class ReadLogTool extends AbstractTool
{
    protected const string ACTION = 'core.admin';

    /** @param \Closure(): ?array<string, int|string> $log The end of the log file, or null when there is none. */
    public function __construct(private readonly \Closure $log)
    {
    }

    #[\Override]
    public function name(): string
    {
        return 'cbng_read_log';
    }

    #[\Override]
    public function title(): string
    {
        return 'Read the log';
    }

    #[\Override]
    public function description(): string
    {
        return 'Reads the end of the ContentBuilder NG log file: the most recent lines, the newest last, optionally only those '
            . 'containing a text. Only the last part of a large file is available; truncated tells when the start was left out. '
            . 'Needs the administration right on the component.';
    }

    #[\Override]
    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'lines' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'default' => 100, 'description' => 'Most recent lines to return.'],
                'search' => ['type' => 'string', 'maxLength' => 100, 'default' => '', 'description' => 'Only the lines containing this text, whatever its case.'],
            ],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function call(array $arguments, User $user): array
    {
        $log = ($this->log)() ?? throw new ToolException('There is no ContentBuilder NG log file.');
        $lines = preg_split('/\R/', CastHelper::toString($log['content'])) ?: [];
        $search = trim(CastHelper::toString($arguments['search']));

        if ($search !== '') {
            $lines = array_values(array_filter($lines, static fn (string $line): bool => stripos($line, $search) !== false));
        }

        $total = count($lines);

        return [
            'file' => CastHelper::toString($log['file']),
            'size' => CastHelper::toInt($log['size']),
            'truncated' => CastHelper::toInt($log['truncated']) === 1,
            'matching_lines' => $total,
            'lines' => array_slice($lines, -CastHelper::toInt($arguments['lines'])),
        ];
    }
}
