<?php

namespace CB\Component\Contentbuilderng\Administrator\Service;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\FormSourceFactory;
use CB\Component\Contentbuilderng\Administrator\Helper\Logger;
use Joomla\CMS\Application\CMSApplicationInterface;

class FormResolverService
{
    public function __construct(private readonly CMSApplicationInterface $app)
    {
    }

    public function getForm($type, $referenceId)
    {
        static $forms;

        Logger::info('Form resolver instantiation', [
            'type' => $type,
            'reference_id' => $referenceId,
        ]);

        $type = trim((string) $type);
        if ($type === '') {
            return null;
        }

        if (isset($forms[$type][$referenceId])) {
            return $forms[$type][$referenceId];
        }

        $isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();
        $isAdministrator = $this->app->isClient('administrator');
        $allowUnpublishedSource = $isAdminPreview || $isAdministrator;

        $form = FormSourceFactory::getForm($type, $referenceId);

        if ((!$form || !($form->exists ?? false)) && $allowUnpublishedSource) {
            $namespace = 'CB\\Component\\Contentbuilderng\\Administrator\\types\\';
            $classCandidates = [$namespace . 'contentbuilderng_' . $type];
            if ($type !== 'com_contentbuilderng') {
                $siteCandidate = JPATH_SITE . '/media/contentbuilderng/types/' . $type . '.php';
                if (file_exists($siteCandidate)) {
                    require_once $siteCandidate;
                }
                $classCandidates[] = 'contentbuilderng_' . $type;
            }

            foreach ($classCandidates as $class) {
                if (!class_exists($class)) {
                    continue;
                }
                try {
                    $form = new $class($referenceId, false);
                    break;
                } catch (\ArgumentCountError | \TypeError $e) {
                } catch (\Throwable $e) {
                    Logger::exception($e);
                    throw $e;
                }
            }
        }

        if (!is_array($forms)) {
            $forms = [];
        }
        $forms[$type][$referenceId] = $form;

        return $form;
    }
}
