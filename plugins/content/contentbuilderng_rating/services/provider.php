<?php

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use CB\Plugin\Content\ContentbuilderngRating\Extension\ContentbuilderngRating;

return new class implements ServiceProviderInterface {
    #[\Override]
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            static function (Container $container) {
                $plugin = new ContentbuilderngRating(
                    (array) PluginHelper::getPlugin('content', 'contentbuilderng_rating')
                );
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            }
        );
    }
};
