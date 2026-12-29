<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\View;

use PHPUnit\Framework\TestCase;

final class UserToolbarTest extends TestCase
{
    public function testUserScreenUsesNativeToolbarWithSaveAndClose(): void
    {
        $view = file_get_contents(\dirname(__DIR__, 3) . '/src/View/User/HtmlView.php');
        $template = file_get_contents(\dirname(__DIR__, 3) . '/tmpl/user/default.php');

        self::assertIsString($view);
        self::assertIsString($template);
        self::assertStringContainsString("['apply', 'users.apply', 'JTOOLBAR_APPLY']", $view);
        self::assertStringContainsString("['save', 'users.save', 'JTOOLBAR_SAVE']", $view);
        self::assertStringContainsString("ToolbarHelper::cancel('users.cancel', 'JTOOLBAR_CLOSE')", $view);
        self::assertStringNotContainsString("task.value='users.", $template);
        self::assertStringNotContainsString('type="button"', $template);
    }

    public function testSaveTaskKeepsTokenCheckAndReturnsToList(): void
    {
        $controller = file_get_contents(\dirname(__DIR__, 3) . '/src/Controller/UsersController.php');

        self::assertIsString($controller);
        self::assertMatchesRegularExpression(
            '/public function save\(\$keep_task = false\)\s*\{\s*\$this->checkToken\(\);/',
            $controller
        );
        self::assertStringContainsString('$this->setRedirect(Route::_($link, false), $msg, $msgType);', $controller);
    }
}
