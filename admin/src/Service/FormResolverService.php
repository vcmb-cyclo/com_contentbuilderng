<?php

namespace CB\Component\Contentbuilderng\Administrator\Service;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\FormSourceFactory;
use CB\Component\Contentbuilderng\Administrator\Helper\Logger;
use Joomla\CMS\Application\CMSApplicationInterface;

class FormResolverService
{
    public function __construct(private readonly CMSApplicationInterface $app)
    {
    }

    /**
     * @param mixed $referenceId
     * @param mixed $type
     * @return \CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_breezingformsng|\CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_contentbuilderng|null
     */
    public function getForm($type, $referenceId)
    {
        /** @var array<string, array<int|string, \CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_breezingformsng|\CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_contentbuilderng|null>> $forms */
        static $forms = [];

        Logger::info('Form resolver instantiation', [
            'type' => $type,
            'reference_id' => $referenceId,
        ]);

        $type = trim(CastHelper::toString($type));
        if ($type === '') {
            return null;
        }

        $referenceId = is_int($referenceId) ? $referenceId : CastHelper::toString($referenceId);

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
            // The type is part of an included file path: letters, digits and underscores only.
            if ($type !== 'com_contentbuilderng' && preg_match('/^[A-Za-z0-9_]+$/', (string) $type) === 1) {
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

        // Custom types loaded from media/ implement the same methods as the bundled ones.
        /** @var \CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_breezingformsng|\CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_contentbuilderng|null $form */
        $forms[$type][$referenceId] = $form;

        return $form;
    }
}
