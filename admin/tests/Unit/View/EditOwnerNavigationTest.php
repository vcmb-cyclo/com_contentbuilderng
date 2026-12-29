<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\View;

use PHPUnit\Framework\TestCase;

final class EditOwnerNavigationTest extends TestCase
{
    private string $source;

    protected function setUp(): void
    {
        $source = \file_get_contents(
            \dirname(__DIR__, 4) . '/site/src/View/Edit/HtmlView.php'
        );

        self::assertIsString($source);
        $this->source = $source;
    }

    public function testEditPreviousNextSkipsRecordsNotEditableByOwner(): void
    {
        self::assertStringContainsString(
            'private function isFrontendEditAllowedForNavigation(): bool',
            $this->source
        );
        self::assertStringContainsString(
            'private function canNavigateToEditableRecord(int $recordId): bool',
            $this->source
        );
        // The permission set is read through PermissionService, never off the
        // raw session key: the key is scoped by form id and the stored set
        // carries a context marker that only the service knows how to check.
        self::assertStringContainsString(
            '$permissions = $this->getStoredFrontendPermissions();',
            $this->source
        );
        self::assertStringContainsString(
            'private function getStoredFrontendPermissions(): array',
            $this->source
        );
        self::assertStringNotContainsString(
            "getSession()->get('com_contentbuilderng.permissions_fe', [])",
            $this->source
        );
        self::assertStringContainsString(
            "!empty(\$permissions[(int) \$groupId]['edit'])",
            $this->source
        );
        self::assertStringContainsString(
            'private function canUseEditPermissionBase(array $permissions): bool',
            $this->source
        );
        self::assertStringContainsString(
            "\$ownerRuleSet = (array) (\$ownerPermissionMatrix['own_fe'] ?? []);",
            $this->source
        );
        self::assertStringContainsString(
            "\$this->form->isOwner(\$this->getOwnerEditNavigationUserId(), \$recordId)",
            $this->source
        );
        self::assertStringContainsString(
            'for ($i = $position - 1; $i >= 0; $i--)',
            $this->source
        );
        self::assertStringContainsString(
            'for ($i = $position + 1, $count = count($recordIds); $i < $count; $i++)',
            $this->source
        );
        self::assertStringNotContainsString(
            "'next' => (\$position + 1) < count(\$recordIds) ? (int) \$recordIds[\$position + 1] : 0",
            $this->source
        );
    }
}
