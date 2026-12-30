<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Mcp\McpAvailability;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

/*
 * Dashboard / MCP: the state of the MCP endpoint and its address, as in the
 * BreezingForms NG dashboard.
 */

$mcpActive = $this->mcpEnabled && $this->mcpRouted;
$mcpEndpoint = Uri::root() . McpAvailability::ENDPOINT;
$logo = Uri::root(true) . '/media/com_contentbuilderng/images/mcp/';
$logoAlt = htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_MCP_STATUS_LOGO_ALT'), ENT_QUOTES, 'UTF-8');
?>

<section class="card mt-3" id="cb-mcp-status" aria-labelledby="cb-mcp-status-title">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h2 class="h5 mb-0" id="cb-mcp-status-title"><?php echo Text::_('COM_CONTENTBUILDERNG_CONFIG_MCP_FIELDSET'); ?></h2>
        <span class="d-flex align-items-center gap-2">
            <?php if ($mcpActive) : ?>
                <span class="badge bg-success" data-mcp-state="enabled">
                    <span class="icon-check" aria-hidden="true"></span>
                    <?php echo Text::_('COM_CONTENTBUILDERNG_MCP_STATUS_ENABLED'); ?>
                </span>
            <?php else : ?>
                <span class="badge bg-secondary" data-mcp-state="disabled">
                    <span class="icon-times" aria-hidden="true"></span>
                    <?php echo Text::_('COM_CONTENTBUILDERNG_MCP_STATUS_DISABLED'); ?>
                </span>
            <?php endif; ?>
            <?php if ($this->canConfigure) : ?>
                <a class="text-body" href="<?php echo htmlspecialchars(Route::_('index.php?option=com_config&view=component&component=com_contentbuilderng'), ENT_QUOTES, 'UTF-8'); ?>"
                    title="<?php echo htmlspecialchars(Text::_('JOPTIONS'), ENT_QUOTES, 'UTF-8'); ?>">
                    <span class="icon-cogs" aria-hidden="true"></span>
                    <span class="visually-hidden"><?php echo Text::_('JOPTIONS'); ?></span>
                </a>
            <?php endif; ?>
        </span>
    </div>
    <div class="card-body">
        <img class="cb-mcp-logo cb-mcp-logo--light mb-2" src="<?php echo htmlspecialchars($logo . 'light.svg', ENT_QUOTES, 'UTF-8'); ?>" width="1338" height="195" alt="<?php echo $logoAlt; ?>">
        <img class="cb-mcp-logo cb-mcp-logo--dark mb-2" src="<?php echo htmlspecialchars($logo . 'dark.svg', ENT_QUOTES, 'UTF-8'); ?>" width="1338" height="195" alt="<?php echo $logoAlt; ?>">
        <p>
            <?php if ($mcpActive) : ?>
                <?php echo Text::_('COM_CONTENTBUILDERNG_MCP_STATUS_ENABLED_DESC'); ?>
            <?php elseif ($this->mcpEnabled) : ?>
                <?php echo Text::_('COM_CONTENTBUILDERNG_MCP_STATUS_PLUGIN_DISABLED'); ?>
            <?php else : ?>
                <?php echo Text::_('COM_CONTENTBUILDERNG_MCP_STATUS_DISABLED_DESC'); ?>
            <?php endif; ?>
        </p>
        <?php if ($mcpActive) : ?>
            <p class="small fw-bold mb-1" id="cb-mcp-endpoint-label"><?php echo Text::_('COM_CONTENTBUILDERNG_MCP_ENDPOINT'); ?></p>
            <code class="d-block p-3 mb-3 bg-body-tertiary border rounded" aria-labelledby="cb-mcp-endpoint-label"><?php echo htmlspecialchars($mcpEndpoint, ENT_QUOTES, 'UTF-8'); ?></code>
        <?php endif; ?>
        <p class="small text-body-secondary mb-0"><?php echo Text::_('COM_CONTENTBUILDERNG_MCP_STATUS_NOT_ENDORSED'); ?></p>
    </div>
</section>
