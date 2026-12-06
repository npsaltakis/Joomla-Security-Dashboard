<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_jsecdash
 *
 * @copyright   (C) 2026 Joomla Security Dashboard. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Jsecdash\Administrator\Model;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * File integrity scanner model for com_jsecdash.
 *
 * Tracks PHP/JS files under the site's extension folders (components, modules,
 * plugins, templates, language, includes), the site and administrator root
 * folders (non-recursively) and a fixed set of critical root files such as
 * .htaccess and configuration.php, so that unexpected additions, modifications
 * or deletions can be detected between a saved baseline and the current state.
 * The core libraries folder (with its vendor packages), the media folder and
 * cache/tmp/logs folders are excluded to keep scans fast; libraries bundled
 * inside extensions are still scanned.
 *
 * @since  1.0.0
 */
class ScannerModel extends BaseDatabaseModel
{
    private const META_KEY = '::meta::baseline_time';

    private const SCAN_ROOTS = [
        'components',
        'modules',
        'plugins',
        'templates',
        'language',
        'administrator/components',
        'administrator/modules',
        'administrator/templates',
        'administrator/language',
        'includes',
        'administrator/includes',
    ];

    /**
     * Folders whose own files (but not subfolders) are tracked: the site and
     * administrator roots, where entry points live and web shells are often dropped.
     */
    private const ROOT_LEVEL_DIRS = ['', 'administrator'];

    /**
     * Critical files tracked regardless of the configured scan extensions,
     * since attackers commonly tamper with them (rewrite rules, entry points).
     */
    private const CRITICAL_FILES = [
        '.htaccess',
        'web.config',
        'index.php',
        'configuration.php',
        'administrator/.htaccess',
        'administrator/index.php',
    ];

    private const SCAN_EXTENSIONS = ['php', 'js'];

    private const EXCLUDED_DIRS = ['cache', 'tmp', 'logs', '.git', 'node_modules'];

    /**
     * Default path prefixes skipped by the malware heuristic scan (see
     * {@see getMalwareScanExclusions()}). JED Checker's JAMSS rules file is a
     * known, common false positive: it stores web-shell/malware signature
     * strings as literal source code for its own scanning purposes.
     */
    private const MALWARE_SCAN_EXCLUSIONS = ['administrator/components/com_jedchecker/'];

    /**
     * Files larger than this are skipped by the malware heuristic scan; a
     * legitimate PHP/JS source file is essentially never this large, while
     * skipping large minified/vendor files keeps the scan fast and avoids
     * noisy false positives in bundled/minified code.
     */
    private const MAX_HEURISTIC_SCAN_BYTES = 2 * 1024 * 1024;

    /**
     * Heuristic malware/web-shell signatures, each [id, human-readable label, regex].
     * These are pattern-based indicators, not proof of compromise: a match means
     * "this file deserves a closer look", not "this file is malicious". They are
     * run in addition to (not instead of) the checksum-based integrity scan, so
     * that a malicious file already present at baseline time can still be found.
     */
    private const HEURISTIC_RULES = [
        [
            'JS-MW-1',
            'Code-execution sink fed directly by a decoding/obfuscation function',
            '/\b(?:eval|assert|create_function|call_user_func(?:_array)?)\s*\(\s*(?:base64_decode|gzinflate|gzuncompress|gzdecode|str_rot13|convert_uudecode)\s*\(/i',
        ],
        [
            'JS-MW-2',
            'create_function() usage (deprecated, commonly abused for dynamic code execution)',
            '/\bcreate_function\s*\(/i',
        ],
        [
            'JS-MW-3',
            'preg_replace() using the removed/deprecated "/e" (eval) modifier',
            '/preg_replace\s*\(\s*[\'"][^\'"]*\/[a-zA-Z]*e[a-zA-Z]*[\'"]/i',
        ],
        [
            'JS-MW-4',
            'Shell/process execution function called directly with request input',
            '/\b(?:system|exec|shell_exec|passthru|popen|proc_open|pcntl_exec)\s*\(\s*\$_(?:GET|POST|REQUEST|COOKIE|SERVER)/i',
        ],
        [
            'JS-MW-5',
            'File write function fed directly from request input (possible file-drop web shell)',
            '/\b(?:file_put_contents|fwrite|fputs)\s*\([^,]+,\s*\$_(?:GET|POST|REQUEST)/i',
        ],
        [
            'JS-MW-6',
            'Dynamic function call built directly from request input (variable function/variable-variable)',
            '/\$(?:\{\$_(?:GET|POST|REQUEST|COOKIE)\[[^\]]+\]\}|_(?:GET|POST|REQUEST|COOKIE)\[[^\]]+\])\s*\(/i',
        ],
        [
            'JS-MW-7',
            'Long chr()-concatenation chain, a common technique to obfuscate a function or string name',
            '/(?:chr\(\d{1,3}\)\s*\.\s*){6,}chr\(\d{1,3}\)/i',
        ],
        [
            'JS-MW-8',
            'Known web shell signature string',
            '/\b(?:c99shell|r57shell|WSO\s*shell|b374k|FilesMan|Indoxploit|Alfa\s*Shell|China\s*Chopper|Weevely|P0wny|Cknife)\b/i',
        ],
        [
            'JS-MW-9',
            'Large hex-escaped byte string, a common technique to obfuscate payload code',
            '/(?:\\\\x[0-9a-fA-F]{2}){40,}/',
        ],
    ];

    /**
     * @return  array
     *
     * @since   1.0.0
     */
    public function getBaselineInfo(): array
    {
        $db = $this->getDatabase();

        $metaKey = self::META_KEY;

        $metaQuery = $db->getQuery(true)
            ->select($db->quoteName('hash'))
            ->from($db->quoteName('#__jsecdash_filehashes'))
            ->where($db->quoteName('filepath') . ' = :meta')
            ->bind(':meta', $metaKey);
        $baselineTime = $db->setQuery($metaQuery)->loadResult();

        $countQuery = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__jsecdash_filehashes'))
            ->where($db->quoteName('filepath') . ' != :meta2')
            ->bind(':meta2', $metaKey);
        $fileCount = (int) $db->setQuery($countQuery)->loadResult();

        return [
            'baseline_time' => $baselineTime ?: null,
            'file_count'    => $fileCount,
        ];
    }

    /**
     * Recomputes hashes for all tracked files and stores them as the new baseline.
     *
     * @return  integer  Number of files hashed.
     *
     * @since   1.0.0
     */
    public function baseline(): int
    {
        if (\function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $files = $this->collectFiles();
        $db    = $this->getDatabase();

        $db->setQuery($db->getQuery(true)->delete($db->quoteName('#__jsecdash_filehashes')))->execute();

        $now = Factory::getDate();

        foreach (array_chunk($files, 200, true) as $chunk) {
            $query = $db->getQuery(true)->insert($db->quoteName('#__jsecdash_filehashes'))
                ->columns([
                    $db->quoteName('filepath'),
                    $db->quoteName('hash'),
                    $db->quoteName('filesize'),
                    $db->quoteName('modified'),
                ]);

            foreach ($chunk as $relativePath => $info) {
                $query->values(
                    implode(
                        ',',
                        [
                            $db->quote($relativePath),
                            $db->quote($info['hash']),
                            (int) $info['size'],
                            $db->quote($info['modified']),
                        ]
                    )
                );
            }

            $db->setQuery($query)->execute();
        }

        $metaQuery = $db->getQuery(true)->insert($db->quoteName('#__jsecdash_filehashes'))
            ->columns([
                $db->quoteName('filepath'),
                $db->quoteName('hash'),
                $db->quoteName('filesize'),
                $db->quoteName('modified'),
            ])
            ->values(
                implode(
                    ',',
                    [
                        $db->quote(self::META_KEY),
                        $db->quote($now->toSql()),
                        0,
                        $db->quote($now->toSql()),
                    ]
                )
            );
        $db->setQuery($metaQuery)->execute();

        return \count($files);
    }

    /**
     * Compares the current state of tracked files against the saved baseline.
     *
     * @return  array  ['added' => [...], 'modified' => [...], 'deleted' => [...]]
     *
     * @since   1.0.0
     */
    public function scan(): array
    {
        if (\function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $current = $this->collectFiles();

        $db      = $this->getDatabase();
        $metaKey = self::META_KEY;
        $query   = $db->getQuery(true)
            ->select([$db->quoteName('filepath'), $db->quoteName('hash')])
            ->from($db->quoteName('#__jsecdash_filehashes'))
            ->where($db->quoteName('filepath') . ' != :meta')
            ->bind(':meta', $metaKey);
        $rows = $db->setQuery($query)->loadObjectList();

        $baseline = [];

        foreach ($rows as $row) {
            $baseline[$row->filepath] = $row->hash;
        }

        $added    = [];
        $modified = [];
        $deleted  = [];

        foreach ($current as $path => $info) {
            if (!isset($baseline[$path])) {
                $added[] = $path;
            } elseif ($baseline[$path] !== $info['hash']) {
                $modified[] = $path;
            }
        }

        $currentPaths = array_keys($current);

        foreach (array_keys($baseline) as $path) {
            if (!\in_array($path, $currentPaths, true)) {
                $deleted[] = $path;
            }
        }

        sort($added);
        sort($modified);
        sort($deleted);

        return [
            'added'    => $added,
            'modified' => $modified,
            'deleted'  => $deleted,
            'total'    => \count($current),
        ];
    }

    /**
     * Walks the configured scan roots and returns a [relativePath => ['hash' => ..., 'size' => ..., 'modified' => ...]] map.
     *
     * @return  array
     *
     * @since   1.0.0
     */
    private function collectFiles(): array
    {
        $files = [];

        foreach (self::SCAN_ROOTS as $root) {
            $absoluteRoot = JPATH_ROOT . '/' . $root;

            if (!is_dir($absoluteRoot)) {
                continue;
            }

            $excludedDirs = $this->getExcludedDirs();
            $extensions   = $this->getScanExtensions();

            $filter = new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($absoluteRoot, \FilesystemIterator::SKIP_DOTS),
                function (\SplFileInfo $current) use ($excludedDirs) {
                    if ($current->isDir()) {
                        return !\in_array($current->getFilename(), $excludedDirs, true);
                    }

                    return true;
                }
            );

            $iterator = new \RecursiveIteratorIterator($filter, \RecursiveIteratorIterator::SELF_FIRST);

            /** @var \SplFileInfo $fileInfo */
            foreach ($iterator as $fileInfo) {
                if ($fileInfo->isDir()) {
                    continue;
                }

                $extension = strtolower($fileInfo->getExtension());

                if (!\in_array($extension, $extensions, true)) {
                    continue;
                }

                $realPath = $fileInfo->getPathname();
                $relative = ltrim(str_replace('\\', '/', str_replace(JPATH_ROOT, '', $realPath)), '/');

                $hash = hash_file('sha256', $realPath);

                if ($hash === false) {
                    continue;
                }

                $files[$relative] = [
                    'hash'     => $hash,
                    'size'     => $fileInfo->getSize(),
                    'modified' => Factory::getDate('@' . $fileInfo->getMTime())->toSql(),
                ];
            }
        }

        foreach ($this->enumerateRootLevel($this->getScanExtensions()) as $relative) {
            $info = $this->hashOne($relative);

            if ($info !== null) {
                $files[$relative] = $info;
            }
        }

        return $files;
    }

    /**
     * Lists the files directly inside {@see ROOT_LEVEL_DIRS} that match the scan
     * extensions, plus every existing {@see CRITICAL_FILES} entry.
     *
     * @param   string[]  $extensions  Lower-case file extensions to include.
     *
     * @return  string[]  Paths relative to the site root.
     *
     * @since   1.1.3
     */
    private function enumerateRootLevel(array $extensions): array
    {
        $files = [];

        foreach (self::ROOT_LEVEL_DIRS as $dir) {
            $absoluteDir = rtrim(JPATH_ROOT . '/' . $dir, '/');

            if (!is_dir($absoluteDir)) {
                continue;
            }

            /** @var \SplFileInfo $fileInfo */
            foreach (new \FilesystemIterator($absoluteDir, \FilesystemIterator::SKIP_DOTS) as $fileInfo) {
                if (!$fileInfo->isFile() || !\in_array(strtolower($fileInfo->getExtension()), $extensions, true)) {
                    continue;
                }

                $files[] = ltrim($dir . '/' . $fileInfo->getFilename(), '/');
            }
        }

        foreach (self::CRITICAL_FILES as $relative) {
            if (is_file(JPATH_ROOT . '/' . $relative)) {
                $files[] = $relative;
            }
        }

        return array_values(array_unique($files));
    }

    /**
     * Re-hashes a single file into the existing baseline, so that a change the
     * dashboard itself made (e.g. writing .htaccess) is not later reported as
     * tampering. Does nothing when no baseline exists yet.
     *
     * @param   string  $relative  Path relative to the site root.
     *
     * @return  void
     *
     * @since   1.1.3
     */
    public function refreshBaselineEntry(string $relative): void
    {
        if (empty($this->getBaselineInfo()['baseline_time'])) {
            return;
        }

        $db = $this->getDatabase();

        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName('#__jsecdash_filehashes'))
                ->where($db->quoteName('filepath') . ' = :path')
                ->bind(':path', $relative)
        )->execute();

        $info = $this->hashOne($relative);

        if ($info === null) {
            return;
        }

        $query = $db->getQuery(true)->insert($db->quoteName('#__jsecdash_filehashes'))
            ->columns([
                $db->quoteName('filepath'),
                $db->quoteName('hash'),
                $db->quoteName('filesize'),
                $db->quoteName('modified'),
            ])
            ->values(implode(',', [$db->quote($relative), $db->quote($info['hash']), (int) $info['size'], $db->quote($info['modified'])]));
        $db->setQuery($query)->execute();
    }

    /**
     * Runs the malware/web-shell heuristic scan synchronously over every
     * currently tracked file (regardless of baseline status), so that files
     * which were already present -- and already malicious -- at baseline time
     * are still found. Intended for CLI/scheduled use where there is no
     * request timeout to work around; the admin UI instead drives this via
     * the chunked {@see startJob()}/{@see stepJob()} job with mode 'malware'.
     *
     * @return  array  [relativePath => [rule_id, ...]] for every flagged file.
     *
     * @since   1.1.0
     */
    public function scanMalware(): array
    {
        if (\function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $flags = [];

        foreach ($this->enumerate() as $relative) {
            $hit = $this->heuristicScanFile($relative);

            if ($hit !== null) {
                $flags[$relative] = $hit;
            }
        }

        return $flags;
    }

    /**
     * Runs the heuristic malware signatures against a single tracked file's
     * content. Oversized or unreadable files are silently skipped.
     *
     * @param   string  $relative  Path relative to the site root.
     *
     * @return  string[]|null  Matched rule ids, or null when clean/skipped.
     *
     * @since   1.1.0
     */
    private function heuristicScanFile(string $relative): ?array
    {
        // Skip the dashboard's own component: it stores the signature strings/regexes
        // themselves as literal source code, which would otherwise always self-match.
        if (str_starts_with($relative, 'administrator/components/com_jsecdash/')) {
            return null;
        }

        // Other security/anti-malware tools (e.g. JED Checker's JAMSS rules) have the
        // same problem: their own rule files store malware signature strings as literal
        // source code. Skip configured/known exclusions rather than flagging them.
        foreach ($this->getMalwareScanExclusions() as $exclusion) {
            if ($exclusion !== '' && str_starts_with($relative, $exclusion)) {
                return null;
            }
        }

        $abs = JPATH_ROOT . '/' . $relative;

        if (!is_file($abs) || (@filesize($abs) ?: 0) > self::MAX_HEURISTIC_SCAN_BYTES) {
            return null;
        }

        $content = @file_get_contents($abs);

        if ($content === false || $content === '') {
            return null;
        }

        $hits = [];

        foreach (self::HEURISTIC_RULES as [$id, $label, $pattern]) {
            if (@preg_match($pattern, $content)) {
                $hits[] = $id;
            }
        }

        return $hits ?: null;
    }

    /**
     * Returns the human-readable label for a heuristic rule id.
     *
     * @param   string  $ruleId  The rule id (e.g. 'JS-MW-1').
     *
     * @return  string
     *
     * @since   1.1.0
     */
    public static function heuristicLabel(string $ruleId): string
    {
        foreach (self::HEURISTIC_RULES as [$id, $label, $pattern]) {
            if ($id === $ruleId) {
                return $label;
            }
        }

        return $ruleId;
    }

    /**
     * Returns the absolute path of the quarantine folder.
     *
     * @return  string
     *
     * @since   1.0.0
     */
    private function getQuarantineDir(): string
    {
        return JPATH_ROOT . '/administrator/components/com_jsecdash/quarantine';
    }

    /**
     * Ensures the quarantine folder exists and is protected from web access.
     *
     * @return  void
     *
     * @since   1.0.0
     */
    private function ensureQuarantineDir(): void
    {
        $dir = $this->getQuarantineDir();

        if (!is_dir($dir)) {
            Folder::create($dir);
        }

        if (!is_file($dir . '/.htaccess')) {
            File::write($dir . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
        }

        if (!is_file($dir . '/index.html')) {
            File::write($dir . '/index.html', '<!DOCTYPE html><title></title>');
        }
    }

    /**
     * Moves a suspicious file into the quarantine folder. The original path is
     * encoded into the quarantined file name so it can be restored later.
     *
     * @param   string  $relativePath  Path of the file relative to the site root.
     *
     * @return  boolean
     *
     * @since   1.0.0
     */
    public function quarantineFile(string $relativePath): bool
    {
        $relativePath = str_replace('\\', '/', trim($relativePath));
        $relativePath = ltrim($relativePath, '/');

        if ($relativePath === '') {
            return false;
        }

        $source = realpath(JPATH_ROOT . '/' . $relativePath);
        $root   = realpath(JPATH_ROOT);

        // The file must exist and live inside the site root.
        if ($source === false || $root === false || !is_file($source) || strpos($source, $root) !== 0) {
            return false;
        }

        // Never quarantine the dashboard's own files.
        if (strpos(str_replace('\\', '/', $source), 'administrator/components/com_jsecdash') !== false) {
            return false;
        }

        $this->ensureQuarantineDir();

        $token = Factory::getDate()->format('Ymd-His')
            . '__' . rtrim(strtr(base64_encode($relativePath), '+/', '-_'), '=')
            . '.quarantine';

        $dest = $this->getQuarantineDir() . '/' . $token;

        try {
            File::move($source, $dest);
        } catch (\Throwable $e) {
            return false;
        }

        return true;
    }

    /**
     * Returns the list of quarantined files together with their original paths.
     *
     * @return  array
     *
     * @since   1.0.0
     */
    public function getQuarantinedFiles(): array
    {
        $dir = $this->getQuarantineDir();

        if (!is_dir($dir)) {
            return [];
        }

        $items = [];

        foreach (Folder::files($dir, '\.quarantine$', false, true) as $full) {
            $name     = basename($full);
            $encoded  = substr($name, strpos($name, '__') + 2, -\strlen('.quarantine'));
            $original = base64_decode(strtr($encoded, '-_', '+/')) ?: $name;

            $items[] = [
                'file'     => $name,
                'original' => $original,
                'size'     => @filesize($full) ?: 0,
                'time'     => Factory::getDate('@' . (@filemtime($full) ?: time()))->toSql(),
            ];
        }

        return $items;
    }

    /**
     * Restores a quarantined file back to its original location.
     *
     * @param   string  $name  The quarantined file name.
     *
     * @return  boolean
     *
     * @since   1.0.0
     */
    public function restoreQuarantined(string $name): bool
    {
        $name = basename($name);

        if (!preg_match('/\.quarantine$/', $name)) {
            return false;
        }

        $source = $this->getQuarantineDir() . '/' . $name;

        if (!is_file($source)) {
            return false;
        }

        $encoded  = substr($name, strpos($name, '__') + 2, -\strlen('.quarantine'));
        $original = base64_decode(strtr($encoded, '-_', '+/'));

        if (!$original) {
            return false;
        }

        $original = ltrim(str_replace('\\', '/', $original), '/');
        $dest     = JPATH_ROOT . '/' . $original;
        $root     = realpath(JPATH_ROOT);
        $destDir  = realpath(\dirname($dest));

        if ($root === false || $destDir === false || strpos($destDir, $root) !== 0) {
            return false;
        }

        try {
            File::move($source, $dest);
        } catch (\Throwable $e) {
            return false;
        }

        return true;
    }

    /**
     * Permanently deletes a quarantined file.
     *
     * @param   string  $name  The quarantined file name.
     *
     * @return  boolean
     *
     * @since   1.0.0
     */
    public function deleteQuarantined(string $name): bool
    {
        $name = basename($name);

        if (!preg_match('/\.quarantine$/', $name)) {
            return false;
        }

        $source = $this->getQuarantineDir() . '/' . $name;

        if (!is_file($source)) {
            return false;
        }

        try {
            File::delete($source);
        } catch (\Throwable $e) {
            return false;
        }

        return true;
    }

    /**
     * Walks the configured scan roots and returns just the relative paths of the
     * files that should be tracked (no hashing). Used to build a work list for
     * the chunked/AJAX baseline and scan jobs so progress can be reported.
     *
     * @return  string[]
     *
     * @since   1.0.0
     */
    private function enumerate(): array
    {
        $files        = [];
        $excludedDirs = $this->getExcludedDirs();
        $extensions   = $this->getScanExtensions();

        foreach (self::SCAN_ROOTS as $root) {
            $absoluteRoot = JPATH_ROOT . '/' . $root;

            if (!is_dir($absoluteRoot)) {
                continue;
            }

            $filter = new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($absoluteRoot, \FilesystemIterator::SKIP_DOTS),
                function (\SplFileInfo $current) use ($excludedDirs) {
                    if ($current->isDir()) {
                        return !\in_array($current->getFilename(), $excludedDirs, true);
                    }

                    return true;
                }
            );

            $iterator = new \RecursiveIteratorIterator($filter, \RecursiveIteratorIterator::SELF_FIRST);

            /** @var \SplFileInfo $fileInfo */
            foreach ($iterator as $fileInfo) {
                if ($fileInfo->isDir()) {
                    continue;
                }

                if (!\in_array(strtolower($fileInfo->getExtension()), $extensions, true)) {
                    continue;
                }

                $files[] = ltrim(str_replace('\\', '/', str_replace(JPATH_ROOT, '', $fileInfo->getPathname())), '/');
            }
        }

        $files = array_values(array_unique(array_merge($files, $this->enumerateRootLevel($extensions))));

        sort($files);

        return $files;
    }

    /**
     * Hashes a single tracked file.
     *
     * @param   string  $relative  Path relative to the site root.
     *
     * @return  array|null  ['hash', 'size', 'modified'] or null when unreadable.
     *
     * @since   1.0.0
     */
    private function hashOne(string $relative): ?array
    {
        $abs = JPATH_ROOT . '/' . $relative;

        if (!is_file($abs)) {
            return null;
        }

        $hash = @hash_file('sha256', $abs);

        if ($hash === false) {
            return null;
        }

        return [
            'hash'     => $hash,
            'size'     => (int) (@filesize($abs) ?: 0),
            'modified' => Factory::getDate('@' . (@filemtime($abs) ?: time()))->toSql(),
        ];
    }

    /**
     * @return  string
     *
     * @since   1.0.0
     */
    private function getTmpDir(): string
    {
        return JPATH_ROOT . '/administrator/components/com_jsecdash/tmp';
    }

    /**
     * Ensures the job-state folder exists and is protected from web access.
     *
     * @return  void
     *
     * @since   1.0.0
     */
    private function ensureTmpDir(): void
    {
        $dir = $this->getTmpDir();

        if (!is_dir($dir)) {
            Folder::create($dir);
        }

        if (!is_file($dir . '/.htaccess')) {
            File::write($dir . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
        }

        if (!is_file($dir . '/index.html')) {
            File::write($dir . '/index.html', '<!DOCTYPE html><title></title>');
        }
    }

    /**
     * Resolves and validates the path of a job-state file from its token.
     *
     * @param   string  $token  The job token.
     *
     * @return  string|false
     *
     * @since   1.0.0
     */
    private function statePath(string $token)
    {
        if (!preg_match('/^[a-f0-9]{16}$/', $token)) {
            return false;
        }

        return $this->getTmpDir() . '/scan-' . $token . '.json';
    }

    /**
     * Starts a chunked baseline or scan job: enumerates the files to process,
     * persists the work list to a token-keyed state file and returns the token
     * and total file count so the front-end can drive a progress bar.
     *
     * @param   string  $mode  Either 'baseline' or 'scan'.
     *
     * @return  array  ['token' => string, 'total' => int]
     *
     * @since   1.0.0
     */
    public function startJob(string $mode): array
    {
        if (\function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $this->ensureTmpDir();

        $files = $this->enumerate();
        $token = bin2hex(random_bytes(8));

        $state = [
            'mode'     => $mode,
            'offset'   => 0,
            'total'    => \count($files),
            'files'    => $files,
            'added'    => [],
            'modified' => [],
            'deleted'  => [],
            'flags'    => [],
        ];

        $db = $this->getDatabase();

        if ($mode === 'baseline') {
            $db->setQuery($db->getQuery(true)->delete($db->quoteName('#__jsecdash_filehashes')))->execute();
        } elseif ($mode === 'scan') {
            $meta  = self::META_KEY;
            $query = $db->getQuery(true)
                ->select([$db->quoteName('filepath'), $db->quoteName('hash')])
                ->from($db->quoteName('#__jsecdash_filehashes'))
                ->where($db->quoteName('filepath') . ' != :meta')
                ->bind(':meta', $meta);

            $baseline = [];

            foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
                $baseline[$row->filepath] = $row->hash;
            }

            $state['baseline'] = $baseline;

            $currentSet = array_flip($files);

            foreach (array_keys($baseline) as $path) {
                if (!isset($currentSet[$path])) {
                    $state['deleted'][] = $path;
                }
            }
        }

        File::write($this->statePath($token), json_encode($state));

        return ['token' => $token, 'total' => $state['total']];
    }

    /**
     * Processes the next batch of files for a running job.
     *
     * @param   string   $token  The job token returned by startJob().
     * @param   integer  $batch  Number of files to process this call.
     *
     * @return  array  Progress payload (processed/total/done/current) or ['error' => ...].
     *
     * @since   1.0.0
     */
    public function stepJob(string $token, int $batch = 200): array
    {
        if (\function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $path = $this->statePath($token);

        if ($path === false || !is_file($path)) {
            return ['error' => 'Invalid or expired job token.'];
        }

        $state = json_decode((string) file_get_contents($path), true);

        if (!\is_array($state)) {
            return ['error' => 'Corrupt job state.'];
        }

        $offset = (int) $state['offset'];
        $total  = (int) $state['total'];
        $slice  = \array_slice($state['files'], $offset, $batch);

        $db      = $this->getDatabase();
        $rows    = [];
        $current = '';

        foreach ($slice as $relative) {
            $current = $relative;

            if ($state['mode'] === 'malware') {
                $hit = $this->heuristicScanFile($relative);

                if ($hit !== null) {
                    $state['flags'][$relative] = $hit;
                }

                continue;
            }

            $info = $this->hashOne($relative);

            if ($state['mode'] === 'baseline') {
                if ($info !== null) {
                    $rows[] = [$relative, $info['hash'], $info['size'], $info['modified']];
                }

                continue;
            }

            if ($info === null) {
                continue;
            }

            if (!isset($state['baseline'][$relative])) {
                $state['added'][] = $relative;
            } elseif ($state['baseline'][$relative] !== $info['hash']) {
                $state['modified'][] = $relative;
            }
        }

        if ($state['mode'] === 'baseline' && !empty($rows)) {
            $query = $db->getQuery(true)->insert($db->quoteName('#__jsecdash_filehashes'))
                ->columns([
                    $db->quoteName('filepath'),
                    $db->quoteName('hash'),
                    $db->quoteName('filesize'),
                    $db->quoteName('modified'),
                ]);

            foreach ($rows as $r) {
                $query->values(implode(',', [$db->quote($r[0]), $db->quote($r[1]), (int) $r[2], $db->quote($r[3])]));
            }

            $db->setQuery($query)->execute();
        }

        $offset         += \count($slice);
        $state['offset'] = $offset;
        $done            = $offset >= $total;

        if ($done) {
            if ($state['mode'] === 'baseline') {
                $now  = Factory::getDate();
                $meta = $db->getQuery(true)->insert($db->quoteName('#__jsecdash_filehashes'))
                    ->columns([
                        $db->quoteName('filepath'),
                        $db->quoteName('hash'),
                        $db->quoteName('filesize'),
                        $db->quoteName('modified'),
                    ])
                    ->values(implode(',', [$db->quote(self::META_KEY), $db->quote($now->toSql()), 0, $db->quote($now->toSql())]));
                $db->setQuery($meta)->execute();
            } elseif ($state['mode'] === 'malware') {
                ksort($state['flags']);

                Factory::getApplication()->setUserState(
                    'com_jsecdash.scanner.malware_results',
                    [
                        'flags' => $state['flags'],
                        'total' => $total,
                    ]
                );
            } else {
                sort($state['added']);
                sort($state['modified']);
                sort($state['deleted']);

                Factory::getApplication()->setUserState(
                    'com_jsecdash.scanner.results',
                    [
                        'added'    => $state['added'],
                        'modified' => $state['modified'],
                        'deleted'  => $state['deleted'],
                        'total'    => $total,
                    ]
                );
            }

            @unlink($path);
        } else {
            File::write($path, json_encode($state));
        }

        return [
            'processed' => min($offset, $total),
            'total'     => $total,
            'done'      => $done,
            'current'   => $current,
        ];
    }

    /**
     * Returns the list of file extensions to scan, read from the component
     * options with a sensible fallback to the built-in defaults.
     *
     * @return  string[]
     *
     * @since   1.0.0
     */
    private function getScanExtensions(): array
    {
        $configured = (string) ComponentHelper::getParams('com_jsecdash')->get('scan_extensions', '');
        $list       = array_filter(array_map('trim', explode(',', strtolower($configured))));

        return $list ?: self::SCAN_EXTENSIONS;
    }

    /**
     * Returns the list of directory names to skip while scanning, read from the
     * component options with a sensible fallback to the built-in defaults.
     *
     * @return  string[]
     *
     * @since   1.0.0
     */
    private function getExcludedDirs(): array
    {
        $configured = (string) ComponentHelper::getParams('com_jsecdash')->get('excluded_dirs', '');
        $list       = array_filter(array_map('trim', explode(',', $configured)));

        return $list ?: self::EXCLUDED_DIRS;
    }

    /**
     * Returns the list of path prefixes to skip during the malware heuristic
     * scan only (checksum tracking is unaffected), read from the component
     * options with a sensible fallback to the built-in default. Other
     * security/anti-malware tools commonly ship rule files that store malware
     * signature strings as literal source code (e.g. JED Checker's JAMSS
     * rules), which would otherwise always self-match.
     *
     * @return  string[]
     *
     * @since   1.1.1
     */
    private function getMalwareScanExclusions(): array
    {
        $configured = (string) ComponentHelper::getParams('com_jsecdash')->get('malware_scan_exclusions', '');
        $list       = array_filter(array_map('trim', preg_split('/[\r\n]+/', $configured, -1, PREG_SPLIT_NO_EMPTY) ?: []));

        return $list ?: self::MALWARE_SCAN_EXCLUSIONS;
    }
}
