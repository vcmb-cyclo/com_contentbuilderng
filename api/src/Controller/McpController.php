<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Api\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Uri\Uri;
use CB\Component\Contentbuilderng\Administrator\Mcp\McpAvailability;
use CB\Component\Contentbuilderng\Administrator\Mcp\McpServer;
use CB\Component\Contentbuilderng\Administrator\Mcp\McpServerFactory;
use CB\Component\Contentbuilderng\Administrator\Mcp\OriginValidator;

/**
 * The MCP endpoint (Streamable HTTP transport, JSON responses, no session):
 * POST api/index.php/v1/contentbuilderng/mcp.
 *
 * The route is public for the Joomla API application, so that this endpoint
 * authenticates the request itself: through the same API authentication
 * plugins (the Joomla API token) and the same "API login" permission, but
 * answering a failure with 401, as MCP clients expect, where the API
 * application would answer a JSON client with an error 500.
 */
class McpController extends BaseController
{
    /** The largest request accepted: a tool call is far smaller. */
    private const MAX_BODY = 1_048_576;

    public function handle(): void
    {
        $app = $this->app;
        if (!$app instanceof CMSApplication) {
            throw new \RuntimeException('The MCP endpoint runs in the API application.');
        }
        $server = $this->input->server;

        // The plugin routes no request while MCP is off: this one cannot come from it.
        if (!McpAvailability::isEnabled()) {
            $this->respond(404, McpServer::error(null, McpServer::INVALID_REQUEST, 'MCP is disabled on this site.'));

            return;
        }

        if (!$app->login(['username' => ''], ['silent' => true, 'action' => 'core.login.api'])) {
            $app->setHeader('WWW-Authenticate', 'Bearer', true);
            $this->respond(401, McpServer::error(null, McpServer::INVALID_REQUEST, 'A valid Joomla API token is required.'));

            return;
        }

        $user = $app->getIdentity();
        if ($user === null || $user->guest || !$user->authorise('core.manage', 'com_contentbuilderng')) {
            $this->respond(403, McpServer::error(null, McpServer::INVALID_REQUEST, 'You are not allowed to use ContentBuilder NG.'));

            return;
        }

        // Compare the complete browser origin with Joomla's public site URL.
        // The web server/proxy must also validate Host when live_site is unset.
        $origin = $server->getString('HTTP_ORIGIN', '');
        if (!OriginValidator::isAllowed($origin, Uri::root())) {
            $this->respond(403, McpServer::error(null, McpServer::INVALID_REQUEST, 'This origin is not allowed.'));

            return;
        }

        if ($this->input->getMethod() !== 'POST') {
            // No stream of messages from the server: every answer comes with its request.
            $app->setHeader('Allow', 'POST', true);
            $this->respond(405, McpServer::error(null, McpServer::INVALID_REQUEST, 'Only POST is supported.'));

            return;
        }

        $protocol = $server->getString('HTTP_MCP_PROTOCOL_VERSION', '');
        if ($protocol !== '' && !McpServer::supports($protocol)) {
            $this->respond(400, McpServer::error(null, McpServer::INVALID_REQUEST, 'Unsupported protocol version.'));

            return;
        }

        $body = (string) file_get_contents('php://input', false, null, 0, self::MAX_BODY + 1);
        if (strlen($body) > self::MAX_BODY) {
            $this->respond(413, McpServer::error(null, McpServer::INVALID_REQUEST, 'The request is too large.'));

            return;
        }

        // Without a version header, MCP clients use the 2025-03-26 transport.
        $response = McpServerFactory::create()
            ->handleBody($body, $user, $protocol !== '' ? $protocol : '2025-03-26');
        $this->respond($response === null ? 202 : 200, $response);
    }

    /**
     * @param array<string, mixed>|list<array<string, mixed>>|null $message
     */
    private function respond(int $status, ?array $message): void
    {
        $app = $this->app;
        if (!$app instanceof CMSApplication) {
            return;
        }
        $app->setHeader('status', (string) $status, true);
        $app->setHeader('Cache-Control', 'no-store', true);
        if ($message !== null) {
            echo self::encode($message);
        }
    }

    /**
     * The JSON of a message, with <, >, &, ' and " written as \u escapes: a
     * client that would show the body as HTML finds no markup in it.
     *
     * @param array<string, mixed>|list<array<string, mixed>> $message
     *
     * @psalm-taint-escape html
     * @psalm-taint-escape has_quotes
     */
    private static function encode(array $message): string
    {
        return (string) json_encode(
            $message,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
                | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
    }
}
