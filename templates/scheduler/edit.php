<?php

use Mawiblah\Campaigns;
use Mawiblah\Helpers;
use Mawiblah\Scheduler;
use Mawiblah\Settings;

defined('ABSPATH') || exit;

$isEdit = isset($scheduler) && $scheduler->id;
$globalDndThreshold = max(0, (int) Settings::dontDisturbThreshold());
// Its text shows as the placeholder of the next-send fields: what an empty field sends.
$scheduledCampaign = $isEdit ? Campaigns::getCampaignById((int) $scheduler->campaign_id) : null;
?>
<div class="wrap mawiblah">

    <h1 class="wp-heading-inline">
        <?php echo $isEdit ? esc_html__('Edit Schedule', 'mawiblah') : esc_html__('Create Schedule', 'mawiblah'); ?>
    </h1>
    <hr class="wp-header-end">

    <a href="<?php echo esc_url(admin_url('admin.php?page=mawiblah-scheduler')); ?>" class="btn btn-secondary" style="margin-bottom:16px;display:inline-block;">
        &larr; <?php esc_html_e('Back to Schedules', 'mawiblah'); ?>
    </a>

    <form method="POST" action="<?php echo esc_url(Helpers::generatePluginUrl(['action' => 'save-scheduler'])); ?>">
        <?php wp_nonce_field('save-scheduler'); ?>
        <?php if ($isEdit): ?>
            <input type="hidden" name="schedulerId" value="<?php echo (int) $scheduler->id; ?>">
        <?php endif; ?>

        <table class="form-table">
            <tbody>

                <tr>
                    <th scope="row">
                        <label for="scheduler-name"><?php esc_html_e('Name', 'mawiblah'); ?></label>
                    </th>
                    <td>
                        <input type="text" id="scheduler-name" name="name" class="regular-text"
                               value="<?php echo $isEdit ? esc_attr($scheduler->post_title) : ''; ?>"
                               required>
                        <p class="description"><?php esc_html_e('A descriptive name for this schedule (e.g. "Monthly Newsletter").', 'mawiblah'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="scheduler-campaign"><?php esc_html_e('Campaign', 'mawiblah'); ?></label>
                    </th>
                    <td>
                        <?php
                        $campaigns = Campaigns::getCampaigns();
                        // A schedule's own sends are campaigns too; scheduling one of
                        // those would copy a copy.
                        $approvedCampaigns = array_filter($campaigns, fn($c) => !empty($c->testApproved) && empty($c->scheduler_id));
                        ?>
                        <select id="scheduler-campaign" name="campaign_id" required>
                            <option value=""><?php esc_html_e('— Select a campaign —', 'mawiblah'); ?></option>
                            <?php foreach ($approvedCampaigns as $c): ?>
                                <option value="<?php echo (int) $c->id; ?>"
                                    <?php selected($isEdit && $scheduler->campaign_id === $c->id); ?>>
                                    <?php echo esc_html($c->post_title); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (empty($approvedCampaigns)): ?>
                            <p class="description" style="color:#d63638;">
                                <?php esc_html_e('No approved campaigns found. A campaign must pass the test phase before it can be scheduled.', 'mawiblah'); ?>
                            </p>
                        <?php else: ?>
                            <p class="description"><?php esc_html_e('Only test-approved campaigns are listed.', 'mawiblah'); ?></p>
                        <?php endif; ?>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="scheduler-type"><?php esc_html_e('Schedule Type', 'mawiblah'); ?></label>
                    </th>
                    <td>
                        <select id="scheduler-type" name="schedule_type">
                            <option value="once"    <?php selected($isEdit && $scheduler->schedule_type === 'once');    ?>>
                                <?php esc_html_e('Once (send on a specific date)', 'mawiblah'); ?>
                            </option>
                            <option value="daily"   <?php selected($isEdit && $scheduler->schedule_type === 'daily');   ?>>
                                <?php esc_html_e('Daily (every day at the same time)', 'mawiblah'); ?>
                            </option>
                            <option value="weekly"  <?php selected($isEdit && $scheduler->schedule_type === 'weekly');  ?>>
                                <?php esc_html_e('Weekly (same day each week)', 'mawiblah'); ?>
                            </option>
                            <option value="monthly" <?php selected($isEdit && $scheduler->schedule_type === 'monthly'); ?>>
                                <?php esc_html_e('Monthly (same day each month)', 'mawiblah'); ?>
                            </option>
                        </select>
                    </td>
                </tr>

                <tr id="row-send-date">
                    <th scope="row">
                        <label for="scheduler-send-date"><?php esc_html_e('Send Date', 'mawiblah'); ?> (<?php echo esc_html(current_datetime()->format('Y-m-d')); ?>)</label>
                    </th>
                    <td>
                        <input type="date" id="scheduler-send-date" name="send_date"
                               value="<?php echo $isEdit ? esc_attr($scheduler->send_date) : ''; ?>"
                               min="<?php echo esc_attr(current_datetime()->format('Y-m-d')); ?>">
                        <p class="description"><?php esc_html_e('Date on which to send (for "Once" type only).', 'mawiblah'); ?></p>
                    </td>
                </tr>

                <tr id="row-send-day-weekly">
                    <th scope="row">
                        <label for="scheduler-day-week"><?php esc_html_e('Day of Week', 'mawiblah'); ?></label>
                    </th>
                    <td>
                        <select id="scheduler-day-week" name="send_day_weekly">
                            <?php
                            $weekDays = [
                                0 => __('Sunday', 'mawiblah'),
                                1 => __('Monday', 'mawiblah'),
                                2 => __('Tuesday', 'mawiblah'),
                                3 => __('Wednesday', 'mawiblah'),
                                4 => __('Thursday', 'mawiblah'),
                                5 => __('Friday', 'mawiblah'),
                                6 => __('Saturday', 'mawiblah'),
                            ];
                            $currentWeekDay = ($isEdit && $scheduler->schedule_type === 'weekly') ? $scheduler->send_day : 1;
                            foreach ($weekDays as $val => $label):
                            ?>
                                <option value="<?php echo (int) $val; ?>" <?php selected($currentWeekDay === $val); ?>>
                                    <?php echo esc_html($label); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>

                <tr id="row-send-day-monthly">
                    <th scope="row">
                        <label for="scheduler-day-month"><?php esc_html_e('Day of Month', 'mawiblah'); ?></label>
                    </th>
                    <td>
                        <select id="scheduler-day-month" name="send_day_monthly">
                            <?php
                            $currentMonthDay = ($isEdit && $scheduler->schedule_type === 'monthly') ? $scheduler->send_day : 1;
                            for ($d = 1; $d <= 31; $d++):
                            ?>
                                <option value="<?php echo $d; ?>" <?php selected($currentMonthDay === $d); ?>>
                                    <?php echo $d; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                        <p class="description"><?php esc_html_e('If the month is shorter (e.g. February), the last available day is used.', 'mawiblah'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="scheduler-send-time"><?php esc_html_e('Send Time', 'mawiblah'); ?> (<?php echo esc_html(current_datetime()->format('H:i')); ?>)</label>
                    </th>
                    <td>
                        <input type="time" id="scheduler-send-time" name="send_time"
                               value="<?php echo $isEdit ? esc_attr($scheduler->send_time) : '09:00'; ?>">
                        <p class="description">
                            <?php
                            printf(
                                /* translators: %s: timezone name */
                                esc_html__('Site timezone: %s', 'mawiblah'),
                                esc_html(wp_timezone_string())
                            );
                            ?>
                        </p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="scheduler-override-dnd"><?php esc_html_e("Don't Disturb Threshold", 'mawiblah'); ?></label>
                    </th>
                    <td>
                        <label>
                            <input type="checkbox" id="scheduler-override-dnd" name="override_dnd" value="1"
                                   <?php checked($isEdit && $scheduler->override_dnd); ?>>
                            <?php esc_html_e('Override the global threshold for this schedule', 'mawiblah'); ?>
                        </label>
                        <p class="description">
                            <?php
                            printf(
                                /* translators: %s: global do-not-disturb threshold in seconds */
                                esc_html__('Leave unticked to use the global setting (%s seconds).', 'mawiblah'),
                                esc_html((string) $globalDndThreshold)
                            );
                            ?>
                        </p>
                    </td>
                </tr>

                <tr id="row-dnd-threshold">
                    <th scope="row">
                        <label for="scheduler-dnd-threshold"><?php esc_html_e('Threshold for this schedule', 'mawiblah'); ?></label>
                    </th>
                    <td>
                        <input type="number" id="scheduler-dnd-threshold" name="dnd_threshold" min="0" step="1"
                               class="regular-text"
                               value="<?php echo esc_attr((string) (($isEdit && $scheduler->override_dnd) ? $scheduler->dnd_threshold : $globalDndThreshold)); ?>">
                        <p class="description"><?php esc_html_e('Minimum time in seconds before the same subscriber is contacted again by this schedule. 0 sends regardless of when they were last contacted.', 'mawiblah'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="scheduler-test-run"><?php esc_html_e('Test Run', 'mawiblah'); ?></label>
                    </th>
                    <td>
                        <label>
                            <input type="checkbox" id="scheduler-test-run" name="test_run" value="1"
                                   <?php checked(!$isEdit || $scheduler->test_run); ?>>
                            <?php esc_html_e('Send a test run to the campaign\'s testers before each send', 'mawiblah'); ?>
                        </label>
                        <p class="description"><?php esc_html_e('The campaign is sent in test mode, with "[Test]" before the subject, only to testers in its audiences. Counters, send state and the do-not-disturb window are left alone, so testers still get the real send. The test run appears in the history below.', 'mawiblah'); ?></p>
                    </td>
                </tr>

                <tr id="row-test-run-days">
                    <th scope="row">
                        <label for="scheduler-test-run-days"><?php esc_html_e('Days before the send', 'mawiblah'); ?></label>
                    </th>
                    <td>
                        <input type="number" id="scheduler-test-run-days" name="test_run_days" step="1"
                               min="1" max="<?php echo (int) Scheduler::TEST_RUN_DAYS_MAX; ?>"
                               class="small-text"
                               value="<?php echo (int) ($isEdit ? $scheduler->test_run_days : Scheduler::TEST_RUN_DAYS_DEFAULT); ?>">
                        <p class="description"><?php esc_html_e('How many days before each send the test run goes out, at the same time of day. A test run due when the schedule is saved goes out on the next scheduler check.', 'mawiblah'); ?></p>
                    </td>
                </tr>

                <tr id="row-end-date">
                    <th scope="row">
                        <label for="scheduler-end-date"><?php esc_html_e('End Date', 'mawiblah'); ?></label>
                    </th>
                    <td>
                        <input type="date" id="scheduler-end-date" name="end_date"
                               value="<?php echo $isEdit ? esc_attr($scheduler->end_date) : ''; ?>">
                        <p class="description"><?php esc_html_e('Optional. Leave empty to repeat forever. For recurring schedules only.', 'mawiblah'); ?></p>
                    </td>
                </tr>

                <?php
                /*
                 * The next send's text, starting from the campaign's own. A field left as
                 * the campaign has it is not saved as a change (see save-scheduler), so a
                 * later edit to the campaign still reaches the send. data-default holds the
                 * campaign's text for the reset button; the script below swaps it when
                 * another campaign is picked.
                 */
                $nextFields = [
                    'next_subject' => [
                        'label'    => __('Subject', 'mawiblah'),
                        'value'    => $isEdit ? $scheduler->next_subject : '',
                        'default'  => $scheduledCampaign ? (string) $scheduledCampaign->subject : '',
                        'property' => 'subject',
                    ],
                    'next_content_title' => [
                        'label'    => __('Content Title', 'mawiblah'),
                        'value'    => $isEdit ? $scheduler->next_content_title : '',
                        'default'  => $scheduledCampaign ? (string) $scheduledCampaign->contentTitle : '',
                        'property' => 'contentTitle',
                    ],
                    'next_content' => [
                        'label'    => __('Content', 'mawiblah'),
                        'value'    => $isEdit ? $scheduler->next_content : '',
                        'default'  => $scheduledCampaign ? (string) $scheduledCampaign->post_content : '',
                        'property' => 'content',
                    ],
                ];
                ?>
                <tr>
                    <th scope="row" colspan="2" style="padding-bottom:0;">
                        <h2 style="margin:8px 0 0;"><?php esc_html_e('Next send only', 'mawiblah'); ?></h2>
                        <p class="description" style="font-weight:normal;">
                            <?php
                            if ($isEdit && $scheduler->next_send > 0) {
                                printf(
                                    /* translators: %s: date and time of the schedule's next send */
                                    esc_html__('The campaign\'s text, to change for the next send (%s) and its test run. Anything left as the campaign has it follows the campaign. Changes are cleared after that send goes out; the campaign itself is not changed.', 'mawiblah'),
                                    esc_html(wp_date('Y-m-d H:i', (int) $scheduler->next_send, wp_timezone()))
                                );
                            } else {
                                esc_html_e('The campaign\'s text, to change for the next send and its test run. Anything left as the campaign has it follows the campaign. Changes are cleared after that send goes out; the campaign itself is not changed.', 'mawiblah');
                            }
                            ?>
                        </p>
                    </th>
                </tr>

                <?php foreach ($nextFields as $fieldName => $field):
                    $fieldId    = 'scheduler-' . str_replace('_', '-', $fieldName);
                    $fieldValue = $field['value'] !== '' ? $field['value'] : $field['default'];
                    ?>
                <tr>
                    <th scope="row">
                        <label for="<?php echo esc_attr($fieldId); ?>"><?php echo esc_html($field['label']); ?></label>
                    </th>
                    <td>
                        <div class="mawiblah-next-field" style="display:flex;gap:6px;align-items:flex-start;">
                            <?php if ($fieldName === 'next_content'): ?>
                                <textarea id="<?php echo esc_attr($fieldId); ?>" name="<?php echo esc_attr($fieldName); ?>" class="large-text" rows="6"
                                          data-default="<?php echo esc_attr($field['default']); ?>"
                                          data-property="<?php echo esc_attr($field['property']); ?>"><?php echo esc_textarea($fieldValue); ?></textarea>
                            <?php else: ?>
                                <input type="text" id="<?php echo esc_attr($fieldId); ?>" name="<?php echo esc_attr($fieldName); ?>" class="large-text"
                                       value="<?php echo esc_attr($fieldValue); ?>"
                                       data-default="<?php echo esc_attr($field['default']); ?>"
                                       data-property="<?php echo esc_attr($field['property']); ?>">
                            <?php endif; ?>
                            <button type="button" class="button mawiblah-next-reset" data-for="<?php echo esc_attr($fieldId); ?>"
                                    title="<?php esc_attr_e('Reset to the campaign\'s text', 'mawiblah'); ?>"
                                    aria-label="<?php esc_attr_e('Reset to the campaign\'s text', 'mawiblah'); ?>">
                                <span class="dashicons dashicons-undo" style="vertical-align:middle;"></span>
                            </button>
                        </div>
                        <p class="description mawiblah-next-changed" data-for="<?php echo esc_attr($fieldId); ?>" style="display:none;color:#996800;">
                            <?php esc_html_e('Changed for the next send.', 'mawiblah'); ?>
                        </p>
                        <?php if ($fieldName === 'next_content'): ?>
                            <p class="description"><?php esc_html_e('The paragraph the template shows with [mawiblah_content]. HTML is allowed.', 'mawiblah'); ?></p>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>

            </tbody>
        </table>

        <p class="submit">
            <input type="submit" class="button button-primary"
                   value="<?php echo $isEdit ? esc_attr__('Update Schedule', 'mawiblah') : esc_attr__('Create Schedule', 'mawiblah'); ?>">
        </p>
    </form>

    <div id="scheduler-preview" style="margin-top:16px;max-width:600px;display:none;">
        <h3><?php esc_html_e('Next 3 send dates', 'mawiblah'); ?></h3>
        <ul id="scheduler-preview-list" style="list-style:disc;padding-left:1.5em;margin:0;"></ul>
    </div>

    <?php
    /*
     * What this schedule has actually done. The campaign's own counters are
     * overwritten by every send, so a schedule that has run twenty times can
     * only show the last one unless each run is kept -- which is what this is.
     */
    $schedulerRuns = $isEdit ? \Mawiblah\Scheduler::getRuns((int) $scheduler->id) : [];
    ?>

    <?php if ($isEdit):
        // The next letter to any one address. Prefilled with the site's admin
        // address, or with the one just used.
        $testEmailValue = isset($testEmailAddress) && $testEmailAddress !== '' ? $testEmailAddress : (string) get_option('admin_email');
        ?>
        <div class="postbox" id="scheduler-send-test" style="max-width:900px;margin-top:24px;">
            <div class="postbox-header">
                <h2 class="hndle"><span><?php esc_html_e('Send test e-mail', 'mawiblah'); ?></span></h2>
            </div>
            <div class="inside">
                <?php if (isset($testEmailResult)): ?>
                    <div class="notice <?php echo $testEmailResult['sent'] ? 'notice-success' : 'notice-error'; ?> inline" style="margin:0 0 12px;">
                        <p>
                            <?php
                            if ($testEmailResult['sent'] && $testEmailResult['next_send']) {
                                printf(
                                    /* translators: 1: e-mail address, 2: date and time of the next send */
                                    esc_html__('Test e-mail sent to %1$s with the letter of the send on %2$s.', 'mawiblah'),
                                    esc_html($testEmailValue),
                                    esc_html(wp_date('Y-m-d H:i', (int) $testEmailResult['next_send'], wp_timezone()))
                                );
                            } elseif ($testEmailResult['sent']) {
                                printf(
                                    /* translators: %s: e-mail address */
                                    esc_html__('Test e-mail sent to %s. This schedule has no send ahead, so the campaign was sent as it stands.', 'mawiblah'),
                                    esc_html($testEmailValue)
                                );
                            } else {
                                printf(
                                    /* translators: %s: why the test e-mail was not sent */
                                    esc_html__('The test e-mail was not sent: %s.', 'mawiblah'),
                                    esc_html($testEmailResult['reason'])
                                );
                            }
                            ?>
                        </p>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?php echo esc_url(admin_url('admin.php?page=mawiblah-scheduler&action=scheduler-send-test&schedulerId=' . (int) $scheduler->id) . '#scheduler-send-test'); ?>">
                    <?php wp_nonce_field('scheduler-send-test_' . (int) $scheduler->id); ?>
                    <input type="hidden" name="schedulerId" value="<?php echo (int) $scheduler->id; ?>">
                    <p>
                        <label for="scheduler-test-email"><?php esc_html_e('E-mail address', 'mawiblah'); ?></label><br>
                        <input type="email" id="scheduler-test-email" name="test_email" class="regular-text" required
                               value="<?php echo esc_attr($testEmailValue); ?>">
                        <input type="submit" class="button" value="<?php esc_attr_e('Send test e-mail', 'mawiblah'); ?>">
                    </p>
                    <p class="description"><?php esc_html_e('Sends the next send\'s letter, with its changes above, to this address now, with "[Test]" before the subject. Save the schedule first: unsaved changes are not in it. Nothing about the schedule or its campaign changes, and the address still gets the real send if it is a subscriber.', 'mawiblah'); ?></p>
                </form>
            </div>
        </div>

        <div class="postbox" style="max-width:900px;margin-top:24px;">
            <div class="postbox-header">
                <h2 class="hndle"><span><?php esc_html_e('History', 'mawiblah'); ?></span></h2>
            </div>
            <div class="inside">
                <?php if (!$schedulerRuns): ?>
                    <p class="description">
                        <?php esc_html_e('This schedule has not run yet. Each occurrence will be recorded here — when it started, when it finished, and what it sent.', 'mawiblah'); ?>
                    </p>
                <?php else: ?>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <?php // `widefat fixed` honours these, and the campaign column needs the room: it carries the name and, when a run sent nothing, the reason. ?>
                                <th style="width:14%"><?php esc_html_e('Started', 'mawiblah'); ?></th>
                                <th style="width:14%"><?php esc_html_e('Finished', 'mawiblah'); ?></th>
                                <th style="width:9%"><?php esc_html_e('Took', 'mawiblah'); ?></th>
                                <th style="width:31%"><?php esc_html_e('Campaign', 'mawiblah'); ?></th>
                                <th style="width:7%"><?php esc_html_e('Sent', 'mawiblah'); ?></th>
                                <th style="width:7%"><?php esc_html_e('Failed', 'mawiblah'); ?></th>
                                <th style="width:8%"><?php esc_html_e('Skipped', 'mawiblah'); ?></th>
                                <th style="width:10%"><?php esc_html_e('Unsub.', 'mawiblah'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $schedulerTz = wp_timezone();
                        foreach ($schedulerRuns as $run):
                            $runStarted  = (int) ($run['started'] ?? 0);
                            $runFinished = (int) ($run['finished'] ?? 0);
                            $runReason   = $run['skipped_reason'] ?? '';
                            $runIsTest   = !empty($run['test']);

                            // The run's counts are written when it finishes; while it
                            // is still sending, read them live off its campaign.
                            $runLive = null;
                            if (!$runFinished && !$runReason && !$runIsTest && !empty($run['campaign_id'])) {
                                $runLiveId = (int) $run['campaign_id'];
                                wp_cache_delete($runLiveId, 'post_meta');
                                $runLive = [
                                    'sent'    => (int) get_post_meta($runLiveId, 'emailsSend', true),
                                    'failed'  => (int) get_post_meta($runLiveId, 'emailsFailed', true),
                                    'skipped' => (int) get_post_meta($runLiveId, 'emailsSkipped', true),
                                    'unsubed' => (int) get_post_meta($runLiveId, 'emailsUnsubed', true),
                                    'total'   => (int) get_post_meta($runLiveId, 'totalSubscribers', true),
                                ];
                                $run = array_merge($run, $runLive);
                            }
                            ?>
                            <tr>
                                <td><?php echo $runStarted ? esc_html(wp_date('Y-m-d H:i', $runStarted, $schedulerTz)) : '—'; ?></td>
                                <td>
                                    <?php
                                    if ($runReason) {
                                        echo '—';
                                    } elseif ($runFinished) {
                                        echo esc_html(wp_date('Y-m-d H:i', $runFinished, $schedulerTz));
                                    } else {
                                        echo '<em>' . esc_html__('still sending', 'mawiblah') . '</em>';
                                        if ($runLive && $runLive['total']) {
                                            $runLeft = max(0, $runLive['total'] - $runLive['sent'] - $runLive['failed'] - $runLive['skipped'] - $runLive['unsubed']);
                                            printf(
                                                '<br><span class="description">%s</span>',
                                                esc_html(sprintf(
                                                    /* translators: 1: subscribers not handled yet, 2: all subscribers of the send */
                                                    __('%1$d of %2$d left', 'mawiblah'),
                                                    $runLeft,
                                                    $runLive['total']
                                                ))
                                            );
                                        }
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php
                                    echo ($runFinished && $runStarted && !$runReason)
                                        ? esc_html(human_time_diff($runStarted, $runFinished))
                                        : '—';
                                    ?>
                                </td>
                                <td>
                                    <?php
                                    if ($runIsTest) {
                                        printf(
                                            '<strong>%s</strong> ',
                                            esc_html__('Test run:', 'mawiblah')
                                        );
                                    }

                                    $runCampaign = (int) ($run['campaign_id'] ?? 0);
                                    $runTitle    = $run['campaign'] ?? '';
                                    if ($runCampaign && get_post_status($runCampaign)) {
                                        printf(
                                            '<a href="%s">%s</a>',
                                            esc_url(get_edit_post_link($runCampaign)),
                                            esc_html($runTitle ?: get_the_title($runCampaign))
                                        );
                                    } else {
                                        echo esc_html($runTitle ?: '—');
                                    }

                                    if ($runIsTest && !empty($run['test_for'])) {
                                        printf(
                                            '<br><span class="description">%s</span>',
                                            esc_html(sprintf(
                                                /* translators: %s: date and time of the send the test run was for */
                                                __('for the send on %s, to testers only', 'mawiblah'),
                                                wp_date('Y-m-d H:i', (int) $run['test_for'], $schedulerTz)
                                            ))
                                        );
                                    }

                                    if ($runReason) {
                                        printf(
                                            '<br><span class="description">%s %s</span>',
                                            esc_html__('Did not send:', 'mawiblah'),
                                            esc_html($runReason)
                                        );
                                    }
                                    ?>
                                </td>
                                <td><?php echo $runReason ? '—' : (int) ($run['sent'] ?? 0); ?></td>
                                <td><?php echo $runReason ? '—' : (int) ($run['failed'] ?? 0); ?></td>
                                <td><?php echo $runReason ? '—' : (int) ($run['skipped'] ?? 0); ?></td>
                                <td><?php echo $runReason ? '—' : (int) ($run['unsubed'] ?? 0); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="description" style="margin-top:8px;">
                        <?php
                        printf(
                            /* translators: %d: number of runs kept */
                            esc_html__('The last %d runs, test runs included, are kept. Counts come from the campaign as it finished, or as it stands for a run still sending; a run that sent nothing says why.', 'mawiblah'),
                            (int) \Mawiblah\Scheduler::HISTORY_LIMIT
                        );
                        ?>
                    </p>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

</div>

<script>
(function () {
    var typeSelect    = document.getElementById('scheduler-type');
    var rowDate       = document.getElementById('row-send-date');
    var rowWeekly     = document.getElementById('row-send-day-weekly');
    var rowMonthly    = document.getElementById('row-send-day-monthly');
    var rowEndDate    = document.getElementById('row-end-date');
    var sendDateInput = document.getElementById('scheduler-send-date');
    var sendTimeInput = document.getElementById('scheduler-send-time');
    var dayWeekSelect = document.getElementById('scheduler-day-week');
    var dayMonthSelect= document.getElementById('scheduler-day-month');
    var overrideDnd   = document.getElementById('scheduler-override-dnd');
    var rowDnd        = document.getElementById('row-dnd-threshold');
    var preview       = document.getElementById('scheduler-preview');
    var previewList   = document.getElementById('scheduler-preview-list');
    var testRun       = document.getElementById('scheduler-test-run');
    var testRunDays   = document.getElementById('scheduler-test-run-days');
    var rowTestRun    = document.getElementById('row-test-run-days');

    function toggleRows() {
        var type = typeSelect.value;
        rowDate.style.display    = (type === 'once')    ? '' : 'none';
        rowWeekly.style.display  = (type === 'weekly')  ? '' : 'none';
        rowMonthly.style.display = (type === 'monthly') ? '' : 'none';
        rowEndDate.style.display = (type !== 'once')    ? '' : 'none';
        updatePreview();
    }

    function formatDate(d) {
        var days   = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
        var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        return days[d.getDay()] + ', ' + d.getDate() + ' ' + months[d.getMonth()] + ' ' + d.getFullYear()
             + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    }

    function pad(n) { return n < 10 ? '0' + n : '' + n; }

    function clampDay(year, month, day) {
        var max = new Date(year, month + 1, 0).getDate();
        return Math.min(day, max);
    }

    function computeDates() {
        var type   = typeSelect.value;
        var timeParts = sendTimeInput.value.split(':');
        var hour   = parseInt(timeParts[0], 10) || 0;
        var minute = parseInt(timeParts[1], 10) || 0;
        var dates  = [];

        if (type === 'once') {
            if (!sendDateInput.value) return [];
            var d = new Date(sendDateInput.value + 'T' + pad(hour) + ':' + pad(minute) + ':00');
            if (!isNaN(d)) dates.push(d);
            return dates;
        }

        if (type === 'daily') {
            var d = new Date();
            d.setSeconds(0, 0);
            d.setHours(hour, minute);
            if (d <= new Date()) d = new Date(d.getTime() + 86400000);
            for (var i = 0; i < 3; i++) {
                dates.push(new Date(d));
                d = new Date(d.getTime() + 86400000);
            }
            return dates;
        }

        if (type === 'weekly') {
            var targetDay = parseInt(dayWeekSelect.value, 10);
            var d = new Date();
            d.setSeconds(0, 0);
            d.setHours(hour, minute);
            var diff = (targetDay - d.getDay() + 7) % 7;
            if (diff === 0 && d <= new Date()) diff = 7;
            d = new Date(d.getTime() + diff * 86400000);
            for (var i = 0; i < 3; i++) {
                dates.push(new Date(d));
                d = new Date(d.getTime() + 7 * 86400000);
            }
            return dates;
        }

        if (type === 'monthly') {
            var targetDay = parseInt(dayMonthSelect.value, 10);
            var now = new Date();
            var year = now.getFullYear();
            var month = now.getMonth();
            var day = clampDay(year, month, targetDay);
            var d = new Date(year, month, day, hour, minute, 0);
            if (d <= now) {
                month++;
                if (month > 11) { month = 0; year++; }
                day = clampDay(year, month, targetDay);
                d = new Date(year, month, day, hour, minute, 0);
            }
            for (var i = 0; i < 3; i++) {
                dates.push(new Date(d));
                month++;
                if (month > 11) { month = 0; year++; }
                day = clampDay(year, month, targetDay);
                d = new Date(year, month, day, hour, minute, 0);
            }
            return dates;
        }

        return [];
    }

    function updatePreview() {
        var dates = computeDates();
        if (!dates.length) {
            preview.style.display = 'none';
            return;
        }
        previewList.innerHTML = '';
        var days = parseInt(testRunDays.value, 10) || 1;
        dates.forEach(function (d) {
            var li = document.createElement('li');
            li.textContent = formatDate(d);
            if (testRun.checked) {
                var t = new Date(d);
                t.setDate(t.getDate() - days);
                li.textContent += ' (<?php echo esc_js(__('test run', 'mawiblah')); ?> ' + formatDate(t) + ')';
            }
            previewList.appendChild(li);
        });
        preview.style.display = '';
    }

    function toggleDndRow() {
        rowDnd.style.display = overrideDnd.checked ? '' : 'none';
    }

    function toggleTestRunRow() {
        rowTestRun.style.display = testRun.checked ? '' : 'none';
        updatePreview();
    }

    typeSelect.addEventListener('change', toggleRows);
    overrideDnd.addEventListener('change', toggleDndRow);
    testRun.addEventListener('change', toggleTestRunRow);
    testRunDays.addEventListener('change', updatePreview);
    sendDateInput.addEventListener('change', updatePreview);
    sendTimeInput.addEventListener('change', updatePreview);
    dayWeekSelect.addEventListener('change', updatePreview);
    dayMonthSelect.addEventListener('change', updatePreview);

    toggleRows();
    toggleDndRow();
    toggleTestRunRow();

    // ---- Next send only ----------------------------------------------------
    // Each field starts as the campaign's text (data-default). The reset button
    // puts it back; a note says when it differs. Picking another campaign moves
    // every field still showing the old campaign's text to the new one's.
    var campaignTexts = <?php
        echo wp_json_encode(array_combine(
            array_map(fn($c) => (string) $c->id, array_values($approvedCampaigns)),
            array_map(fn($c) => [
                'subject'      => (string) $c->subject,
                'contentTitle' => (string) $c->contentTitle,
                'content'      => (string) $c->post_content,
            ], array_values($approvedCampaigns))
        ) ?: new stdClass());
    ?>;
    var campaignSelect = document.getElementById('scheduler-campaign');
    var nextFields = document.querySelectorAll('[data-property]');

    function same(a, b) {
        return a.replace(/\r\n/g, '\n').trim() === b.replace(/\r\n/g, '\n').trim();
    }

    function markChanged(field) {
        var note = document.querySelector('.mawiblah-next-changed[data-for="' + field.id + '"]');
        if (note) {
            note.style.display = same(field.value, field.dataset.default) ? 'none' : '';
        }
    }

    nextFields.forEach(function (field) {
        field.addEventListener('input', function () { markChanged(field); });
        markChanged(field);
    });

    document.querySelectorAll('.mawiblah-next-reset').forEach(function (button) {
        button.addEventListener('click', function () {
            var field = document.getElementById(button.dataset.for);
            field.value = field.dataset.default;
            markChanged(field);
            field.focus();
        });
    });

    campaignSelect.addEventListener('change', function () {
        var texts = campaignTexts[campaignSelect.value] || {subject: '', contentTitle: '', content: ''};
        nextFields.forEach(function (field) {
            var newDefault = texts[field.dataset.property] || '';
            if (same(field.value, field.dataset.default)) {
                field.value = newDefault;
            }
            field.dataset.default = newDefault;
            markChanged(field);
        });
    });
}());
</script>
