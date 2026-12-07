<?php

namespace Mawiblah;

/**
 * Campaign Scheduler — stores and manages scheduled sends.
 *
 * Each scheduler record references one campaign and defines when (and how often)
 * it should be sent via WP Cron (see SchedulerCron). Schedule types:
 *   once    — fires once at a specific date + time, then marks itself completed.
 *   weekly  — fires every week on a given day of the week.
 *   monthly — fires every month on a given day of the month.
 *
 * Recurring schedules run forever unless an end_date is set.
 *
 * A schedule may also override the global do-not-disturb threshold (override_dnd +
 * dnd_threshold): SchedulerCron hands the resolved value to the send it starts, so one
 * schedule can contact subscribers more (or less) often than the site-wide setting allows.
 *
 * A schedule may run a test (test_run + test_run_days): that many days before each
 * occurrence SchedulerCron sends the campaign to its testers in test mode, so the letter
 * can be looked at while there is still time to fix it. test_run_for remembers which
 * occurrence was last tested, so each one is tested once.
 *
 * Each occurrence is sent as a campaign of its own -- a run campaign, copied from the
 * schedule's campaign when the occurrence (or its test run) comes due -- so every send
 * keeps its own counters, clicks and stats instead of overwriting the last one's. The
 * copy carries Campaigns::RUN_SCHEDULER_META, RUN_SOURCE_META and RUN_FOR_META; the
 * schedule remembers the copy prepared for next_send in run_campaign_id and the last
 * one sent in last_run_campaign_id.
 *
 * A schedule may replace the subject, the content title and the content of its next
 * send (next_subject, next_content_title, next_content). They are written onto the run
 * campaign, so the source campaign is never changed, and cleared once a send has gone
 * out: the occurrence after it is the campaign's own text again.
 */
class Scheduler
{
    const POST_TYPE = 'mawiblah_scheduler';

    /** Registers the scheduler CPT and hooks. Called from mawiblah_init(). */
    public static function init(): void
    {
        register_post_type(self::POST_TYPE, [
            'public'   => false,
            'show_ui'  => false,
            'supports' => ['title'],
            'label'    => 'Mawiblah Scheduler',
        ]);
    }

    /** Returns all scheduler records with meta attached. */
    public static function getAll(): array
    {
        $posts = get_posts([
            'post_type'      => self::POST_TYPE,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ]);

        return array_map([self::class, 'appendMeta'], $posts);
    }

    /**
     * Returns a single scheduler by ID, or null if not found.
     *
     * @param int $id Scheduler post ID.
     */
    public static function getById(int $id): ?object
    {
        $post = get_post($id);
        if (!$post || $post->post_type !== self::POST_TYPE) {
            return null;
        }
        return self::appendMeta($post);
    }

    private static function appendMeta(object $post): object
    {
        $post->id            = $post->ID;
        $post->campaign_id   = (int) get_post_meta($post->ID, 'campaign_id', true);
        $post->status        = get_post_meta($post->ID, 'status', true) ?: 'active';
        $post->schedule_type = get_post_meta($post->ID, 'schedule_type', true) ?: 'once';
        $post->send_time     = get_post_meta($post->ID, 'send_time', true) ?: '09:00';
        $post->send_day      = (int) (get_post_meta($post->ID, 'send_day', true) ?: 1);
        $post->send_date     = get_post_meta($post->ID, 'send_date', true) ?: '';
        $post->next_send     = (int) get_post_meta($post->ID, 'next_send', true);
        $post->end_date      = get_post_meta($post->ID, 'end_date', true) ?: '';
        $post->last_sent     = (int) get_post_meta($post->ID, 'last_sent', true);
        $post->override_dnd  = (bool) get_post_meta($post->ID, 'override_dnd', true);
        $post->dnd_threshold = (int) get_post_meta($post->ID, 'dnd_threshold', true);
        // On unless switched off -- a schedule saved before the setting existed included.
        $post->test_run      = !metadata_exists('post', $post->ID, 'test_run') || (bool) get_post_meta($post->ID, 'test_run', true);
        $post->test_run_days = max(1, (int) get_post_meta($post->ID, 'test_run_days', true) ?: self::TEST_RUN_DAYS_DEFAULT);
        $post->test_run_for  = (int) get_post_meta($post->ID, 'test_run_for', true);
        $post->next_subject       = (string) get_post_meta($post->ID, 'next_subject', true);
        $post->next_content_title = (string) get_post_meta($post->ID, 'next_content_title', true);
        $post->next_content       = (string) get_post_meta($post->ID, 'next_content', true);
        $post->run_campaign_id      = (int) get_post_meta($post->ID, 'run_campaign_id', true);
        $post->last_run_campaign_id = (int) get_post_meta($post->ID, 'last_run_campaign_id', true);
        return $post;
    }

    /**
     * Sets what the schedule's next send says instead of its campaign; an empty value
     * leaves the campaign's own.
     *
     * The form shows the campaign's text in these fields to edit from, so pass the
     * campaign: a value that is still the campaign's own is not stored as an override,
     * and a later edit to the campaign reaches the send.
     *
     * @param int         $id           Scheduler post ID.
     * @param string      $subject      E-mail subject.
     * @param string      $contentTitle Content title ([mawiblah_title]).
     * @param string      $content      Content ([mawiblah_content]).
     * @param object|null $campaign     The schedule's campaign, whose text counts as no override.
     */
    public static function setNextOverrides(int $id, string $subject, string $contentTitle, string $content, ?object $campaign = null): void
    {
        $subject      = sanitize_text_field($subject);
        $contentTitle = sanitize_text_field($contentTitle);
        $content      = wp_kses_post(self::normaliseText($content));

        if ($campaign) {
            if ($subject === sanitize_text_field((string) $campaign->subject)) {
                $subject = '';
            }
            if ($contentTitle === sanitize_text_field((string) $campaign->contentTitle)) {
                $contentTitle = '';
            }
            if ($content === wp_kses_post(self::normaliseText((string) $campaign->post_content))) {
                $content = '';
            }
        }

        update_post_meta($id, 'next_subject',       $subject);
        update_post_meta($id, 'next_content_title', $contentTitle);
        update_post_meta($id, 'next_content',       $content);
    }

    /** Trims and gives text \n line ends: a textarea posts \r\n, the campaign may hold \n. */
    private static function normaliseText(string $text): string
    {
        return trim(str_replace("\r\n", "\n", $text));
    }

    /** True when the schedule's next send replaces anything of its campaign's. */
    public static function hasNextOverrides(object $scheduler): bool
    {
        return trim($scheduler->next_subject ?? '') !== ''
            || trim($scheduler->next_content_title ?? '') !== ''
            || trim($scheduler->next_content ?? '') !== '';
    }

    /**
     * The campaign the schedule's next occurrence is sent as, created or brought up to date.
     *
     * A copy of the schedule's campaign, made for next_send: its title says which send it
     * is, and the schedule's overrides replace the subject, content title and content. It is
     * made by the test run when there is one and sent by the occurrence itself, and synced
     * from the source each time until it starts sending, so a change made to the campaign or
     * the overrides after the test run still reaches the real send.
     *
     * @param object $scheduler Scheduler with meta attached.
     * @return int Run campaign post ID, or 0 when the schedule's campaign is gone.
     */
    public static function prepareRunCampaign(object $scheduler): int
    {
        $source = Campaigns::getCampaignById((int) $scheduler->campaign_id);
        if (!$source) {
            return 0;
        }

        $runId = (int) $scheduler->run_campaign_id;

        // A copy left over from another occurrence -- the schedule's time was changed
        // after its test run -- is not this one's; unsent, it is just in the way.
        if ($runId && (int) get_post_meta($runId, Campaigns::RUN_FOR_META, true) !== (int) $scheduler->next_send) {
            self::discardPreparedRun($scheduler);
            $runId = 0;
        }

        // One that has started sending is history, never rewritten.
        if ($runId && (!get_post_status($runId) || get_post_meta($runId, 'campaignStarted', true))) {
            $runId = 0;
        }

        $title = sprintf(
            '%s — %s',
            $source->post_title,
            wp_date('Y-m-d H:i', (int) $scheduler->next_send, wp_timezone())
        );
        $subject      = trim($scheduler->next_subject ?? '') !== '' ? $scheduler->next_subject : (string) $source->subject;
        $contentTitle = trim($scheduler->next_content_title ?? '') !== '' ? $scheduler->next_content_title : (string) $source->contentTitle;
        $content      = trim($scheduler->next_content ?? '') !== '' ? $scheduler->next_content : (string) $source->post_content;
        $audiences    = array_map('intval', (array) $source->audiences);

        if ($runId) {
            Campaigns::updateCampaign($runId, $title, $subject, $contentTitle, $content, $audiences, (string) $source->template);
        } else {
            $runId = Campaigns::addCampaign($title, $subject, $contentTitle, $content, $audiences, (string) $source->template);
            if (!$runId || is_wp_error($runId)) {
                return 0;
            }
        }

        update_post_meta($runId, Campaigns::RUN_SCHEDULER_META, (int) $scheduler->id);
        update_post_meta($runId, Campaigns::RUN_SOURCE_META, (int) $source->id);
        update_post_meta($runId, Campaigns::RUN_FOR_META, (int) $scheduler->next_send);
        // The source passed its test; the copy is the same letter.
        update_post_meta($runId, 'testApproved', $source->testApproved);
        update_post_meta($scheduler->id, 'run_campaign_id', $runId);
        $scheduler->run_campaign_id = $runId;

        return $runId;
    }

    /**
     * Sends the schedule's next letter to one address, as a test.
     *
     * The next letter is the next occurrence's run campaign, the copy its scheduled
     * test run and its real send use, with this schedule's next-send changes, so
     * what arrives is what will go out. It is made now if the test run has not made
     * it yet. A schedule with no send ahead (paused, completed, or one whose time
     * has passed) has no next letter: the campaign itself is sent as it stands.
     *
     * @param object $scheduler Scheduler with meta attached.
     * @param string $email     Where the test copy goes.
     * @return array{sent:bool, reason:string, campaign_id:int, next_send:int} next_send is 0 when the campaign itself was sent.
     */
    public static function sendTestEmail(object $scheduler, string $email): array
    {
        $nextSend   = (int) $scheduler->next_send;
        $campaignId = (int) $scheduler->campaign_id;

        if ($scheduler->status === 'active' && $nextSend > time()) {
            $runId = self::prepareRunCampaign($scheduler);
            if (!$runId) {
                return ['sent' => false, 'reason' => __('the campaign for this send could not be created', 'mawiblah'), 'campaign_id' => $campaignId, 'next_send' => $nextSend];
            }
            $campaignId = $runId;
        } else {
            $nextSend = 0;
        }

        return CronSend::sendTestEmail($campaignId, $email) + ['campaign_id' => $campaignId, 'next_send' => $nextSend];
    }

    /**
     * Deletes the run campaign prepared for the next occurrence, if it never started sending.
     *
     * For an occurrence that does not send (refused, or the previous one still running): its
     * test run's copy would otherwise sit in the campaign list as a send that never happened.
     *
     * @param object $scheduler Scheduler with meta attached.
     */
    public static function discardPreparedRun(object $scheduler): void
    {
        $runId = (int) $scheduler->run_campaign_id;

        if ($runId && get_post_status($runId) && !get_post_meta($runId, 'campaignStarted', true)
            && (int) get_post_meta($runId, Campaigns::RUN_SCHEDULER_META, true) === (int) $scheduler->id) {
            Campaigns::deleteCampaign($runId);
        }

        delete_post_meta($scheduler->id, 'run_campaign_id');
        $scheduler->run_campaign_id = 0;
    }

    /**
     * Records that the run campaign has started sending: it becomes the last run, and the
     * overrides, which were for this send only, are cleared.
     *
     * @param object $scheduler Scheduler with meta attached.
     * @param int    $runId     Run campaign post ID.
     */
    public static function runSent(object $scheduler, int $runId): void
    {
        update_post_meta($scheduler->id, 'last_run_campaign_id', $runId);
        delete_post_meta($scheduler->id, 'run_campaign_id');
        self::setNextOverrides((int) $scheduler->id, '', '', '');
    }

    /** Days before an occurrence its test run is sent, unless the schedule says otherwise. */
    const TEST_RUN_DAYS_DEFAULT = 1;

    /** Most days ahead a test run may be set. */
    const TEST_RUN_DAYS_MAX = 30;

    /**
     * When the test run for the schedule's next occurrence is due, or 0 for none.
     *
     * Counted in calendar days in the site timezone, so a test for a 09:00 send is
     * sent at 09:00 across a daylight-saving change too.
     *
     * @param object $scheduler Scheduler with meta attached.
     * @return int Unix timestamp.
     */
    public static function testRunDueAt(object $scheduler): int
    {
        if (empty($scheduler->test_run) || (int) $scheduler->next_send <= 0) {
            return 0;
        }

        $days = max(1, (int) $scheduler->test_run_days);

        return (new \DateTimeImmutable('@' . (int) $scheduler->next_send))
            ->setTimezone(wp_timezone())
            ->modify("-{$days} days")
            ->getTimestamp();
    }

    /**
     * Creates a new scheduler record.
     *
     * @param string $name         Display name.
     * @param int    $campaignId   Campaign post ID.
     * @param string $scheduleType one of: once, daily, weekly, monthly.
     * @param string $sendTime     Time of day in H:i format (site timezone).
     * @param int    $sendDay      Day-of-week (0=Sun…6=Sat) for weekly; day-of-month (1-31) for monthly.
     * @param string $sendDate     YYYY-MM-DD for once-type schedules.
     * @param string $endDate      Optional YYYY-MM-DD cutoff for recurring schedules; empty = forever.
     * @param bool   $overrideDnd  True to ignore the global do-not-disturb threshold for this schedule.
     * @param int    $dndThreshold Threshold in seconds used when $overrideDnd is true (0 = no do-not-disturb check).
     * @param bool   $testRun      True to send a test run to the campaign's testers before each occurrence.
     * @param int    $testRunDays  How many days before each occurrence the test run is sent.
     * @return int|null New post ID or null on failure.
     */
    public static function add(string $name, int $campaignId, string $scheduleType, string $sendTime, int $sendDay, string $sendDate = '', string $endDate = '', bool $overrideDnd = false, int $dndThreshold = 0, bool $testRun = true, int $testRunDays = self::TEST_RUN_DAYS_DEFAULT): ?int
    {
        $id = wp_insert_post([
            'post_type'   => self::POST_TYPE,
            'post_title'  => sanitize_text_field($name),
            'post_status' => 'publish',
        ]);

        if (is_wp_error($id) || !$id) {
            return null;
        }

        $nextSend = self::computeNextSend($scheduleType, $sendTime, $sendDay, $sendDate);

        update_post_meta($id, 'campaign_id',   $campaignId);
        update_post_meta($id, 'status',        'active');
        update_post_meta($id, 'schedule_type', $scheduleType);
        update_post_meta($id, 'send_time',     sanitize_text_field($sendTime));
        update_post_meta($id, 'send_day',      $sendDay);
        update_post_meta($id, 'send_date',     sanitize_text_field($sendDate));
        update_post_meta($id, 'next_send',     $nextSend);
        update_post_meta($id, 'end_date',      sanitize_text_field($endDate));
        update_post_meta($id, 'override_dnd',  $overrideDnd ? 1 : 0);
        update_post_meta($id, 'dnd_threshold', $overrideDnd ? absint($dndThreshold) : 0);
        update_post_meta($id, 'test_run',      $testRun ? 1 : 0);
        update_post_meta($id, 'test_run_days', self::clampTestRunDays($testRunDays));

        return $id;
    }

    /** Keeps a test-run lead time between one day and TEST_RUN_DAYS_MAX. */
    public static function clampTestRunDays(int $days): int
    {
        return max(1, min(self::TEST_RUN_DAYS_MAX, $days));
    }

    /**
     * Updates all editable fields on an existing scheduler and recomputes next_send.
     *
     * @param int    $id           Scheduler post ID.
     * @param string $name         Display name.
     * @param int    $campaignId   Campaign post ID.
     * @param string $scheduleType one of: once, daily, weekly, monthly.
     * @param string $sendTime     Time of day in H:i (site timezone).
     * @param int    $sendDay      Day-of-week or day-of-month.
     * @param string $sendDate     YYYY-MM-DD for once-type schedules.
     * @param string $endDate      Optional cutoff date.
     * @param bool   $overrideDnd  True to ignore the global do-not-disturb threshold for this schedule.
     * @param int    $dndThreshold Threshold in seconds used when $overrideDnd is true (0 = no do-not-disturb check).
     * @param bool   $testRun      True to send a test run to the campaign's testers before each occurrence.
     * @param int    $testRunDays  How many days before each occurrence the test run is sent.
     */
    public static function update(int $id, string $name, int $campaignId, string $scheduleType, string $sendTime, int $sendDay, string $sendDate = '', string $endDate = '', bool $overrideDnd = false, int $dndThreshold = 0, bool $testRun = true, int $testRunDays = self::TEST_RUN_DAYS_DEFAULT): void
    {
        wp_update_post(['ID' => $id, 'post_title' => sanitize_text_field($name)]);

        $nextSend = self::computeNextSend($scheduleType, $sendTime, $sendDay, $sendDate);

        update_post_meta($id, 'campaign_id',   $campaignId);
        update_post_meta($id, 'schedule_type', $scheduleType);
        update_post_meta($id, 'send_time',     sanitize_text_field($sendTime));
        update_post_meta($id, 'send_day',      $sendDay);
        update_post_meta($id, 'send_date',     sanitize_text_field($sendDate));
        update_post_meta($id, 'next_send',     $nextSend);
        update_post_meta($id, 'end_date',      sanitize_text_field($endDate));
        update_post_meta($id, 'override_dnd',  $overrideDnd ? 1 : 0);
        update_post_meta($id, 'dnd_threshold', $overrideDnd ? absint($dndThreshold) : 0);
        update_post_meta($id, 'test_run',      $testRun ? 1 : 0);
        update_post_meta($id, 'test_run_days', self::clampTestRunDays($testRunDays));
    }

    /**
     * Sets arbitrary meta keys on a scheduler record (used by SchedulerCron to update status/next_send).
     *
     * @param int   $id   Scheduler post ID.
     * @param array $data Key-value pairs to write as post meta.
     */
    public static function updateMeta(int $id, array $data): void
    {
        foreach ($data as $key => $value) {
            update_post_meta($id, $key, $value);
        }
    }

    /**
     * Permanently deletes a scheduler record.
     *
     * @param int $id Scheduler post ID.
     */
    public static function delete(int $id): void
    {
        wp_delete_post($id, true);
    }

    /** How many past runs, test runs included, a schedule remembers. */
    const HISTORY_LIMIT = 50;

    /**
     * The schedule's past runs, newest first.
     *
     * Each entry: started, finished, campaign_id, campaign, sent, failed,
     * skipped, unsubed, and for an occurrence that never sent, skipped_reason.
     * A test run also carries test (true) and test_for, the occurrence it tested.
     *
     * @param int $schedulerId Scheduler post ID.
     * @return array<int, array<string, mixed>>
     */
    public static function getRuns(int $schedulerId): array
    {
        $runs = get_post_meta($schedulerId, 'run_history', true);

        return is_array($runs) ? $runs : [];
    }

    /**
     * Records that a schedule has just started a send.
     *
     * The campaign's own counters are overwritten by every later send, so what
     * a run did has to be kept here or it is lost the next time the schedule
     * fires.
     *
     * @param int $schedulerId    Scheduler post ID.
     * @param int $campaignPostId Campaign being sent.
     * @return void
     */
    public static function startRun(int $schedulerId, int $campaignPostId): void
    {
        $runs = self::getRuns($schedulerId);

        array_unshift($runs, [
            'started'     => time(),
            'finished'    => 0,
            'campaign_id' => $campaignPostId,
            'campaign'    => get_the_title($campaignPostId),
            'sent'        => 0,
            'failed'      => 0,
            'skipped'     => 0,
            'unsubed'     => 0,
        ]);

        update_post_meta($schedulerId, 'run_history', array_slice($runs, 0, self::HISTORY_LIMIT));
    }

    /**
     * Records an occurrence that came due and did not send, and why.
     *
     * "Nothing arrived on the 21st" is a question the history should answer as
     * readily as "what did the 22nd send".
     *
     * @param int    $schedulerId    Scheduler post ID.
     * @param int    $campaignPostId Campaign it would have sent.
     * @param string $reason         Why it did not.
     * @return void
     */
    public static function recordSkippedRun(int $schedulerId, int $campaignPostId, string $reason): void
    {
        $runs = self::getRuns($schedulerId);

        array_unshift($runs, [
            'started'        => time(),
            'finished'       => time(),
            'campaign_id'    => $campaignPostId,
            'campaign'       => get_the_title($campaignPostId),
            'sent'           => 0,
            'failed'         => 0,
            'skipped'        => 0,
            'unsubed'        => 0,
            'skipped_reason' => $reason,
        ]);

        update_post_meta($schedulerId, 'run_history', array_slice($runs, 0, self::HISTORY_LIMIT));
    }

    /**
     * Records a test run: the campaign sent to its testers ahead of an occurrence.
     *
     * A test run is sent there and then, so it goes in closed. Pass a reason when
     * it sent nothing.
     *
     * @param int    $schedulerId    Scheduler post ID.
     * @param int    $campaignPostId Campaign that was tested.
     * @param int    $testFor        The occurrence (next_send) it was a test for.
     * @param int    $started        When the test run began.
     * @param array  $counts         sent, failed and skipped.
     * @param string $reason         Why it sent nothing, or empty.
     * @return void
     */
    public static function recordTestRun(int $schedulerId, int $campaignPostId, int $testFor, int $started, array $counts, string $reason = ''): void
    {
        $runs = self::getRuns($schedulerId);

        $run = [
            'started'     => $started,
            'finished'    => time(),
            'campaign_id' => $campaignPostId,
            'campaign'    => get_the_title($campaignPostId),
            'sent'        => (int) ($counts['sent'] ?? 0),
            'failed'      => (int) ($counts['failed'] ?? 0),
            'skipped'     => (int) ($counts['skipped'] ?? 0),
            'unsubed'     => 0,
            'test'        => true,
            'test_for'    => $testFor,
        ];

        if ($reason !== '') {
            $run['skipped_reason'] = $reason;
        }

        array_unshift($runs, $run);

        update_post_meta($schedulerId, 'run_history', array_slice($runs, 0, self::HISTORY_LIMIT));
    }

    /**
     * Closes the open run for whichever schedule sent this campaign.
     *
     * Called when the campaign finishes, from any path -- a schedule, a manual
     * background send, the browser. Only a run this schedule opened and has not
     * closed is touched, so a hand-started send does not rewrite the history of
     * a scheduled one.
     *
     * The open run is not always the newest entry: a test run for the next
     * occurrence can be recorded while this one is still sending.
     *
     * @param int $campaignPostId Campaign that finished.
     * @return void
     */
    public static function finishRun(int $campaignPostId): void
    {
        $campaign = Campaigns::getCampaignById($campaignPostId);

        // A run campaign names its schedule. Otherwise the campaign is a schedule's own:
        // a run started before runs had campaigns of their own, or a hand-started send,
        // which finds no open run and changes nothing.
        $runOf = (int) get_post_meta($campaignPostId, Campaigns::RUN_SCHEDULER_META, true);

        foreach (self::getAll() as $scheduler) {
            if ($runOf ? (int) $scheduler->id !== $runOf : (int) $scheduler->campaign_id !== $campaignPostId) {
                continue;
            }

            $runs = self::getRuns($scheduler->id);
            $open = null;

            foreach ($runs as $i => $run) {
                if (empty($run['test'])) {
                    $open = empty($run['finished']) ? $i : null;
                    break;
                }
            }

            if ($open === null) {
                continue;
            }

            $runs[$open]['finished'] = time();
            $runs[$open]['sent']     = (int) ($campaign->emailsSend ?? 0);
            $runs[$open]['failed']   = (int) ($campaign->emailsFailed ?? 0);
            $runs[$open]['skipped']  = (int) ($campaign->emailsSkipped ?? 0);
            $runs[$open]['unsubed']  = (int) ($campaign->emailsUnsubed ?? 0);

            update_post_meta($scheduler->id, 'run_history', $runs);
        }
    }

    /**
     * Computes the Unix timestamp for the next scheduled send based on schedule settings.
     *
     * All times are interpreted in the WordPress site timezone (wp_timezone()).
     *
     * @param string $scheduleType once | daily | weekly | monthly.
     * @param string $sendTime     H:i format.
     * @param int    $sendDay      Day-of-week (0-6) for weekly; day-of-month (1-31) for monthly.
     * @param string $sendDate     YYYY-MM-DD, required for once-type.
     * @return int Unix timestamp.
     */
    public static function computeNextSend(string $scheduleType, string $sendTime, int $sendDay, string $sendDate = ''): int
    {
        $tz     = wp_timezone();
        $now    = new \DateTimeImmutable('now', $tz);
        $parts  = explode(':', $sendTime);
        $hour   = isset($parts[0]) ? (int) $parts[0] : 9;
        $minute = isset($parts[1]) ? (int) $parts[1] : 0;

        switch ($scheduleType) {
            case 'once':
                if (!$sendDate) {
                    return $now->getTimestamp() + 86400;
                }
                try {
                    $dt = (new \DateTimeImmutable($sendDate, $tz))->setTime($hour, $minute, 0);
                } catch (\Throwable $e) {
                    return $now->getTimestamp() + 86400;
                }
                return $dt->getTimestamp();

            case 'daily':
                // Today at the chosen time if that has not passed, tomorrow if
                // it has. `send_day` means nothing here.
                $dt = $now->setTime($hour, $minute, 0);

                if ($dt->getTimestamp() <= $now->getTimestamp()) {
                    $dt = $dt->modify('+1 day');
                }

                return $dt->getTimestamp();

            case 'weekly':
                // send_day uses PHP date('w'): 0=Sunday … 6=Saturday
                $dt         = $now->setTime($hour, $minute, 0);
                $currentDay = (int) $now->format('w');
                $daysAhead  = ($sendDay - $currentDay + 7) % 7;
                if ($daysAhead === 0 && $dt->getTimestamp() <= $now->getTimestamp()) {
                    $daysAhead = 7;
                }
                return $dt->modify("+{$daysAhead} days")->getTimestamp();

            case 'monthly':
                // send_day: 1-31; clamped to last day of month if the month is shorter
                $year   = (int) $now->format('Y');
                $month  = (int) $now->format('n');
                $maxDay = (int) $now->format('t');
                $day    = min($sendDay, $maxDay);

                try {
                    $dt = $now->setDate($year, $month, $day)->setTime($hour, $minute, 0);
                } catch (\Throwable $e) {
                    return $now->getTimestamp() + 86400 * 30;
                }

                if ($dt->getTimestamp() <= $now->getTimestamp()) {
                    $dt     = $dt->modify('+1 month');
                    $maxDay = (int) $dt->format('t');
                    $day    = min($sendDay, $maxDay);
                    $dt     = $dt->setDate((int) $dt->format('Y'), (int) $dt->format('n'), $day)->setTime($hour, $minute, 0);
                }
                return $dt->getTimestamp();
        }

        return $now->getTimestamp() + 86400;
    }

    /**
     * Clears a campaign's send state so SchedulerCron can trigger a fresh background send.
     *
     * No longer called by SchedulerCron, which sends each occurrence as a run campaign of
     * its own (prepareRunCampaign()) and so has no send state to clear.
     *
     * Removes campaignStarted, campaignFinished, and backgroundStarted timestamps, then
     * deletes the sent_{id} meta from every subscriber across the campaign's audiences.
     * This allows CronSend::processBatch() to treat all subscribers as unsent.
     *
     * For daily/weekly/monthly (recurring) schedules where the campaign's rerender_on_recurring flag
     * is enabled, the email_template_copied meta is also deleted so CronSend re-fetches and
     * re-renders the template fresh (picking up updated shortcode output, WP queries, etc.).
     *
     * @param int    $campaignPostId Campaign post ID.
     * @param string $scheduleType   Scheduler type: 'once', 'daily', 'weekly' or 'monthly'.
     */
    public static function resetCampaignForResend(int $campaignPostId, string $scheduleType = 'once'): void
    {
        delete_post_meta($campaignPostId, 'campaignStarted');
        delete_post_meta($campaignPostId, 'campaignFinished');
        delete_post_meta($campaignPostId, 'backgroundStarted');

        $campaign = Campaigns::getCampaignById($campaignPostId);
        if (!$campaign) {
            return;
        }

        if (in_array($scheduleType, ['daily', 'weekly', 'monthly'], true) && !empty($campaign->rerender_on_recurring)) {
            delete_post_meta($campaignPostId, 'email_template_copied');
        }

        foreach ((array) $campaign->audiences as $audienceId) {
            $subscribers = Subscribers::getSubscribersByAudience((int) $audienceId);
            foreach ($subscribers as $subscriber) {
                delete_post_meta($subscriber->id, 'sent_' . $campaignPostId);
            }
        }
    }
}
