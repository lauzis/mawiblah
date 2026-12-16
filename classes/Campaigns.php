<?php

namespace Mawiblah;

use Lauzis\WpPackages\I18n\Language;

class Campaigns
{
    const STAT_SENT = 'sent';
    const STAT_FAILED = 'failed';
    const STAT_SKIPPED = 'skipped';
    const STAT_UNSUBSCRIBED = 'unsubscribed';
    const STAT_NEWLY_UNSUBSCRIBED = 'newlyUnsubscribed';
    const STAT_UNIQUE_USERS = 'uniqueUsers';
    const STAT_LINKS_CLICKED = 'linksClicked';
    const STAT_EMAILS_OPENED = 'emailsOpened';

    /** On a run campaign (one occurrence of a schedule, see Scheduler): the schedule. */
    const RUN_SCHEDULER_META = 'scheduler_id';

    /** On a run campaign: the campaign it was copied from. */
    const RUN_SOURCE_META = 'source_campaign_id';

    /** On a run campaign: the occurrence (Unix timestamp) it was made for. */
    const RUN_FOR_META = 'scheduled_for';

    /** Transient prefix, per user, for notices about the Send Condition Shortcode just saved. */
    const SEND_CONDITION_NOTICE = 'mawiblah_send_condition_notice_';

    // exampel http://gudlenieks.test/?utm_source=email&utm_medium=email&utm_campaign=monthly-email&mawiblahId=%7BmawiblahId%7D&unsubscribe=%7Bemail%7D
    /** Registers the campaign post type and hooks campaign meta boxes and save handlers. */
    public static function init()
    {
        self::registerPostType();
        add_action('add_meta_boxes', [self::class, 'addMetaBoxes']);
        add_action('save_post', [self::class, 'saveMetaBoxData']);
        add_action('admin_notices', [self::class, 'showSendConditionNotices']);
    }

    /** Registers the Campaign Details and Campaign Statistics meta boxes on the campaign edit screen. */
    public static function addMetaBoxes()
    {
        add_meta_box(
            'mawiblah_campaign_details',
            __('Campaign Details', 'mawiblah'),
            [self::class, 'renderDetailsMetaBox'],
            self::postType(),
            'normal',
            'high'
        );

        add_meta_box(
            'mawiblah_campaign_stats',
            __('Campaign Statistics', 'mawiblah'),
            [self::class, 'renderStatsMetaBox'],
            self::postType(),
            'normal',
            'high'
        );
    }

    /**
     * Renders the Campaign Details meta box (audiences, template, subject).
     *
     * @param \WP_Post $post The campaign post being edited.
     */
    public static function renderDetailsMetaBox($post)
    {
        $campaign = self::appendMeta($post);
        $data = ['campaign' => $campaign];
        \Mawiblah\Templates::loadTemplate('campaign/edit-fields.php', $data);
    }

    /**
     * Saves campaign meta box field values on post save.
     *
     * Validates the nonce, skips autosaves and insufficient-capability saves.
     * Persists subject, contentTitle, template, and audiences as post meta.
     *
     * @param int $post_id The post ID being saved.
     */
    public static function saveMetaBoxData($post_id)
    {
        if (!isset($_POST['mawiblah_campaign_details_nonce'])) {
            return;
        }

        if (!wp_verify_nonce($_POST['mawiblah_campaign_details_nonce'], 'mawiblah_save_campaign_details')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        if (isset($_POST['subject'])) {
            update_post_meta($post_id, 'subject', sanitize_text_field($_POST['subject']));
        }

        if (isset($_POST['contentTitle'])) {
            update_post_meta($post_id, 'contentTitle', sanitize_text_field($_POST['contentTitle']));
        }

        if (isset($_POST['template'])) {
            update_post_meta($post_id, 'template', sanitize_text_field($_POST['template']));
        }

        if (isset($_POST['audiences'])) {
            $audiences = array_map('sanitize_text_field', $_POST['audiences']);
            update_post_meta($post_id, 'audiences', $audiences);
        } else {
            update_post_meta($post_id, 'audiences', []);
        }

        update_post_meta($post_id, 'rerender_on_recurring', isset($_POST['rerender_on_recurring']) ? '1' : '0');
        self::saveSendCondition((int) $post_id, sanitize_text_field(wp_unslash($_POST['send_condition_shortcode'] ?? '')));
    }

    /**
     * Reduces a Send Condition Shortcode value to the bare shortcode name the field has to hold.
     *
     * The scheduler adds the brackets and the campaign_id itself, so a value entered as a
     * whole shortcode -- `[name campaign_id="5"]`, as the Help page used to show it -- was
     * wrapped a second time, and the condition could never stop a send. The name is read
     * from such a value and everything around it dropped.
     *
     * @param string $value The field value.
     * @return string|null The shortcode name, '' for a blank value, null when no name can be read.
     */
    public static function sendConditionShortcodeName(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        if (!preg_match('/^\[*\s*([^\s\[\]\/<>&=\'"]+)(?:[\s\/\]]|$)/u', $value, $matches)) {
            return null;
        }

        return $matches[1];
    }

    /**
     * Stores the Send Condition Shortcode as a name only, and says what was done to it.
     *
     * A value no name can be read from leaves the stored condition as it was: blanking it
     * would quietly turn a conditional campaign into one that always sends.
     *
     * @param int    $postId The campaign post ID.
     * @param string $value  The sanitized, unslashed field value.
     */
    private static function saveSendCondition(int $postId, string $value): void
    {
        $name = self::sendConditionShortcodeName($value);

        if ($name === null) {
            self::flashSendConditionNotice('error', sprintf(
                /* translators: %s: the value entered in the field */
                __('Send Condition Shortcode: "%s" is not a shortcode name, so the field was left unchanged. Enter the name only, e.g. mawiblah_new_posts_since_last_sent.', 'mawiblah'),
                $value
            ));
            return;
        }

        update_post_meta($postId, 'send_condition_shortcode', $name);

        if ($name === '') {
            return;
        }

        if ($name !== $value) {
            self::flashSendConditionNotice('warning', sprintf(
                /* translators: 1: the shortcode name that was saved, 2: the value entered in the field */
                __('Send Condition Shortcode: "%2$s" was saved as "%1$s". The field takes the shortcode name only -- the brackets and the campaign ID are added automatically.', 'mawiblah'),
                $name,
                $value
            ));
        }

        if (!shortcode_exists($name)) {
            self::flashSendConditionNotice('warning', sprintf(
                /* translators: %s: shortcode name */
                __('Send Condition Shortcode: no shortcode named "%s" is registered. Scheduled sends of this campaign are skipped until it is.', 'mawiblah'),
                $name
            ));
        }
    }

    /** Keeps a Send Condition notice for the current user until the next admin page after the save redirect. */
    private static function flashSendConditionNotice(string $type, string $message): void
    {
        $key     = self::SEND_CONDITION_NOTICE . get_current_user_id();
        $notices = get_transient($key) ?: [];

        // save_post can run more than once for a single save.
        $notices[md5($message)] = ['type' => $type, 'message' => $message];

        set_transient($key, $notices, 5 * MINUTE_IN_SECONDS);
    }

    /** Prints, once, the Send Condition notices left by the current user's last campaign save. */
    public static function showSendConditionNotices(): void
    {
        $key     = self::SEND_CONDITION_NOTICE . get_current_user_id();
        $notices = get_transient($key);

        if (!$notices) {
            return;
        }

        delete_transient($key);

        foreach ((array) $notices as $notice) {
            printf(
                '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
                esc_attr($notice['type']),
                esc_html($notice['message'])
            );
        }
    }

    /**
     * Renders the Campaign Statistics meta box with raw, conversion, link, day, and hour charts.
     *
     * Shows a placeholder message if the campaign has not yet started.
     *
     * @param \WP_Post $post The campaign post being viewed.
     */
    public static function renderStatsMetaBox($post)
    {
        $campaign = self::appendMeta($post);

        if (!$campaign->campaignStarted) {
            echo '<p>' . __('Campaign has not started yet.', 'mawiblah') . '</p>';
            return;
        }

        \Mawiblah\Templates::loadTemplate('stats/styles.php', []);

        // A schedule's sends: one section each, newest first. The run on this
        // page is open, the others are folded under it.
        $runs = self::scheduleRuns($campaign);
        if (!$runs) {
            self::renderStats($campaign, $campaign->post_title);
            return;
        }

        $openIndex = 0;
        foreach ($runs as $i => $run) {
            if ((int) $run['campaign']->id === (int) $campaign->id && !$run['legacy']) {
                $openIndex = $i;
                break;
            }
        }

        echo '<div class="mawiblah-runs">';
        foreach ($runs as $i => $run) {
            $label = wp_date('Y-m-d H:i', (int) $run['started']);
            $summary = [
                sprintf(__('sent %s', 'mawiblah'), number_format_i18n((int) $run['sent'])),
            ];
            if ($run['uniqueUsers'] !== null) {
                $summary[] = sprintf(__('clicked by %s', 'mawiblah'), number_format_i18n((int) $run['uniqueUsers']));
            }
            $summary[] = sprintf(__('clicks %s', 'mawiblah'), number_format_i18n((int) $run['clicks']));
            if (!$run['finished']) {
                $summary[] = __('still sending', 'mawiblah');
            }

            printf(
                '<details class="mawiblah-run"%s><summary><strong>%s</strong> <span>%s</span>%s</summary>',
                $i === $openIndex ? ' open' : '',
                esc_html($label),
                esc_html(implode(' · ', $summary)),
                (int) $run['campaign']->id !== (int) $campaign->id
                    ? ' <a href="' . esc_url(get_edit_post_link($run['campaign']->id)) . '">' . esc_html__('open campaign', 'mawiblah') . '</a>'
                    : ''
            );

            if ($run['legacy']) {
                echo '<p class="description">' . esc_html(
                    $run['latestLegacy']
                        ? __('Sent before each send had a campaign of its own, so this campaign holds earlier sends too. Sent counts are this send\'s; links and "clicked by" may include late clicks on earlier sends; the day and hour charts count only clicks after this send started.', 'mawiblah')
                        : __('Sent before each send had a campaign of its own. Sent counts are from the schedule\'s run history; per-link counts and "clicked by" were not kept per send, so only the clicks between this send and the next are shown.', 'mawiblah')
                ) . '</p>';
            }

            self::renderStats($run['statsCampaign'], $label, (int) $run['from'], (int) $run['to'], !$run['legacy'] || $run['latestLegacy']);
            echo '</details>';
        }
        echo '</div>';
        echo '<style>
            .mawiblah-run { border: 1px solid #dcdcde; border-radius: 4px; margin: 0 0 8px; background: #fff; }
            .mawiblah-run > summary { cursor: pointer; padding: 10px 12px; font-size: 14px; }
            .mawiblah-run > summary span { color: #50575e; margin-left: 6px; }
            .mawiblah-run > summary a { margin-left: 8px; font-size: 12px; }
            .mawiblah-run[open] > summary { border-bottom: 1px solid #dcdcde; background: #f6f7f7; }
            .mawiblah-run > .description { margin: 10px 12px 0; }
            .mawiblah-run > .wrap.mawiblah { padding: 0 12px 12px; }
        </style>';
    }

    /**
     * The stats charts for one send.
     *
     * @param object $campaign  Campaign whose counters to show.
     * @param string $title     Heading of each chart.
     * @param int    $from      Count click and open times from here (0: all).
     * @param int    $to        ... up to here (0: no end).
     * @param bool   $withLinks Show the counter charts and the links table; false for a
     *                          send whose counters were not kept on their own.
     */
    private static function renderStats(object $campaign, string $title, int $from = 0, int $to = 0, bool $withLinks = true): void
    {
        $campaignData = [
            'campaign' => $campaign,
            'title' => $title,
            'stats' => self::getStatsForCampaign($campaign),
            'from' => $from,
            'to' => $to,
        ];

        echo '<div class="wrap mawiblah">';
        if ($withLinks) {
            \Mawiblah\Templates::loadTemplate('stats/campaign-raw.php', $campaignData);
            \Mawiblah\Templates::loadTemplate('stats/campaign-conversion.php', array_merge($campaignData, [
                'stats' => self::getConversionStatsForCampaign($campaign),
            ]));
            \Mawiblah\Templates::loadTemplate('stats/last-links.php', $campaignData);
        } else {
            // Only what was kept for this send: no zeros for what was not.
            echo '<section><h2>' . esc_html($title) . ' - ' . esc_html__('Campaign raw stats', 'mawiblah') . '</h2><div class="graph-wrap">';
            \Mawiblah\Templates::renderTable([__('Stat', 'mawiblah'), __('Count', 'mawiblah')], [
                [__('Sent emails', 'mawiblah'), number_format_i18n((int) $campaign->emailsSend)],
                [__('Email sending failed', 'mawiblah'), number_format_i18n((int) $campaign->emailsFailed)],
                [__('Email sending skipped', 'mawiblah'), number_format_i18n((int) $campaign->emailsSkipped)],
                [__('Unsubscribed', 'mawiblah'), number_format_i18n((int) $campaign->emailsUnsubed)],
                [__('Links clicked', 'mawiblah'), number_format_i18n((int) $campaign->linksClicked)],
            ]);
            echo '</div></section>';
        }
        \Mawiblah\Templates::loadTemplate('stats/last-delay.php', $campaignData);
        \Mawiblah\Templates::loadTemplate('stats/last-days.php', $campaignData);
        \Mawiblah\Templates::loadTemplate('stats/last-hours.php', $campaignData);
        if (\Mawiblah\Settings::openTrackingEnabled()) {
            \Mawiblah\Templates::loadTemplate('stats/last-open-days.php', $campaignData);
            \Mawiblah\Templates::loadTemplate('stats/last-open-hours.php', $campaignData);
        }
        echo '</div>';
    }

    /** How many sends of a schedule the stats box shows. */
    const STATS_RUNS_SHOWN = 12;

    /**
     * The sends of the schedule a campaign belongs to, newest first, for the stats box.
     *
     * A run campaign holds one send. A schedule's own campaign held every send made
     * before runs had campaigns of their own (a "legacy" send): their counters were
     * overwritten each time, so the sent counts come from the schedule's run history
     * and the click and open times are split by when each send started.
     *
     * @param object $campaign Campaign with meta attached.
     * @return array<int, array<string, mixed>> Empty when the campaign is not a schedule's.
     */
    public static function scheduleRuns(object $campaign): array
    {
        $schedulerId = (int) ($campaign->scheduler_id ?? 0);
        if (!$schedulerId) {
            foreach (\Mawiblah\Scheduler::getAll() as $scheduler) {
                if ((int) $scheduler->campaign_id === (int) $campaign->id) {
                    $schedulerId = (int) $scheduler->id;
                    break;
                }
            }
        }
        if (!$schedulerId) {
            return [];
        }

        $history = array_values(array_filter(
            \Mawiblah\Scheduler::getRuns($schedulerId),
            static fn ($run) => empty($run['test']) && !empty($run['campaign_id']) && !empty($run['started'])
        ));
        usort($history, static fn ($a, $b) => (int) $b['started'] <=> (int) $a['started']);
        $history = array_slice($history, 0, self::STATS_RUNS_SHOWN);

        $runs = [];
        $nextLegacyStart = [];
        $loaded = [];

        foreach ($history as $entry) {
            $id = (int) $entry['campaign_id'];
            $loaded[$id] = $loaded[$id] ?? self::getCampaignById($id);
            $runCampaign = $loaded[$id];
            if (!$runCampaign) {
                continue;
            }

            $legacy = !(int) get_post_meta($id, self::RUN_SCHEDULER_META, true);
            $latestLegacy = $legacy && !isset($nextLegacyStart[$id]);
            $from = $legacy ? (int) $entry['started'] : 0;
            $to = $legacy ? (int) ($nextLegacyStart[$id] ?? 0) : 0;

            $statsCampaign = $runCampaign;
            $uniqueUsers = is_numeric($runCampaign->uniqueUserClicks) ? (int) $runCampaign->uniqueUserClicks : 0;
            $clicks = count(self::timesWithin(get_post_meta($id, 'click_time', false), $from, $to));

            if ($legacy && !$latestLegacy) {
                // Counters of a send that a later one overwrote: from the run history.
                $statsCampaign = clone $runCampaign;
                $statsCampaign->emailsSend = (int) ($entry['sent'] ?? 0);
                $statsCampaign->emailsFailed = (int) ($entry['failed'] ?? 0);
                $statsCampaign->emailsSkipped = (int) ($entry['skipped'] ?? 0);
                $statsCampaign->emailsUnsubed = (int) ($entry['unsubed'] ?? 0);
                $statsCampaign->emailsNewlyUnsubed = '';
                $statsCampaign->uniqueUserClicks = '';
                $statsCampaign->linksClicked = $clicks;
                $statsCampaign->emailsOpened = count(self::timesWithin(get_post_meta($id, 'open_time', false), $from, $to));
                $uniqueUsers = null;
            }

            if ($legacy) {
                $nextLegacyStart[$id] = (int) $entry['started'];
            }

            $runs[] = [
                'campaign' => $runCampaign,
                'statsCampaign' => $statsCampaign,
                'started' => (int) $entry['started'],
                'finished' => (int) ($entry['finished'] ?? 0),
                'sent' => (int) ($legacy && !$latestLegacy ? ($entry['sent'] ?? 0) : $runCampaign->emailsSend),
                'uniqueUsers' => $uniqueUsers,
                'clicks' => $clicks,
                'legacy' => $legacy,
                'latestLegacy' => $latestLegacy,
                'from' => $from,
                'to' => $to,
            ];
        }

        return $runs;
    }

    /**
     * The timestamps within [$from, $to); 0 leaves that end open.
     *
     * @param array $times Unix timestamps (post meta strings).
     * @return array
     */
    private static function timesWithin(array $times, int $from, int $to): array
    {
        if (!$from && !$to) {
            return $times;
        }

        return array_values(array_filter($times, static function ($time) use ($from, $to) {
            $time = (int) $time;
            return (!$from || $time >= $from) && (!$to || $time < $to);
        }));
    }

    /**
     * Permanently deletes a campaign post.
     *
     * @param int $campaignPostId Campaign post ID to delete.
     * @return \WP_Post|false|null Deleted post on success, false or null on failure.
     */
    public static function deleteCampaign($campaignPostId)
    {
        return wp_delete_post($campaignPostId);
    }

    /**
     * The campaign's language as the translation plugin has it ("lv"), or '' when
     * there is none (WPML, Polylang or neither) or it does not know the campaign.
     *
     * @param int $campaignPostId Campaign post ID.
     * @return string
     */
    public static function language(int $campaignPostId): string
    {
        $language = sanitize_key(Language::for_post($campaignPostId, false));

        // A schedule's run campaign is a copy the translation plugin never saw;
        // it speaks the language of the campaign it was copied from.
        if ($language === '') {
            $sourceId = (int) get_post_meta($campaignPostId, self::RUN_SOURCE_META, true);
            if ($sourceId > 0 && $sourceId !== $campaignPostId) {
                $language = sanitize_key(Language::for_post($sourceId, false));
            }
        }

        return $language;
    }

    /**
     * The get_available_languages filter: the translation plugin's locales join the
     * installed ones while WordPress's locale switcher reads its list (before
     * after_setup_theme), so inLanguage() can switch to them. Later callers -- the
     * Site Language menus -- get the list unchanged.
     *
     * @param string[] $languages Installed locales.
     * @return string[]
     */
    public static function addTranslationLocales($languages): array
    {
        $languages = (array) $languages;
        if (did_action('after_setup_theme')) {
            return $languages;
        }

        foreach (Language::languages() as $language) {
            $locale = (string) ($language['locale'] ?? '');
            if ($locale !== '' && $locale !== 'en_US' && !in_array($locale, $languages, true)) {
                $languages[] = $locale;
            }
        }

        return $languages;
    }

    /**
     * Runs $render in the campaign's language: the translation plugin's current
     * language (which posts the queries find, their links) and the WordPress
     * locale (translated strings). Without it a letter is built in whatever
     * language the request happens to be in -- on an admin screen the editor's
     * own, so a Latvian letter sent as a test from there came out with English
     * headings and English articles.
     *
     * @template T
     * @param int           $campaignPostId Campaign post ID.
     * @param callable(): T $render         What to run.
     * @return T
     */
    public static function inLanguage(int $campaignPostId, callable $render)
    {
        $language = self::language($campaignPostId);
        if ($language === '') {
            return $render();
        }

        $switched = Language::switch_to($language);
        $locale   = Language::locale_for($language);
        $localed  = $locale !== '' && function_exists('switch_to_locale') && switch_to_locale($locale);

        // Polylang filters a query by its current language only on the public site.
        // In a REST request -- the template loopback an admin send goes through --
        // or on an admin screen it does not, and the letter listed articles in every
        // language. A query for translated posts is told the language outright.
        $byLanguage = static function (\WP_Query $query) use ($language): void {
            if (!function_exists('pll_is_translated_post_type') || (string) $query->get('lang') !== '') {
                return;
            }
            $types = (array) ($query->get('post_type') ?: 'post');
            foreach ($types as $type) {
                if ($type === 'any' || !pll_is_translated_post_type($type)) {
                    return;
                }
            }
            $query->set('lang', $language);
        };
        add_action('pre_get_posts', $byLanguage);

        try {
            return $render();
        } finally {
            remove_action('pre_get_posts', $byLanguage);
            if ($localed) {
                restore_previous_locale();
            }
            if ($switched) {
                Language::restore();
            }
        }
    }

    /**
     * When the campaign was last sent out: its own finish or that of the newest run
     * campaign copied from it, whichever is later.
     *
     * @param int $campaignPostId Campaign post ID.
     * @return int Unix timestamp, or 0 when it has never finished a send.
     */
    public static function lastFinished(int $campaignPostId): int
    {
        $finished = [(int) get_post_meta($campaignPostId, 'campaignFinished', true)];

        $runs = get_posts([
            'post_type'      => self::postType(),
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_key'       => self::RUN_SOURCE_META,
            'meta_value'     => $campaignPostId,
        ]);

        foreach ($runs as $runId) {
            $finished[] = (int) get_post_meta($runId, 'campaignFinished', true);
        }

        return max($finished);
    }

    /**
     * Creates a copy of a campaign with "(Copy)" appended to the title.
     * Copies subject, contentTitle, content, audiences, and template. Workflow state is not copied.
     *
     * @param int $campaignPostId Source campaign post ID.
     * @return int New campaign post ID, or 0 on failure.
     */
    public static function duplicateCampaign(int $campaignPostId): int
    {
        $source = self::getCampaignById($campaignPostId);
        if (!$source) {
            return 0;
        }

        $newTitle = $source->post_title . ' (Copy)';
        return self::addCampaign(
            title: $newTitle,
            subject: $source->subject,
            contentTitle: $source->contentTitle,
            content: $source->post_content,
            audiences: $source->audiences,
            template: $source->template
        );
    }

    /**
     * Returns true if no campaign with the given title exists.
     *
     * @param string $title Campaign title to check.
     * @return bool
     */
    public static function isUnique($title): bool
    {
        return self::getCampaign($title) == null;
    }

    /**
     * Validates all required campaign fields.
     *
     * Checks that title, subject, audiences, and template are non-empty, that the template
     * file exists, and that all audience IDs are valid taxonomy terms. Prints an error
     * message and returns false on the first failure.
     *
     * @param string   $title     Campaign title.
     * @param string   $subject   Email subject line.
     * @param int[]    $audiences Array of audience term IDs.
     * @param string   $template  Email template filename.
     * @return bool True if valid, false otherwise.
     */
    public static function validateCampaign(string $title, string $subject, array $audiences, string $template): bool
    {
        if (empty($title)) {
            echo esc_html__('Empty title', 'mawiblah');
            return false;
        }

        if (empty($audiences)) {
            echo esc_html__('Empty audiences', 'mawiblah');
            return false;
        }

        if (empty($template)) {
            echo esc_html__('Empty template', 'mawiblah');
            return false;
        }

        if (empty($subject)) {
            echo esc_html__('Empty subject', 'mawiblah');
            return false;
        }

        if (!self::validateEmailTemplate($template)) {
            echo esc_html(sprintf(__('Could not get template %s', 'mawiblah'), $template));
            return false;
        }

        if (!Subscribers::validateAudiences($audiences)) {
            echo esc_html__('Audiences not found', 'mawiblah');
            return false;
        }

        return true;
    }

    /**
     * Returns true if the named email template file exists in any template directory.
     *
     * @param string $emailTemplate Template filename without extension.
     * @return bool
     */
    public static function validateEmailTemplate(string $emailTemplate): bool
    {
        $template = Templates::getEmailTemplateByName($emailTemplate);
        if ($template) {
            return true;
        }

        return false;
    }

    /** Returns the custom post type slug for campaigns. */
    public static function postType()
    {
        return MAWIBLAH_POST_TYPE_PREFIX . 'campaigns';
    }

    /** Registers the campaign custom post type with WordPress (admin-only, not public). */
    public static function registerPostType()
    {

        $labels = [
            'name' => _x('Campaigns', 'Post type general name', 'mawiblah'),
            'singular_name' => _x('Campaign', 'Post type singular name', 'mawiblah'),
            'menu_name' => _x('Campaigns', 'Admin Menu text', 'mawiblah'),
            'name_admin_bar' => _x('Campaign', 'Add New on Toolbar', 'mawiblah'),
            'add_new' => __('Add New', 'mawiblah'),
            'add_new_item' => __('Add New Campaign', 'mawiblah'),
            'new_item' => __('New Campaign', 'mawiblah'),
            'edit_item' => __('Edit Campaign', 'mawiblah'),
            'view_item' => __('View Campaign', 'mawiblah'),
            'all_items' => __('All Campaigns', 'mawiblah'),
            'search_items' => __('Search Campaigns', 'mawiblah'),
            'parent_item_colon' => __('Parent Campaigns:', 'mawiblah'),
            'not_found' => __('No campaigns found.', 'mawiblah'),
            'not_found_in_trash' => __('No campaigns found in Trash.', 'mawiblah'),
            'featured_image' => _x('Campaign Cover Image', 'Overrides the “Featured Image” phrase for this post type. Added in 4.3', 'mawiblah'),
            'set_featured_image' => _x('Set cover image', 'Overrides the “Set featured image” phrase for this post type. Added in 4.3', 'mawiblah'),
            'remove_featured_image' => _x('Remove cover image', 'Overrides the “Remove featured image” phrase for this post type. Added in 4.3', 'mawiblah'),
            'use_featured_image' => _x('Use as cover image', 'Overrides the “Use as featured image” phrase for this post type. Added in 4.3', 'mawiblah'),
            'archives' => _x('Campaign archives', 'The post type archive label used in nav menus. Default “Post Archives”. Added in 4.4', 'mawiblah'),
            'insert_into_item' => _x('Insert into campaign', 'Overrides the “Insert into post”/“Insert into page” phrase (used when inserting media into a post). Added in 4.4', 'mawiblah'),
            'uploaded_to_this_item' => _x('Uploaded to this campaign', 'Overrides the “Uploaded to this post”/“Uploaded to this page” phrase (used when viewing media attached to a post). Added in 4.4', 'mawiblah'),
            'filter_items_list' => _x('Filter campaigns list', 'Screen reader text for the filter links heading on the post type listing screen. Default “Filter posts list”/“Filter pages list”. Added in 4.4', 'mawiblah'),
            'items_list_navigation' => _x('Campaigns list navigation', 'Screen reader text for the pagination heading on the post type listing screen. Default “Posts list navigation”/“Pages list navigation”. Added in 4.4', 'mawiblah'),
            'items_list' => _x('Campaigns list', 'Screen reader text for the items list heading on the post type listing screen. Default “Posts list”/“Pages list”. Added in 4.4', 'mawiblah'),
        ];

        $args = [
            'labels'          => $labels,
            'public'          => false,
            'publicly_queryable' => false,
            'show_ui'         => true,
            'show_in_menu'    => false,
            'query_var'       => true,
            'rewrite'         => ['slug' => 'mawiblah-campaigns'],
            'capability_type' => 'post',
            'has_archive'     => false,
            'hierarchical'    => false,
            'menu_position'   => null,
            'menu_icon'       => 'dashicons-megaphone',
            'supports'        => ['title', 'editor'],
        ];

        register_post_type(Campaigns::postType(), $args);
    }

    /**
     * Attaches all campaign meta fields to a post or campaign object.
     *
     * Lazily generates and persists a campaignHash if one is not yet stored.
     *
     * @param object $post WP_Post or campaign object to decorate.
     * @return object The same object with all campaign meta properties attached.
     */
    public static function appendMeta($post)
    {
        $post->id = $post->ID ?? $post->id;
        $post->contentTitle = get_post_meta($post->id, 'contentTitle', true);
        $post->subject = get_post_meta($post->id, 'subject', true);
        $post->audiences = get_post_meta($post->id, 'audiences', true);
        $post->template = get_post_meta($post->id, 'template', true);
        $post->status = get_post_meta($post->id, 'status', true);
        $post->linksClicked = get_post_meta($post->id, 'linksClicked', true) ?? 0;
        $post->linksClickedTotal = get_post_meta($post->id, 'linksClickedTotal', true) ?? 0;
        $post->uniqueUserClicks = get_post_meta($post->id, 'uniqueUserClicks', true) ?? 0;
        $post->links = json_decode(get_post_meta($post->id, 'links', true) ?? '[]', true);
        $post->campaignHash = get_post_meta($post->id, 'campaignHash', true);

        $post->emailsSend = get_post_meta($post->id, 'emailsSend', true);
        $post->emailsFailed = get_post_meta($post->id, 'emailsFailed', true);
        $post->emailsSkipped = get_post_meta($post->id, 'emailsSkipped', true);
        $post->emailsUnsubed = get_post_meta($post->id, 'emailsUnsubed', true);
        $post->emailsNewlyUnsubed = get_post_meta($post->id, 'emailsNewlyUnsubed', true) ?? 0;
        $post->emailsOpened = (int) (get_post_meta($post->id, 'emailsOpened', true) ?? 0);

        $post->testStarted = get_post_meta($post->id, 'testStarted', true) ?? false;
        $post->testFinished = get_post_meta($post->id, 'testFinished', true) ?? false;
        $post->testApproved = get_post_meta($post->id, 'testApproved', true) ?? false;

        $post->campaignStarted      = get_post_meta($post->id, 'campaignStarted', true) ?? false;
        $post->campaignFinished     = get_post_meta($post->id, 'campaignFinished', true) ?? false;
        $post->backgroundStarted    = get_post_meta($post->id, 'backgroundStarted', true) ?? false;
        $post->totalSubscribers     = (int) (get_post_meta($post->id, 'totalSubscribers', true) ?: 0);
        // Default true: empty meta (never saved) is treated as enabled.
        $post->rerender_on_recurring        = get_post_meta($post->id, 'rerender_on_recurring', true) !== '0';
        $post->send_condition_shortcode     = get_post_meta($post->id, 'send_condition_shortcode', true) ?: '';
        $post->scheduler_id                 = (int) get_post_meta($post->id, self::RUN_SCHEDULER_META, true);
        $post->source_campaign_id           = (int) get_post_meta($post->id, self::RUN_SOURCE_META, true);

        if (!$post->campaignHash) {
            $post->campaignHash = Helpers::generateCampaignHash($post->id);
            update_post_meta($post->id, 'campaignHash', $post->campaignHash);
        }

        return $post;
    }

    /**
     * Retrieves a campaign by its WordPress post ID.
     *
     * @param int $id Campaign post ID.
     * @return object|null Campaign with meta attached, or null if not found.
     */
    public static function getCampaignById($id): object|null
    {
        $wpPost = get_post($id);

        if (!$wpPost) {
            return null;
        }

        $campaign = (object)[
            'id' => $wpPost->ID,
            'post_title' => $wpPost->post_title,
            'post_content' => $wpPost->post_content,
            'post_status' => $wpPost->post_status,
        ];

        return self::appendMeta($campaign);
    }

    /**
     * Retrieves a campaign by its public campaignHash identifier.
     *
     * @param string $campaignHash MD5 hash stored in the campaignHash meta field.
     * @return object|null Campaign with meta, or null if not found.
     */
    public static function getCampaignByHash($campaignHash): object|null
    {
        $postByMeta = get_posts([
            'post_type' => self::postType(),
            'meta_key' => 'campaignHash',
            'meta_value' => $campaignHash,
            'posts_per_page' => 1,
        ]);

        if (empty($postByMeta)) {
            return null;
        }

        return self::appendMeta((object)$postByMeta[0]);
    }

    /**
     * Retrieves a campaign by its exact title.
     *
     * @param string $title Campaign title to search for.
     * @return object|null Campaign with meta, or null if not found.
     */
    public static function getCampaign($title): object|null
    {
        $wpQuery = new \WP_Query([
            'post_type' => self::postType(),
            'posts_per_page' => 1,
            'title' => $title,
        ]);

        $campaigns = [];
        if ($wpQuery->have_posts()) {
            while ($wpQuery->have_posts()) {
                $wpQuery->the_post();
                $campaigns[] = (object)[
                    'id' => get_the_ID(),
                    'post_title' => get_the_title(),
                    'post_content' => get_the_content(),
                    'post_status' => get_post_status(),
                ];
            }
            wp_reset_postdata();
        }
        if (count($campaigns) > 0) {
            return self::appendMeta($campaigns[0]);
        }

        return null;
    }

    /**
     * Returns all campaigns with meta attached.
     *
     * @return array Array of campaign objects.
     */
    public static function getCampaigns(): array
    {
        $wpQuery = new \WP_Query([
            'post_type' => self::postType(),
            'posts_per_page' => -1,
        ]);

        $campaigns = [];
        if ($wpQuery->have_posts()) {
            while ($wpQuery->have_posts()) {
                $wpQuery->the_post();

                $campaign = (object)[
                    'id' => get_the_ID(),
                    'post_title' => get_the_title(),
                    'post_content' => get_the_content(),
                    'post_status' => get_post_status(),
                ];
                $campaign = self::appendMeta($campaign);
                $campaigns[] = $campaign;
            }
            wp_reset_postdata();
        }

        return $campaigns;
    }

    /**
     * Returns the most recently created campaigns, ordered newest first.
     *
     * @param int $limit Maximum number of campaigns to return (default 5).
     * @return array Array of campaign objects with meta attached.
     */
    public static function getLastCampaigns(int $limit = 5): array
    {
        // Only campaigns that went out: a campaign the scheduler prepared for
        // next month exists already, and as "the last campaign" it put a row
        // of zeros into every chart.
        $wpQuery = new \WP_Query([
            'post_type' => self::postType(),
            'posts_per_page' => $limit,
            'orderby' => 'date',
            'order' => 'DESC',
            'meta_query' => [[
                'key' => 'campaignStarted',
                'value' => '',
                'compare' => '!=',
            ]],
        ]);

        $campaigns = [];
        if ($wpQuery->have_posts()) {
            while ($wpQuery->have_posts()) {
                $wpQuery->the_post();

                $campaign = (object)[
                    'id' => get_the_ID(),
                    'post_title' => get_the_title(),
                    'post_content' => get_the_content(),
                    'post_status' => get_post_status(),
                ];
                $campaign = self::appendMeta($campaign);
                $campaigns[] = $campaign;
            }
            wp_reset_postdata();
        }

        return $campaigns;
    }

    /**
     * Creates a new campaign post with all associated meta fields.
     *
     * @param string   $title        Campaign title.
     * @param string   $subject      Email subject line.
     * @param string   $contentTitle Internal content title for template placeholders.
     * @param string   $content      Campaign post content body.
     * @param int[]    $audiences    Array of audience term IDs.
     * @param string   $template     Email template filename.
     * @return int New post ID.
     */
    public static function addCampaign(string $title, string $subject, string $contentTitle, string $content, array $audiences, string $template): int
    {

        // Prepare the post data
        $post_data = [
            'post_title' => $title,
            'post_content' => $content,
            'post_status' => 'publish',
            'post_type' => self::postType(),
        ];

        // Insert the post into the database
        $post_id = wp_insert_post($post_data);

        if (!is_wp_error($post_id)) {
            // Save the email as a meta field
            update_post_meta($post_id, 'template', $template);
            update_post_meta($post_id, 'audiences', $audiences);
            update_post_meta($post_id, 'subject', $subject);
            update_post_meta($post_id, 'contentTitle', $contentTitle);
            update_post_meta($post_id, 'emailsNewlyUnsubed', 0);

        }

        return $post_id;
    }

    /**
     * Updates an existing campaign's post fields and meta.
     *
     * @param int      $campaignPostId Post ID of the campaign to update.
     * @param string   $title          New title.
     * @param string   $subject        New email subject.
     * @param string   $contentTitle   New content title.
     * @param string   $content        New post content.
     * @param int[]    $audiences      New array of audience term IDs.
     * @param string   $template       New email template filename.
     * @return int Updated post ID.
     */
    public static function updateCampaign(int $campaignPostId, string $title, string $subject, string $contentTitle, string $content, array $audiences, string $template): int
    {
        // Prepare the post data
        $post_data = [
            'ID' => $campaignPostId,
            'post_title' => $title,
            'post_content' => $content,
        ];

        // Update the post in the database
        $post_id = wp_update_post($post_data);

        if (!is_wp_error($post_id)) {
            // Save the email as a meta field
            update_post_meta($post_id, 'template', $template);
            update_post_meta($post_id, 'audiences', $audiences);
            update_post_meta($post_id, 'subject', $subject);
            update_post_meta($post_id, 'contentTitle', $contentTitle);
        }

        return $post_id;
    }


    /** @deprecated Use getCampaigns() instead. Returns all campaigns as plain associative arrays. */
    public static function getArrayOfCampaigns(): array
    {
        $args = [
            'post_type' => 'campaigns',
            'posts_per_page' => -1,
        ];

        $query = new \WP_Query($args);
        $campaigns = [];

        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $campaigns[] = [
                    'ID' => get_the_ID(),
                    'title' => get_the_title(),
                    'content' => get_the_content(),
                    'status' => get_post_meta(get_the_ID(), 'status', true),
                ];
            }
            wp_reset_postdata();
        }

        return $campaigns;
    }

    /**
     * Returns campaigns matching the given title as plain associative arrays.
     *
     * @param string $name Campaign title to search for.
     * @return array Array of campaign data arrays.
     */
    public static function getArrayOfCampaignsByName(string $name): array
    {
        $args = [
            'post_type' => 'campaigns',
            'posts_per_page' => -1,
            'post_title' => $name,
        ];

        $query = new \WP_Query($args);
        $campaigns = [];

        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $campaigns[] = [
                    'ID' => get_the_ID(),
                    'title' => get_the_title(),
                    'content' => get_the_content(),
                ];
            }
            wp_reset_postdata();
        }

        return $campaigns;
    }

    /**
     * Permanently deletes all campaigns matching the given title.
     *
     * @param string $name Campaign title to match.
     */
    public static function deleteCampaignByName(string $name)
    {

        $args = [
            'post_type' => 'campaigns',
            'posts_per_page' => -1,
            'post_title' => $name,
        ];

        $query = new \WP_Query($args);
        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                wp_delete_post(get_the_ID());
            }
            wp_reset_postdata();
        }
    }

    /**
     * Archives the campaign template snapshot and returns the processed HTML ready for sending.
     *
     * Sets the campaign status to 'sending-in-progress', fetches and archives the template
     * via REST (for WPML compatibility), evaluates shortcodes, and fills static placeholders.
     *
     * @param object $campaign  Campaign object with meta attached.
     * @param bool   $testMode  When true, always refreshes the archived template copy.
     * @return string|false Processed HTML, or false if the template could not be retrieved.
     */
    public static function lockTemplate(object $campaign, bool $testMode): string|bool
    {

        $campaignPostId = $campaign->id;
        update_post_meta($campaignPostId, 'status', 'sending-in-progress');
        // copy template

        $templateHTML = Templates::copyTemplate($campaignPostId, $testMode);

        if ($templateHTML === false) {
            return false;
        }

        ShortCodes::setCampaign($campaign);
        try {
            $templateHTML = self::inLanguage((int) $campaignPostId, static fn() => do_shortcode($templateHTML));
        } finally {
            ShortCodes::setCampaign(null);
        }

        $templateHTML = str_replace('{campaignHash}', $campaign->campaignHash, $templateHTML);

        return $templateHTML;
    }


    /**
     * Replaces per-subscriber placeholders in a template with actual values.
     *
     * Handles {campaignHash}, {subscriberHash}, {email} and their URL-encoded equivalents.
     * Called once per email just before sending.
     *
     * @param string $template   Template HTML (typically from lockTemplate()).
     * @param object $campaign   Campaign object.
     * @param object $subscriber Subscriber object.
     * @return string Personalised HTML ready to send.
     */
    public static function fillTemplate(string $template, object $campaign, object $subscriber): string
    {
        $email = $subscriber->email;
        $campaignPostId = $campaign->id;
        ShortCodes::setCampaign($campaign);
        try {
            $templateHTML = do_shortcode($template);
        } finally {
            ShortCodes::setCampaign(null);
        }

        $templateHTML = str_replace('{campaignHash}', $campaign->campaignHash, $templateHTML);
        $templateHTML = str_replace('{subscriberHash}', $subscriber->subscriberHash, $templateHTML);
        $templateHTML = str_replace('{email}', $email, $templateHTML);
        $templateHTML = str_replace('%7BcampaignHash%7D', $campaign->campaignHash, $templateHTML);
        $templateHTML = str_replace('%7BsubscriberHash%7D', $subscriber->subscriberHash, $templateHTML);
        $templateHTML = str_replace('%7Bemail%7D', $email, $templateHTML);

        return $templateHTML;
    }

    /**
     * Persists the four main email-send counters for a campaign.
     *
     * @param object $campaign       Campaign object.
     * @param int    $emailsSent     Total successfully sent emails.
     * @param int    $emailsFailed   Total failed sends.
     * @param int    $emailsSkipped  Total skipped sends.
     * @param int    $emailsUnsubed  Total sends skipped due to unsubscription.
     */
    /**
     * Records a unique open for a subscriber+campaign pair and increments the campaign open counter.
     * No-op if the subscriber has already opened this campaign.
     *
     * @param int $subscriberId  Subscriber post ID.
     * @param int $campaignPostId Campaign post ID.
     */
    public static function recordOpen(int $subscriberId, int $campaignPostId): void
    {
        $metaKey = 'opened_' . $campaignPostId;
        if (get_post_meta($subscriberId, $metaKey, true)) {
            return;
        }
        $openTime = time();
        update_post_meta($subscriberId, $metaKey, $openTime);
        $current = (int) get_post_meta($campaignPostId, 'emailsOpened', true);
        update_post_meta($campaignPostId, 'emailsOpened', $current + 1);
        add_post_meta($campaignPostId, 'open_time', $openTime, false);
    }

    public static function updateCounters(object $campaign, int $emailsSent, int $emailsFailed, int $emailsSkipped, int $emailsUnsubed): void
    {

        $campaignPostId = $campaign->id;
        update_post_meta($campaignPostId, 'emailsSend', $emailsSent);
        update_post_meta($campaignPostId, 'emailsFailed', $emailsFailed);
        update_post_meta($campaignPostId, 'emailsSkipped', $emailsSkipped);
        update_post_meta($campaignPostId, 'emailsUnsubed', $emailsUnsubed);
    }

    /**
     * Returns the current email-send counters for a campaign.
     *
     * @param object $campaign Campaign object with an id property.
     * @return object Object with emailsSend, emailsFailed, emailsSkipped, emailsUnsubed, emailsNewlyUnsubed.
     */
    public static function getCounters(object $campaign): object
    {
        return (object)[
            'emailsSend' => get_post_meta($campaign->id, 'emailsSend', true),
            'emailsFailed' => get_post_meta($campaign->id, 'emailsFailed', true),
            'emailsSkipped' => get_post_meta($campaign->id, 'emailsSkipped', true),
            'emailsUnsubed' => get_post_meta($campaign->id, 'emailsUnsubed', true),
            'emailsNewlyUnsubed' => get_post_meta($campaign->id, 'emailsNewlyUnsubed', true) ?? 0,
        ];
    }

    /**
     * Increments the newly-unsubscribed counter and appends the current timestamp for attribution.
     *
     * @param int $campaignPostId Campaign post ID.
     */
    public static function incrementNewlyUnsubed(int $campaignPostId): void
    {
        $campaign = self::getCampaignById($campaignPostId);
        if ($campaign) {
            $current = (int)($campaign->emailsNewlyUnsubed ?? 0);
            update_post_meta($campaignPostId, 'emailsNewlyUnsubed', $current + 1);
            add_post_meta($campaignPostId, 'unsub_time', time(), false);
        }
    }

    /** Post meta on a campaign: one row per subscriber who clicked anything in it. */
    const CLICKED_BY_META = 'clicked_by';

    /** Post meta on a campaign: one row per subscriber and link they clicked. */
    const CLICKED_LINK_META = 'clicked_link';

    /**
     * Records a link click for a campaign URL, updating all three click counters.
     *
     * Always increments linksClickedTotal. uniqueUserClicks counts a subscriber's first
     * click in the campaign, linksClicked (and the per-URL count) a subscriber's first
     * click on that URL.
     *
     * Who already clicked what is kept on the campaign, not in a PHP session: the link
     * itself names the subscriber, so the answer does not depend on which browser they
     * use, and no page needs a session cookie (which keeps it out of any page cache).
     * resetCounters() clears it along with the counters.
     *
     * @param string $campaignHash   Campaign identifier hash.
     * @param string $url            The URL that was clicked.
     * @param string $subscriberHash Subscriber identifier hash.
     * @return array{found: bool, firstInCampaign: bool} Whether the campaign exists, and
     *               whether this was the subscriber's first click in it.
     */
    public static function linkCLicked(string $campaignHash, string $url, string $subscriberHash): array
    {
        $campaign = self::getCampaignByHash($campaignHash);

        if (!$campaign) {
            Logs::addLog('Campaign not found', 'Campaign not found', ['campaignHash' => $campaignHash, 'url' => $url]);
            return ['found' => false, 'firstInCampaign' => false];
        }

        $currentCountTotal = ( int )$campaign->linksClickedTotal ?? 0;
        update_post_meta($campaign->id, 'linksClickedTotal', $currentCountTotal + 1);

        $firstInCampaign = self::markOnce($campaign->id, self::CLICKED_BY_META, $subscriberHash);
        if ($firstInCampaign) {
            $currentUniqueUsers = ( int )$campaign->uniqueUserClicks ?? 0;
            update_post_meta($campaign->id, 'uniqueUserClicks', $currentUniqueUsers + 1);
        }

        if (!self::markOnce($campaign->id, self::CLICKED_LINK_META, md5($subscriberHash . '|' . $url))) {
            return ['found' => true, 'firstInCampaign' => $firstInCampaign];
        }

        $currentCount = ( int )$campaign->linksClicked ?? 0;
        update_post_meta($campaign->id, 'linksClicked', $currentCount + 1);

        $links = $campaign->links;
        if (isset($links[$url])) {
            $links[$url] = (int)$links[$url] + 1;
        } else {
            $links[$url] = 1;
        }
        update_post_meta($campaign->id, 'links', json_encode($links));

        add_post_meta($campaign->id, 'click_time', time(), false);

        return ['found' => true, 'firstInCampaign' => $firstInCampaign];
    }

    /**
     * Adds $value under $key on the campaign unless it is already there.
     *
     * @return bool True when it was not there before (the first time).
     */
    private static function markOnce(int $campaignPostId, string $key, string $value): bool
    {
        global $wpdb;

        $seen = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s AND meta_value = %s LIMIT 1",
            $campaignPostId,
            $key,
            $value
        ));

        if ($seen) {
            return false;
        }

        add_post_meta($campaignPostId, $key, $value, false);

        return true;
    }

    /**
     * Returns click counts grouped by day of week for a single campaign.
     *
     * @param int $campaignPostId Campaign post ID.
     * @return array Map of weekday name to click count.
     */
    public static function getClickTimesByDayOfWeek(int $campaignPostId, int $from = 0, int $to = 0): array
    {
        $campaign = self::getCampaignById($campaignPostId);
        if (!$campaign) {
            return [];
        }

        $clickTimes = self::timesWithin(get_post_meta($campaign->id, 'click_time', false), $from, $to);

        if (empty($clickTimes)) {
            return [
                'Monday' => 0,
                'Tuesday' => 0,
                'Wednesday' => 0,
                'Thursday' => 0,
                'Friday' => 0,
                'Saturday' => 0,
                'Sunday' => 0
            ];
        }

        $dayStats = [
            'Monday' => 0,
            'Tuesday' => 0,
            'Wednesday' => 0,
            'Thursday' => 0,
            'Friday' => 0,
            'Saturday' => 0,
            'Sunday' => 0
        ];

        foreach ($clickTimes as $timestamp) {
            $dayOfWeek = date('l', (int)$timestamp);
            if (isset($dayStats[$dayOfWeek])) {
                $dayStats[$dayOfWeek]++;
            }
        }

        return $dayStats;
    }

    /**
     * Returns aggregated click counts grouped by day of week across the last N campaigns.
     *
     * @param int $limit Number of recent campaigns to include (default 12).
     * @return array Map of weekday name to total click count.
     */
    public static function getClickTimesByDayOfWeekForLastCampaigns(int $limit = 12): array
    {
        $campaigns = self::getLastCampaigns($limit);

        $dayStats = [
            'Monday' => 0,
            'Tuesday' => 0,
            'Wednesday' => 0,
            'Thursday' => 0,
            'Friday' => 0,
            'Saturday' => 0,
            'Sunday' => 0
        ];

        foreach ($campaigns as $campaign) {
            $clickTimes = get_post_meta($campaign->id, 'click_time', false);
            if (!empty($clickTimes)) {
                foreach ($clickTimes as $timestamp) {
                    $dayOfWeek = date('l', (int)$timestamp);
                    if (isset($dayStats[$dayOfWeek])) {
                        $dayStats[$dayOfWeek]++;
                    }
                }
            }
        }

        return $dayStats;
    }

    /**
     * Returns click counts grouped by hour of day (0–23) for a single campaign.
     *
     * @param int $campaignPostId Campaign post ID.
     * @return array Map of hour integer to click count.
     */
    public static function getClickTimesByHourOfDay(int $campaignPostId, int $from = 0, int $to = 0): array
    {
        $campaign = self::getCampaignById($campaignPostId);
        if (!$campaign) {
            return [];
        }

        $clickTimes = self::timesWithin(get_post_meta($campaign->id, 'click_time', false), $from, $to);


        if (empty($clickTimes)) {
            $hourStats = [];
            for ($i = 0; $i < 24; $i++) {
                $hourStats[$i] = 0;
            }
            return $hourStats;
        }

        $hourStats = [];
        for ($i = 0; $i < 24; $i++) {
            $hourStats[$i] = 0;
        }

        foreach ($clickTimes as $timestamp) {
            $hour = (int)date('G', (int)$timestamp);
            if (isset($hourStats[$hour])) {
                $hourStats[$hour]++;
            }
        }

        return $hourStats;
    }

    /**
     * Returns aggregated click counts grouped by hour of day across the last N campaigns.
     *
     * @param int $limit Number of recent campaigns to include (default 12).
     * @return array Map of hour integer (0–23) to total click count.
     */
    public static function getClickTimesByHourOfDayForLastCampaigns(int $limit = 12): array
    {
        $campaigns = self::getLastCampaigns($limit);

        $hourStats = [];
        for ($i = 0; $i < 24; $i++) {
            $hourStats[$i] = 0;
        }

        foreach ($campaigns as $campaign) {
            $clickTimes = get_post_meta($campaign->id, 'click_time', false);
            if (!empty($clickTimes)) {
                foreach ($clickTimes as $timestamp) {
                    $hour = (int)date('G', (int)$timestamp);
                    if (isset($hourStats[$hour])) {
                        $hourStats[$hour]++;
                    }
                }
            }
        }

        return $hourStats;
    }

    /**
     * Returns open counts grouped by hour of day (0–23) for a single campaign.
     *
     * @param int $campaignPostId Campaign post ID.
     * @return array Map of hour integer to open count.
     */
    public static function getOpenTimesByHourOfDay(int $campaignPostId, int $from = 0, int $to = 0): array
    {
        $hourStats = [];
        for ($i = 0; $i < 24; $i++) {
            $hourStats[$i] = 0;
        }

        $openTimes = self::timesWithin(get_post_meta($campaignPostId, 'open_time', false), $from, $to);
        foreach ($openTimes as $timestamp) {
            $hour = (int) date('G', (int) $timestamp);
            if (isset($hourStats[$hour])) {
                $hourStats[$hour]++;
            }
        }

        return $hourStats;
    }

    /**
     * Returns open counts grouped by day of week for a single campaign.
     *
     * @param int $campaignPostId Campaign post ID.
     * @return array Map of weekday name to open count.
     */
    public static function getOpenTimesByDayOfWeek(int $campaignPostId, int $from = 0, int $to = 0): array
    {
        $dayStats = [
            'Monday'    => 0,
            'Tuesday'   => 0,
            'Wednesday' => 0,
            'Thursday'  => 0,
            'Friday'    => 0,
            'Saturday'  => 0,
            'Sunday'    => 0,
        ];

        $openTimes = self::timesWithin(get_post_meta($campaignPostId, 'open_time', false), $from, $to);
        foreach ($openTimes as $timestamp) {
            $dayOfWeek = date('l', (int) $timestamp);
            if (isset($dayStats[$dayOfWeek])) {
                $dayStats[$dayOfWeek]++;
            }
        }

        return $dayStats;
    }

    /**
     * Returns campaign start counts grouped by day of week for the last N campaigns.
     *
     * Used alongside getClickTimesByDayOfWeekForLastCampaigns() to compute the activity rating.
     *
     * @param int $limit Number of recent campaigns to include (default 12).
     * @return array Map of weekday name to campaign start count.
     */
    /**
     * The send date of each of the last N campaigns, in the order getLastCampaigns()
     * returns them (newest first): labels for the per-campaign charts.
     *
     * @return string[]
     */
    public static function getLastCampaignLabels(int $limit): array
    {
        $labels = [];

        foreach (self::getLastCampaigns($limit) as $campaign) {
            $started = (int) ($campaign->campaignStarted ?? 0);
            $labels[] = $started ? wp_date('d.m.Y', $started) : (string) $campaign->post_title;
        }

        return $labels;
    }

    /**
     * Clicks per 100 e-mails sent, averaged per weekday the campaign went out.
     *
     * The question the weekday chart is there to answer is which day to send
     * on. Counting clicks by the day they happen cannot: most clicks come in
     * the first 24 hours, so the busiest day is simply the send day, and one
     * big campaign makes its weekday look best. Comparing campaigns by their
     * send day, each by its own rate, can.
     *
     * @return array<string, array{campaigns: int, rate: float}> Monday..Sunday.
     */
    public static function getClickRateBySendWeekday(int $limit = 12): array
    {
        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $rates = array_fill_keys($days, []);

        foreach (self::getLastCampaigns($limit) as $campaign) {
            $started = (int) ($campaign->campaignStarted ?? 0);
            $sent = (int) ($campaign->emailsSend ?? 0);

            if (!$started || $sent < 1) {
                continue;
            }

            $clicks = count((array) get_post_meta($campaign->id, 'click_time', false));
            // DateTime::format, not wp_date(): wp_date() translates the day
            // name, and the keys here are the English ones.
            $day = (new \DateTimeImmutable('@' . $started))->setTimezone(wp_timezone())->format('l');
            $rates[$day][] = $clicks / $sent * 100;
        }

        $result = [];
        foreach ($rates as $day => $list) {
            $result[$day] = [
                'campaigns' => count($list),
                'rate' => $list ? round(array_sum($list) / count($list), 1) : 0.0,
            ];
        }

        return $result;
    }

    /** Labels of the click-delay buckets, index 0..8. */
    public static function clickDelayLabels(): array
    {
        return [
            __('Same day', 'mawiblah'),
            __('1 day later', 'mawiblah'),
            __('2 days', 'mawiblah'),
            __('3 days', 'mawiblah'),
            __('4 days', 'mawiblah'),
            __('5 days', 'mawiblah'),
            __('6 days', 'mawiblah'),
            __('7 days', 'mawiblah'),
            __('More than 7 days', 'mawiblah'),
        ];
    }

    /**
     * Clicks of one campaign counted by how many calendar days after the send
     * they came: 0 = the send day, 1..7, and 8 = more than 7 days later.
     *
     * Calendar days in the site's time zone, so a click at 23:00 on the send
     * day and one at 07:00 the next morning land in different buckets.
     *
     * @return int[] Nine counts.
     */
    public static function getClickDelayCounts(object $campaign): array
    {
        $buckets = array_fill(0, 9, 0);
        $started = (int) ($campaign->campaignStarted ?? 0);

        if (!$started) {
            return $buckets;
        }

        $zone = wp_timezone();
        $sendDay = (new \DateTimeImmutable('@' . $started))->setTimezone($zone)->setTime(0, 0);

        foreach ((array) get_post_meta($campaign->id, 'click_time', false) as $time) {
            $time = (int) $time;
            if ($time < $started) {
                continue;
            }

            $clickDay = (new \DateTimeImmutable('@' . $time))->setTimezone($zone)->setTime(0, 0);
            $days = (int) $sendDay->diff($clickDay)->days;
            $buckets[min($days, 8)]++;
        }

        return $buckets;
    }

    /**
     * Share of clicks (%) per delay bucket across the last N campaigns, each
     * campaign weighted the same, so one large send does not set the shape.
     *
     * @return float[] Nine percentages.
     */
    public static function getClickDelayShares(int $limit = 12): array
    {
        $sums = array_fill(0, 9, 0.0);
        $counted = 0;

        foreach (self::getLastCampaigns($limit) as $campaign) {
            $counts = self::getClickDelayCounts($campaign);
            $total = array_sum($counts);

            if ($total < 1) {
                continue;
            }

            foreach ($counts as $i => $count) {
                $sums[$i] += $count / $total * 100;
            }
            $counted++;
        }

        return array_map(static fn($sum) => $counted ? round($sum / $counted, 1) : 0.0, $sums);
    }

    public static function getCampaignStartTimesByDayOfWeek(int $limit = 12): array
    {
        $campaigns = self::getLastCampaigns($limit);

        $dayStats = [
            'Monday' => 0,
            'Tuesday' => 0,
            'Wednesday' => 0,
            'Thursday' => 0,
            'Friday' => 0,
            'Saturday' => 0,
            'Sunday' => 0
        ];

        foreach ($campaigns as $campaign) {
            if (!empty($campaign->campaignStarted)) {
                $dayOfWeek = date('l', (int)$campaign->campaignStarted);
                if (isset($dayStats[$dayOfWeek])) {
                    $dayStats[$dayOfWeek]++;
                }
            }
        }

        return $dayStats;
    }

    /**
     * Starts the test phase: syncs unsubscribe status, records the start timestamp, and resets counters.
     *
     * @param int $campaignPostId Campaign post ID.
     */
    public static function testStart(int $campaignPostId): void
    {
        Subscribers::syncUnsubscribeStatus();
        update_post_meta($campaignPostId, 'testStarted', time());
        self::resetCounters($campaignPostId);
    }

    /**
     * Records the test phase completion timestamp.
     *
     * @param int $campaignPostId Campaign post ID.
     */
    public static function testFinish(int $campaignPostId): void
    {
        update_post_meta($campaignPostId, 'testFinished', time());
    }

    /**
     * Approves the test phase, allowing the campaign to proceed to full send.
     *
     * @param int $campaignPostId Campaign post ID.
     */
    public static function testApprove(int $campaignPostId): void
    {
        update_post_meta($campaignPostId, 'testApproved', time());
    }

    /**
     * Clears all test-phase timestamps so the campaign can be re-tested from scratch.
     *
     * @param int $campaignPostId Campaign post ID.
     */
    public static function testReset(int $campaignPostId): void
    {
        update_post_meta($campaignPostId, 'testStarted', false);
        update_post_meta($campaignPostId, 'testFinished', false);
        update_post_meta($campaignPostId, 'testApproved', false);
        Subscribers::resetTestSent($campaignPostId);
    }

    /**
     * Starts the full campaign send: resets counters and records the start timestamp.
     *
     * Guard: does nothing if campaignStarted is already set, preventing double-start.
     *
     * @param int $campaignPostId Campaign post ID.
     */
    public static function campaignStart(int $campaignPostId): void
    {
        $campaign = self::getCampaignById($campaignPostId);
        if ($campaign && !$campaign->campaignStarted) {
            self::resetCounters($campaignPostId);
            update_post_meta($campaignPostId, 'campaignStarted', time());
        }
    }

    /**
     * Counts unique subscriber emails across all campaign audiences.
     * Used to populate the totalSubscribers denominator on the progress page.
     *
     * @param object $campaign Campaign object.
     * @return int Unique subscriber count.
     */
    public static function countUniqueSubscribers(object $campaign): int
    {
        $seen = [];
        foreach ($campaign->audiences ?? [] as $audienceId) {
            $subscribers = Subscribers::getSubscribersByAudience((int) $audienceId);
            foreach ($subscribers as $subscriber) {
                $seen[trim(strtolower($subscriber->email))] = true;
            }
        }
        return count($seen);
    }

    /**
     * Starts a background (cron-driven) send: marks the campaign started, sets backgroundStarted,
     * and snapshots the total unique subscriber count for progress display.
     *
     * @param int $campaignPostId Campaign post ID.
     */
    public static function backgroundSendStart(int $campaignPostId): void
    {
        self::campaignStart($campaignPostId);
        update_post_meta($campaignPostId, 'backgroundStarted', time());
        delete_post_meta($campaignPostId, CronSend::LAST_ACTIVITY_META);
        delete_post_meta($campaignPostId, CronSend::STALL_REPORTED_META);
        $campaign = self::getCampaignById($campaignPostId);
        if ($campaign) {
            update_post_meta($campaignPostId, 'totalSubscribers', self::countUniqueSubscribers($campaign));
        }
    }

    /**
     * Stops a background send: clears backgroundStarted.
     *
     * @param int $campaignPostId Campaign post ID.
     */
    public static function backgroundSendStop(int $campaignPostId): void
    {
        delete_post_meta($campaignPostId, 'backgroundStarted');
        delete_post_meta($campaignPostId, CronSend::LAST_ACTIVITY_META);
        delete_post_meta($campaignPostId, CronSend::STALL_REPORTED_META);
    }

    /**
     * Records the campaign send completion timestamp.
     *
     * @param int $campaignPostId Campaign post ID.
     */
    public static function campaignFinish(int $campaignPostId): void
    {
        update_post_meta($campaignPostId, 'campaignFinished', time());

        /**
         * Fires when a campaign's send is over, however it was started.
         *
         * @param int $campaignPostId The campaign that finished.
         */
        do_action('mawiblah_campaign_finished', $campaignPostId);
    }

    /**
     * Zeros all email-send and click counters for a campaign.
     *
     * Called at the start of each test phase and production send to ensure a clean slate.
     *
     * @param int $campaignPostId Campaign post ID.
     */
    public static function resetCounters(int $campaignPostId): void
    {
        update_post_meta($campaignPostId, 'emailsSend', 0);
        update_post_meta($campaignPostId, 'emailsFailed', 0);
        update_post_meta($campaignPostId, 'emailsSkipped', 0);
        update_post_meta($campaignPostId, 'emailsUnsubed', 0);
        update_post_meta($campaignPostId, 'emailsNewlyUnsubed', 0);
        update_post_meta($campaignPostId, 'linksClicked', 0);
        update_post_meta($campaignPostId, 'linksClickedTotal', 0);
        update_post_meta($campaignPostId, 'uniqueUserClicks', 0);
        delete_post_meta($campaignPostId, self::CLICKED_BY_META);
        delete_post_meta($campaignPostId, self::CLICKED_LINK_META);
    }

    /**
     * Returns raw email-send and click stats for a campaign, formatted for bar-chart templates.
     *
     * Each stat key maps to an array of numeric values (one element per campaign in the input).
     *
     * @param object $campaign Campaign object with meta attached.
     * @return array<string, int[]> Map of STAT_* constant to single-element numeric array.
     */
    public static function getStatsForCampaign(object $campaign): array
    {
        $lastCampaigns = [$campaign];

        $skipped = [];
        $sent = [];
        $unsubscribed = [];
        $newlyUnsubscribed = [];
        $failed = [];
        $uniqueUsers = [];
        $linksClicked = [];
        $emailsOpened = [];

        foreach ($lastCampaigns as $lastCampaign) {
            $skipped[] = is_numeric($lastCampaign->emailsSkipped) ? $lastCampaign->emailsSkipped : 0;
            $sent[] = is_numeric($lastCampaign->emailsSend) ? $lastCampaign->emailsSend : 0;
            $unsubscribed[] = is_numeric($lastCampaign->emailsUnsubed) ? $lastCampaign->emailsUnsubed : 0;
            $newlyUnsubscribed[] = is_numeric($lastCampaign->emailsNewlyUnsubed) ? $lastCampaign->emailsNewlyUnsubed : 0;
            $failed[] = is_numeric($lastCampaign->emailsFailed) ? $lastCampaign->emailsFailed : 0;
            $uniqueUsers[] = is_numeric($lastCampaign->uniqueUserClicks) ? $lastCampaign->uniqueUserClicks : 0;
            $linksClicked[] = is_numeric($lastCampaign->linksClicked) ? $lastCampaign->linksClicked : 0;
            $emailsOpened[] = $lastCampaign->emailsOpened;
        }

        return [
            self::STAT_SKIPPED => $skipped,
            self::STAT_SENT => $sent,
            self::STAT_UNSUBSCRIBED => $unsubscribed,
            self::STAT_NEWLY_UNSUBSCRIBED => $newlyUnsubscribed,
            self::STAT_FAILED => $failed,
            self::STAT_UNIQUE_USERS => $uniqueUsers,
            self::STAT_LINKS_CLICKED => $linksClicked,
            self::STAT_EMAILS_OPENED => $emailsOpened,
        ];
    }

    /**
     * Returns percentage-based conversion stats for a campaign, formatted for bar-chart templates.
     *
     * Normalises each stat as a percentage of total attempted sends to allow comparison across
     * campaigns with different list sizes.
     *
     * @param object $campaign Campaign object with meta attached.
     * @return array<string, float[]> Map of STAT_* constant to single-element percentage array.
     */
    public static function getConversionStatsForCampaign(object $campaign): array
    {
        $lastCampaigns = [$campaign];

        $skipped = [];
        $sent = [];
        $unsubscribed = [];
        $newlyUnsubscribed = [];
        $failed = [];
        $uniqueUsers = [];
        $linksClicked = [];
        $emailsOpened = [];

        foreach ($lastCampaigns as $lastCampaign) {

            $totalLinksCount = $lastCampaign->links ? count($lastCampaign->links) : 1;
            $skip = is_numeric($lastCampaign->emailsSkipped) ? $lastCampaign->emailsSkipped : 0;
            $sentCount = is_numeric($lastCampaign->emailsSend) ? $lastCampaign->emailsSend : 0;
            $newlyUnsubscribedCount = is_numeric($lastCampaign->emailsNewlyUnsubed) ? $lastCampaign->emailsNewlyUnsubed : 0;
            $failedCount = is_numeric($lastCampaign->emailsFailed) ? $lastCampaign->emailsFailed : 0;
            $uniqueUsersCount = is_numeric($lastCampaign->uniqueUserClicks) ? $lastCampaign->uniqueUserClicks : 0;
            $linksClickedCount = is_numeric($lastCampaign->linksClicked) ? $lastCampaign->linksClicked : 0;
            $emailsOpenedCount = is_numeric($lastCampaign->emailsOpened) ? (int)$lastCampaign->emailsOpened : 0;
            $total = $skip + $sentCount + $failedCount;
            $total = $total === 0 ? 1 : $total;
            $unsubed = is_numeric($lastCampaign->emailsUnsubed) ? $lastCampaign->emailsUnsubed : 0;
            $skipped[] = round($skip/$total*100,2);
            $sent[] = round($sentCount/$total*100,2);
            $unsubscribed[] = round($unsubed/($total+$unsubed)*100,2);
            $newlyUnsubscribed[] = round($newlyUnsubscribedCount/$total*100, 2);
            $failed[] = round($failedCount/$total*100,2);
            $uniqueUsers[] = round($uniqueUsersCount/$total*100,2);
            $linksClicked[] = round($linksClickedCount/($totalLinksCount*$total)*100,2);
            // The counters come out of post meta as strings, and "0" === 0 is false.
            $emailsOpened[] = round($emailsOpenedCount / max(1, (int) $sentCount) * 100, 2);
        }

        return [
            self::STAT_SKIPPED => $skipped,
            self::STAT_SENT => $sent,
            self::STAT_UNSUBSCRIBED => $unsubscribed,
            self::STAT_NEWLY_UNSUBSCRIBED => $newlyUnsubscribed,
            self::STAT_FAILED => $failed,
            self::STAT_UNIQUE_USERS => $uniqueUsers,
            self::STAT_LINKS_CLICKED => $linksClicked,
            self::STAT_EMAILS_OPENED => $emailsOpened,
        ];
    }

    /**
     * Returns raw email-send stats for the last N campaigns, formatted for dashboard bar charts.
     *
     * @param int $limit Number of recent campaigns to include.
     * @return array<string, int[]> Map of STAT_* constant to array of values (one per campaign).
     */
    public static function getDataForDashBoard(int $limit): array
    {
        $lastCampaigns = Campaigns::getLastCampaigns($limit);

        $skipped = [];
        $sent = [];
        $unsubscribed = [];
        $newlyUnsubscribed = [];
        $failed = [];
        $uniqueUsers = [];
        $linksClicked = [];

        foreach ($lastCampaigns as $lastCampaign) {
            $skipped[] = is_numeric($lastCampaign->emailsSkipped) ? $lastCampaign->emailsSkipped : 0;
            $sent[] = is_numeric($lastCampaign->emailsSend) ? $lastCampaign->emailsSend : 0;
            $unsubscribed[] = is_numeric($lastCampaign->emailsUnsubed) ? $lastCampaign->emailsUnsubed : 0;
            $newlyUnsubscribed[] = is_numeric($lastCampaign->emailsNewlyUnsubed) ? $lastCampaign->emailsNewlyUnsubed : 0;
            $failed[] = is_numeric($lastCampaign->emailsFailed) ? $lastCampaign->emailsFailed : 0;
            $uniqueUsers[] = is_numeric($lastCampaign->uniqueUserClicks) ? $lastCampaign->uniqueUserClicks : 0;
            $linksClicked[] = is_numeric($lastCampaign->linksClicked) ? $lastCampaign->linksClicked : 0;
        }

        return [
            self::STAT_SKIPPED => $skipped,
            self::STAT_SENT => $sent,
            self::STAT_UNSUBSCRIBED => $unsubscribed,
            self::STAT_NEWLY_UNSUBSCRIBED => $newlyUnsubscribed,
            self::STAT_FAILED => $failed,
            self::STAT_UNIQUE_USERS => $uniqueUsers,
            self::STAT_LINKS_CLICKED => $linksClicked,
        ];
    }

    /**
     * Returns percentage-based conversion stats for the last N campaigns, formatted for dashboard bar charts.
     *
     * @param int $limit Number of recent campaigns to include.
     * @return array<string, float[]> Map of STAT_* constant to array of percentages (one per campaign).
     */
    public static function getDataForDashBoardConversionRate(int $limit): array
    {
        $lastCampaigns = Campaigns::getLastCampaigns($limit);

        $skipped = [];
        $sent = [];
        $unsubscribed = [];
        $newlyUnsubscribed = [];
        $failed = [];
        $uniqueUsers = [];
        $linksClicked = [];

        foreach ($lastCampaigns as $lastCampaign) {

            $totalLinksCount = $lastCampaign->links ? count($lastCampaign->links) : 1;
            $skip = is_numeric($lastCampaign->emailsSkipped) ? $lastCampaign->emailsSkipped : 0;
            $sentCount = is_numeric($lastCampaign->emailsSend) ? $lastCampaign->emailsSend : 0;
            $newlyUnsubscribedCount = is_numeric($lastCampaign->emailsNewlyUnsubed) ? $lastCampaign->emailsNewlyUnsubed : 0;
            $failedCount = is_numeric($lastCampaign->emailsFailed) ? $lastCampaign->emailsFailed : 0;
            $uniqueUsersCount = is_numeric($lastCampaign->uniqueUserClicks) ? $lastCampaign->uniqueUserClicks : 0;
            $linksClickedCount = is_numeric($lastCampaign->linksClicked) ? $lastCampaign->linksClicked : 0;
            $total = $skip + $sentCount + $failedCount;
            $total = $total === 0 ? 1 : $total;
            $unsubed = is_numeric($lastCampaign->emailsUnsubed) ? $lastCampaign->emailsUnsubed : 0;
            $skipped[] = round($skip/$total*100,2);
            $sent[] = round($sentCount/$total*100,2);
            $unsubscribed[] = round($unsubed/($total+$unsubed)*100,2);
            $newlyUnsubscribed[] = round($newlyUnsubscribedCount/$total*100, 2);
            $failed[] = round($failedCount/$total*100,2);
            $uniqueUsers[] = round($uniqueUsersCount/$total*100,2);
            $linksClicked[] = round($linksClickedCount/($totalLinksCount*$total)*100,2);
        }

        return [
            self::STAT_SKIPPED => $skipped,
            self::STAT_SENT => $sent,
            self::STAT_UNSUBSCRIBED => $unsubscribed,
            self::STAT_NEWLY_UNSUBSCRIBED => $newlyUnsubscribed,
            self::STAT_FAILED => $failed,
            self::STAT_UNIQUE_USERS => $uniqueUsers,
            self::STAT_LINKS_CLICKED => $linksClicked,
        ];
    }

    /**
     * Returns monthly unsubscribe counts for the given number of past months.
     *
     * Counts unsubscribe events by reading unsub_time meta entries on campaign posts.
     *
     * @param int $months Number of months to look back (default 12).
     * @return array Map of "Mon YYYY" label to unsubscribe count.
     */
    public static function getUnsubscribeGrowthStats(int $months = 12): array
    {
        $stats = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $date = date('Y-m', strtotime("-$i months"));
            $stats[$date] = 0;
        }

        global $wpdb;
        $subscriberPostType = Subscribers::postType();

        $query = "
            SELECT 
                p.ID,
                pm_time.meta_value as unsub_time,
                pm_last.meta_value as last_interaction
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm_unsub ON p.ID = pm_unsub.post_id
            LEFT JOIN {$wpdb->postmeta} pm_time ON p.ID = pm_time.post_id AND pm_time.meta_key = 'unsub_time'
            LEFT JOIN {$wpdb->postmeta} pm_last ON p.ID = pm_last.post_id AND pm_last.meta_key = 'lastInteraction'
            WHERE p.post_type = %s
            AND pm_unsub.meta_key = 'unsubed' 
            AND pm_unsub.meta_value = '1'
        ";

        $results = $wpdb->get_results($wpdb->prepare($query, $subscriberPostType));

        $cutoff = strtotime("-$months months");

        foreach ($results as $row) {
            $timestamp = $row->unsub_time;
            if (empty($timestamp)) {
                $timestamp = $row->last_interaction;
            }

            if (!empty($timestamp)) {
                if (!is_numeric($timestamp)) {
                    $timestamp = strtotime($timestamp);
                }

                if ($timestamp >= $cutoff) {
                    $ym = date('Y-m', (int)$timestamp);
                    if (isset($stats[$ym])) {
                        $stats[$ym]++;
                    }
                }
            }
        }

        // Format keys for display
        $formattedStats = [];
        foreach ($stats as $ym => $count) {
            $timestamp = strtotime($ym . '-01');
            $label = date_i18n('M Y', $timestamp);
            $formattedStats[$label] = $count;
        }

        return $formattedStats;
    }
}
