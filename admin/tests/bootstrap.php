<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace {
    if (!\defined('_JEXEC')) {
        \define('_JEXEC', 1);
    }
}

namespace Joomla\CMS\Application {
    if (!\interface_exists(CMSApplicationInterface::class, false)) {
        interface CMSApplicationInterface
        {
        }
    }

    if (!\class_exists(CMSApplication::class, false)) {
        abstract class CMSApplication implements CMSApplicationInterface
        {
        }
    }

    if (!\class_exists(AdministratorApplication::class, false)) {
        class AdministratorApplication extends CMSApplication
        {
            /** @var array<string,mixed> */
            private array $userState = [];

            public function getUserState(string $key, mixed $default = null): mixed
            {
                return $this->userState[$key] ?? $default;
            }

            public function setUserState(string $key, mixed $value): mixed
            {
                $previous = $this->userState[$key] ?? null;
                $this->userState[$key] = $value;

                return $previous;
            }
        }
    }
}

namespace Joomla\CMS\Categories {
    if (!\interface_exists(CategoryFactoryInterface::class, false)) {
        interface CategoryFactoryInterface
        {
        }
    }
}

namespace Joomla\CMS\Component\Router {
    if (!\interface_exists(RouterInterface::class, false)) {
        interface RouterInterface
        {
            public function preprocess($query);
            public function build(&$query);
            public function parse(&$segments);
        }
    }
}

namespace Joomla\CMS\Menu {
    if (!\class_exists(AbstractMenu::class, false)) {
        abstract class AbstractMenu
        {
        }
    }
}

namespace Joomla\Database {
    if (!\interface_exists(DatabaseInterface::class, false)) {
        interface DatabaseInterface
        {
            public function getPrefix(): string;
            public function getTableColumns(string $table, bool $type = true): array;
            public function getTableList(): array;
            public function quoteName(array|string $name, array|string|null $as = null): array|string;
            public function setQuery(QueryInterface|string $query);
            public function execute(): void;
        }
    }

    if (!\interface_exists(QueryInterface::class, false)) {
        interface QueryInterface
        {
        }
    }
}

namespace Joomla\Filesystem {
    if (!\class_exists(Folder::class, false)) {
        class Folder
        {
            public static function create(string $path): bool
            {
                return true;
            }
        }
    }
}

namespace CB\Component\Contentbuilderng\Administrator\Helper {
    if (!\class_exists(Logger::class, false)) {
        class Logger
        {
            public static function info(string $message, array $context = []): void {}
            public static function warning(string $message, array $context = []): void {}
            public static function error(string $message, array $context = []): void {}
        }
    }
}

namespace CB\Component\Contentbuilderng\Tests\Stubs {
    final class Input
    {
        /** @var array<string,mixed> */
        private array $values = [];

        public function getInt(string $key, int $default = 0): int
        {
            return isset($this->values[$key]) ? (int) $this->values[$key] : $default;
        }

        public function getBool(string $key, bool $default = false): bool
        {
            return isset($this->values[$key]) ? (bool) $this->values[$key] : $default;
        }

        public function getString(string $key, string $default = ''): string
        {
            return isset($this->values[$key]) ? (string) $this->values[$key] : $default;
        }

        public function get(string $key, mixed $default = null, string $filter = 'cmd'): mixed
        {
            $value = $this->values[$key] ?? $default;

            return $filter === 'array' ? (array) $value : $value;
        }

        public function set(string $key, mixed $value): void
        {
            $this->values[$key] = $value;
        }
    }

    final class Session
    {
        /** @var array<string,mixed> */
        private array $values = [];

        public function getId(): string
        {
            return 'unit-session';
        }

        public function get(string $key, mixed $default = null)
        {
            return $this->values[$key] ?? $default;
        }

        public function set(string $key, mixed $value): void
        {
            $this->values[$key] = $value;
        }

        public function remove(string $key): void
        {
            unset($this->values[$key]);
        }
    }

    final class Container
    {
        /** @var array<string,mixed> */
        private array $services = [];

        /**
         * @param array<string,mixed> $services
         */
        public function __construct(array $services = [])
        {
            $this->services = $services;
        }

        public function get(string $id): mixed
        {
            return $this->services[$id] ?? null;
        }

        public function set(string $id, mixed $service): void
        {
            $this->services[$id] = $service;
        }
    }

    final class Query implements \Joomla\Database\QueryInterface
    {
        /** @var string[] */
        private array $select = [];
        private string $from = '';

        public function select(array|string $columns): self
        {
            $this->select = array_merge($this->select, (array) $columns);

            return $this;
        }

        public function from(string $table): self
        {
            $this->from = $table;

            return $this;
        }

        public function where(string $condition): self
        {
            return $this;
        }

        public function join(string $type, string $condition): self
        {
            return $this;
        }

        public function __toString(): string
        {
            return 'SELECT ' . implode(', ', $this->select) . ' FROM ' . $this->from;
        }
    }

    final class Database implements \Joomla\Database\DatabaseInterface
    {
        private string $query = '';

        public function getQuery(bool $new = false): Query
        {
            return new Query();
        }

        public function getPrefix(): string
        {
            return 'joom_';
        }

        public function getTableColumns(string $table, bool $type = true): array
        {
            return [];
        }

        public function getTableList(): array
        {
            return [];
        }

        public function execute(): void
        {
        }

        public function quoteName(array|string $name, array|string|null $as = null): array|string
        {
            if (is_array($name)) {
                return array_map(fn(string $item): string => (string) $this->quoteName($item), $name);
            }

            return '`' . str_replace('`', '``', $name) . '`';
        }

        public function setQuery(\Joomla\Database\QueryInterface|string $query): void
        {
            $this->query = (string) $query;
        }

        /**
         * @return array<int,array{id:int,parent_id:int}>
         */
        public function loadAssocList(): array
        {
            if (str_contains($this->query, '#__usergroups')) {
                return [
                    ['id' => 1, 'parent_id' => 0],
                    ['id' => 9, 'parent_id' => 1],
                ];
            }

            return [];
        }

        public function loadAssoc(): ?array
        {
            return null;
        }
    }

    final class Identity
    {
        public int $id = 42;
        public string $username = 'unit_user';
        public string $name = 'Unit User';

        public function get(string $key, $default = null)
        {
            return match ($key) {
                'id' => $this->id,
                'username' => $this->username,
                'name' => $this->name,
                default => $default,
            };
        }
    }

    class Application extends \Joomla\CMS\Application\CMSApplication
    {
        public Input $input;
        private Session $session;
        private Identity $identity;
        /** @var array<int,array{0:string,1:string}> */
        public array $messages = [];

        public function __construct()
        {
            $this->input = new Input();
            $this->session = new Session();
            $this->identity = new Identity();
        }

        public function getIdentity(): Identity
        {
            return $this->identity;
        }

        public function setIdentity(int $id, string $username = 'unit_user', string $name = 'Unit User'): void
        {
            $this->identity->id = $id;
            $this->identity->username = $username;
            $this->identity->name = $name;
        }

        public function getSession(): Session
        {
            return $this->session;
        }

        public function getInput(): Input
        {
            return $this->input;
        }

        public function enqueueMessage($msg, $type = 'message'): void
        {
            $this->messages[] = [(string) $msg, (string) $type];
        }

        public function get($key, $default = null)
        {
            return $default;
        }
    }

    final class Date
    {
        public function toSql(): string
        {
            return '2026-02-17 12:00:00';
        }

        public function format(string $format): string
        {
            return match ($format) {
                'H:i:s' => '12:00:00',
                'Y-m-d H:i:s' => '2026-02-17 12:00:00',
                default => '2026-02-17 12:00:00',
            };
        }
    }
}

namespace Joomla\CMS\Log {
    if (!\class_exists(Log::class, false)) {
        class Log
        {
            public const WARNING = 4;
            public static array $entries = [];

            public static function add($message, $priority = 0, $category = ''): void
            {
                self::$entries[] = [$message, $priority, $category];
            }
        }
    }
}

namespace Joomla\CMS\Date {
    if (!\class_exists(Date::class, false)) {
        class Date
        {
            public function toSql(): string
            {
                return '2026-02-17 12:00:00';
            }

            public function format(string $format): string
            {
                return match ($format) {
                    'H:i:s' => '12:00:00',
                    'Y-m-d H:i:s' => '2026-02-17 12:00:00',
                    default => '2026-02-17 12:00:00',
                };
            }
        }
    }
}

namespace Joomla\CMS\Access {
    if (!\class_exists(Access::class, false)) {
        class Access
        {
            /** @var array<int,array<int,int>> */
            public static array $groupsByUser = [];

            public static function getGroupsByUser(int $userId, bool $recursive = true): array
            {
                return self::$groupsByUser[$userId] ?? [];
            }
        }
    }
}

namespace Joomla\CMS\Access\Exception {
    if (!\class_exists(NotAllowed::class, false)) {
        class NotAllowed extends \RuntimeException
        {
        }
    }
}

namespace Joomla\CMS\Language {
    if (!\class_exists(Text::class, false)) {
        class Text
        {
            public static function _(string $key): string
            {
                return $key;
            }
        }
    }
}

namespace Joomla\CMS {
    if (!\class_exists(Factory::class, false)) {
        class Factory
        {
            private static ?\CB\Component\Contentbuilderng\Tests\Stubs\Application $application = null;
            private static ?\CB\Component\Contentbuilderng\Tests\Stubs\Container $container = null;

            public static function getApplication(): \CB\Component\Contentbuilderng\Tests\Stubs\Application
            {
                if (self::$application === null) {
                    self::$application = new \CB\Component\Contentbuilderng\Tests\Stubs\Application();
                }

                return self::$application;
            }

            public static function setApplication(\CB\Component\Contentbuilderng\Tests\Stubs\Application $application): void
            {
                self::$application = $application;
            }

            public static function getContainer(): \CB\Component\Contentbuilderng\Tests\Stubs\Container
            {
                if (self::$container === null) {
                    self::$container = new \CB\Component\Contentbuilderng\Tests\Stubs\Container([
                        \Joomla\Database\DatabaseInterface::class => new \CB\Component\Contentbuilderng\Tests\Stubs\Database(),
                    ]);
                }

                return self::$container;
            }

            public static function setContainer(\CB\Component\Contentbuilderng\Tests\Stubs\Container $container): void
            {
                self::$container = $container;
            }

            public static function getDate(): \CB\Component\Contentbuilderng\Tests\Stubs\Date
            {
                return new \CB\Component\Contentbuilderng\Tests\Stubs\Date();
            }
        }
    }
}

namespace Joomla\CMS\Uri {
    if (!\class_exists(Uri::class, false)) {
        class Uri
        {
            public static function getInstance(): self
            {
                return new self();
            }

            public static function root(): string
            {
                return 'https://example.test/';
            }

            public function toString(): string
            {
                return 'https://example.test/index.php?option=com_contentbuilderng&start=20';
            }

            /**
             * @return array<string,mixed>
             */
            public function getQuery(bool $asArray = false): array|string
            {
                return $asArray
                    ? ['option' => 'com_contentbuilderng', 'start' => 20]
                    : 'option=com_contentbuilderng&start=20';
            }

            public static function isInternal(string $url): bool
            {
                $url = \trim($url);
                if ($url === '' || \str_contains($url, "\n") || \str_contains($url, "\r")) {
                    return false;
                }

                if (\preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
                    return false;
                }

                return \str_starts_with($url, 'index.php') || \str_starts_with($url, '/');
            }
        }
    }
}

namespace Joomla\CMS\Router {
    if (!\class_exists(Route::class, false)) {
        class Route
        {
            public static function _(string $url): string
            {
                return $url;
            }
        }
    }
}

namespace Joomla\CMS\Filesystem {
    if (!\class_exists(Folder::class, false)) {
        class Folder
        {
            public static function create(string $path): bool
            {
                return \is_dir($path) || \mkdir($path, 0777, true);
            }

            public static function files(
                string $path,
                string $filter = '.',
                bool $recurse = false,
                bool $full = false
            ): array {
                $files = [];
                foreach (new \DirectoryIterator($path) as $item) {
                    if ($item->isDot() || !$item->isFile() || \preg_match('/' . $filter . '/i', $item->getFilename()) !== 1) {
                        continue;
                    }
                    $files[] = $full ? $item->getPathname() : $item->getFilename();
                }

                return $files;
            }
        }
    }
}

namespace Joomla\CMS\MVC\Model {
    if (!\class_exists(BaseDatabaseModel::class, false)) {
        class BaseDatabaseModel
        {
        }
    }

    if (!\class_exists(AdminModel::class, false)) {
        class AdminModel extends BaseDatabaseModel
        {
            /** @var string|array<int,string>|null */
            protected $error = null;

            protected function populateState()
            {
            }

            public function getTable($name = '', $prefix = '', $options = [])
            {
                return null;
            }

            public function getForm($data = [], $loadData = true)
            {
                return false;
            }

            protected function loadFormData()
            {
                return [];
            }

            protected function prepareTable($table)
            {
            }

            public function delete(&$pks)
            {
                return true;
            }

            public function setError($error): void
            {
                $this->error = $error;
            }

            public function getError()
            {
                return $this->error;
            }
        }
    }
}

namespace {
    require_once \dirname(__DIR__) . '/src/Model/StorageModel.php';
    require_once \dirname(__DIR__) . '/src/Model/VerifyModel.php';
    require_once \dirname(__DIR__) . '/src/Service/ApiPermissionRequirementService.php';
    require_once \dirname(__DIR__) . '/src/Service/FormResolverService.php';
    require_once \dirname(__DIR__) . '/src/Service/PreviewContext.php';
    require_once \dirname(__DIR__) . '/src/Service/PermissionService.php';
    require_once dirname(__DIR__) . '/src/Service/RepairWorkflowService.php';
    require_once \dirname(__DIR__) . '/src/Service/InstallSummary.php';
    require_once \dirname(__DIR__) . '/src/Helper/FormDisplayColumnsHelper.php';
    require_once \dirname(__DIR__) . '/src/Helper/XmlReaderHelper.php';
    require_once \dirname(__DIR__) . '/src/Service/ConfigExportService.php';
    require_once \dirname(__DIR__) . '/src/Service/ConfigImportService.php';
    require_once \dirname(__DIR__) . '/src/Service/StorageReferenceMap.php';
    require_once \dirname(__DIR__) . '/src/Helper/PhpTemplateHelper.php';
    require_once \dirname(__DIR__, 2) . '/site/src/Service/Router.php';
    require_once \dirname(__DIR__, 2) . '/site/src/Service/CompactPaginationService.php';
    require_once \dirname(__DIR__, 2) . '/site/src/Service/SparseFieldsetService.php';
    require_once \dirname(__DIR__, 2) . '/site/src/Service/EmbeddedListFieldFilterService.php';
    require_once \dirname(__DIR__, 2) . '/site/src/Service/EmbeddedListActionFilterService.php';
    require_once \dirname(__DIR__) . '/src/Service/RuntimeUtilityService.php';
    require_once \dirname(__DIR__, 2) . '/site/src/Service/MenuDataFilterService.php';
    require_once \dirname(__DIR__, 2) . '/site/src/Helper/MenuListConfigurationHelper.php';
    require_once \dirname(__DIR__, 2) . '/site/src/Service/StatsFilterValueService.php';
    require_once \dirname(__DIR__, 2) . '/site/src/Service/StatsService.php';
    require_once \dirname(__DIR__, 2) . '/site/src/Service/StatsHideOptionsService.php';
    require_once \dirname(__DIR__, 2) . '/site/src/Service/ContentCardService.php';
    require_once \dirname(__DIR__, 2) . '/site/src/Service/EditorialCardService.php';
    require_once \dirname(__DIR__, 2) . '/site/src/Service/CbStatsTitleSetService.php';
    require_once \dirname(__DIR__, 2) . '/site/src/Service/CbStatsConfigService.php';
    require_once \dirname(__DIR__) . '/src/Service/CbStatsTitleSetManagerService.php';
    require_once \dirname(__DIR__, 2) . '/plugins/content/contentbuilderng_cbstats/src/Service/PiePresentationService.php';
    require_once \dirname(__DIR__, 2) . '/plugins/content/contentbuilderng_cbstats/src/Service/TotalPresentationService.php';
    require_once \dirname(__DIR__, 2) . '/plugins/content/contentbuilderng_cbstats/src/Service/IdSumException.php';
    require_once \dirname(__DIR__, 2) . '/plugins/content/contentbuilderng_cbstats/src/Service/IdSumService.php';
    require_once \dirname(__DIR__, 2) . '/plugins/content/contentbuilderng_cbstats/src/Service/DisplayOptionsService.php';
    require_once \dirname(__DIR__, 2) . '/plugins/content/contentbuilderng_cbstats/src/Service/CssDimensionService.php';
    require_once \dirname(__DIR__, 2) . '/plugins/content/contentbuilderng_cbstats/src/Service/ManualValuesException.php';
    require_once \dirname(__DIR__, 2) . '/plugins/content/contentbuilderng_cbstats/src/Service/ManualValuesParser.php';
    require_once \dirname(__DIR__, 2) . '/plugins/content/contentbuilderng_cbstats/src/Service/ManualExportService.php';
    require_once \dirname(__DIR__, 2) . '/plugins/content/contentbuilderng_cbstats/src/Service/TagSyntaxService.php';
    require_once \dirname(__DIR__, 2) . '/plugins/content/contentbuilderng_cbstats/src/Service/TableHeaderService.php';
    require_once \dirname(__DIR__, 2) . '/plugins/content/contentbuilderng_cbstats/src/Service/StatsTagValidationService.php';
}
