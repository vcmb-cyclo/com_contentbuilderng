<?php

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use CB\Plugin\ContentbuilderngSubmit\SubmitSample\Extension\SubmitSample;

return new class implements ServiceProviderInterface {
    #[\Override]
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            static function (Container $container) {
                $plugin = new SubmitSample(
                    (array) PluginHelper::getPlugin('contentbuilderng_submit', 'submit_sample')
                );
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            }
        );
    }
};
