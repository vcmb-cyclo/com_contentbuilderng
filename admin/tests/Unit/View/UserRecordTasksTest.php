<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\View;

use PHPUnit\Framework\TestCase;

final class UserRecordTasksTest extends TestCase
{
    public function testUserRecordOnlyUsesTasksOfTheUsersController(): void
    {
        $admin = \dirname(__DIR__, 3);
        $list = file_get_contents($admin . '/tmpl/users/default.php');
        $record = file_get_contents($admin . '/tmpl/user/default.php');
        self::assertIsString($list);
        self::assertIsString($record);

        // There is no UserController: a user.* task answers with a 404 page.
        self::assertFileDoesNotExist($admin . '/src/Controller/UserController.php');
        self::assertStringNotContainsString('task=user.', $list);
        self::assertStringNotContainsString("value='user.", $record);
        self::assertStringContainsString('task=users.edit', $list);
        $view = file_get_contents($admin . '/src/View/User/HtmlView.php');
        self::assertIsString($view);
        self::assertStringNotContainsString("'user.", $view);
        self::assertStringContainsString("'users.save'", $view);
        self::assertStringContainsString("'users.cancel'", $view);
    }

    public function testEmptyVerificationDatesAreStoredAsNull(): void
    {
        $source = file_get_contents(\dirname(__DIR__, 3) . '/src/Model/UserModel.php');
        self::assertIsString($source);

        self::assertStringContainsString('$data[$dateColumn] = null;', $source);
        self::assertStringContainsString("\$row->load(\$data['id'])", $source);
        self::assertStringContainsString('$row->store(true)', $source);
        self::assertStringContainsString("\$input->getInt('limit_edit', 0)", $source);
    }
}
