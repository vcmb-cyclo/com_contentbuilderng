<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Administrator\Tests\Unit\Helper;

use CB\Component\Contentbuilderng\Administrator\Helper\XmlReaderHelper;
use PHPUnit\Framework\TestCase;

final class XmlReaderHelperTest extends TestCase
{
    public function testLoadStringParsesWellFormedXml(): void
    {
        $xml = XmlReaderHelper::loadString('<extension><version>1.2.3</version></extension>');

        self::assertInstanceOf(\SimpleXMLElement::class, $xml);
        self::assertSame('1.2.3', (string) $xml->version);
    }

    public function testMalformedXmlGivesNullWithoutWarning(): void
    {
        $warnings = [];
        set_error_handler(static function (int $no, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });

        try {
            self::assertNull(XmlReaderHelper::loadString('<a><b></a>'));
            self::assertNull(XmlReaderHelper::loadString(''));
        } finally {
            restore_error_handler();
        }

        self::assertSame([], $warnings);
    }

    public function testLibxmlErrorModeIsRestored(): void
    {
        $previous = libxml_use_internal_errors(false);

        try {
            XmlReaderHelper::loadString('<a>');
            self::assertFalse(libxml_use_internal_errors(false));
            self::assertSame([], libxml_get_errors());
        } finally {
            libxml_use_internal_errors($previous);
        }
    }

    public function testExternalEntityIsNotExpanded(): void
    {
        $secret = tempnam(sys_get_temp_dir(), 'cbng-xxe');
        file_put_contents($secret, 'SECRET-CONTENT');

        try {
            $xml = XmlReaderHelper::loadString(
                '<!DOCTYPE r [<!ENTITY x SYSTEM "file://' . $secret . '">]><r>&x;</r>'
            );
        } finally {
            unlink($secret);
        }

        self::assertStringNotContainsString('SECRET-CONTENT', (string) ($xml ?? ''));
    }

    public function testLoadFileHandlesMissingAndValidFiles(): void
    {
        self::assertNull(XmlReaderHelper::loadFile(sys_get_temp_dir() . '/cbng-missing-' . uniqid() . '.xml'));

        $file = tempnam(sys_get_temp_dir(), 'cbng-xml');
        file_put_contents($file, '<config><field name="a"/></config>');

        try {
            $xml = XmlReaderHelper::loadFile($file);
        } finally {
            unlink($file);
        }

        self::assertSame('a', (string) $xml->field['name']);
    }
}
