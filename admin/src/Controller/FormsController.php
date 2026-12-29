<?php

/**
 * ContentBuilder NG Forms controller.
 *
 * Handles actions (copy, delete, publish, ...) for forms list in the admin interface.
 *
 * @package     ContentBuilderNG
 * @subpackage  Administrator.Controller
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @copyright   Copyright © 2024–2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 * @link        https://breezingforms-ng.vcmb.fr
 * @since       6.0.0  Joomla 6 rewrite.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Controller;

// No direct access
\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Input\Input;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Utilities\ArrayHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\Logger;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use CB\Component\Contentbuilderng\Administrator\Model\FormModel;

use CB\Component\Contentbuilderng\Administrator\Controller\Traits\ComponentAccessTrait;
use CB\Component\Contentbuilderng\Administrator\Controller\Traits\SafeErrorMessageTrait;

final class FormsController extends AdminController
{
    use ComponentAccessTrait;
    use SafeErrorMessageTrait;

    /**
     * Nom de la vue liste et item (convention Joomla 6).
     */
    protected $view_list = 'forms';
    /** @var mixed */
    protected $view_item = 'form';

    private function getApp(): CMSApplication
    {
        $app = $this->app;

        if (!$app instanceof CMSApplication) {
            throw new \RuntimeException('Unexpected application instance');
        }

        return $app;
    }

    private function getDatabase(): DatabaseInterface
    {
        return RuntimeContextHelper::getDatabase();
    }

    /** @param array<string, mixed> $config */
    public function __construct(
        array $config = [],
        ?MVCFactoryInterface $factory = null,
        ?CMSWebApplicationInterface $app = null,
        ?Input $input = null
    ) {
        // IMPORTANT : on transmet factory/app/input à BaseController
        parent::__construct($config, $factory, $app, $input);

        // Si tu veux absolument garder ces paramètres en session,
        // tu peux le faire proprement via $this->input.
        $application = $this->getApp();
        $session = $application->getSession();

        if ($this->input->getInt('email_users', -1) !== -1) {
            $session->set('com_contentbuilderng.email_users', $this->input->get('email_users', 'none'));
        }

        if ($this->input->getInt('email_admins', -1) !== -1) {
            $session->set('com_contentbuilderng.email_admins', $this->input->get('email_admins', ''));
        }

        $slideStartOffset = trim((string) $this->input->getCmd('slideStartOffset', ''));
        if ($slideStartOffset !== '') {
            $session->set('com_contentbuilderng.slideStartOffset', $slideStartOffset);
        }

        $tabStartOffset = trim((string) $this->input->getCmd('tabStartOffset', ''));
        if ($tabStartOffset !== '') {
            $session->set('com_contentbuilderng.tabStartOffset', $tabStartOffset);
        }
    }


    /**
     * Method to get a model object, loading it if required.
     *
     * @param   string  $name    The model name. Optional.
     * @param   string  $prefix  The class prefix. Optional.
     * @param   array<string, mixed>   $config  Configuration array for model. Optional.
     *
     * @return  \Joomla\CMS\MVC\Model\BaseDatabaseModel|bool  Model object on success; otherwise false on failure.
     */
    #[\Override]
    public function getModel($name = 'Form', $prefix = 'Administrator', $config = ['ignore_request' => true])
    {
        return parent::getModel($name, $prefix, $config);
    }

    /**
     * Retourne les conditions pour limiter le reorder aux enregistrements du même groupe
     * Si tu veux que TOUS les forms soient réordonnés ensemble (pas de groupe), retourne un tableau vide ou ['1 = 1']
     * @param mixed $table
     * @return array<mixed>
     */
    protected function getReorderConditions($table): array
    {
        return [];
    }

    private function resolvePluralMessage(string $key, int $count, string $fallbackKey): string
    {
        $message = Text::plural($key, $count);

        if ($message === $key || str_starts_with($message, $key . '_')) {
            return Text::_($fallbackKey);
        }

        return $message;
    }

    #[\Override]
    public function delete(): void
    {
        // Vérif CSRF.
        $this->checkToken();
        $this->assertComponentPermission('core.delete');

        $cid = (array) $this->input->get('cid', [], 'array');
        $cid = array_values(array_filter(array_map(CastHelper::toInt(...), $cid)));

        Logger::debug('Click Delete action', [
            'task' => $this->input->getCmd('task'),
            'cid'  => $cid,
        ]);

        /** @var FormModel|false $model */
        $model = $this->getModel('Form', 'Administrator', ['ignore_request' => true]);
        if (!$model) {
            throw new \RuntimeException('FormModel introuvable');
        }

        try {
            $model->delete($cid);

            $count = count($cid);
            $this->setMessage(
                Text::plural('COM_CONTENTBUILDERNG_N_ITEMS_DELETED', $count),
                'message'
            );
        } catch (\Throwable $e) {
            $this->setMessage($this->safeErrorMessage($e), 'warning');
        }

        $this->setRedirect('index.php?option=com_contentbuilderng&task=forms.display');
    }

    /**
     * Copie (custom)
     */
    public function copy(): void
    {
        // Vérif CSRF.
        $this->checkToken();
        $this->assertComponentPermission('core.create');

        $cid = (array) $this->input->get('cid', [], 'array');
        $cid = array_values(array_filter(array_map(CastHelper::toInt(...), $cid)));

        Logger::debug('Click Copy action', [
            'task' => $this->input->getCmd('task'),
            'cid'  => $cid,
        ]);

        /** @var FormModel|false $model */
        $model = $this->getModel('Form', 'Administrator', ['ignore_request' => true]);
        if (!$model) {
            throw new \RuntimeException('FormModel introuvable');
        }

        try {
            $model->copy($cid);

            $count = count($cid);

            $this->setMessage(
                $this->resolvePluralMessage(
                    'JLIB_APPLICATION_N_ITEMS_COPIED',
                    $count,
                    'JLIB_APPLICATION_SAVE_SUCCESS'
                ),
                'message'
            );
        } catch (\Throwable $e) {
            $this->setMessage($this->safeErrorMessage($e), 'warning');
        }

        $this->setRedirect(
            Route::_(
                'index.php?option=com_contentbuilderng&task=forms.display&limitstart=' . $this->input->getInt('limitstart'),
                false
            )
        );
    }

    public function debug_on(): void
    {
        $this->setDebugMode(1);
    }

    public function debug_off(): void
    {
        $this->setDebugMode(0);
    }

    private function setDebugMode(int $state): void
    {
        $this->checkToken();

        $cid = (array) $this->input->get('cid', [], 'array');
        ArrayHelper::toInteger($cid);
        $cid = array_values(array_filter($cid));

        if ($cid === []) {
            $this->setMessage(Text::_('JERROR_NO_ITEMS_SELECTED'), 'warning');
        } else {
            try {
                $db = $this->getDatabase();
                $query = $db->getQuery(true)
                    ->update($db->quoteName('#__contentbuilderng_forms'))
                    ->set($db->quoteName('debug_mode') . ' = ' . $state)
                    ->whereIn($db->quoteName('id'), $cid, ParameterType::INTEGER);

                $db->setQuery($query);
                $db->execute();

                $this->setMessage(
                    Text::plural(
                        $state === 1
                            ? 'COM_CONTENTBUILDERNG_N_ITEMS_DEBUG_ON'
                            : 'COM_CONTENTBUILDERNG_N_ITEMS_DEBUG_OFF',
                        count($cid)
                    )
                );
            } catch (\Throwable $e) {
                $this->setMessage($this->safeErrorMessage($e), 'warning');
            }
        }

        $this->setRedirect(
            Route::_(
                'index.php?option=com_contentbuilderng&view=forms&limitstart=' . $this->input->getInt('limitstart'),
                false
            )
        );
    }
}
