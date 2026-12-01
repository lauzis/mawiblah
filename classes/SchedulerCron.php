<?php

namespace Mawiblah;

/**
 * WP Cron handler for the Campaign Scheduler.
 *
 * Registers an hourly recurring event (mawiblah_scheduler_check) that iterates
 * all active Scheduler records and fires a background campaign send for any
 * whose next_send time has passed.
 *
 * After firing:
 *   - once    — status is set to 'completed'.
 *   - daily / weekly / monthly — next_send is advanced to the next occurrence.
 *
 * Each occurrence is sent as a run campaign of its own, copied from the
 * schedule's campaign (Scheduler::prepareRunCampaign()), with the schedule's
 * next-send overrides applied. The schedule's campaign is never sent or reset.
 *
 * A schedule can also carry its own do-not-disturb threshold; the resolved value is
 * written to the campaign as CronSend::DND_OVERRIDE_META for the duration of that run.
 *
 * A schedule with test_run on also gets a test run ahead of each occurrence: the
 * campaign sent in test mode to its testers, test_run_days before next_send.
 */
class SchedulerCron
{
    const HOOK = 'mawiblah_scheduler_check';

    /** Maps interval seconds to a WP Cron recurrence name. */
    public static function intervalName(int $seconds): string
    {
        return 'mawiblah_scheduler_' . $seconds;
    }

    /** Registers the cron action, custom intervals, and schedules (or reschedules) the recurring event. */
    public static function init(): void
    {
        // Register all supported custom intervals
        add_filter('cron_schedules', function (array $schedules): array {
            $intervals = [60, 300, 600, 900, 1800, 3600, 7200, 14400, 28800, 43200, 86400];
            foreach ($intervals as $s) {
                $name = self::intervalName($s);
                $schedules[$name] = [
                    'interval' => $s,
                    'display'  => "Mawiblah every {$s}s",
                ];
            }
            return $schedules;
        });

        add_action(self::HOOK, [self::class, 'check']);

        // A run is closed by whoever finishes the campaign, which is the cron
        // batch rather than this class.
        add_action('mawiblah_campaign_finished', [Scheduler::class, 'finishRun']);

        $wantedInterval  = Settings::schedulerInterval();
        $wantedName      = self::intervalName($wantedInterval);
        $existingEvent   = wp_get_scheduled_event(self::HOOK);

        if ($existingEvent) {
            // Reschedule only when the interval has changed
            if ($existingEvent->schedule !== $wantedName) {
                wp_unschedule_event($existingEvent->timestamp, self::HOOK);
                wp_schedule_event(time(), $wantedName, self::HOOK);
                Logs::addLog('scheduler', "Rescheduled cron from {$existingEvent->schedule} to {$wantedName}");
            }
        } else {
            wp_schedule_event(time(), $wantedName, self::HOOK);
        }
    }

    /**
     * Checks all active schedulers and triggers campaign sends for overdue ones.
     * Called by WP Cron on the mawiblah_scheduler_check hook.
     */
    public static function check(): void
    {
        $schedulers = Scheduler::getAll();
        $now        = time();
        $started    = microtime(true);
        $triggered  = 0;

        Logs::addLog('scheduler', 'Scheduled check started', [
            'now'        => gmdate('Y-m-d H:i:s', $now),
            'schedulers' => count($schedulers),
        ]);

        // Not a schedule of its own: any background send, scheduled or started
        // by hand, whose next batch went missing is picked up again here.
        CronSend::resumeStalled();

        foreach ($schedulers as $scheduler) {
            if ($scheduler->status !== 'active') {
                Logs::addLog('scheduler', "Scheduler #{$scheduler->id}: skipped — status is '{$scheduler->status}'");
                continue;
            }

            self::maybeRunTest($scheduler, $now);

            if ($scheduler->next_send <= 0 || $scheduler->next_send > $now) {
                Logs::addLog('scheduler', "Scheduler #{$scheduler->id}: not due yet", [
                    'next_send' => gmdate('Y-m-d H:i:s', $scheduler->next_send),
                    'now'       => gmdate('Y-m-d H:i:s', $now),
                    'diff_min'  => round(($scheduler->next_send - $now) / 60, 1),
                ]);
                continue;
            }

            // Honour end_date for recurring schedules
            if (!empty($scheduler->end_date)) {
                try {
                    $tz      = wp_timezone();
                    $endDate = new \DateTimeImmutable($scheduler->end_date . ' 23:59:59', $tz);
                    if ($now > $endDate->getTimestamp()) {
                        Scheduler::updateMeta($scheduler->id, ['status' => 'completed']);
                        Logs::addLog('scheduler', "Scheduler #{$scheduler->id} expired, marked completed");
                        continue;
                    }
                } catch (\Throwable $e) {
                    // Malformed end_date — skip the check and proceed
                }
            }

            $campaignPostId = $scheduler->campaign_id;
            if (!$campaignPostId) {
                continue;
            }

            $campaign = Campaigns::getCampaignById($campaignPostId);
            if (!$campaign || !$campaign->testApproved) {
                Logs::addLog('scheduler', "Scheduler #{$scheduler->id}: campaign #{$campaignPostId} not approved, skipping");
                if ($campaign) {
                    Scheduler::recordSkippedRun((int) $scheduler->id, $campaignPostId, __('the campaign has not been test-approved', 'mawiblah'));
                }
                Scheduler::discardPreparedRun($scheduler);
                continue;
            }

            // Custom send-condition shortcode: skip the send if the shortcode returns empty output.
            $skipReason = self::sendConditionRefusal($scheduler, $campaign);
            if ($skipReason !== null) {
                Logs::addLog('scheduler', "Scheduler #{$scheduler->id}: send skipped — custom rule returned empty", [
                    'campaignPostId'       => $campaignPostId,
                    'send_condition_shortcode' => $campaign->send_condition_shortcode ?? '',
                ]);
                Scheduler::recordSkippedRun(
                    (int) $scheduler->id,
                    $campaignPostId,
                    $skipReason
                );
                Scheduler::discardPreparedRun($scheduler);
                if ($scheduler->schedule_type !== 'once') {
                    Scheduler::updateMeta($scheduler->id, [
                        'next_send' => Scheduler::computeNextSend(
                            $scheduler->schedule_type,
                            $scheduler->send_time,
                            $scheduler->send_day
                        ),
                    ]);
                }
                continue;
            }

            // If the previous scheduled send is still in progress, skip this occurrence
            // to avoid resetting the campaign mid-send.
            //
            // In progress means started *and not finished*, which is what the
            // status endpoint has always reported. Reading `backgroundStarted`
            // alone made a flag that outlived its send -- and one does, if a
            // batch aborts after the campaign finished -- silently retire the
            // schedule: every occurrence after it was skipped, for ever.
            //
            // The previous send is the last run campaign. The campaign itself is
            // checked too: a send started from it before runs had campaigns of their
            // own, or by hand, goes to the same subscribers.
            $lastRun = $scheduler->last_run_campaign_id ? Campaigns::getCampaignById((int) $scheduler->last_run_campaign_id) : null;
            $stillSending = static fn($c) => $c && !empty($c->backgroundStarted) && empty($c->campaignFinished);

            if ($stillSending($campaign) || $stillSending($lastRun)) {
                Logs::addLog('scheduler', "Scheduler #{$scheduler->id}: previous send still in progress, skipping this occurrence", [
                    'campaignPostId' => $campaignPostId,
                    'lastRun'        => (int) $scheduler->last_run_campaign_id,
                ]);
                Scheduler::recordSkippedRun((int) $scheduler->id, $campaignPostId, __('the previous send was still running', 'mawiblah'));
                Scheduler::discardPreparedRun($scheduler);
                if ($scheduler->schedule_type !== 'once') {
                    Scheduler::updateMeta($scheduler->id, [
                        'next_send' => Scheduler::computeNextSend(
                            $scheduler->schedule_type,
                            $scheduler->send_time,
                            $scheduler->send_day
                        ),
                    ]);
                }
                continue;
            }

            // The occurrence is sent as a campaign of its own, so its counters and
            // clicks are not overwritten by the next one. Nobody has been sent a
            // new campaign, so there is no send state to reset.
            $runId = Scheduler::prepareRunCampaign($scheduler);
            if (!$runId) {
                Logs::addError('scheduler', "Scheduler #{$scheduler->id}: could not create the run campaign", ['campaignPostId' => $campaignPostId]);
                Scheduler::recordSkippedRun((int) $scheduler->id, $campaignPostId, __('the campaign for this send could not be created', 'mawiblah'));
                continue;
            }

            // Hand this run its do-not-disturb threshold. The override belongs to the
            // schedule, not to the campaign, so it is written per run and dropped again
            // when the send finishes -- a schedule whose override was switched off falls
            // straight back to the global setting on its next occurrence.
            if ($scheduler->override_dnd) {
                $dndThreshold = (int) $scheduler->dnd_threshold;
                $dndSource    = 'schedule';
                update_post_meta($runId, CronSend::DND_OVERRIDE_META, $dndThreshold);
            } else {
                $dndThreshold = (int) Settings::dontDisturbThreshold();
                $dndSource    = 'global';
                CronSend::clearDoNotDisturbOverride($runId);
            }

            Scheduler::startRun((int) $scheduler->id, $runId);

            // Trigger a background (cron-driven) send
            Campaigns::backgroundSendStart($runId);
            CronSend::schedule($runId);

            Scheduler::runSent($scheduler, $runId);

            $triggered++;

            Logs::addLog('scheduler', "Scheduled campaign started: " . get_the_title($runId), [
                'schedulerId'    => $scheduler->id,
                'campaignPostId' => $campaignPostId,
                'runCampaignId'  => $runId,
                'campaign'       => $campaign->post_title,
                'scheduleType'   => $scheduler->schedule_type,
                'dndThreshold'   => $dndThreshold,
                'dndSource'      => $dndSource,
            ]);

            if ($scheduler->schedule_type === 'once') {
                Scheduler::updateMeta($scheduler->id, [
                    'status'    => 'completed',
                    'last_sent' => $now,
                ]);
            } else {
                $nextSend = Scheduler::computeNextSend(
                    $scheduler->schedule_type,
                    $scheduler->send_time,
                    $scheduler->send_day
                );
                Scheduler::updateMeta($scheduler->id, [
                    'next_send' => $nextSend,
                    'last_sent' => $now,
                ]);
            }
        }

        // Logged even when nothing was due: without it, a check that died
        // halfway through looks exactly like one that found no work.
        Logs::addLog('scheduler', 'Scheduled check finished', [
            'schedulers' => count($schedulers),
            'triggered'  => $triggered,
            'elapsedMs'  => (int) round((microtime(true) - $started) * 1000),
        ]);
    }

    /**
     * Asks the campaign's send condition whether this occurrence may send.
     *
     * @param object $scheduler Scheduler with meta attached.
     * @param object $campaign  Campaign with meta attached.
     * @return string|null Why it may not, or null when it may (or there is no condition).
     */
    private static function sendConditionRefusal(object $scheduler, object $campaign): ?string
    {
        $campaignPostId = (int) $campaign->id;
        $conditionValue = $campaign->send_condition_shortcode ?? '';

        if (empty($conditionValue)) {
            return null;
        }

        // The field holds a name, but a campaign saved before it was
        // validated can hold a whole `[name campaign_id="5"]`. Wrapped
        // again, the stray bracket and attribute text survived the
        // shortcode's own empty answer, so the condition never said no.
        $conditionShortcode = Campaigns::sendConditionShortcodeName($conditionValue);

        if ($conditionShortcode === null || !shortcode_exists($conditionShortcode)) {
            // An unknown shortcode is printed back as its own text, which
            // is not empty -- it would send every time. A condition that
            // cannot be asked has not said yes.
            Logs::addLog('scheduler', "Scheduler #{$scheduler->id}: send condition [{$conditionValue}] is not a registered shortcode", [
                'campaignPostId'           => $campaignPostId,
                'send_condition_shortcode' => $conditionValue,
                'decision'                 => 'skip',
            ]);

            return sprintf(
                /* translators: %s: the Send Condition Shortcode field value */
                __('the send condition [%s] is not a registered shortcode', 'mawiblah'),
                $conditionValue
            );
        }

        // The campaign's language goes along, so a rule can count only what its
        // readers can read; a rule that has no use for it ignores the attribute.
        $language = Campaigns::language($campaignPostId);
        $langAttr = $language !== '' ? " lang='{$language}'" : '';
        $output   = trim(do_shortcode("[{$conditionShortcode} campaign_id='{$campaignPostId}'{$langAttr}]"));

        // What the rule answered, whichever way it went. Only its
        // refusals were logged, so a schedule with a condition that
        // said yes looked exactly like one with no condition at all --
        // and a condition that never runs looks the same again.
        Logs::addLog('scheduler', "Scheduler #{$scheduler->id}: send condition [{$conditionShortcode}] returned " . ($output === '' ? 'nothing' : '"' . mb_substr($output, 0, 80) . '"'), [
            'campaignPostId'           => $campaignPostId,
            'send_condition_shortcode' => $conditionShortcode,
            'lang'                     => $language,
            'output'                   => mb_substr($output, 0, 200),
            'decision'                 => $output === '' ? 'skip' : 'send',
        ]);

        if ($output !== '') {
            return null;
        }

        return sprintf(
            /* translators: %s: shortcode name */
            __('the send condition [%s] returned nothing', 'mawiblah'),
            $conditionShortcode
        );
    }

    /**
     * Sends the test run for a schedule's next occurrence, if one is due.
     *
     * Due from test_run_days before next_send until next_send itself -- past that
     * the real send is what happens -- and once per occurrence, which test_run_for
     * remembers. It is marked before anything is sent, so a check running alongside
     * this one does not send the testers a second copy. An occurrence the send
     * condition would refuse right now is recorded as a test run that did not send,
     * with the reason: that is the answer the real send would get if it were due.
     *
     * @param object $scheduler Scheduler with meta attached.
     * @param int    $now       Unix timestamp of this check.
     * @return void
     */
    private static function maybeRunTest(object $scheduler, int $now): void
    {
        $dueAt   = Scheduler::testRunDueAt($scheduler);
        $testFor = (int) $scheduler->next_send;

        if (!$dueAt || $now < $dueAt || $now >= $testFor || (int) $scheduler->test_run_for === $testFor) {
            return;
        }

        // An occurrence after the end date will not be sent; neither is its test.
        if (!empty($scheduler->end_date)) {
            try {
                $endDate = new \DateTimeImmutable($scheduler->end_date . ' 23:59:59', wp_timezone());
                if ($testFor > $endDate->getTimestamp()) {
                    return;
                }
            } catch (\Throwable $e) {
                // Malformed end_date -- the send ignores it too.
            }
        }

        $campaignPostId = (int) $scheduler->campaign_id;
        $campaign       = $campaignPostId ? Campaigns::getCampaignById($campaignPostId) : null;

        if (!$campaign) {
            return;
        }

        Scheduler::updateMeta($scheduler->id, ['test_run_for' => $testFor]);

        $started = time();
        $reason  = self::sendConditionRefusal($scheduler, $campaign);
        $testedId = $campaignPostId;

        if ($reason !== null) {
            $result = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'reason' => $reason];
        } else {
            // The testers see the occurrence's own campaign, overrides and all --
            // the letter that will go out, not the one it was copied from.
            $runId = Scheduler::prepareRunCampaign($scheduler);
            if ($runId) {
                $testedId = $runId;
                $result   = CronSend::sendTestRun($runId);
            } else {
                $result = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'reason' => __('the campaign for this send could not be created', 'mawiblah')];
            }
        }

        Scheduler::recordTestRun((int) $scheduler->id, $testedId, $testFor, $started, $result, $result['reason']);

        Logs::addLog('scheduler', "Scheduler #{$scheduler->id}: test run for {$campaign->post_title}", [
            'schedulerId'    => $scheduler->id,
            'campaignPostId' => $campaignPostId,
            'runCampaignId'  => $testedId,
            'testFor'        => gmdate('Y-m-d H:i:s', $testFor),
            'sent'           => $result['sent'],
            'failed'         => $result['failed'],
            'skipped'        => $result['skipped'],
            'reason'         => $result['reason'],
        ]);
    }
}
