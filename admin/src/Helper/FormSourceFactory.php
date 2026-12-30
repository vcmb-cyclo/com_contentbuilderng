<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Helper;

\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Site\Helper\PreviewLinkHelper;

final class FormSourceFactory
{
    /**
     * Validates signed admin preview links generated in backend.
     * Mirrors frontend controllers so source loading can safely allow unpublished forms.
     */
    private static function isSignedAdminPreviewRequest(int $formId): bool
    {
        $app = RuntimeContextHelper::getApplication();
        $input = $app->getInput();
        $storageId = (int) $input->getInt('storage_id', 0);

        if (($formId < 1 && $storageId < 1) || !$input->getBool('cb_preview', false)) {
            return false;
        }

        $until = (int) $input->getInt('cb_preview_until', 0);
        $sig = trim((string) $input->getString('cb_preview_sig', ''));

        if ($until < time() || $sig === '') {
            return false;
        }

        $secret = CastHelper::toString($app->get('secret'));
        if ($secret === '') {
            return false;
        }

        $actorId = (int) $input->getInt('cb_preview_actor_id', 0);
        $actorName = trim((string) $input->getString('cb_preview_actor_name', ''));
        $userId = (int) $input->getInt('cb_preview_user_id', 0);
        if ($userId < 1) {
            return false;
        }

        // Mirrore les cibles signées par le contrôleur front (mode "storage
        // direct" : payload "storage:<id>" plutôt que le simple id de forme).
        $targets = [];
        if ($formId > 0) {
            $targets[] = (string) $formId;
        }
        if ($storageId > 0) {
            $targets[] = 'storage:' . $storageId;
        }

        foreach ($targets as $target) {
            $payload = PreviewLinkHelper::buildPayload($target, $until, $actorId, $actorName, $userId);

            if (hash_equals(hash_hmac('sha256', $payload, $secret), $sig)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve a source form object using Joomla 6 namespaced type classes first,
     * and fallback to the dynamic loader for custom/third-party types.
     *
     * @param   string     $type
     * @param   int|string $referenceId
     *
     * @return  \CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_breezingformsng|\CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_contentbuilderng|null
     */
    public static function getForm(string $type, $referenceId, bool $refresh = false)
    {
        /** @var array<string, array<int, \CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_breezingformsng|\CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_contentbuilderng|null>> $cache */
        static $cache = [];

        $type = trim($type);
        $referenceId = (int) $referenceId;

        if ($type === '' || $referenceId <= 0) {
            return null;
        }

        if (!$refresh && isset($cache[$type][$referenceId])) {
            return $cache[$type][$referenceId];
        }

        $resolved = self::createKnownTypeForm($type, $referenceId);

        $cache[$type][$referenceId] = $resolved;

        return is_object($resolved) ? $resolved : null;
    }

    /**
     * Instantiate known source type classes directly.
     * @return \CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_breezingformsng|\CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_contentbuilderng|null
     */
    private static function createKnownTypeForm(string $type, int $referenceId)
    {
        $normalizedType = match ($type) {
            'com_contentbuilder' => 'com_contentbuilderng',
            'com_breezingforms',
            'com_breezingforms_ng',
            'com_breezingformsng' => 'com_breezingformsng',
            default => $type,
        };

        $classMap = [
            'com_contentbuilderng' => 'CB\\Component\\Contentbuilderng\\Administrator\\types\\contentbuilderng_com_contentbuilderng',
            'com_breezingformsng' => 'CB\\Component\\Contentbuilderng\\Administrator\\types\\contentbuilderng_com_breezingformsng',
        ];

        if (!isset($classMap[$normalizedType])) {
            return null;
        }

        $file = JPATH_ADMINISTRATOR . '/components/com_contentbuilderng/src/types/'
            . $normalizedType
            . '.php';
        if (is_file($file)) {
            require_once $file;
        }

        $class = $classMap[$normalizedType];
        if (!class_exists($class)) {
            return null;
        }

        $app = RuntimeContextHelper::getApplication();
        $allowUnpublishedSource = $app->isClient('administrator')
            || \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active()
            || self::isSignedAdminPreviewRequest((int) $app->getInput()->getInt('id', 0));

        $form = new $class($referenceId);
        $exists = !property_exists($form, 'exists') || (bool) ($form->exists ?? false);

        if ($allowUnpublishedSource && !$exists) {
            try {
                $form = new $class($referenceId, false);
            } catch (\ArgumentCountError | \TypeError $e) {
                // Type class does not support an unpublished flag; keep initial instance.
            }
        }

        return $form;
    }
}
