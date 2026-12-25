<?php

declare(strict_types=1);

namespace Joomla\CMS\Dispatcher {
    if (!class_exists(ComponentDispatcher::class, false)) {
        class ComponentDispatcher
        {
            public function __construct(protected $app, protected $input)
            {
            }

            public function dispatch(): void
            {
            }
        }
    }
}

namespace CB\Component\Contentbuilderng\Tests\Unit\Site {
    use CB\Component\Contentbuilderng\Site\Dispatcher\Dispatcher;
    use CB\Component\Contentbuilderng\Tests\Stubs\Application;
    use CB\Component\Contentbuilderng\Tests\Stubs\Session;
    use Joomla\CMS\Access\Exception\NotAllowed;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\TestCase;

    require_once dirname(__DIR__, 4) . '/site/src/Helper/PreviewLinkHelper.php';
    require_once dirname(__DIR__, 4) . '/site/src/Dispatcher/Dispatcher.php';

    final class DirectStoragePreviewAccessTest extends TestCase
    {
        #[DataProvider('frontendRequests')]
        public function testFrontendStorageRequestsAreDeniedBeforeDispatch(string $view, string $task, bool $preview): void
        {
            $app = new class () extends Application {
                public function getSession(): Session
                {
                    throw new \LogicException('Storage preview authorization must precede dispatch preparation.');
                }
            };
            $input = $app->getInput();
            $input->set('storage_id', 15);
            $input->set('view', $view);
            $input->set('task', $task);
            $input->set('cb_preview', $preview);

            $this->expectException(NotAllowed::class);
            $this->expectExceptionCode(403);

            (new Dispatcher($app, $input))->dispatch();
        }

        public static function frontendRequests(): array
        {
            return [
                'list' => ['list', '', false],
                'details' => ['details', '', false],
                'edit' => ['edit', '', false],
                'direct list task' => ['', 'list.display', false],
                'direct details task' => ['', 'details.display', false],
                'direct edit task' => ['', 'edit.display', false],
                'save task' => ['', 'edit.save', false],
                'preview flag without administrative authorization' => ['list', '', true],
            ];
        }
    }
}
