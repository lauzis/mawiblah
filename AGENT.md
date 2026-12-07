# MAWIBLAH Plugin - Agent Knowledge Base

## Overview
MAWIBLAH is a WordPress plugin that provides Mailchimp-like functionality for sending email campaigns to subscribers. It's designed for small projects with tight budgets as an alternative to paid email marketing services.

## Project Structure

### Core Classes (`/classes/`)
- **Actions.php** - Handles WordPress actions and admin dashboard widget registration
- **Bounces.php** - Bounced e-mails: each check reads the bounce mailbox from where the last one
  stopped, records a pending bounce per delivery report, and applies it to the subscriber once
  decided. **BounceMailbox.php** is all IMAP access (filters `mawiblah_bounce_mailbox`,
  `mawiblah_bounce_folder`), **BounceImapConnection.php** expunges only the messages it names,
  **BounceParser.php** reads an RFC 3464 delivery status out of a raw message
- **Campaigns.php** - Campaign management and statistics
- **GravityForms.php** - Integration with Gravity Forms for subscriber collection
- **Helpers.php** - Utility functions and URL generators
- **Init.php** - Plugin initialization
- **Import.php** - CSV subscriber import: parsing, preview, row processing
- **Logs.php** - File-based action logging through the shared `lauzis/wp-plugin-packages` logger. Writes daily log files to `{uploads}/mawiblah/logs-{random}/mawiblah-YYYY-MM-DD.log` (`MAWIBLAH_LOG_PATH`; moved from `{uploads}/gae-logs/` in 1.0.55). Public API: `addLog()`, `addError()`, `clearLogs()`, `getLogCount()`, `getLogFiles()`. Enabled when `mawiblah-debug` is `enable-file-log` (or the legacy `enable-db-log`); errors go to Slack when a webhook is set, even with file logging off.
- **Migrations.php** - Versioned data migrations, run on every request against `mawiblah_db_version`
- **Renderer.php** - Template rendering
- **RestRoutes.php** - REST callbacks: `/send-email` (one e-mail of a browser-driven send), `/background-progress`, `/get-html-template` (the template loopback), `/open` (tracking pixel), `/test`. Routes are registered in `Init::setup_api_routes()`
- **Secrets.php** - Keeps a setting encrypted at rest with a key from the wp-config.php salts (the bounce mailbox password)
- **Settings.php** - Plugin settings management; includes `recaptchaReady()` for safe reCAPTCHA gate.
  Fields come from `config/settings.json`; a select only offers the values listed there, and a stored
  value not among them reads back as the default -- keep a getter's comparison and the field's options
  in step (`SettingsSchemaTest`)
- **SetupNotice.php** - The admin notice listing what is still to set up, through the shared package; dismissed per user and version
- **ShortCodes.php** - WordPress shortcode handlers including `[mawiblah_subscribe_form]` and the built-in send-condition shortcode `[mawiblah_new_posts_since_last_sent campaign_id="N"]`
- **Subscribers.php** - Subscriber management, audience taxonomy, audience hash generation
- **SubscriptionForm.php** - Subscription form rendering, REST `/subscribe` endpoint, re-subscribe flow, programmatic `subscribeByEmail()`
- **Subscription form captcha** - `Settings::recaptchaVersion()` answers
  `disabled`, `v2` or `v3`. v2 renders the checkbox and the browser sends what
  the visitor ticked; v3 renders nothing and fetches a token on submit, and the
  answer has to score at least 0.5. `'enabled'`, the value from when v3 was the
  only option, is migrated to `'v3'` in 1.0.40 -- Carbon Fields returns a
  select's default for any value not in its options, so leaving it would have
  read as *disabled*
- **Skips vs sends** - `Subscribers::sentEmail()` records the campaign *and* stamps
  `lastInteraction`; `markCampaignProcessed()` only records the campaign. Every
  skip path uses the latter -- stamping an interaction for an e-mail nobody
  received restarted the do-not-disturb window on each attempt, so a quiet
  subscriber could never come out of it (fixed in 1.0.48). Each skip is logged
  with its reason.
- **`mawiblah_recaptcha_pre_verify`** - return true/false to decide the
  subscription form's captcha outright, null to let it proceed. The self-tests
  use it so the suite passes on a site with reCAPTCHA on, without touching the
  site's settings.
- **Run history** - each schedule keeps its last `Scheduler::HISTORY_LIMIT` (50)
  runs, test runs included, in `run_history` post meta and shows them on its edit screen: started,
  finished, how long it took, the campaign, and sent/failed/skipped/unsubscribed.
  A campaign's own counters are overwritten by every later send, so a run has to
  be recorded when it happens or it is lost. `startRun()` opens an entry,
  `finishRun()` closes it from the `mawiblah_campaign_finished` action -- which
  fires however the send was started -- and `recordSkippedRun()` records an
  occurrence that came due and refused, with the reason.
- **Scheduler / SchedulerCron** - A scheduler is its own post (`campaign_id`,
  `status`, `schedule_type` once|daily|weekly|monthly, `send_time`, `send_day`,
  `send_date`, `next_send`, `end_date`, `override_dnd`, `dnd_threshold`, `test_run`,
  `test_run_days`, `test_run_for`). One WP-Cron event,
  `mawiblah_scheduler_check`, runs at the interval in settings and walks every
  active scheduler: past `next_send` and the campaign is reset, background-sent
  and `next_send` advanced (or the scheduler marked `completed` for a one-off).
  A send is skipped when the campaign is not test-approved, when the campaign's
  `send_condition_shortcode` returns nothing or is not a registered shortcode, and when a previous send is still
  running -- **started and not finished**, both halves. Reading
  `backgroundStarted` alone retired a schedule for ever the first time that flag
  outlived its send (fixed in 1.0.41)
- **Run campaigns** (1.1.9) - each occurrence is sent as a campaign of its own:
  `Scheduler::prepareRunCampaign()` copies the schedule's campaign (title `Source — Y-m-d H:i`,
  meta `scheduler_id`, `source_campaign_id`, `scheduled_for`, `testApproved` from the source),
  made by the test run and re-synced until it starts sending; the schedule keeps it in
  `run_campaign_id`, then `last_run_campaign_id` once sent (`runSent()`). The source campaign is
  never sent or reset by a schedule (`resetCampaignForResend()` and `rerender_on_recurring` are no
  longer used by it). `finishRun()` finds the schedule by the run's `scheduler_id`, falling back to
  `campaign_id` for runs started before 1.1.9. A refused occurrence deletes its unsent copy
  (`discardPreparedRun()`). `Campaigns::lastFinished()` is the newest finish of a campaign and its
  runs -- what "since the last send" means for a scheduled campaign.
- **Next-send overrides** (1.1.9) - `next_subject`, `next_content_title`, `next_content` on the
  schedule (`setNextOverrides()`; content through `wp_kses_post`) replace the source's on the run
  campaign and are cleared by `runSent()`. Kept through occurrences that do not send.
- **Scheduled test run** - with `test_run` on (the default, also for schedules saved
  before it existed), `SchedulerCron::maybeRunTest()` sends the campaign to its testers
  `test_run_days` before `next_send` via `CronSend::sendTestRun()`, once per occurrence
  (`test_run_for`, written before sending). It must not disturb the real send: no counters,
  no campaign state, `sent_test_{id}` only and **no `lastInteraction` stamp** -- a stamp would
  put the testers inside the do-not-disturb window for the send they previewed. A failed test
  e-mail is logged, not passed to `sentEmailFailed()`, which writes the real-send key.
  Recorded with `Scheduler::recordTestRun()` (`test` => true, `test_for`); `finishRun()`
  closes the newest *non-test* entry
- **Send test e-mail** (1.1.13) - the box on the schedule edit screen (`scheduler-send-test`
  action) calls `Scheduler::sendTestEmail()`: the next occurrence's run campaign
  (`prepareRunCampaign()`) for an active schedule with a send ahead, else the source campaign,
  sent by `CronSend::sendTestEmail()` to one address. Changes nothing: status restored after
  `lockTemplate()`, no history entry, no sent key, no `lastInteraction`
- **Stalled background sends** - each batch queues the next through one WP-Cron
  event, and a concurrent cron run writing back an older copy of the `cron` option
  can erase it (1.1.6). `CronSend` stamps `backgroundLastActivity` while it works;
  `CronSend::resumeStalled()`, called from every `SchedulerCron::check()`, queues the
  next batch again for a send started, not finished, with nothing queued and idle
  for `STALL_AFTER` (10 min). Idle beyond `RESUME_WITHIN` (1 day) it is logged once
  and left alone. **Do not drop the activity stamp** -- a busy batch has no event
  queued either, and without the stamp it would be sent a second, concurrent batch
- **Per-schedule do-not-disturb** - `override_dnd` + `dnd_threshold` let one
  schedule replace the global threshold. `SchedulerCron::check()` resolves the
  value and writes it to the campaign as `CronSend::DND_OVERRIDE_META`
  (`dnd_threshold_override`) just before the send starts, or deletes that meta
  when the schedule does not override; `CronSend::doNotDisturbThreshold()`
  prefers it over `Settings::dontDisturbThreshold()` and
  `CronSend::clearDoNotDisturbOverride()` removes it when the send finishes.
  **The meta's presence decides, not its truthiness** -- an override of `0` means
  "no do-not-disturb check for this run", not "fall back to the global value".
  `RestRoutes` keeps the global setting: browser-driven sends are not scheduled
  sends
- **Templates.php** - Email template management with child/parent theme override
  support. A theme overrides any letter by name from
  `<theme>/mawiblah/email_templates/<name>.html`; `resubscribe-confirm` is the
  subscription confirmation, and a theme that provides it gets an HTML letter
  with `{{confirm_url}}`, `{{site_name}}` and `{{subscriber_email}}` filled in
  after shortcodes run. Without one, the plain-text default is sent
- **Shipped email templates** - `email_templates/mawiblah-newsletter-template.html`
  is the default letter and renders the latest 3 articles via
  `[mawiblah_newest_articles count="3"]`.
  `email_templates/mawiblah-all-variables-test.html` is a diagnostic letter
  carrying every supported variable exactly once, each wrapped in
  `<li data-mawiblah-marker="<name>">…</li>`. **A shortcode added to
  `ShortCodes::register()` must get a marker here** — `EmailTemplateTest` walks
  `$GLOBALS['shortcode_tags']` and fails on any `mawiblah_` shortcode the
  template does not exercise
- **Tests.php** - In-browser integration test scenarios (button-triggered, self-contained).
  `default-templates` renders the shipped letters and reports any variable left
  unreplaced by its marker name
- **Unsubscribe.php** - Unsubscribe confirmation flow + RFC 8058 one-click REST endpoint (`/unsubscribe`)
- **Visits.php** - Click tracking for campaigns

### Templates (`/templates/`)
- Campaign management templates
- Settings pages
- Unsubscribe pages
- Test pages

## Key Features

### Campaign Management
- Create and manage email campaigns
- Track campaign statistics (emails sent, failed, skipped, unsubscribed)
- Test mode for campaign validation before sending
- Approval workflow (test → approve → send)

### Campaign Statistics
Campaign objects include these meta fields:
- `emailsSend` - Total emails successfully sent
- `emailsFailed` - Total emails that failed to send
- `emailsSkipped` - Total emails skipped (unsubed, doNotDisturb, etc.)
- `emailsUnsubed` - Total unsubscribed users encountered
- `emailsNewlyUnsubed` - Users who unsubscribed during this campaign
- `uniqueUserClicks` - Unique users who clicked any link
- `linksClicked` - Unique link clicks (once per subscriber per URL)
- `linksClickedTotal` - Total link clicks (including duplicates)
- `links` - JSON object with individual URL click counts
- `clicked_by`, `clicked_link` - Who already clicked (subscriber hash; md5 of subscriber hash and URL), one row each; what makes the unique counts unique. Cleared by `resetCounters()`
- `campaignHash` - Unique campaign identifier (MD5 hash)
- `testStarted`, `testFinished`, `testApproved` - Test workflow timestamps
- `campaignStarted`, `campaignFinished` - Campaign execution timestamps

### Counter Update Logic
**Important:** Counters are only updated during actual campaign sends, NOT during:
- Test mode
- When email sending is disabled
- Already sent emails (to avoid double counting)

Counters ARE updated for:
- Successfully sent emails (not in test mode)
- Failed email sends (not in test mode)
- Skipped unsubscribed users (not in test mode)
- Skipped "do not disturb" threshold users (not in test mode)

### Email Sending Flow
1. Campaign is created with title, subject, content, audiences, and template
2. Test mode: Send to testers for validation
3. Approval: Review and approve the campaign
4. Send: Process through all subscribers in selected audiences
5. Tracking: Monitor sent/failed/skipped counts and link clicks

### Key Methods in Campaigns.php

#### Getting Campaigns
```php
Campaigns::getCampaigns() // Get all campaigns
Campaigns::getLastCampaigns(int $limit = 5) // Get recent campaigns (ordered by date DESC)
Campaigns::getCampaignById(int $id) // Get specific campaign
Campaigns::getCampaignByHash(string $campaignHash) // Get by campaign hash ID
```

#### Campaign Statistics
```php
Campaigns::appendMeta($post) // Attaches all stats to campaign object
Campaigns::getCounters($campaign) // Returns email counters object
Campaigns::updateCounters($campaign, $sent, $failed, $skipped, $unsubed) // Updates DB
Campaigns::linkClicked($campaignHash, $url) // Tracks link clicks
```

#### Campaign Workflow
```php
Campaigns::testStart($campaignId)
Campaigns::testFinish($campaignId)
Campaigns::testApprove($campaignId)
Campaigns::testReset($campaignId)
Campaigns::campaignStart($campaignId)
Campaigns::campaignFinish($campaignId)
```

### Subscriber Management
- Import from Gravity Forms entries
- Manual subscriber management
- Unsubscribe functionality
- Import unsubscribed list from Mailchimp
- Track last interaction time
- "Do not disturb" threshold to prevent over-emailing
- Tester flagging for test campaigns

### Email Sending (RestRoutes.php)
Email sending is handled via REST API endpoint `/wp-json/mawiblah/v1/send-email` with:
- Individual email sending (one by one)
- Configurable delay between emails
- Skip logic for:
  - Unsubscribed users
  - Already sent emails
  - "Do not disturb" threshold
  - Non-testers in test mode
  - Disabled email sending (debug mode)
- Success/failure tracking
- Logging for debugging

### Settings
- Time between emails (to avoid server overload)
- "Do not disturb" threshold (minimum time between emails to same subscriber)
- Enable/disable actual email sending (for testing)
- File logging toggle (writes to daily log files, not the database)
- IP-restricted debugging

### Dashboard Widget
The plugin adds a WordPress admin dashboard widget showing:
- Campaign statistics
- Activity rating (clicks against send days)
- Visual graphs for monthly and yearly trends

Widget is registered in `Actions::init()` via:
```php
add_action('wp_dashboard_setup', [Actions::class, 'registerDashboardWidget']);
```

## Technical Details

### WordPress Integration
- Custom post types for campaigns, subscribers
- Uses `wp_mail()` for email sending
- REST API for async email processing
- AJAX for frontend interactions
- WordPress shortcodes for email templates

### Performance Considerations
- Sends emails individually (not batch) - necessary for personalization
- Configurable delays between sends
- Async processing via JavaScript
- Not suitable for 100k+ email lists

### Email Templates
- Shortcode-based template system
- Static placeholders, replaced by `str_replace`:
  - `{campaignHash}` - Campaign identifier
  - `{subscriberHash}` - Subscriber identifier
  - `{email}` - Subscriber email
  - plus the URL-encoded variants `%7BcampaignHash%7D`, `%7BsubscriberHash%7D`, `%7Bemail%7D`
- Shortcodes: no allow-list. `do_shortcode()` runs over the template in `lockTemplate()` and
  again per recipient in `fillTemplate()`, so **any** shortcode registered in WordPress — the
  plugin's, the theme's, a third party's — is evaluated, in the template and in the campaign
  content alike. The second pass is what expands shortcodes carried in by the campaign content.
- `[mawiblah_title]` / `[mawiblah_content]` render the active campaign. `ShortCodes::setCampaign()`
  is called around both `do_shortcode()` passes; without it these fall back to the global post,
  which is not the campaign when a template is rendered outside the loop.
- `[gdlnks_newsletter_title]` and `[gdlnks_newsletter_content]` were site-specific hardcoded
  `str_replace` calls and were removed in 1.0.42 — do not reintroduce per-site tags here.

### Click Tracking
- URLs are tracked per campaign
- Duplicate clicks recognised by subscriber, from the `clicked_by` / `clicked_link` campaign meta -- no PHP session (removed in 1.1.8: it put a cookie on every tracked page and counted the same subscriber again in another browser)
- Stores click timestamps for timing analysis
- Both unique and total click counts


## Documentation Files

| File | Audience | Purpose |
|---|---|---|
| `README.md` | GitHub / developers | Feature overview, comparison table, full changelog (`### --- X.Y.Z ---`) |
| `readme.txt` | WordPress.org | Plugin directory listing, `Stable tag`, short changelog (`= X.Y.Z =`) |
| `DOCUMENTATION.md` | Developers | Architecture, flow diagrams, field references, API docs, REST endpoints |
| `AGENT.md` | AI agent (this file) | Codebase map, dev rules, documentation obligations |
| `templates/help.php` | Site admin (in-plugin) | End-user help page: form usage, settings, template overriding, developer integration |

## Development Guidelines

### Code Style
- WordPress coding standards
- Namespaced under `Mawiblah\`
- Static methods for utility classes
- Minimal comments (code should be self-explanatory)

### Branching (Gitflow)

- **`main`** — production only. Never commit directly. Receives merges from `develop` at release time.
- **`develop`** — integration branch. All feature/fix branches merge here via PR.
- **Feature/fix branches** — branch off `develop`, merge back to `develop`.
  - Name branches descriptively: `feature/add-unsubscribe-header`, `fix/test-emails-marked-as-sent`, etc.
  - No `1.0.x` version prefix needed — versions are assigned at release time, not per branch.
- **Releasing** — when `develop` is stable: bump version in `mawiblah.php`, `readme.txt`, `README.md`; update changelogs; then PR `develop` → `main`.

### Commit Messages
- Do **not** add `Co-Authored-By: Claude` or any AI attribution line to commit messages.
- Claude usage may be noted in `README.md` if appropriate, but not in individual commits.

### Making Changes
- **Surgical modifications** — change as few lines as possible
- Only update counters during actual campaign sends (not tests)
- Maintain backward compatibility
- Don't break existing functionality
- Validate changes don't affect unrelated features

### Tests

`composer test` runs the PHPUnit integration suite against a wp-phpunit environment. It needs
PHPUnit **9.x** — WordPress's own `WP_UnitTestCase` calls
`PHPUnit\Util\Test::parseTestMethodAnnotations()`, which PHPUnit 10 removed — plus
`yoast/phpunit-polyfills`, which the WP test bootstrap requires and does not ship. Both are
pinned in `require-dev`; do not raise PHPUnit past `^9.6` without checking wp-phpunit first.
It reads the database settings from the file `WP_PHPUNIT__TESTS_CONFIG` names (`ABSPATH`, `DB_*`,
`WP_TESTS_DOMAIN`, `WP_TESTS_EMAIL`, `WP_TESTS_TITLE`, `WP_PHP_BINARY`, `$table_prefix`); the
installer drops and recreates only the tables with that prefix.

It runs three times, once per translation plugin (`LANG_BACKEND=none`, `wpml`, `polylang`): the
bootstrap loads the shared package's fake WPML or fake Polylang (`vendor/lauzis/wp-plugin-packages/testing/`)
before the plugin. Code asks `Lauzis\WpPackages\I18n\Language` for languages, never WPML or Polylang
directly, so the suite passes the same with each.

`npm test` runs `tests/js/subscription-form.test.js` (Jest, jsdom) against the subscription form script.

| File | Covers |
|---|---|
| `tests/Integration/CampaignTest.php` | Campaign workflow, counters, placeholder filling |
| `tests/Integration/EmailTemplateTest.php` | Shipped templates: discovery, full render with no variable left behind, faked send via `pre_wp_mail` |
| `tests/Integration/SchedulerRerenderTest.php` | Recurring schedules release the locked template copy; one-off and `rerender_on_recurring=0` keep it |
| `tests/Integration/StalledSendTest.php` | A send whose next batch was lost is resumed and finishes without sending anyone twice; a busy, queued, finished or day-old send is left alone; the scheduler check runs the resume |
| `tests/Integration/SchedulerDontDisturbTest.php` | Per-schedule do-not-disturb override: written for the run, honoured by `CronSend`, removed when the send finishes |
| `tests/Integration/TestModeDontDisturbTest.php` | A tester in test mode is sent the test e-mail inside the do-not-disturb threshold, and told so; a non-tester in test mode and a tester in the real send are still skipped |
| `tests/Integration/SchedulerTestRunTest.php` | Scheduled test run: sent to testers only, `[Test]` subject, once per occurrence, at the lead time, leaves counters/send state/last interaction alone, recorded in history; `finishRun()` closes the real run under a test entry; "Send test e-mail" sends the next letter to one address and changes nothing |
| `tests/Integration/SendConditionTest.php` | Send condition field holds a name only: the name rule, the scheduler with a whole shortcode stored, an unregistered condition, save validation and its notices |
| `tests/Integration/BounceParserTest.php` | Delivery status reports read from synthetic Microsoft 365 and Postfix fixtures; out-of-office and other non-reports ignored |
| `tests/Integration/BouncesTest.php` | Bounces against imapengine's fake mailbox: the real parser, table and subscriber changes |
| `tests/Integration/LogDirectoryTest.php` | Logs go to the tokened directory under `{uploads}/mawiblah`; the upgrade moves only Mawiblah's logs out of `gae-logs` and merges a day already logged |
| `tests/Integration/SettingsSchemaTest.php` | Settings fields offer the values their getters read (open tracking can be switched on) |
| `tests/Integration/TemplateCampaignContextTest.php` | The campaign is held while a template's shortcodes run, so no no-campaign fallback is baked into the letter |
| `tests/Integration/SubscriberTest.php` | Subscriber CRUD, hashes, audience shape |
| `tests/Integration/SubscriptionFormTest.php` | Subscription form REST endpoint |
| `tests/Integration/LanguageTest.php` | A campaign's language and the new-posts send condition per language, with WPML, Polylang or neither |
| `tests/Integration/ClickTrackingTest.php` | Click tracking counters |

`Templates::getTemplateByNameViaRest()` posts to the site's own REST route, which has no HTTP
server behind it under PHPUnit. The template tests answer that loopback in-process through a
`pre_http_request` filter, so the real `lockTemplate()` path is still what runs.

### Versioning & Documentation Checklist

Run through this checklist whenever a version-worthy change is complete (new feature, fix, or behaviour change):

1. **`mawiblah.php`** — bump `Version:` in the plugin header and `define('MAWIBLAH_VERSION', ...)`.
2. **`README.md`** — add `### --- X.Y.Z ---` block at the top of the changelog with bullet points for every change.
3. **`readme.txt`** — update `Stable tag: X.Y.Z` and add `= X.Y.Z =` block to the changelog.
4. **`DOCUMENTATION.md`** — update any section that describes changed behaviour:
   - Flow diagrams (mermaid) if a flow changed
   - REST endpoint tables if an endpoint was added or changed
   - Field/counter reference tables if new fields were added
   - API function list if public methods were added or renamed
5. **`templates/help.php`** — update the in-plugin Help page if the change affects anything an admin configures or embeds (shortcode attributes, block settings, settings fields, template overriding, developer hooks).

**What belongs in each changelog:**
- `README.md` — full human-readable description, including context ("why" not just "what")
- `readme.txt` — concise WordPress.org-style bullets (one line per item)
- `DOCUMENTATION.md` — no changelog; keep it current and accurate, not historical

**Do not** add session-log "Recent Changes" sections to this file. The git log and changelog files are the authoritative history.

### Counter Logic Rules
1. Never increment counters in test mode
2. Never increment for "already sent" emails
3. Always check `$testMode` before updating counters
4. Update counters immediately before returning from send function
5. Use `Campaigns::updateCounters()` - don't update meta directly

## Support & Limitations
- Free plugin with limited support
- Built for specific project needs
- Not designed for universal compatibility
- Budget-friendly alternative to Mailchimp
- Requires PHP 8.2+ (since 1.1.0, for the IMAP client) and WordPress 5.0+

## Future Considerations
- Potential for making it more universal
- Could add automation features
- Batch sending optimization
- Advanced segmentation
