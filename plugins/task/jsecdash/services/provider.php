<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  Task.Jsecdash
 *
 * @copyright   (C) 2026 Joomla Security Dashboard. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Plugin\Task\Jsecdash\Extension\Jsecdash;

return new class () implements ServiceProviderInterface {
    /**
     * @param   Container  $container  The DI container.
     *
     * @return  void
     *
     * @since   1.1.0
     */
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            function (Container $container) {
                $plugin = new Jsecdash((array) PluginHelper::getPlugin('task', 'jsecdash'));
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            }
        );
    }
};
