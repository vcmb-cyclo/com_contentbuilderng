<?php

namespace CB\Plugin\ContentbuilderngThemes\Blank\Extension;

/**
 * @version     6.0
 * @package     ContentBuilderNG
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

// No direct access
\defined('_JEXEC') or die ('Restricted access');

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Event\GenericEvent as Event;
use Joomla\Event\SubscriberInterface;
use CB\Component\Contentbuilderng\Administrator\Helper\Logger;
use CB\Component\Contentbuilderng\Administrator\Helper\TemplateFieldOrderHelper;
use CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_breezingformsng;
use CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_contentbuilderng;

final class Blank extends CMSPlugin implements SubscriberInterface
{
    private const THEME_NAME = 'blank';

    private function acceptsThemeEvent(Event $event): bool
    {
        $requestedTheme = $event->getArgument('theme');
        $requestedTheme = is_string($requestedTheme) ? trim($requestedTheme) : '';

        return $requestedTheme === '' || $requestedTheme === self::THEME_NAME;
    }

    private function pushEventResult(Event $event, string $value): void
    {
        $results = $event->getArgument('result') ?: [];

        if (!is_array($results)) {
            $results = [$results];
        }

        $results[] = $value;
        $event->setArgument('result', $results);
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
     * Any content template specific JS?
     * Return it here
     * 
     * @param mixed $event
     * @return string|null
     */
    function onContentTemplateJavascript($event = null)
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
     * Any editable template specific JS?
     * Return it here
     * 
     * @param mixed $event
     * @return string|null
     */
    function onEditableTemplateJavascript($event = null)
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
     * Any list view specific JS?
     * Return it here
     * 
     * @param mixed $event
     * @return string|null
     */
    function onListViewJavascript($event = null)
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
     * Any content template specific CSS?
     * Return it here
     * 
     * @param mixed $event
     * @return string|null
     */
    function onContentTemplateCss($event = null)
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
     * Any editable template specific CSS?
     * Return it here
     * 
     * @param mixed $event
     * @return string|null
     */
    function onEditableTemplateCss($event = null)
    {
        if ($event instanceof Event && !$this->acceptsThemeEvent($event)) {
            return null;
        }

        $out = (string) $this->onContentTemplateCss(null);
        if ($event instanceof Event) {
            $this->pushEventResult($event, $out);
            return null;
        }
        return $out;
    }

    /**
     * Any list view specific CSS?
     * Return it here
     * 
     * @param mixed $event
     * @return string|null
     */
    function onListViewCss($event = null)
    {
        if ($event instanceof Event && !$this->acceptsThemeEvent($event)) {
            return null;
        }

        $cssFile = __DIR__ . '/../../css/list.css';
        $out = \is_file($cssFile) ? (string) \file_get_contents($cssFile) : '';
        if ($event instanceof Event) {
            $this->pushEventResult($event, $out);
            return null;
        }
        return $out;
    }

    /**
     * Return the sample html code for content here (triggered in view admin, after checking "SAMPLE"
     * 
     * @param mixed $arg0
     * @param mixed $arg1
     * @return string|null
     */
    function onContentTemplateSample($arg0, $arg1 = null)
    {
        $event = null;
        if ($arg0 instanceof Event) {
            $event = $arg0;
            if (!$this->acceptsThemeEvent($event)) {
                return null;
            }
            $args = $event->getArguments();
            $contentbuilderng_form_id = (int) ($args[0] ?? 0);
            $form = $args[1] ?? null;
        } else {
            $contentbuilderng_form_id = is_numeric($arg0) ? (int) $arg0 : 0;
            $form = $arg1;
        }

        if (!$contentbuilderng_form_id || (!$form instanceof contentbuilderng_com_breezingformsng && !$form instanceof contentbuilderng_com_contentbuilderng)) {
            if ($event instanceof Event) {
                $this->pushEventResult($event, '');
                return null;
            }
            return '';
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
		$out = '<table border="0" width="100%" class="blanktable_content"><tbody>' . "\n";
		$names = TemplateFieldOrderHelper::getOrderedNames($db, $contentbuilderng_form_id, $form);
		foreach ($names as $reference_id => $name) {
			$query = $db->getQuery(true)
				->select([$db->quoteName('id'), $db->quoteName('type')])
				->from($db->quoteName('#__contentbuilderng_elements'))
				->where($db->quoteName('published') . ' = 1')
				->where($db->quoteName('detail_include') . ' = 1')
				->where($db->quoteName('form_id') . ' = ' . (int) $contentbuilderng_form_id)
				->where($db->quoteName('reference_id') . ' = ' . $db->quote($reference_id));
			$db->setQuery($query);
			$result = $db->loadAssoc();
            if (is_array($result)) {
                if ($result['type'] != 'hidden') {
                    $out .= '{hide-if-empty ' . $name . '}' . "\n\n";
                    $out .= '<tr class="blanktable_content_row"><td width="20%" class="key align-top"><label>{' . $name . ':label}</label></td><td>{' . $name . ':value}</td></tr>' . "\n\n";
                    $out .= '{/hide}' . "\n\n";
                }
            }
        }
        $out .= '</tbody></table>' . "\n";
        if ($event instanceof Event) {
            $this->pushEventResult($event, $out);
            return null;
        }
        return (string) $out;
    }

    /**
     * Return the sample html code for editables here (triggered in view admin, after checking "SAMPLE"
     * 
     * @param mixed $arg0
     * @param mixed $arg1
     * @return string|null
     */
    function onEditableTemplateSample($arg0, $arg1 = null)
    {
        $event = null;
        if ($arg0 instanceof Event) {
            $event = $arg0;
            if (!$this->acceptsThemeEvent($event)) {
                return null;
            }
            $args = $event->getArguments();
            $contentbuilderng_form_id = (int) ($args[0] ?? 0);
            $form = $args[1] ?? null;
        } else {
            $contentbuilderng_form_id = is_numeric($arg0) ? (int) $arg0 : 0;
            $form = $arg1;
        }

        if (!$contentbuilderng_form_id || (!$form instanceof contentbuilderng_com_breezingformsng && !$form instanceof contentbuilderng_com_contentbuilderng)) {
            if ($event instanceof Event) {
                $this->pushEventResult($event, '');
                return null;
            }
            return '';
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $checkEditable = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from('#__contentbuilderng_elements')
            ->where('published = 1')
            ->where('editable = 1')
            ->where('form_id = ' . (int) $contentbuilderng_form_id);
        $db->setQuery($checkEditable);
        $hasEditable = (int) $db->loadResult() > 0;
        if (!$hasEditable) {
            if ($event instanceof Event) {
                $this->pushEventResult($event, '');
                return null;
            }
            return '';
        }
        $out = '<table border="0" width="100%" class="blanktable_edit"><tbody>' . "\n";
		$names = TemplateFieldOrderHelper::getOrderedNames($db, $contentbuilderng_form_id, $form);
        $hidden = array();
		foreach ($names as $reference_id => $name) {
			$query = $db->getQuery(true)
				->select([$db->quoteName('id'), $db->quoteName('type')])
				->from($db->quoteName('#__contentbuilderng_elements'))
				->where($db->quoteName('published') . ' = 1')
				->where($db->quoteName('form_id') . ' = ' . (int) $contentbuilderng_form_id)
				->where($db->quoteName('reference_id') . ' = ' . $db->quote($reference_id));
			$query->where($db->quoteName('editable') . ' = 1');
			$db->setQuery($query);
			$result = $db->loadAssoc();
            if (is_array($result)) {
                if ($result['type'] != 'hidden') {
                    $out .= '<tr class="blanktable_edit_row"><td width="20%" class="key align-top">{' . $name . ':label}</td><td>{' . $name . ':item}</td></tr>' . "\n";
                } else {
                    $hidden[] = '{' . $name . ':item}' . "\n";
                }
            }
        }
        $out .= '</tbody></table>' . "\n";
        foreach ($hidden as $hid) {
            $out .= $hid;
        }
        if ($event instanceof Event) {
            $this->pushEventResult($event, $out);
            return null;
        }
        return (string) $out;
    }
}
