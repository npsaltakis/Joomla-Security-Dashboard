<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_jsecdash
 *
 * @copyright   (C) 2026 Joomla Security Dashboard. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Jsecdash\Administrator\Model;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * .htaccess generator model for com_jsecdash.
 *
 * @since  1.0.0
 */
class HtaccessModel extends BaseDatabaseModel
{
    private const MARKER_START = '# BEGIN JSecDash';

    private const MARKER_END = '# END JSecDash';

    private const MARKER_REDIRECT_START = '# BEGIN JSecDash Redirect';

    private const MARKER_REDIRECT_END = '# END JSecDash Redirect';

    /**
     * @return  string
     *
     * @since   1.0.0
     */
    public function getCurrentContent(): string
    {
        $path = JPATH_ROOT . '/.htaccess';

        if (is_file($path)) {
            return (string) file_get_contents($path);
        }

        return '';
    }

    /**
     * @return  array
     *
     * @since   1.0.0
     */
    public function getBackups(): array
    {
        $files = Folder::files(JPATH_ROOT, '^\.htaccess\.jsecdash-bak-.*$', false, true);

        if (!$files) {
            return [];
        }

        rsort($files);

        return array_map('basename', $files);
    }

    /**
     * Builds the managed rule block from the given options and writes it into .htaccess,
     * preserving any content outside the managed markers. A timestamped backup of the
     * previous file is created first.
     *
     * @param   array  $options  Generator options (boolean flags + custom_rules string).
     *
     * @return  boolean
     *
     * @since   1.0.0
     */
    public function generate(array $options): bool
    {
        $path = JPATH_ROOT . '/.htaccess';

        $existing = is_file($path) ? (string) file_get_contents($path) : '';

        if ($existing !== '') {
            $this->backup($existing);
        }

        $managedBlock  = $this->buildBlock($options);
        $redirectBlock = $this->buildRedirectBlock($options);
        $stripped      = trim($this->stripManagedBlocks($existing));

        $parts = [];

        // Redirects must run before the Joomla SEF rules, so this block goes first.
        if ($redirectBlock !== '') {
            $parts[] = $redirectBlock;
        }

        if ($stripped !== '') {
            $parts[] = $stripped;
        }

        $parts[] = $managedBlock;

        return (bool) File::write($path, implode("\n\n", $parts) . "\n");
    }

    /**
     * Restores the most recent backup over the current .htaccess file.
     *
     * @return  boolean
     *
     * @since   1.0.0
     */
    public function restoreLatest(): bool
    {
        $backups = $this->getBackups();

        if (empty($backups)) {
            return false;
        }

        $latest = JPATH_ROOT . '/' . $backups[0];
        $target = JPATH_ROOT . '/.htaccess';

        try {
            return File::copy($latest, $target);
        } catch (\Exception) {
            return false;
        }
    }

    /**
     * @param   string  $existing  The current .htaccess content to back up.
     *
     * @return  void
     *
     * @since   1.0.0
     */
    private function backup(string $existing): void
    {
        $stamp = Factory::getDate()->format('Ymd-His');
        File::write(JPATH_ROOT . '/.htaccess.jsecdash-bak-' . $stamp, $existing);
    }

    /**
     * @param   string  $content  Full .htaccess content.
     *
     * @return  string  Content with both managed blocks removed.
     *
     * @since   1.0.5
     */
    private function stripManagedBlocks(string $content): string
    {
        // The redirect markers start with the main markers, so strip the redirect block first.
        $pattern = '/' . preg_quote(self::MARKER_REDIRECT_START, '/') . '.*?' . preg_quote(self::MARKER_REDIRECT_END, '/') . '/s';
        $content = (string) preg_replace($pattern, '', $content);

        $pattern = '/' . preg_quote(self::MARKER_START, '/') . '.*?' . preg_quote(self::MARKER_END, '/') . '/s';

        return (string) preg_replace($pattern, '', $content);
    }

    /**
     * @param   array  $options  Generator options.
     *
     * @return  string
     *
     * @since   1.0.0
     */
    private function buildBlock(array $options): string
    {
        $lines = [self::MARKER_START];

        if (!empty($options['disable_dir_listing'])) {
            $lines[] = 'Options -Indexes';
        }

        if (!empty($options['protect_config'])) {
            $lines[] = '<Files configuration.php>';
            $lines[] = '    Require all denied';
            $lines[] = '</Files>';
        }

        if (!empty($options['protect_htaccess'])) {
            $lines[] = '<Files .htaccess>';
            $lines[] = '    Require all denied';
            $lines[] = '</Files>';
        }

        if (!empty($options['block_xmlrpc'])) {
            $lines[] = '<Files xmlrpc.php>';
            $lines[] = '    Require all denied';
            $lines[] = '</Files>';
        }

        if (!empty($options['block_sensitive_files'])) {
            $lines[] = '<FilesMatch "(\.env|\.git|composer\.(json|lock)|package(-lock)?\.json|\.sql|\.log|\.ini)$">';
            $lines[] = '    Require all denied';
            $lines[] = '</FilesMatch>';
        }

        $headerLines = $this->buildHeaderLines($options);

        if (!empty($headerLines)) {
            $lines[] = '<IfModule mod_headers.c>';

            foreach ($headerLines as $headerLine) {
                $lines[] = '    ' . $headerLine;
            }

            $lines[] = '</IfModule>';
        }

        if (!empty($options['custom_rules'])) {
            $lines[] = trim((string) $options['custom_rules']);
        }

        $lines[] = self::MARKER_END;

        return implode("\n", $lines);
    }

    /**
     * Builds the list of `Header always set ...` directives requested by the options,
     * to be wrapped in a single `<IfModule mod_headers.c>` block.
     *
     * @param   array  $options  Generator options.
     *
     * @return  string[]
     *
     * @since   1.0.6
     */
    private function buildHeaderLines(array $options): array
    {
        $lines = [];

        if (!empty($options['header_xcto'])) {
            $lines[] = 'Header always set X-Content-Type-Options "nosniff"';
        }

        $frameOption = (string) ($options['header_frame_options'] ?? 'none');

        if (\in_array($frameOption, ['SAMEORIGIN', 'DENY'], true)) {
            $lines[] = 'Header always set X-Frame-Options "' . $frameOption . '"';
        }

        $referrerPolicy = (string) ($options['header_referrer_policy'] ?? 'none');

        if ($referrerPolicy !== 'none' && $referrerPolicy !== '') {
            $lines[] = 'Header always set Referrer-Policy "' . $referrerPolicy . '"';
        }

        if (!empty($options['header_permissions_policy'])) {
            $lines[] = 'Header always set Permissions-Policy "geolocation=(), microphone=(), camera=(), payment=()"';
        }

        if (!empty($options['header_hsts'])) {
            $lines[] = 'Header always set Strict-Transport-Security "max-age=15768000; includeSubDomains"';
        }

        $csp = trim((string) ($options['csp_policy'] ?? ''));

        if (!empty($options['header_csp']) && $csp !== '') {
            // Collapse to a single line and escape any stray double quotes.
            $csp = str_replace('"', '\"', preg_replace('/\s+/', ' ', $csp));
            $lines[] = 'Header always set Content-Security-Policy "' . $csp . '"';
        }

        return $lines;
    }

    /**
     * Builds the canonical-domain 301 redirect block, or an empty string when disabled.
     * This block must be placed before the Joomla SEF rules to see the original URL.
     *
     * @param   array  $options  Generator options.
     *
     * @return  string
     *
     * @since   1.0.5
     */
    private function buildRedirectBlock(array $options): string
    {
        $mode = $options['force_domain'] ?? 'none';

        if (!\in_array($mode, ['non_www', 'www'], true)) {
            return '';
        }

        $lines   = [self::MARKER_REDIRECT_START];
        $lines[] = '<IfModule mod_rewrite.c>';
        $lines[] = 'RewriteEngine On';

        if ($mode === 'non_www') {
            $lines[] = 'RewriteCond %{HTTP_HOST} ^www\.(.+)$ [NC]';
            $lines[] = 'RewriteRule ^ %{REQUEST_SCHEME}://%1%{REQUEST_URI} [R=301,L]';
        } else {
            $lines[] = 'RewriteCond %{HTTP_HOST} !^www\. [NC]';
            $lines[] = 'RewriteCond %{HTTP_HOST} !^$';
            $lines[] = 'RewriteRule ^ %{REQUEST_SCHEME}://www.%{HTTP_HOST}%{REQUEST_URI} [R=301,L]';
        }

        $lines[] = '</IfModule>';
        $lines[] = self::MARKER_REDIRECT_END;

        return implode("\n", $lines);
    }
}
