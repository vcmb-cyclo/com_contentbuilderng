<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Mcp;

use CB\Component\Contentbuilderng\Administrator\Mcp\McpTool;
use Joomla\CMS\User\User;

if (!class_exists(User::class)) {
    eval(
        'namespace Joomla\\CMS\\User;'
        . 'class User {'
        . '  public $guest = 0;'
        . '  public $id = 0;'
        . '  /** @var array<string, bool> */ public array $permissions = [];'
        . '  public function authorise($action, $assetname = null) { return $this->permissions[$action . "@" . $assetname] ?? false; }'
        . '}'
    );
}

require_once \dirname(__DIR__, 3) . '/src/Helper/CastHelper.php';
$mcp = \dirname(__DIR__, 3) . '/src/Mcp';
foreach (['ToolException', 'McpTool', 'ArgumentValidator', 'OriginValidator', 'McpServer', 'McpViewSettings', 'McpCatalog', 'McpConfigWriter'] as $class) {
    require_once $mcp . '/' . $class . '.php';
}
foreach (glob($mcp . '/Tool/*.php') ?: [] as $file) {
    if (basename($file) === 'AbstractTool.php') {
        require_once $file;
    }
}
foreach (glob($mcp . '/Tool/*Tool.php') ?: [] as $file) {
    require_once $file;
}

final class McpTestDoubles
{
    /**
     * @param list<string> $actions Actions allowed on com_contentbuilderng.
     */
    public static function user(array $actions): User
    {
        $user = new User();
        foreach ($actions as $action) {
            $user->permissions[$action . '@com_contentbuilderng'] = true;
        }

        return $user;
    }
}

/** A tool answering with what it is given, or failing as told. */
final class EchoTool implements McpTool
{
    public ?\Throwable $failure = null;

    public function __construct(private readonly string $name = 'echo', private readonly string $requires = 'core.manage')
    {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function title(): string
    {
        return 'Echo';
    }

    public function description(): string
    {
        return 'Returns its arguments.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['text' => ['type' => 'string', 'maxLength' => 10, 'default' => 'none']],
            'additionalProperties' => false,
        ];
    }

    public function readOnly(): bool
    {
        return true;
    }

    public function allows(User $user): bool
    {
        return $user->authorise($this->requires, 'com_contentbuilderng');
    }

    public function call(array $arguments, User $user): array
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        return ['echo' => $arguments['text']];
    }
}
