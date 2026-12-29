<?php

declare(strict_types=1);

namespace Joomla\CMS\Plugin {
    if (!\class_exists(CMSPlugin::class)) {
        class CMSPlugin
        {
        }
    }
}

namespace Joomla\Event {
    if (!\interface_exists(SubscriberInterface::class)) {
        interface SubscriberInterface
        {
            public static function getSubscribedEvents(): array;
        }
    }
}

namespace Joomla\Database {
    if (!\class_exists(ParameterType::class)) {
        final class ParameterType
        {
            public const string INTEGER = 'int';
        }
    }
}

namespace CB\Component\Contentbuilderng\Tests\Unit\Plugin {
    use CB\Component\Contentbuilderng\Administrator\Helper\PackedDataHelper;
    use CB\Plugin\Content\ContentbuilderngDownload\Extension\ContentbuilderngDownload;
    use PHPUnit\Framework\TestCase;

    require_once \dirname(__DIR__, 4) . '/plugins/content/contentbuilderng_download/src/Extension/ContentbuilderngDownload.php';

    final class DownloadUploadDirectoryTest extends TestCase
    {
        public function testOptionsAreSelectedByViewAndStorageFieldInsteadOfElementPrimaryKey(): void
        {
            $db = new DownloadOptionsDatabase([
                ['id' => 8, 'form_id' => 90, 'reference_id' => 99, 'directory' => 'wrong-primary-key'],
                ['id' => 101, 'form_id' => 15, 'reference_id' => 8, 'directory' => 'first-view'],
                ['id' => 102, 'form_id' => 16, 'reference_id' => 8, 'directory' => 'second-view'],
            ]);
            $class = new \ReflectionClass(ContentbuilderngDownload::class);
            $plugin = $class->newInstanceWithoutConstructor();
            $class->getProperty('db')->setValue($plugin, $db);
            $method = $class->getMethod('resolveUploadBase');
            $root = \rtrim(\str_replace('\\', '/', JPATH_SITE), '/');

            self::assertSame($root . '/first-view', $method->invoke($plugin, 15, 8, 'fallback'));
            self::assertSame($root . '/second-view', $method->invoke($plugin, 16, 8, 'fallback'));
            self::assertSame($root . '/fallback', $method->invoke($plugin, 17, 8, 'fallback'));
        }
    }

    final class DownloadOptionsDatabase
    {
        private DownloadOptionsQuery $query;

        /** @param list<array{id: int, form_id: int, reference_id: int, directory: string}> $rows */
        public function __construct(private readonly array $rows)
        {
        }

        public function getQuery(bool $new = false): DownloadOptionsQuery
        {
            return new DownloadOptionsQuery();
        }

        public function setQuery(DownloadOptionsQuery $query): void
        {
            $this->query = $query;
        }

        public function loadResult(): ?string
        {
            foreach ($this->rows as $row) {
                foreach ($this->query->conditions as $condition) {
                    if (\preg_match('/`(\w+)` = :(\w+)/', $condition, $match) !== 1
                        || $row[$match[1]] !== $this->query->bindings[':' . $match[2]]) {
                        continue 2;
                    }
                }

                return PackedDataHelper::encodePackedData(['upload_directory' => $row['directory']]);
            }

            return null;
        }
    }

    final class DownloadOptionsQuery
    {
        /** @var list<string> */
        public array $conditions = [];

        /** @var array<string, int> */
        public array $bindings = [];

        public function select(string $column): self
        {
            return $this;
        }

        public function from(string $table): self
        {
            return $this;
        }

        public function where(string $condition): self
        {
            $this->conditions[] = $condition;

            return $this;
        }

        public function bind(string $key, int &$value, string $type): self
        {
            $this->bindings[$key] = $value;

            return $this;
        }
    }
}
