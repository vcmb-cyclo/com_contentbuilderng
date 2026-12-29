<?php

namespace CB\Plugin\ContentbuilderngThemes\Dark\Extension;

/**
 * @version     6.0
 * @package     ContentBuilderNG
 * @author      Xavier DANO / XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */


\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Event\GenericEvent as Event;
use Joomla\Event\SubscriberInterface;
use CB\Component\Contentbuilderng\Administrator\Helper\Logger;
use CB\Component\Contentbuilderng\Administrator\Helper\TemplateFieldOrderHelper;
use CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_breezingformsng;
use CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_contentbuilderng;

final class Dark extends CMSPlugin implements SubscriberInterface
{
    private const THEME_NAME = 'dark';

    private function acceptsThemeEvent(Event $event): bool
    {
        $requestedTheme = $event->getArgument('theme');
        $requestedTheme = is_string($requestedTheme) ? trim($requestedTheme) : '';

        return $requestedTheme === '' || $requestedTheme === self::THEME_NAME;
    }

    /** @return array<string, string> */
    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [
            'onContentTemplateJavascript' => 'onContentTemplateJavascript',
            'onEditableTemplateJavascript' => 'onEditableTemplateJavascript',
            'onListViewJavascript' => 'onListViewJavascript',
            'onContentTemplateCss' => 'onContentTemplateCss',
            'onEditableTemplateCss' => 'onEditableTemplateCss',
            'onListViewCss' => 'onListViewCss',
            'onContentTemplateSample' => 'onContentTemplateSample',
            'onEditableTemplateSample' => 'onEditableTemplateSample',
        ];
    }
    /**
     * Appends a value to the event result payload.
     */
    private function pushEventResult(Event $event, string $value): void
    {
        $results = $event->getArgument('result') ?: [];
        if (!is_array($results)) {
            $results = [$results];
        }
        $results[] = $value;
        $event->setArgument('result', $results);
    }

    /* =========================
     * CSS / JS events
     * ========================= */

    /**
     * @param mixed $event
     * @return string|null
     */
    public function onContentTemplateJavascript($event = null)
    {
        if ($event instanceof Event && !$this->acceptsThemeEvent($event)) {
            return null;
        }

        $out = '';

        // Event dispatch mode.
        if ($event instanceof Event) {
            $this->pushEventResult($event, $out);
            return null;
        }

        // Direct return mode.
        return $out;
    }

    /**
     * @param mixed $event
     * @return string|null
     */
    public function onEditableTemplateJavascript($event = null)
    {
        if ($event instanceof Event && !$this->acceptsThemeEvent($event)) {
            return null;
        }

        $out = '';

        if ($event instanceof Event) {
            $this->pushEventResult($event, $out);
            return null;
        }

        return $out;
    }

    /**
     * @param mixed $event
     * @return string|null
     */
    public function onListViewJavascript($event = null)
    {
        if ($event instanceof Event && !$this->acceptsThemeEvent($event)) {
            return null;
        }

        $out = '';

        if ($event instanceof Event) {
            $this->pushEventResult($event, $out);
            return null;
        }

        return $out;
    }

    /**
     * @param mixed $event
     * @return string|null
     */
    public function onContentTemplateCss($event = null)
    {
        if ($event instanceof Event && !$this->acceptsThemeEvent($event)) {
            return null;
        }

        $thothBase = \JPATH_PLUGINS . '/contentbuilderng_themes/thoth/css/content.css';
        $out  = \is_file($thothBase) ? \file_get_contents($thothBase) : '';
        $cssFile = __DIR__ . '/../../css/content.css';
        $out .= \is_file($cssFile) ? (string) \file_get_contents($cssFile) : '';

        if ($event instanceof Event) {
            $this->pushEventResult($event, $out);
            return null;
        }

        return $out;
    }

    /**
     * @param mixed $event
     * @return mixed
     */
    public function onEditableTemplateCss($event = null)
    {
        if ($event instanceof Event && !$this->acceptsThemeEvent($event)) {
            return;
        }

        // Même CSS que content
        return $this->onContentTemplateCss($event);
    }

    /**
     * @param mixed $event
     * @return string|null
     */
    public function onListViewCss($event = null)
    {
        if ($event instanceof Event && !$this->acceptsThemeEvent($event)) {
            return null;
        }

        $thothBase = \JPATH_PLUGINS . '/contentbuilderng_themes/thoth/css/list.css';
        $out  = \is_file($thothBase) ? \file_get_contents($thothBase) : '';
        $cssFile = __DIR__ . '/../../css/list.css';
        $out .= \is_file($cssFile) ? (string) \file_get_contents($cssFile) : '';


        if ($event instanceof Event) {
            $this->pushEventResult($event, $out);
            return null;
        }

        return $out;
    }

    /* =========================
     * Template samples
     * ========================= */

    /**
     * @param mixed $arg0
     * @param mixed $arg1
     * @return string|null
     */
    public function onContentTemplateSample($arg0, $arg1 = null)
    {
        // Event dispatch mode: dispatch(new Event('onContentTemplateSample', [$id, $form]))
        if ($arg0 instanceof Event) {
            $event = $arg0;
            if (!$this->acceptsThemeEvent($event)) {
                return null;
            }
            $args  = $event->getArguments();

            $contentbuilderng_form_id = (int) ($args[0] ?? 0);
            $form = $args[1] ?? null;

            $out = $this->buildContentTemplateSample($contentbuilderng_form_id, $form);
            $this->pushEventResult($event, $out);
            return null;
        }

        // Direct call mode: onContentTemplateSample($id, $form)
        $contentbuilderng_form_id = is_numeric($arg0) ? (int) $arg0 : 0;
        $form = $arg1;

        return $this->buildContentTemplateSample($contentbuilderng_form_id, $form);
    }

    /** @param mixed $form */
    private function buildContentTemplateSample(int $contentbuilderng_form_id, $form): string
    {
        if (!$contentbuilderng_form_id || (!$form instanceof contentbuilderng_com_breezingformsng && !$form instanceof contentbuilderng_com_contentbuilderng)) {
            return '';
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $elementTypes = $this->fetchElementTypes($db, $contentbuilderng_form_id, false, true);

        $out = '<ul class="list-group list-group-flush">' . "\n";
        $names = TemplateFieldOrderHelper::getOrderedNames($db, $contentbuilderng_form_id, $form);

        foreach ($names as $reference_id => $name) {
            $type = $elementTypes[$reference_id] ?? null;

            if ($type !== null && $type !== 'hidden') {
                $out .= '{hide-if-empty ' . $name . '}' . "\n\n";
                $out .= '<li class="list-group-item"><div class="row g-2 align-items-start"><div class="col-3"><label class="form-label mb-0">{' . $name . ':label}</label></div><div class="col"><div class="form-control-plaintext py-0">{' . $name . ':value}</div></div></div></li>' . "\n\n";
                $out .= '{/hide}' . "\n\n";
            }
        }

        $out .= '</ul>' . "\n";
        return $out;
    }

    /**
     * @param mixed $arg0
     * @param mixed $arg1
     * @return string|null
     */
    public function onEditableTemplateSample($arg0, $arg1 = null)
    {
        if ($arg0 instanceof Event) {
            $event = $arg0;
            if (!$this->acceptsThemeEvent($event)) {
                return null;
            }
            $args  = $event->getArguments();

            $contentbuilderng_form_id = (int) ($args[0] ?? 0);
            $form = $args[1] ?? null;

            $out = $this->buildEditableTemplateSample($contentbuilderng_form_id, $form);
            $this->pushEventResult($event, $out);
            return null;
        }

        $contentbuilderng_form_id = is_numeric($arg0) ? (int) $arg0 : 0;
        $form = $arg1;

        return $this->buildEditableTemplateSample($contentbuilderng_form_id, $form);
    }

    /** @param mixed $form */
    private function buildEditableTemplateSample(int $contentbuilderng_form_id, $form): string
    {
        if (!$contentbuilderng_form_id || (!$form instanceof contentbuilderng_com_breezingformsng && !$form instanceof contentbuilderng_com_contentbuilderng)) {
            return '';
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $elementTypes = $this->fetchElementTypes($db, $contentbuilderng_form_id, true);
        if ($elementTypes === []) {
            return '';
        }

        $out = "\n";
        $names = TemplateFieldOrderHelper::getOrderedNames($db, $contentbuilderng_form_id, $form);
        $hidden = [];

        foreach ($names as $reference_id => $name) {
            $type = $elementTypes[$reference_id] ?? null;

            if ($type === null) {
                continue;
            }

            if ($type !== 'hidden') {
                if ($type === 'checkboxgroup') {
                    $out .= '<div class="mb-3"><div class="form-label">{' . $name . ':label}</div><div>{' . $name . ':item}</div></div>';
                } elseif ($type === 'radiogroup') {
                    $out .= '<div class="mb-3"><div class="form-label">{' . $name . ':label}</div><div>{' . $name . ':item}</div></div>';
                } else {
                    $out .= '<div class="mb-3"><label class="form-label">{' . $name . ':label}</label><div>{' . $name . ':item}</div></div>' . "\n";
                }
            } else {
                $hidden[] = '{' . $name . ':item}' . "\n";
            }
        }

        foreach ($hidden as $hid) {
            $out .= $hid;
        }

        return $out;
    }

    /** @return array<mixed> */
    private function fetchElementTypes(DatabaseInterface $db, int $contentbuilderng_form_id, bool $editableOnly, bool $detailOnly = false): array
    {
        $query = $db->getQuery(true)
            ->select([
                $db->quoteName('reference_id'),
                $db->quoteName('type'),
            ])
            ->from($db->quoteName('#__contentbuilderng_elements'))
            ->where($db->quoteName('published') . ' = 1')
            ->where($db->quoteName('form_id') . ' = ' . (int) $contentbuilderng_form_id);
        if ($editableOnly) {
            $query->where($db->quoteName('editable') . ' = 1');
        }
        if ($detailOnly) {
            $query->where($db->quoteName('detail_include') . ' = 1');
        }
        $db->setQuery($query);

        $rows = $db->loadAssocList();
        if (!is_array($rows) || $rows === []) {
            return [];
        }

        $elementTypes = [];
        foreach ($rows as $row) {
            if (!isset($row['reference_id'])) {
                continue;
            }
            $elementTypes[(string) $row['reference_id']] = $row['type'] ?? '';
        }

        return $elementTypes;
    }
}
