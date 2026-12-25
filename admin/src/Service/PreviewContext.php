<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Administrator\Service;

\defined('_JEXEC') or die;

/** Request-local authorization set only after controller signature verification. */
final class PreviewContext
{
    private static ?int $formId = null;

    public static function set(?int $formId): void
    {
        self::$formId = $formId;
    }

    public static function active(?int $formId = null): bool
    {
        return self::$formId !== null && ($formId === null || self::$formId === $formId);
    }
}
