<?php

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use CB\Plugin\Content\ContentbuilderngPermissionObserver\Extension\ContentbuilderngPermissionObserver;

return new class implements ServiceProviderInterface {
    #[\Override]
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            static function (Container $container) {
                $plugin = new ContentbuilderngPermissionObserver(
                    (array) PluginHelper::getPlugin('content', 'contentbuilderng_permission_observer')
                );
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            }
        );
    }
};
