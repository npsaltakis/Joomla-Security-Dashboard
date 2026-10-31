<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_jsecdash
 *
 * @copyright   (C) 2026 Joomla Security Dashboard. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Jsecdash\Administrator\Controller;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\Component\Jsecdash\Administrator\Model\HtaccessModel;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Htaccess controller for com_jsecdash.
 *
 * @since  1.0.0
 */
class HtaccessController extends BaseController
{
    /**
     * @return  void
     *
     * @since   1.0.0
     */
    public function generate(): void
    {
        $this->checkToken('post');

        if (!$this->app->getIdentity()->authorise('core.manage', 'com_jsecdash')) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(Route::_('index.php?option=com_jsecdash&view=htaccess', false));

            return;
        }

        $post    = $this->input->post;
        $options = [
            'disable_dir_listing'   => $post->getInt('disable_dir_listing', 0),
            'protect_config'        => $post->getInt('protect_config', 0),
            'protect_htaccess'      => $post->getInt('protect_htaccess', 0),
            'block_xmlrpc'          => $post->getInt('block_xmlrpc', 0),
            'block_sensitive_files' => $post->getInt('block_sensitive_files', 0),
            'force_domain'          => $post->getCmd('force_domain', 'none'),
            'header_xcto'               => $post->getInt('header_xcto', 0),
            'header_frame_options'      => $post->getCmd('header_frame_options', 'none'),
            'header_referrer_policy'    => $post->getCmd('header_referrer_policy', 'none'),
            'header_permissions_policy' => $post->getInt('header_permissions_policy', 0),
            'header_hsts'               => $post->getInt('header_hsts', 0),
            'header_csp'                => $post->getInt('header_csp', 0),
            'csp_policy'                => $post->getRaw('csp_policy', ''),
            'custom_rules'          => $post->getRaw('custom_rules', ''),
        ];

        /** @var HtaccessModel $model */
        $model = $this->getModel('Htaccess');

        if ($model->generate($options)) {
            $this->getModel('Scanner')->refreshBaselineEntry('.htaccess');
            $this->setMessage(Text::_('COM_JSECDASH_HTACCESS_GENERATED'));
        } else {
            $this->setMessage(Text::_('COM_JSECDASH_HTACCESS_GENERATE_FAILED'), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_jsecdash&view=htaccess', false));
    }

    /**
     * @return  void
     *
     * @since   1.0.0
     */
    public function restore(): void
    {
        $this->checkToken('post');

        if (!$this->app->getIdentity()->authorise('core.manage', 'com_jsecdash')) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(Route::_('index.php?option=com_jsecdash&view=htaccess', false));

            return;
        }

        /** @var HtaccessModel $model */
        $model = $this->getModel('Htaccess');

        if ($model->restoreLatest()) {
            $this->getModel('Scanner')->refreshBaselineEntry('.htaccess');
            $this->setMessage(Text::_('COM_JSECDASH_HTACCESS_RESTORED'));
        } else {
            $this->setMessage(Text::_('COM_JSECDASH_HTACCESS_RESTORE_FAILED'), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_jsecdash&view=htaccess', false));
    }

    /**
     * @param   string  $name    The model name.
     * @param   string  $prefix  The class prefix.
     * @param   array   $config  Configuration array for model.
     *
     * @return  object
     *
     * @since   1.0.0
     */
    public function getModel($name = 'Htaccess', $prefix = 'Administrator', $config = ['ignore_request' => true])
    {
        return parent::getModel($name, $prefix, $config);
    }
}
