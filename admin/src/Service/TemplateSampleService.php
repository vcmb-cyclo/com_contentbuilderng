<?php

namespace CB\Component\Contentbuilderng\Administrator\Service;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;

class TemplateSampleService
{
    public function __construct(
        private readonly CMSApplicationInterface $app,
        private readonly DatabaseInterface $db
    ) {
    }

    /** @return \Joomla\Event\DispatcherInterface */
    private function getDispatcher()
    {
        return $this->app->getDispatcher();
    }

    /**
     * @param \CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_breezingformsng|\CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_contentbuilderng|null $form
     * @param mixed $formId
     * @param mixed $plugin
     * @return string|null
     */
    public function createDetailsSample($formId, $form, $plugin)
    {
        if (!$formId || !is_object($form)) {
            return null;
        }

        $requestedPlugin = trim(CastHelper::toString($plugin));
        $activePlugin = $requestedPlugin !== '' ? $requestedPlugin : 'thoth';

        if (!PluginHelper::isEnabled('contentbuilderng_themes', $activePlugin)) {
            $msg = "ContentBuilder NG theme plugin not enabled: contentbuilderng_themes/{$activePlugin}";
            Log::add($msg, Log::WARNING, 'com_contentbuilderng');
            $this->app->enqueueMessage($msg, 'warning');
        }

        if (!PluginHelper::importPlugin('contentbuilderng_themes', $activePlugin)) {
            $activePlugin = 'thoth';
            PluginHelper::importPlugin('contentbuilderng_themes', $activePlugin);
            $msg = 'ContentBuilder NG theme fallback applied for details sample: contentbuilderng_themes/thoth';
            Log::add($msg, Log::WARNING, 'com_contentbuilderng');
        }

        $dispatcher = $this->getDispatcher();
        $eventResult = $dispatcher->dispatch(
            'onContentTemplateSample',
            new \Joomla\CMS\Event\GenericEvent('onContentTemplateSample', [$formId, $form, 'theme' => $activePlugin])
        );
        $out = implode('', array_map(CastHelper::toString(...), (array) $eventResult->getArgument('result')));

        if ($out === '') {
            $msg = "ContentBuilder NG theme plugin returned empty sample: contentbuilderng_themes/{$activePlugin}";
            Log::add($msg, Log::WARNING, 'com_contentbuilderng');
            $this->app->enqueueMessage($msg, 'warning');
        }

        return $out;
    }

    /**
     * @param \CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_breezingformsng|\CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_contentbuilderng|null $form
     * @param mixed $formId
     * @param mixed $html
     * @return string|null
     */
    public function createEmailSample($formId, $form, $html = false)
    {
        if (!$formId || !is_object($form)) {
            return null;
        }

        $db = $this->db;
        $out = '';

        if ($html) {
            $out = '<table border="0" width="100%"><tbody>' . "\n";
        }

        $names = $form->getElementNames();

        foreach ($names as $referenceId => $name) {
            $query = $db->getQuery(true)
                ->select([
                    $db->quoteName('id'),
                    $db->quoteName('type'),
                ])
                ->from($db->quoteName('#__contentbuilderng_elements'))
                ->where($db->quoteName('published') . ' = 1')
                ->where($db->quoteName('form_id') . ' = ' . CastHelper::toInt($formId))
                ->where($db->quoteName('reference_id') . ' = ' . $db->quote($referenceId));
            $db->setQuery($query);
            $result = $db->loadAssoc();

            if (is_array($result) && $result['type'] !== 'hidden') {
                $out .= '{hide-if-empty ' . $name . '}';

                if ($html) {
                    $out .= '<tr><td width="20%" valign="top"><label>{' . $name . ':label}</label></td><td>{' . $name . ':value}</td></tr>' . "\r\n";
                } else {
                    $out .= '{' . $name . ':label}: {' . $name . ':value}';
                }

                $out .= "\r\n" . '{/hide}';
            }
        }

        if ($html) {
            $out .= '</tbody></table>' . "\n";
        }

        return $out;
    }

    /**
     * @param \CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_breezingformsng|\CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_contentbuilderng|null $form
     * @param mixed $formId
     * @param mixed $plugin
     * @return string|null
     */
    public function createEditableSample($formId, $form, $plugin)
    {
        if (!$formId || !is_object($form)) {
            return null;
        }

        $editableQuery = $this->db->getQuery(true)
            ->select('COUNT(*)')
            ->from($this->db->quoteName('#__contentbuilderng_elements'))
            ->where($this->db->quoteName('published') . ' = 1')
            ->where($this->db->quoteName('editable') . ' = 1')
            ->where($this->db->quoteName('form_id') . ' = ' . CastHelper::toInt($formId));
        $this->db->setQuery($editableQuery);

        if ((int) $this->db->loadResult() < 1) {
            throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_THEME_NO_EDITABLE_ELEMENTS'));
        }

        $requestedPlugin = trim(CastHelper::toString($plugin));
        $activePlugin = $requestedPlugin !== '' ? $requestedPlugin : 'thoth';

        if (!PluginHelper::isEnabled('contentbuilderng_themes', $activePlugin)) {
            $msg = "ContentBuilder NG theme plugin not enabled: contentbuilderng_themes/{$activePlugin}";
            Log::add($msg, Log::WARNING, 'com_contentbuilderng');
            $this->app->enqueueMessage($msg, 'warning');
        }

        if (!PluginHelper::importPlugin('contentbuilderng_themes', $activePlugin)) {
            $activePlugin = 'thoth';
            PluginHelper::importPlugin('contentbuilderng_themes', $activePlugin);
            $msg = 'ContentBuilder NG theme fallback applied for editable sample: contentbuilderng_themes/thoth';
            Log::add($msg, Log::WARNING, 'com_contentbuilderng');
        }

        $dispatcher = $this->getDispatcher();
        $eventResult = $dispatcher->dispatch(
            'onEditableTemplateSample',
            new \Joomla\CMS\Event\GenericEvent('onEditableTemplateSample', [$formId, $form, 'theme' => $activePlugin])
        );
        $out = implode('', array_map(CastHelper::toString(...), (array) $eventResult->getArgument('result')));

        if ($out === '') {
            $msg = "ContentBuilder NG theme plugin returned empty editable sample: contentbuilderng_themes/{$activePlugin}";
            Log::add($msg, Log::WARNING, 'com_contentbuilderng');
            $this->app->enqueueMessage($msg, 'warning');
        }

        return $out;
    }
}
