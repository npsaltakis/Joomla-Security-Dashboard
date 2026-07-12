<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  Task.Jsecdash
 *
 * @copyright   (C) 2026 Joomla Security Dashboard. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\Task\Jsecdash\Extension;

use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Component\Jsecdash\Administrator\Model\ScannerModel;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status as TaskStatus;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Event\SubscriberInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Task plugin that runs the Joomla Security Dashboard file integrity scan (and,
 * optionally, the malware heuristic scan) on a schedule via com_scheduler,
 * emailing a report when changes or suspicious files are found.
 *
 * @since  1.1.0
 */
final class Jsecdash extends CMSPlugin implements SubscriberInterface
{
    use TaskPluginTrait;

    /**
     * @var array
     *
     * @since 1.1.0
     */
    protected const TASKS_MAP = [
        'jsecdash.scan' => [
            'langConstPrefix' => 'PLG_TASK_JSECDASH_TASK_SCAN',
            'form'            => 'scan',
            'method'          => 'runScan',
        ],
    ];

    /**
     * @var boolean
     * @since 1.1.0
     */
    protected $autoloadLanguage = true;

    /**
     * @inheritDoc
     *
     * @return  string[]
     *
     * @since   1.1.0
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onTaskOptionsList'    => 'advertiseRoutines',
            'onExecuteTask'        => 'standardRoutineHandler',
            'onContentPrepareForm' => 'enhanceTaskItemForm',
        ];
    }

    /**
     * Runs the file integrity scan (creating the baseline on the very first
     * run) and, optionally, the malware heuristic scan, then emails a report
     * when anything is found.
     *
     * @param   ExecuteTaskEvent  $event  The onExecuteTask event.
     *
     * @return  integer  The task exit status.
     *
     * @since   1.1.0
     */
    protected function runScan(ExecuteTaskEvent $event): int
    {
        $params = $event->getArgument('params');

        try {
            $model = new ScannerModel(['ignore_request' => true]);

            $baselineInfo = $model->getBaselineInfo();

            if (empty($baselineInfo['baseline_time'])) {
                $count = $model->baseline();
                $this->logTask(\sprintf('No baseline existed yet; created one from %d files.', $count));

                return TaskStatus::OK;
            }

            $results = $model->scan();

            $malwareFlags = [];

            if ((int) ($params->run_malware_scan ?? 1)) {
                $malwareFlags = $model->scanMalware();
            }

            $hasChanges = !empty($results['added']) || !empty($results['modified']) || !empty($results['deleted']);
            $hasMalware = !empty($malwareFlags);

            $this->logTask(\sprintf(
                'Scan complete: %d added, %d modified, %d deleted, %d flagged by the malware heuristics (%d files tracked).',
                \count($results['added']),
                \count($results['modified']),
                \count($results['deleted']),
                \count($malwareFlags),
                $results['total']
            ));

            if ($hasChanges || $hasMalware || !(int) ($params->notify_only_on_change ?? 1)) {
                $this->sendReport($params, $results, $malwareFlags);
            }

            return TaskStatus::OK;
        } catch (\Throwable $e) {
            $this->logTask('File integrity scan failed: ' . $e->getMessage(), 'error');

            return TaskStatus::KNOCKOUT;
        }
    }

    /**
     * Emails a summary of the scan results to the configured recipients (or
     * the site's default From address when none are configured). Mail
     * failures are logged but never re-thrown, so they cannot fail the task.
     *
     * @param   \stdClass  $params        The task parameters.
     * @param   array      $results       The checksum scan results (added/modified/deleted/total).
     * @param   array      $malwareFlags  [relativePath => [rule_id, ...]] from the malware heuristic scan.
     *
     * @return  void
     *
     * @since   1.1.0
     */
    private function sendReport(\stdClass $params, array $results, array $malwareFlags): void
    {
        try {
            $app       = $this->getApplication();
            $sitename  = (string) $app->get('sitename');
            $recipients = $this->resolveRecipients($params, $app);

            if (empty($recipients)) {
                return;
            }

            $lines = [
                'The Joomla Security Dashboard scheduled scan found the following on ' . $sitename . ':',
                '',
                'Added files:    ' . \count($results['added']),
                'Modified files: ' . \count($results['modified']),
                'Deleted files:  ' . \count($results['deleted']),
                'Malware flags:  ' . \count($malwareFlags),
                '',
            ];

            foreach (['added' => 'Added', 'modified' => 'Modified', 'deleted' => 'Deleted'] as $key => $label) {
                if (!empty($results[$key])) {
                    $lines[] = $label . ':';

                    foreach ($results[$key] as $path) {
                        $lines[] = '  - ' . $path;
                    }

                    $lines[] = '';
                }
            }

            if (!empty($malwareFlags)) {
                $lines[] = 'Files flagged by the malware heuristic scan (review manually, not proof of compromise):';

                foreach ($malwareFlags as $path => $ruleIds) {
                    $lines[] = '  - ' . $path . ' [' . implode(', ', array_map([ScannerModel::class, 'heuristicLabel'], $ruleIds)) . ']';
                }

                $lines[] = '';
            }

            $lines[] = 'Review and quarantine flagged files from Security Dashboard → File Scanner.';

            $mailer = Factory::getMailer();
            $mailer->addRecipient($recipients);
            $mailer->setSubject('[' . $sitename . '] Scheduled security scan report');
            $mailer->setBody(implode("\n", $lines));
            $mailer->Send();
        } catch (\Throwable $e) {
            $this->logTask('Could not send the scan report email: ' . $e->getMessage(), 'warning');
        }
    }

    /**
     * Resolves the configured recipient list, falling back to the site's
     * default From address when none are configured.
     *
     * @param   \stdClass  $params  The task parameters.
     * @param   mixed      $app     The application, used to read the fallback From address.
     *
     * @return  string[]
     *
     * @since   1.1.0
     */
    private function resolveRecipients(\stdClass $params, $app): array
    {
        $raw  = (string) ($params->email_recipients ?? '');
        $list = preg_split('/[\r\n,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $list = array_filter(array_map('trim', $list), static fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false);

        if (!empty($list)) {
            return array_values($list);
        }

        $default = (string) $app->get('mailfrom');

        return filter_var($default, FILTER_VALIDATE_EMAIL) !== false ? [$default] : [];
    }
}
