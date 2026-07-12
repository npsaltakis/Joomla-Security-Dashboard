<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_jsecdash
 *
 * @copyright   (C) 2026 Joomla Security Dashboard. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

defined('_JEXEC') or die;

/** @var \Joomla\Component\Jsecdash\Administrator\View\Htaccess\HtmlView $this */
?>
<div class="jsecdash-htaccess">
    <div class="card mb-3">
        <div class="card-header"><?php echo Text::_('COM_JSECDASH_HTACCESS_SETTINGS_TITLE'); ?></div>
        <div class="card-body">
            <form action="<?php echo Route::_('index.php?option=com_jsecdash&task=htaccess.generate'); ?>" method="post">
                <div class="form-check mb-2">
                    <input type="checkbox" class="form-check-input" name="disable_dir_listing" id="disable_dir_listing" value="1" checked>
                    <label class="form-check-label" for="disable_dir_listing"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_DIR_LISTING'); ?></label>
                </div>
                <div class="form-check mb-2">
                    <input type="checkbox" class="form-check-input" name="protect_config" id="protect_config" value="1" checked>
                    <label class="form-check-label" for="protect_config"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_PROTECT_CONFIG'); ?></label>
                </div>
                <div class="form-check mb-2">
                    <input type="checkbox" class="form-check-input" name="protect_htaccess" id="protect_htaccess" value="1" checked>
                    <label class="form-check-label" for="protect_htaccess"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_PROTECT_HTACCESS'); ?></label>
                </div>
                <div class="form-check mb-2">
                    <input type="checkbox" class="form-check-input" name="block_xmlrpc" id="block_xmlrpc" value="1" checked>
                    <label class="form-check-label" for="block_xmlrpc"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_BLOCK_XMLRPC'); ?></label>
                </div>
                <div class="form-check mb-3">
                    <input type="checkbox" class="form-check-input" name="block_sensitive_files" id="block_sensitive_files" value="1" checked>
                    <label class="form-check-label" for="block_sensitive_files"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_SENSITIVE_FILES'); ?></label>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="force_domain"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_FORCE_DOMAIN'); ?></label>
                    <select name="force_domain" id="force_domain" class="form-select">
                        <option value="none"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_FORCE_DOMAIN_NONE'); ?></option>
                        <option value="non_www"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_FORCE_DOMAIN_NON_WWW'); ?></option>
                        <option value="www"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_FORCE_DOMAIN_WWW'); ?></option>
                    </select>
                    <div class="form-text"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_FORCE_DOMAIN_DESC'); ?></div>
                </div>

                <hr>
                <h6><?php echo Text::_('COM_JSECDASH_HTACCESS_HEADERS_TITLE'); ?></h6>
                <p class="form-text"><?php echo Text::_('COM_JSECDASH_HTACCESS_HEADERS_DESC'); ?></p>

                <div class="form-check mb-2">
                    <input type="checkbox" class="form-check-input" name="header_xcto" id="header_xcto" value="1" checked>
                    <label class="form-check-label" for="header_xcto"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_HEADER_XCTO'); ?></label>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="header_frame_options"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_HEADER_FRAME_OPTIONS'); ?></label>
                    <select name="header_frame_options" id="header_frame_options" class="form-select">
                        <option value="none"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_HEADER_NONE'); ?></option>
                        <option value="SAMEORIGIN" selected>SAMEORIGIN</option>
                        <option value="DENY">DENY</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="header_referrer_policy"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_HEADER_REFERRER_POLICY'); ?></label>
                    <select name="header_referrer_policy" id="header_referrer_policy" class="form-select">
                        <option value="none"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_HEADER_NONE'); ?></option>
                        <option value="strict-origin-when-cross-origin" selected>strict-origin-when-cross-origin</option>
                        <option value="no-referrer">no-referrer</option>
                        <option value="same-origin">same-origin</option>
                        <option value="strict-origin">strict-origin</option>
                    </select>
                </div>
                <div class="form-check mb-2">
                    <input type="checkbox" class="form-check-input" name="header_permissions_policy" id="header_permissions_policy" value="1" checked>
                    <label class="form-check-label" for="header_permissions_policy"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_HEADER_PERMISSIONS_POLICY'); ?></label>
                </div>
                <div class="form-check mb-2">
                    <input type="checkbox" class="form-check-input" name="header_hsts" id="header_hsts" value="1">
                    <label class="form-check-label" for="header_hsts"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_HEADER_HSTS'); ?></label>
                    <div class="form-text text-warning"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_HEADER_HSTS_WARNING'); ?></div>
                </div>
                <div class="form-check mb-2">
                    <input type="checkbox" class="form-check-input" name="header_csp" id="header_csp" value="1">
                    <label class="form-check-label" for="header_csp"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_HEADER_CSP'); ?></label>
                </div>
                <div class="mb-3">
                    <textarea name="csp_policy" class="form-control" rows="3"
                        placeholder="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; font-src 'self' data:; object-src 'none'; frame-ancestors 'self'"></textarea>
                    <div class="form-text text-warning"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_HEADER_CSP_WARNING'); ?></div>
                </div>

                <div class="mb-3">
                    <label class="form-label"><?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_CUSTOM_RULES'); ?></label>
                    <textarea name="custom_rules" class="form-control" rows="5" placeholder="# <?php echo Text::_('COM_JSECDASH_HTACCESS_OPT_CUSTOM_RULES_PLACEHOLDER'); ?>"></textarea>
                </div>
                <button type="submit" class="btn btn-success"><?php echo Text::_('COM_JSECDASH_HTACCESS_GENERATE_BUTTON'); ?></button>
                <?php echo HTMLHelper::_('form.token'); ?>
            </form>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header"><?php echo Text::_('COM_JSECDASH_HTACCESS_CURRENT_TITLE'); ?></div>
        <div class="card-body">
            <?php if ($this->currentContent === '') : ?>
                <p class="text-muted mb-0"><?php echo Text::_('COM_JSECDASH_HTACCESS_NONE'); ?></p>
            <?php else : ?>
                <pre style="max-height:320px;overflow:auto;"><?php echo $this->escape($this->currentContent); ?></pre>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><?php echo Text::_('COM_JSECDASH_HTACCESS_BACKUPS_TITLE'); ?></div>
        <div class="card-body">
            <?php if (empty($this->backups)) : ?>
                <p class="text-muted mb-0"><?php echo Text::_('COM_JSECDASH_HTACCESS_NO_BACKUPS'); ?></p>
            <?php else : ?>
                <p><?php echo Text::sprintf('COM_JSECDASH_HTACCESS_LATEST_BACKUP', $this->escape($this->backups[0])); ?></p>
                <form action="<?php echo Route::_('index.php?option=com_jsecdash&task=htaccess.restore'); ?>" method="post"
                      onsubmit="return confirm('<?php echo Text::_('COM_JSECDASH_HTACCESS_RESTORE_CONFIRM'); ?>');">
                    <button type="submit" class="btn btn-warning"><?php echo Text::_('COM_JSECDASH_HTACCESS_RESTORE_BUTTON'); ?></button>
                    <?php echo HTMLHelper::_('form.token'); ?>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
