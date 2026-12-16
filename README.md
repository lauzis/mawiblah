# MAWIBLAH - Mailch!mp viz blek džek end hūkers

## What is it?
- It is a WordPress plugin that sends out emails to the list of subscribers.

## Who's it for?
Generally, it's for me; it's a "weekend project" that is both useful and interesting to me.  
It could be useful for small projects with tight budgets or no income streams.  
It is not suited for sending out 100k emails. It's possible, but it will take a long time as, for now, the plugin sends "individual" emails, which is necessary in my case.

## Why?
- Good news - we have reached 2k newsletter subscribers.
- Bad news - we reached 2k newsletter subscribers.

The free tier of Mailchimp is until 2k subscribers, but the next tier is pretty expensive.
I thought maybe $5 per month or something, but no... we should spend about $50 per month. Per month, Karl.
Kind of a steep increase as our project's budget is about $100 yearly at the moment.

So... "Fine... will do my own Mailchimp... with blackjack and hookers"

![Mawiblah name](readme-assets/mawiblah.jpg)

## What it does
- Sends out emails to the email list.
- The email list is collected via Gravity Forms entries, but one can add the mailing list manually.
- **Native subscription form** — embed a sign-up form anywhere via `[mawiblah_subscribe_form]` shortcode or Gutenberg block, with honeypot + optional reCAPTCHA (v2 checkbox or invisible v3) spam protection.
- The email template that is sent out is generated via shortcodes.
- Sends in the background through WP-Cron in batches, or one by one from the browser.
- **Scheduler** — once, daily, weekly or monthly sends, each sent as a campaign of its own, with a send condition (e.g. only when there are new posts), a test run to the testers before each send, a test e-mail to any address, text changes for the next send only, a per-schedule do-not-disturb threshold and a run history.
- Includes unsubscribe functionality, with RFC 8058 one-click unsubscribe headers.
- **Bounced Emails** — reads the bounce mailbox over IMAP and applies each report to the subscriber once decided.
- Imports subscribers from CSV, Gravity Form entries, and a list of unsubscribed users from Mailchimp.
- Tracks clicks for the campaigns (total, and unique per subscriber), their timing, and optionally opens.
- Logs the actions to files, and errors to Slack.
- Subscriber-facing texts in Latvian, Russian and Spanish.

📖 **[View detailed documentation](DOCUMENTATION.md)** for feature detailed explanations.

## Support
This is a free plugin, so support is limited.

The main idea is to create functionality that is needed for the particular project. There is no intention to make it work
on all possible configurations and setups.

## Development

The initial version was built by hand. From version 1.0.9 onward, most changes have been made with the assistance of [CodeRabbit](https://coderabbit.ai) for code review and [Claude Code](https://claude.ai/code) for implementation.

## 📊 MAWIBLAH vs Mailchimp

| Feature                          | MAWIBLAH                                         | Mailchimp (Free Tier)                      | Mailchimp (Essentials / Paid)          |
|----------------------------------|--------------------------------------------------|--------------------------------------------|----------------------------------------|
| **Price**                        | Free                                             | Free (up to 500 subs, 1k emails/month)      | Starts at ~$13/month (scales by size)  |
| **Subscriber Limit**            | Unlimited (practical limits apply)               | 500 (Free), 2,500 (Essentials base)         | Scales with plan                       |
| **Email Sending**               | One-by-one (slower, lower server load)           | Batch sending via Mailchimp servers         | Batch sending, faster delivery         |
| **SMTP / Delivery Backend**     | Uses WordPress mail system (SMTP or `wp_mail`)   | Mailchimp’s dedicated infrastructure        | Same                                   |
| **Form Integration**            | Gravity Forms + native subscription form (shortcode & Gutenberg block) | Native signup forms      | Advanced forms, popups                 |
| **Email Templates**             | Shortcode-based + HTML                           | Drag-and-drop editor                        | Advanced email builder                 |
| **Automation**                  | ⚠️ Scheduled & recurring sends with send conditions; no multi-step flows | ✅ Basic (welcome emails)                   | ✅ Multi-step automation               |
| **Click Tracking**              | ✅ Basic (clicks & timing logged)                | ✅ Basic reports                             | ✅ Advanced click stats                |
| **Open Tracking**               | ❌ No tracking at current version                | ✅                                           | ✅                                      |
| **Unsubscribe Support**         | ✅ RFC 8058 one-click + confirmation flow        | ✅ Compliant unsubscribe handling            | ✅                                      |
| **Import/Export Subscribers**   | ✅ Manual + Gravity Forms                        | ✅                                           | ✅                                      |
| **List Segmentation**           | ✅ Basic segmentation                            | ✅ Basic segmentation                        | ✅ Advanced targeting                   |
| **Analytics & Reports**         | ✅ Basic logging                                  | ✅ Basic dashboard                           | ✅ Detailed analytics                   |
| **Support & Reliability**       | ⚠️ DIY, limited support                          | ✅ Knowledge base, community                 | ✅ Priority email/chat support         |
| **Customization**               | ✅ Full access to plugin code                    | ❌ Closed-source                             | ❌ Limited customization                |

> 💡 **MAWIBLAH** is ideal for technical users or small projects with limited budgets who need full control and no recurring cost.



## Change log

### --- 1.1.21 ---
- **Fix:** The weekday rating (dashboard widget and statistics page) divided all clicks on a weekday by the campaigns started on it. Most clicks come within a day of the send, so it showed the send day, and one large campaign made Sunday look best. It now compares campaigns by the weekday they were sent: clicks per 100 e-mails, with how many campaigns each day has.
- **New:** "When clicks come" chart: clicks by days after the send (same day, 1–7 days, more than 7), for each campaign and averaged over the last 12.
- **New:** Charts show what each column is: dates, weekdays, hours or months under the bars, a tooltip on each bar, and a line saying which end is the newest.
- **Fix:** Statistics only count campaigns that were sent. A campaign the scheduler prepares for next month showed up as the "last campaign", all zeros.

### --- 1.1.20 ---
- **Speed:** Background sends keep one SMTP connection open for 50 e-mails instead of connecting, starting TLS and logging in for every message, which took about half of each e-mail's four seconds. Off with the `mawiblah_smtp_keep_alive` filter.
- **New:** A send rejected because the address's domain cannot take mail ("nullMX", or "Domain not found" when this server cannot find the domain either) moves the subscriber to Failing Email at once, without waiting for the failure threshold.

### --- 1.1.19 ---
- **Fix:** the schedule's run history shows the counts of a run still sending, read live from its campaign, and how many subscribers are left. They used to stay 0 until the send finished, as the history is only written then.

### --- 1.1.18 ---
- **New:** `[mawiblah_subject]` -- the campaign's subject, escaped (the site name with no campaign).
  `emoji="0"` strips the emoji: `wp_staticize_emoji_for_email` turns every emoji in an e-mail into an
  `<img>`, and inside `<title>` that tag is shown as text.

### --- 1.1.17 ---
- **Fix:** with Polylang, `Campaigns::inLanguage()` did not take in an admin send. `switch_to_locale()`
  only accepts installed language packs, and Polylang's `lv_LV` is not one (WordPress's is `lv`):
  `Campaigns::addTranslationLocales()` adds the translation plugin's locales to the list the locale
  switcher reads (only before `after_setup_theme`). And Polylang filters queries by its current language
  only on the public site, not in the REST template loopback: while a letter is built, queries for
  translated post types get `lang` set to the campaign's language.

### --- 1.1.16 ---
- **Fix:** `[mawiblah_content]` runs the campaign's content through `wpautop()`, so the line breaks
  typed in the campaign's or a schedule's "next send only" textarea become `<p>` and `<br />` in the
  letter. Before, the e-mail showed the whole text as one paragraph.

### --- 1.1.15 ---
- **Fix:** a letter is built in its campaign's language. `Campaigns::inLanguage()` switches the
  translation plugin (`Language::switch_to()`) and the WordPress locale (`switch_to_locale()`) around
  the shortcode render in `Templates::renderWithCampaign()` and `Campaigns::lockTemplate()`, and puts
  both back. Before, the letter took the request's language: a "Send test e-mail" from an admin screen
  in English sent a Latvian campaign with English headings and English articles.
- **Fix:** `Campaigns::language()` falls back to the source campaign (`source_campaign_id`) for a
  schedule's run copy, which the translation plugin never registered.

### --- 1.1.14 ---
- **Change:** works the same with Polylang as with WPML. `Campaigns::language()` and the
  `mawiblah_new_posts_since_last_sent` condition ask the shared `Lauzis\WpPackages\I18n\Language`
  (wp-plugin-packages 1.17) instead of WPML's `wpml_element_language_code`, and the condition's post
  query passes `'lang' => ''`, so Polylang does not narrow it to the request's language
  (`suppress_filters` stops WPML's filter but not Polylang's).
- **Tests:** `composer test` runs the suite three times (`LANG_BACKEND=none|wpml|polylang`), with
  the package's fake WPML or fake Polylang loaded before the plugin. New `LanguageTest`: the
  campaign's language, and only a new post in that language counting. 149 green with each.

### --- 1.1.13 ---
- **New:** a **Send test e-mail** box on a schedule's edit screen. It sends the next send's letter --
  the occurrence's run campaign, with the schedule's "Next send only" changes -- to one address,
  prefilled with the site admin's, with `[Test]` before the subject. Until now the only way to see a
  scheduled letter was the scheduled test run, which goes to the campaign's testers on its own day.
  The copy is made now if the test run has not made it yet, and the test run and the real send then
  use it. Nothing changes: no counters, no send state (the "sending" status `lockTemplate()` sets is
  put back), no run in the history, and the address is not marked as sent under either key. A
  subscriber's address is filled in as that subscriber; any other address gets a stand-in. A paused
  or finished schedule, with no send ahead, sends the campaign as it stands.
  `Scheduler::sendTestEmail()`, `CronSend::sendTestEmail()`.
- **Fix:** open tracking could not be switched on. The 1.0.40 reCAPTCHA change gave the **Enable
  open tracking** field the reCAPTCHA choices (Disabled / v2 / v3) as well, and
  `Settings::openTrackingEnabled()` only accepts `enabled`, which was no longer an option -- a select
  reads a value it does not offer as its default, `disabled`. The field offers Disabled / Enabled
  again. `SettingsSchemaTest` checks the field and the getter agree.
- **Docs:** DOCUMENTATION.md, the Help page and AGENT.md brought up to date: every REST route, the
  developer hooks, all shipped shortcodes, the reCAPTCHA v2/v3, logging, Slack and open-tracking
  settings, where audience hashes come from, PHP 8.2, the `lang` attribute of the new-posts
  condition, and how to run the tests. The changelogs gained the versions they were missing
  (readme.txt 1.0.30–1.0.34, 1.0.39–1.0.41, 1.0.45–1.1.8; README 1.0.31–1.0.38 and 1.1.7).
- **Tests:** `SubscriptionFormTest` had failed since 1.0.18 (the route answers a `WP_REST_Response`)
  and 1.1.7 (an audience list has to be signed); it signs its lists like the rendered form, and a new
  test checks that an unsigned list is refused. The whole suite passes again.

### --- 1.1.12 ---
- **Change:** `mawiblah_new_posts_since_last_sent` takes `lang` and counts only posts in that
  language (WPML); left out or `all`, every new post counts. The scheduler passes the campaign's
  WPML language (`Campaigns::language()`), so a Latvian campaign is not sent for a Russian-only post.
- **Fix:** a test e-mail is not a disturbance. A manual test send stamped the tester's
  `lastInteraction`, so the do-not-disturb rule then skipped them in the real send it was a preview
  of. `Subscribers::sentEmail()` now stamps it only for a real send; the scheduled test run already
  left it alone.

### --- 1.1.11 ---
- **Change:** the **Campaign Statistics** box of a scheduled campaign shows each send of its
  schedule on its own, newest first: the send on the page open, the others folded under it, each
  with its date, sent count, "clicked by" and clicks in the heading and a link to its campaign
  (`Campaigns::scheduleRuns()`, up to 12 sends). Sends made before each send had a campaign of its
  own all sit in the schedule's campaign: their sent counts come from the run history and their day
  and hour charts count only the clicks and opens between that send and the next, so September's
  and October's clicks no longer add up in one chart. A campaign outside a schedule shows as before.

### --- 1.1.10 ---
- **Change:** the **Next send only** fields on a schedule start as the campaign's subject, content
  title and content, ready to edit -- change a greeting without retyping the rest. Each field has a
  reset button (↶, "Reset to the campaign's text"), and a note says when a field differs from the
  campaign. On save, a field that is still the campaign's text is not stored as an override
  (`Scheduler::setNextOverrides()` takes the campaign and compares, line endings normalised), so a
  later edit to the campaign still reaches the send. Picking another campaign on the form moves the
  fields you have not changed to its text and keeps the ones you have.

### --- 1.1.9 ---
- **Change:** each scheduled send is a campaign of its own. When an occurrence (or its test run)
  comes due, the schedule copies its campaign into a run campaign titled with the send's date
  and sends that, so every send keeps its own sent/failed/skipped counts, clicks, opens and stats
  page. Before, every occurrence reset and re-sent the one campaign, and each send overwrote the
  last one's numbers. The schedule's own campaign is never sent or reset now; the schedule history
  links each run to its campaign, and the campaign list marks run campaigns **Scheduled send**.
  The "previous send still running" check looks at the last run campaign, and the
  `mawiblah_new_posts_since_last_sent` send condition counts the newest run's finish as the last
  send (`Campaigns::lastFinished()`).
- **New:** a schedule can change the text of its next send. Under **Next send only** on the
  schedule form: subject, content title (`[mawiblah_title]`) and content (`[mawiblah_content]`).
  Filled-in fields replace the campaign's on the next send's run campaign and its test run; empty
  ones keep the campaign's own (shown as the placeholder). They are cleared once that send goes
  out, so the occurrence after it is the campaign's own text again. The campaign is not changed.
  An occurrence that does not send (refused by its condition, previous send still running) keeps
  the text for the next one, and its test run's run campaign is deleted.
- **New:** a schedule can send a test run before each send. Tick **Send a test run to the
  campaign's testers before each send** on the schedule form (on by default) and choose how many
  days ahead (default 1). That many days before each occurrence, at the same time of day, the
  scheduler check sends the campaign in test mode to the testers in its audiences, with `[Test]`
  before the subject — so the letter a recurring schedule will send can be looked at while there is
  still time to change it. Schedules saved before this version have it switched on.
- The test run leaves the real send alone: no campaign counters, no started/finished state, the
  test-mode `sent_test_{id}` key only, and the testers' last interaction is not stamped, so the
  do-not-disturb window does not keep them out of the real send. Unsubscribed and failing
  addresses are skipped; with e-mail sending off nothing goes out. A send condition that refuses
  at test time, or audiences with no testers, are recorded as a test run that did not send, with
  the reason. Each occurrence is tested once (`test_run_for`).
- Test runs appear in the schedule's history, marked **Test run** with the send they were for.
  The history now keeps 50 entries instead of 25 so test runs do not halve it.
- **Fix:** `Scheduler::finishRun()` closed the newest history entry only; it now closes the newest
  real run even when a test run was recorded above it while the send was still going.
- The send-condition check moved into `SchedulerCron::sendConditionRefusal()`, shared by the send
  and the test run. Behaviour and log lines are unchanged.

### --- 1.1.8 ---
- **Change:** click tracking no longer uses a PHP session. The tracked link already names the
  campaign and the subscriber, so who clicked what is now kept on the campaign (`clicked_by`,
  `clicked_link` post meta) and `uniqueUserClicks`, `linksClicked` and the subscriber's
  `activity` count once per subscriber, whichever browser or device the letter is opened on.
  Before, they counted once per browser session: the same subscriber opening the letter on
  their phone and then on their laptop was two unique users, and a session from one campaign
  hid the first click in the next. The session also put a `PHPSESSID` cookie and `no-store`
  headers on the page, which keeps it out of a page cache. `resetCounters()` clears the new
  meta with the counters. Numbers from earlier sends stay as they were counted.

### --- 1.1.7 ---
- **Security:** the public subscribe route accepts only an audience list signed by
  `SubscriptionForm::renderForm()` (an HMAC with the auth salt, sent as `audienceSignature`), and
  never adds the Unsubed audience -- a request could name any audience it liked before.
- **Security:** step one of unsubscribing shows the confirmation (and its token) only when the
  link's subscriber hash matches the one stored for the address; anything else gets the page an
  unknown address gets, so the page no longer tells whether an address is on the list. Links in
  sent e-mails carry both values and keep working.
- **Change:** new subscriber hashes, audience hashes and unsubscribe tokens are random
  (`Helpers::randomHash()`) rather than derived from ids and addresses. Stored values are kept.

### --- 1.1.6 ---
- **Fix:** a background send could stop halfway, for good. A batch hands over to the next one
  through a single WP-Cron event, and WP-Cron keeps its whole queue in one option: a concurrent
  cron run — any every-minute job, Action Scheduler's for one — that read the queue a moment before
  the batch wrote writes its older copy back, and the event is gone. Nothing was left to wake the
  send, it stayed "started, not finished", and every later occurrence of its schedule was skipped as
  "previous send still running". On gudlenieks.lv the September monthly letter stopped this way at
  1300 of ~3356 subscribers: the only one of its 13 batches that finished on the second of a cron
  tick is the one whose hand-off vanished.
  A send now stamps `backgroundLastActivity` while its batches work, and `CronSend::resumeStalled()`,
  run from every scheduler check, queues the next batch again for a send that is started, not
  finished, has no batch queued and has been idle for 10 minutes. Subscribers already handled are
  recorded per campaign, so the resumed batch skips them. A send idle for more than a day is not
  resumed — it is logged once as an error and left for a person to finish or restart. A failed
  attempt to queue the next batch is now logged too.

### --- 1.1.5 ---
- **Fix:** a campaign's own title and content never reached the letter. The template is fetched and
  its shortcodes expanded *before* the campaign is attached — through the REST loopback, or directly
  under cron — so `[mawiblah_title]` and `[mawiblah_content]` answered with their no-campaign
  fallbacks ("Summary for the {month}" and a fixed sentence, translated), and the later pass in
  `Campaigns::lockTemplate()` found no shortcodes left to fill. On gudlenieks.lv every monthly letter
  went out headed "September apskats" instead of the campaign's "Mēneša jaunumi.", with the generic
  body under it, and the archived copy in `email_templates/archived/` shows exactly that.
  The campaign now travels with the request: `Templates::renderWithCampaign()` holds it while the
  shortcodes run, `copyTemplate()` passes the campaign id down, and the REST route takes an optional
  `campaign`. A preview with no campaign is unchanged.

### --- 1.1.4 ---
- **New:** a switched-off mailbox is its own type, **Inactive**, shown in purple.
  `554 5.2.1 <…@inbox.lv>: Recipient address rejected: Inactive user` was Hard, next to addresses
  that never existed, though this one does and takes mail again if its owner signs in — until the
  provider deletes the account. An `x.2.1` status, or a diagnostic saying inactive user, account
  disabled, deactivated or suspended, is now Inactive, with its own Type filter and a
  `bounce_inactive_count`. The help page suggests moving those subscribers to Failing Email: nobody
  reads a dormant mailbox, and mailing dead accounts costs reputation with the provider.
- **Changed:** the Type filter reads Hard, Inactive, Over quota, Soft, Spam, so the permanent kinds
  sit together. The 1.1.4 migration relabels bounces recorded before the type existed.

### --- 1.1.3 ---
- **New:** over-quota bounces are their own type, shown in blue. `552 5.2.2 <…@icloud.com>: user is
  over quota` came in as Hard because iCloud sends it as a permanent failure, though the mailbox
  exists and takes mail again once its owner frees space. A failure with an `x.2.2` status, or a
  diagnostic saying over quota, mailbox full or storage allocation, is now **Over quota** — permanent
  or temporary alike — with its own Type filter and a `bounce_quota_count` on the subscriber. Soft now
  means the other temporary failures, such as a server that is down.
- **Changed:** `Bounces::reclassifySpam()` became `Bounces::reclassify()`, which runs every stored
  bounce back through the current rule; the 1.1.3 migration relabels both spam and over-quota bounces
  recorded before.

### --- 1.1.2 ---
- **New:** spam rejections are their own bounce type. A report like `554 5.7.0 Reject, id=09876-39 -
  spam` — a content filter on the receiving side refusing the e-mail — was labelled Hard, the same as
  "user unknown", though the address works. A permanent failure with a 5.7.x security/policy status,
  or a diagnostic naming spam, a block list, Spamhaus, a DNSBL/RBL or reputation, is now **Spam** and
  shown in gray. The 1.1.2 migration relabels bounces already recorded that way.
- **New:** a Type filter above the Bounced Emails list — All, Hard, Soft, Spam, each with its count —
  that stays in place across the state tabs, paging and the actions.

### --- 1.1.1 ---
- **Changed:** a bounce is decided with one of three buttons, per row or as a bulk action, instead of
  an Approve whose effect depended on whether the bounce was hard or soft.
  **Count as failure** adds one to the subscriber's `email_fail_count` — the counter a send that fails
  on the spot already adds to — and moves them into **Failing Email** once it reaches the threshold
  (**Settings → Failing Email**). **Move to Failing Email** does it straight away. **Dismiss** leaves
  the subscriber alone. Each deletes the report from the mailbox, and the Approved list shows which
  was chosen (a new `resolution` column, added by the 1.1.1 migration). The page shows each
  subscriber's failures against the threshold.

### --- 1.1.0 ---
- **New:** Bounced Emails. `wp_mail()` only learns whether the outgoing server accepted a message,
  so a dead mailbox at a live domain — accepted, then bounced minutes later by the receiving server —
  looked healthy and was mailed with every campaign. Mawiblah now reads the mailbox the bounce
  reports go to over IMAP (**Settings → Bounced Emails**, with a "Test connection" button), hourly
  or on demand, and lists every bounce under **Mawiblah → Bounced Emails**. Nothing changes until a
  bounce is approved: a hard bounce (5.x.x) then moves the subscriber straight into **Failing Email**,
  a soft one (4.x.x) is only recorded, and the report is deleted from the mailbox. Dismissing deletes
  the report and leaves the subscriber alone. A check only reads — messages stay unread, and
  anything that is not a delivery report is never touched.
- **New:** campaign e-mails carry `X-Mawiblah-Campaign` and `X-Mawiblah-Subscriber` headers (hashes,
  not ids or addresses), so a bounce names its campaign and subscriber even when an alias rewrote the
  address.
- **Security:** the mailbox password is stored encrypted with a key derived from the wp-config.php
  salts; `MAWIBLAH_BOUNCE_PASS` (and `_HOST`, `_USER`) in wp-config.php keep it out of the database.
- **Changed:** the Settings page is split into tabs — Sending, Failing Email, Bounced Emails,
  Subscription Form, Open Tracking and Logging — the way the other plugins built on
  `lauzis/wp-plugin-packages` show theirs. Option keys come from the field ids, so every saved
  value stays where it was; "Can disable actual email sending" moved from Logging to Sending.
- **Requires:** PHP 8.2. The IMAP client, `directorytree/imapengine`, speaks IMAP itself, so PHP's
  `imap` extension — removed from PHP 8.4 — is not needed. The lock file is resolved for PHP 8.2.

### --- 1.0.55 ---
- **Fix:** logs are written to `{uploads}/mawiblah/logs-{random}/` instead of `{uploads}/gae-logs/`.
  The log path had been carried over from Google Analytics Events in 1.0.9 and was still
  that plugin's own log directory, so Mawiblah's daily files sat among its `gae-*.log` files —
  and uninstalling Mawiblah would have deleted them too. On upgrade, existing
  `mawiblah-*.log` files are moved across; anything else in `gae-logs/` is left alone.
- **Security:** log files could be downloaded by anyone who guessed the date — the logger's
  `.htaccess` does nothing under nginx, and they hold subscriber e-mail addresses. The log
  directory's name now carries a random 32-character token, generated once and kept in the
  `mawiblah_log_token` option.

### --- 1.0.54 ---
- **Change:** a tester in test mode now gets the test e-mail even when the do-not-disturb
  threshold has not been reached. The test is how a campaign gets approved, and a tester who
  had received any letter recently was skipped with "subscriber is in do not disturb mode" —
  so the one person meant to check the letter never saw it. The send goes ahead, a
  `send-email` log entry records the threshold and the time left, and the send screen says
  so: "Do-not-disturb threshold not reached (left …), but sent anyway: this is a tester
  e-mail in test mode." Non-testers, and testers in a real send, are skipped as before.

### --- 1.0.53 ---
- **Fix:** the edit screen of any campaign that finished with no e-mail sent — everyone
  skipped or unsubscribed — ended in a fatal `DivisionByZeroError` in
  `Campaigns::getConversionStatsForCampaign()`. The opened-rate guarded its division with
  `$sentCount === 0`, but the counter comes out of post meta as the string `"0"`, which is not
  identical to `0`, so the guard never fired. It has done so since 1.0.27; on gudlenieks.lv
  it took down five campaigns' edit screens, two of them real monthly newsletters.

### --- 1.0.52 ---
- **Fix:** a Send Condition Shortcode entered as a whole shortcode —
  `[mawiblah_new_posts_since_last_sent campaign_id="N"]`, the way the Help page showed it —
  could never stop a send. The scheduler adds the brackets and `campaign_id` itself, so the
  value was wrapped twice: the shortcode ran and answered nothing, but the stray `[` and
  attribute text left around that answer made it non-empty, and a digest meant to wait for
  new articles went out every day. The scheduler now reads the name out of such a value, so a
  campaign saved that way works again without being re-saved.
- **Fix:** a send condition that is not a registered shortcode never skipped either —
  WordPress prints an unknown shortcode back as text. The occurrence is now skipped, logged,
  and recorded in the schedule's history with the reason.
- **New:** the field is validated on save. A whole shortcode is stored as its name, with a
  notice saying so; a value no name can be read from leaves the stored condition unchanged
  (blanking it would make the campaign send unconditionally); a name no shortcode is
  registered under is saved with a warning. The field also trims a pasted shortcode to its
  name as soon as you leave it.
- **Docs:** the Help page shows the field value — the name — first, and marks
  `[name campaign_id="N"]` as what the plugin calls, for anyone writing their own condition.
- **Tests:** `SendConditionTest` covers the name rule, the scheduler with a whole shortcode
  stored, an unregistered condition, and the save validation; the in-browser **Scheduled Send
  Condition** self-test gains the whole-shortcode and unregistered cases.

### --- 1.0.51 ---
- **New:** self-test **Scheduled Send Condition (shortcode gate)** — one run where the
  condition answers and the send starts, one where it returns nothing and the occurrence is
  skipped, checking what the scheduler *did*: the campaign reset and started, the refusal
  recorded in the schedule's history with its reason, `next_send` moved on, and both answers
  in the log.
- **New:** the send condition's answer is logged either way. Only its refusals were written
  down, so a condition that said yes looked exactly like a schedule with no condition at
  all — and like one whose shortcode never ran.
- **Fix:** the **Subscription Form** self-test failed on any site with reCAPTCHA switched
  on: it exercises the real REST route, which rejected it for having no token. A new
  `mawiblah_recaptcha_pre_verify` filter lets the test answer the verification for its own
  duration, rather than switching the site's captcha off and hoping to switch it back.
- **Fix:** that scenario also ended in a WordPress "critical error" page when the first step
  failed — everything after it read a subscriber that was never created. It now stops and
  says so, leaving the failure visible instead of a blank error page.
- **Fix:** a template lookup that cannot use the REST loopback now reads the file directly
  instead of giving up. The loopback exists so WPML is initialised before shortcodes run;
  anywhere the request cannot authenticate itself — WP-CLI, a self-test, cron outside
  `DOING_CRON` — it answered 401 or 403 and a template sitting readable on disk could not be
  sent.

### --- 1.0.50 ---
- **Fix:** a finished campaign kept its **Duplicate** button. The row replaced all five
  action cells with one "Campaign is completed" cell, which took Duplicate with it — the one
  action a finished campaign still allows, and the one most wanted, since "same letter, next
  month" is how the next campaign starts. "Campaign is completed" is also translatable now;
  it was the one bare string in that table.

### --- 1.0.49 ---
- **New:** a schedule's edit screen shows its **history** — every occurrence, when it
  started and finished, how long it took, and what it sent (sent / failed / skipped /
  unsubscribed). A campaign's counters are overwritten by each new send, so a schedule that
  has run twenty times could only ever show the last one; each run is now recorded as it
  happens, the last 25 kept.
- **New:** an occurrence that came due and did *not* send is recorded too, with the reason
  — the previous send was still running, the campaign is not test-approved, or the send
  condition returned nothing. "Why was there no letter on the 21st" is now answered in the
  same table as "what did the 22nd send".
- **New:** `mawiblah_campaign_finished` action, fired by `Campaigns::campaignFinish()`
  whatever started the send.

### --- 1.0.48 ---
- **Fix:** a subscriber skipped for the do-not-disturb window had that window restarted
  from the moment of the skip. Every skip path called `Subscribers::sentEmail()`, which
  stamps `lastInteraction` — the very field the rule reads — so with campaigns running
  regularly a quiet subscriber could never come out of it. Skips now call
  `Subscribers::markCampaignProcessed()`, which records that the campaign is finished with
  them and nothing more. Only a successful `wp_mail()` stamps an interaction.
- **New:** the batch log says *why* each subscriber was passed over — unsubscribed, in the
  failing-email audience, inside the do-not-disturb window (with the time since their last
  interaction and the threshold), or sending switched off. The summary counted skips but
  never explained them, which made "it sent nothing" a guess between four rules.

### --- 1.0.47 ---
- **Fix:** the dashicons in the Mawiblah start page's buttons sat about 2px above their
  labels. A dashicon is a 20×20 box whose glyph fills it, so shrinking only the font left
  the glyph drawn at the top of an unchanged box. The box is sized to the glyph in
  `mawiblah.css` and the inline `font-size` is gone from the markup; the admin menu's own
  20px icons are untouched.

### --- 1.0.46 ---
- **Fix:** the CSV import's file control looked like it belonged to a different page.
  A file input is the one control WordPress' admin CSS leaves to the browser, so its
  button came out shorter and plainer than the "Upload and preview" button beside it.
  Its button is styled to match `.button`, hover and focus included.

### --- 1.0.45 ---
- **New:** schedules can run **daily**, alongside once, weekly and monthly. It needs
  no day field — a time is the whole schedule — and behaves like the other recurring
  types: the campaign is reset before each send, `rerender_on_recurring` re-renders
  the template, and `next_send` advances by a day. Today at the chosen time if that
  has not passed yet, tomorrow if it has.
- **Fix:** the save handler now refuses a schedule type it does not recognise instead
  of storing it — an unknown type fell through `computeNextSend()` to "tomorrow" and
  then behaved like nothing the form had said.

### --- 1.0.44 ---
- **New:** a schedule can carry its own do-not-disturb threshold. Tick **Don't Disturb
  Threshold → Override the global threshold for this schedule** on a schedule and the number
  field appears, prefilled with the global value; the send that schedule starts then uses that
  number instead of the site-wide setting. A threshold of `0` sends regardless of when the
  subscriber was last contacted. Two new scheduler meta fields carry it: `override_dnd` and
  `dnd_threshold`.
- **Scope:** the override belongs to the *run*, not to the campaign. `SchedulerCron` writes it
  to the campaign as `dnd_threshold_override` just before the send starts and `CronSend` drops
  it again when the send finishes, so the same campaign sent by hand, by another schedule, or
  from the browser is unaffected. A schedule whose override is switched off clears the meta on
  its next occurrence rather than inheriting yesterday's number. The `/send-email` route, test
  sends and the campaign list all keep reading the global setting.
- **New:** `tests/Integration/SchedulerDontDisturbTest.php` — a schedule without an override
  uses the global threshold, one with an override releases a subscriber the global threshold
  would have held back, the override is gone once the send finishes, and a leftover override is
  cleared when the schedule stops asking for one.
- **New:** Tests page scenario "Scheduled Do-Not-Disturb Override" — the same resolution order
  in the browser, including that an override of `0` disables the check rather than falling back
  to the global value.

### --- 1.0.43 ---
- **New:** `email_templates/mawiblah-all-variables-test.html` — a diagnostic letter that carries
  every variable Mawiblah supports exactly once: all fourteen built-in `mawiblah_` shortcodes and
  all six static placeholders, each wrapped in a marker element that names it. Render it and
  anything left unreplaced says which variable failed, by name. It appears in the campaign
  template selector like any other template.
- **Note on the default template:** the plugin already shipped one, and still does —
  `mawiblah-newsletter-template.html`, which renders the latest 3 articles via
  `[mawiblah_newest_articles count="3"]`. Nothing about it changed; it is now covered by tests
  that fail if that stops being true. The subscription confirmation letter
  (`resubscribe-confirm`) still has no shipped HTML default and stays plain text unless a theme
  provides one.
- **New:** `tests/Integration/EmailTemplateTest.php` — the shipped letters are discoverable
  through `Templates`, the default one still lists the latest 3 articles and really renders the
  three newest posts, every registered `mawiblah_` shortcode is exercised by the diagnostic
  template, and a full `lockTemplate()` → `fillTemplate()` pass leaves no variable behind. One
  test fakes a send: it hooks `pre_wp_mail`, drives a real send through the `/send-email` route,
  and reads the letter the mailer was handed — asserting every variable is filled and that the
  `List-Unsubscribe` header carries the subscriber's real hash and token.
- **New:** `tests/Integration/SchedulerRerenderTest.php` — a weekly or monthly schedule releases
  the locked template copy, so the next occurrence re-renders with a post published since the
  last send and rewrites the archived snapshot. A one-off schedule, and a recurring one with
  `rerender_on_recurring` off, must keep the snapshot they froze.
- **New:** Tests page scenario "Default Email Templates" — the same discovery, render and
  no-leftover-variable checks, in the browser.
- **Fixed:** a subscriber belonging to no audience crashed `Subscribers::isTester()`, and with it
  the whole `/send-email` route. `get_the_terms()` answers `false` rather than an empty array
  when a post has no terms, and `appendMeta()` passed that straight through to a `foreach`.
  `$subscriber->audiences` is now always a list.
- **Fixed:** `composer test` could not run at all. The suite pinned PHPUnit `^10`, whose
  `PHPUnit\Util\Test::parseTestMethodAnnotations()` removal breaks WordPress's own test case, and
  it never declared the PHPUnit Polyfills that the WP test bootstrap requires. Now `^9.6` plus
  `yoast/phpunit-polyfills ^2`.

### --- 1.0.42 ---
- **Removed:** `[gdlnks_newsletter_title]` and `[gdlnks_newsletter_content]`. These were not
  shortcodes at all — they were two hardcoded `str_replace` calls in `Campaigns::lockTemplate()`
  and `Campaigns::fillTemplate()`, named after one particular site's theme and carried in the
  plugin for everybody. The shipped template never used them (it uses `[mawiblah_title]` and
  `[mawiblah_content]`), so nothing in a default install changes.
- **Fixed:** `[mawiblah_title]` and `[mawiblah_content]` now render the campaign being sent. They
  read the global WordPress post, and an email template is rendered outside the loop, so in a
  campaign they had been falling through to "Summary for the *month*" and the generic monthly
  message — the reason the gdlnks tags existed in the first place. `ShortCodes::setCampaign()`
  now brackets both `do_shortcode()` passes; outside a send the old post-based and default
  fallbacks are unchanged.
- **Migration:** a custom template still containing `[gdlnks_newsletter_title]` or
  `[gdlnks_newsletter_content]` will now print those tags literally in the letter. Replace them
  with `[mawiblah_title]` and `[mawiblah_content]`, which render the same values.
- **Docs:** the template documentation no longer implies a fixed list of supported tags. Any
  shortcode registered in WordPress — the plugin's, the theme's, another plugin's — is evaluated
  in the email template and in the campaign content, and the built-in `mawiblah_` shortcodes are
  documented as examples of that rather than as the vocabulary.

### --- 1.0.41 ---
- **Fix:** a scheduled campaign sent once and never again. The guard that stops a
  schedule resetting a campaign mid-send read `backgroundStarted` alone, and that
  flag is left behind when a batch arrives after the campaign has already
  finished — so every later occurrence logged "previous send still in progress"
  and was skipped. The late-batch abort now clears the flag, and the guard reads
  *started and not finished*, the definition `RestRoutes` already used for
  `running`. An install already holding a stale flag recovers without a migration.

### --- 1.0.40 ---
- **New:** the subscription form's reCAPTCHA is Disabled / v2 / v3 rather than
  Disabled / Enabled. v2 renders the checkbox and refuses to submit until it is
  ticked; v3 is unchanged. `Settings::recaptchaVersion()` answers which, and the
  stored `enabled` from when v3 was the only option is migrated to `v3` — Carbon
  Fields returns a select's default for anything outside its options, so leaving
  it would have read as *disabled*.

### --- 1.0.39 ---
- **New:** a theme can dress the subscription confirmation letter by putting
  `resubscribe-confirm.html` in its `mawiblah/email_templates/` folder, the same
  place campaign templates come from. Shortcodes are evaluated, then
  `{{confirm_url}}`, `{{site_name}}` and `{{subscriber_email}}` are filled. With
  no such file the plain-text letter is sent exactly as before.

### --- 1.0.38 ---
- **Fix:** subscriber audiences were public. `register_taxonomy()` defaults `public` to true, so every
  audience had a front-end archive at `/subscriber-category/<slug>/`, and an SEO plugin listed them in
  the sitemap. The taxonomy is now `public => false` with no rewrite; wp-admin is unchanged. Flush
  rewrite rules once (Settings → Permalinks) after upgrading.

### --- 1.0.37 ---
- **New:** everything a subscriber reads is translated into Latvian, Russian and Spanish -- the
  subscription form and its confirmation mail, the unsubscribe flow, and the headings the newsletter
  shortcodes write. 31 strings in the plugin's own `languages/` folder; the admin stays in English.

### --- 1.0.36 ---
- **New:** a "Send a test message" button beside the Slack webhook field, and the Tests page's
  Logging scenario posts to Slack when a webhook is set.
- **Changed:** scheduler and send logs say what happened: "Scheduled check started/finished" with
  counts and duration, "Batch started/finished" with progress, "Campaign finished" with final counts.
  Bundled wp-plugin-packages 1.16.0.

### --- 1.0.35 ---
- **New:** log entries can be sent to a Slack incoming webhook: errors only (default) or every entry,
  errors even with file logging off. Fire-and-forget, `https://` only. Bundled wp-plugin-packages 1.15.0.

### --- 1.0.31 – 1.0.34 ---
- **Changed:** the settings page, logging and the setup notice moved onto the shared
  `lauzis/wp-plugin-packages` (settings on Carbon Fields, from `config/settings.json`); the legacy
  `enable-db-log` logging value is normalised on upgrade.
- **New:** the plugin version is shown in the admin footer.
- **Fix:** the Settings menu icon and the Tests page after the move.

### --- 1.0.30 ---
- **Fix:** `Settings::get_sections()` was calling `check_admin_referer('gae-settings-group-options')` on any request with non-empty `$_POST`, not just submissions of mawiblah's own settings page. Since this method is reached from `SchedulerCron::init()` on WordPress's global `init` hook (via `Settings::schedulerInterval()`/`getOption()`), it ran on every single request site-wide — so *any* POST request anywhere on the site (other plugins' settings saves, AJAX calls, even the login form) died with "The link you followed has expired," since none of those carry mawiblah's specific nonce. Now only checks the nonce when `$_GET['page']` is actually mawiblah's settings page slug.

### --- 1.0.29 ---
- **New:** `send_condition_shortcode` per-campaign field (Campaign Details meta box). Enter a shortcode name (without brackets); before each scheduled send `SchedulerCron` calls it with a `campaign_id` attribute. If the shortcode returns empty output the send is skipped and the skip is written to the activity log. Non-empty output (or no shortcode set) proceeds normally. Closes #88.
- **New:** Built-in example shortcode `[mawiblah_new_posts_since_last_sent campaign_id="N"]` — returns `"yes"` when posts have been published since the campaign's last `campaignFinished` timestamp, or empty string otherwise. Useful for digest newsletters that should only go out when there is fresh content.

### --- 1.0.28 ---
- **New:** `rerender_on_recurring` per-campaign setting (checkbox in Campaign Details, default checked). When enabled, `Scheduler::resetCampaignForResend()` clears the locked template copy before each weekly/monthly send so shortcodes, WP queries, and dynamic content are re-evaluated fresh rather than replaying the month-old snapshot. Closes #86.

### --- 1.0.25 ---
- **Removed:** Actions admin page removed. Clear Logs functionality was already present on the Logs page; Gravity Forms sync is covered by the dedicated Import section. No unique functionality remains, so the page, its submenu entry, and all associated code have been deleted. Closes #81.

### --- 1.0.24 ---
- **Fixed:** `migrateTo1021()` previously fetched all `mawiblah_log` posts in a single query (`posts_per_page => -1`), causing PHP timeout errors on sites with large log histories. The migration now processes posts in batches of 200 per request, deletes each batch, and schedules a WP-Cron event (`mawiblah_migration_1021_continue`) to continue if posts remain. Progress is visible in the daily log files. Fixes #80.

### --- 1.0.23 ---
- **Improved:** Test-mode send loop now pre-fetches a reduced subscriber list — all testers first, then up to 100 randomly-sampled non-testers — instead of iterating all subscribers in every campaign audience. A 2 000-subscriber list previously triggered 2 000 REST calls in test mode; it now triggers at most `tester_count + 100`. Closes #25.

### --- 1.0.22 ---
- **Fixed:** Test sends and real sends now use separate subscriber meta keys (`sent_test_{campaignId}` vs `sent_{campaignId}`), so testers who received the test email are no longer skipped when the real campaign runs. `testReset()` clears the test-send flags so a retest always starts clean. Fixes #43.

### --- 1.0.21 ---
- **Improved:** Test page (`mawiblah-tests`) redesigned with WordPress admin UI — postbox layout, collapsible settings section, scenario checkboxes (all selected by default), single "Run Tests" button. No more per-scenario separate buttons.
- **Improved:** Help page (`mawiblah-help`) rebuilt with WordPress admin UI — four postbox cards (Subscription Form, Developer Integration, Template Overriding, Settings Reference), native `wp-list-table` tables, `notice` callout blocks, proper `metabox-holder` wrapper so postbox header padding matches WordPress core.
- **Improved:** Campaigns, Subscribers, and Logs post types moved under the Mawiblah admin menu instead of appearing as separate top-level items. Sub-items (All, Add New, Audiences taxonomy) are registered explicitly to preserve full navigation.
- **Changed:** Logging switched from the `mawiblah_log` custom post type to daily log files (`mawiblah-YYYY-MM-DD.log`) stored in the WordPress uploads directory under `gae-logs/`. Each entry is a single line: `[timestamp] [action] message | {json context}`. The post type is no longer registered.
- **Migration:** `migrateTo1021()` — existing `mawiblah_log` post type entries are exported to the appropriate daily log file (based on `post_date_gmt`) and then permanently deleted from the database. Runs automatically on first load after update.
- **Fixed:** Subscription form test scenario (`Tests::subscriptionFormScenario`) was accessing `SubscriptionForm::subscribe()` return value as a plain array; the method returns `WP_REST_Response`, so `->get_data()` now unwraps it correctly.
- **Fixed:** Click tracking test scenario (`Tests::clickTrackingScenario`) was clearing `$_SESSION` before calling `session_start()`. PHP then restored stale session data from the session store on the first `Visits::visit()` call, making all three counters appear one behind. Fixed by starting the session first (to consume the store), then clearing.


### --- 1.0.20 ---
- **New:** "Failing Email" system audience — after a subscriber's email fails to deliver N times (configurable threshold in Settings, default 3), they are automatically added to the Failing Email audience and skipped in all future campaign sends.
- **New:** PHPMailer exceptions enabled around `wp_mail()` to capture the actual error reason (e.g. SMTP rejection message). Stored in `sent_{campaignId}_error` subscriber meta and included in the activity log.

### --- 1.0.19 ---
- **New:** Test start is now blocked when none of the campaign's audiences contain a tester subscriber. A clear error message is shown with a link back to the campaign, preventing an empty test run from being recorded.

### --- 1.0.18 ---
- **New:** `List-Unsubscribe` and `List-Unsubscribe-Post: List-Unsubscribe=One-Click` headers added to every campaign email — enables one-click unsubscribe in Gmail, Apple Mail, and other RFC 8058-compliant clients.
- **New:** `GET|POST /wp-json/mawiblah/v1/unsubscribe` REST endpoint — `POST` immediately unsubscribes (RFC 8058 one-click, used by mail clients); `GET` redirects to the existing confirmation page (used when a human clicks the header link).
- **Fixed:** `Content-Type: text/html; charset=UTF-8` header was missing from campaign emails — HTML templates now render correctly in all mail clients.

### --- 1.0.17 ---
- **New:** Native subscription form — add a sign-up form anywhere via `[mawiblah_subscribe_form audiences="hash1,hash2"]` shortcode or Gutenberg block.
- **New:** Multiple audience support — assign subscribers to one or more audiences from a single form.
- **New:** `audienceHash` — stable MD5 hash per audience term, consistent with `subscriberHash` / `campaignHash` pattern.
- **New:** Honeypot spam protection (always active, zero UX impact).
- **New:** Optional reCAPTCHA v3 support — configure site key and secret key in Settings.
- **New:** Re-subscribe confirmation flow — previously unsubscribed users receive a confirmation email before being re-added.
- **New:** reCAPTCHA v3 settings section added to the Settings page.
- **New:** PHPUnit integration test suite (`composer test`) covering subscription form, subscribers, campaigns, and click tracking.
- **New:** Jest frontend test suite (`npm test`) covering form payload, DOM state, and honeypot behaviour.
- **Improved:** Test page refactored — scenarios are now button-triggered (not auto-run on page load) and split into named, self-contained scenarios.

### --- 1.0.16 ---
- **Code Quality & Naming Consistency:** Major refactoring for better maintainability and clarity:
  - **Function Naming:** Renamed functions to accurately reflect they work with hash values (not IDs):
    - `generateSubscriberId()` → `generateSubscriberHash()`
    - `getSubscriberBySubscriberId()` → `getSubscriberBySubscriberHash()`
  - **Database Schema:** Updated subscriber meta field naming:
    - Meta key: `subscriberId` → `subscriberHash`
    - Object property: `$subscriber->subscriberId` → `$subscriber->subscriberHash`
  - **Automatic Migration:** Added migration system to automatically update existing data:
    - `migrateTo1016()` migrates all subscriber records from old to new naming
    - Handles upgrades seamlessly without data loss
    - Generates missing hashes for consistency
  - **Improved Function Signature:** `addSubscriber()` now accepts optional `$subscriberHash` parameter with auto-generation fallback
  - **Template Updates:** Updated unsubscribe form to use `subscriberHash` instead of `subscriberId`
  - **Template Placeholders:** Added new naming convention for email template placeholders:
    - New placeholders: `{campaignHash}`, `{subscriberHash}`, `{email}`
    - URL-encoded versions: `%7BcampaignHash%7D`, `%7BsubscriberHash%7D`, `%7Bemail%7D`
  - **Consistent Naming Convention:**
     - Hash values (string): Use `Hash` suffix - `subscriberHash`, `campaignHash`
     - Post IDs (integer): Use `Id` suffix - `subscriberId` (when int), `audienceId`, `campaignPostId`

### --- 1.0.15 ---
- **New Statistics Dashboard:** Added comprehensive activity tracking:
  ![Statistics dashboard](readme-assets/stats.png)
  - **Subscriber Growth:** Visualizes new subscriber trends over the last 12 months.
  - **Unsubscribe Growth:** Visualizes unsubscribe trends over the last 12 months.
  - **Unsubscribe Reasons:** Added a table displaying the latest unsubscribe reasons and dates.
  - **Overall active days & Campaign start days:** Combined view to compare when campaigns are sent vs. when users are active.
  - **Activity rating:** A calculated ratio of active days to campaign start days to identify optimal sending times.
  - **Overall active hours:** Aggregated hourly click data for the last 12 campaigns.
  - **Campaigns sent emails:** Overview of sent emails vs. failure rates.
  - **Campaigns links clicked unique users:** Tracking unique user engagement across campaigns.
  - **Campaigns links clicked total:** Total link clicks including multiple clicks by the same user.

- **New Dashboard Widget:** Added a dedicated "Activity Rating" widget to the WordPress dashboard for quick access to engagement metrics.
![Dashboard view](readme-assets/dashboard.png)

- **Improvements & Fixes:**
  - **Fixed:** Corrected percentage calculation for clicked links in campaign stats.
  - **Fixed:** Resolved CSS conflict in bar graphs (purple vs cyan).
  - **Fixed:** Prevented PHP warnings by checking `headers_sent()` before starting sessions.
  - **Fixed:** Handled empty data scenarios in bar graphs to prevent fatal errors.
  - **Fixed:** Corrected variable name typos in dashboard templates.
  - **Fixed:** Escaped campaign titles in dashboard for better security (XSS prevention).
  - **Fixed:** Ensured `linkCLicked` returns the updated count immediately.
  - **Fixed:** Saved unsubscribe timestamp (`unsub_time`) for accurate growth tracking (with fallback to `lastInteraction`).
  - **Fixed:** Resolved fatal error when `getCampaignById` returns null in email list template.
  - **Fixed:** Corrected unsubscribe link placeholder replacement logic (`{campaignHash}`).
  - **Fixed:** Handled `wp_insert_term` return values correctly to prevent fatal errors in audience creation.
  - **Security:** Added `Requires PHP: 8.0` to plugin header.
  - **Security:** Escaped email output in email list template to prevent XSS.
  - **Improved:** Split dashboard template into modular components for better maintainability.
  - **Improved:** Added campaign statistics graphs (Raw, Conversion, Links, Days, Hours) to the individual campaign edit/view screen.
  - **Improved:** Synchronized 'Unsubed' audience category with `unsubed` meta field automatically.
  - **Refactor:** Separated internal campaign IDs (`campaignPostId`) from public-facing hashes (`campaignHash`) for better security and cleaner architecture.

- Added comprehensive campaign statistics tracking with new counters
- Implemented tracking for newly unsubscribed users per campaign (`emailsNewlyUnsubed`)
- Enhanced click tracking with dual metrics (total clicks vs unique session clicks)
- Added detailed documentation (DOCUMENTATION.md) explaining all campaign fields and counters
- Campaign statistics now update correctly during test runs
- Improved counter initialization and update mechanisms
- **Major:** Migrated audience system from Gravity Forms to WordPress native taxonomy
  - Campaigns now use `mawiblah_subscriber_category` taxonomy for audience management
  - Removed hardcoded Gravity Forms dependencies from campaign creation and email sending
  - Added `Subscribers::getAllAudiences()` to retrieve all taxonomy audiences
  - Added `Subscribers::getSubscribersByAudience()` for efficient subscriber querying via tax_query
  - Updated `Subscribers::validateAudiences()` to validate taxonomy term IDs
- **New:** Added `Campaigns::updateCampaignStats()` function to calculate and update campaign statistics from subscriber meta data
- **New:** Added `Templates::renderTable()` for rendering styled data tables using template files
- **Improved:** Campaign list now displays human-readable audience names instead of IDs
- **Fixed:** Resolved undefined property error in `Subscribers::appendMeta()` for better compatibility with both ID and id properties
- **Documentation:** Updated DOCUMENTATION.md with new API functions and taxonomy audience system explanation

### --- 1.0.14 ---
- styling fixes
- date format update 
- back to list after creating campaign
- routing and layout updates

![Testing newsletter email](readme-assets/testing-list.jpg)

### --- 1.0.13 ---
- Test and approval implemented
- Moved email sending to an ajax async process
- Implemented force import from gravity forms

### --- 1.0.12 ---
- Added an action page with the ability to clear logs and manually sync entries/emails with Gravity Forms.

![Action page](readme-assets/action-page.png)

### --- 1.0.11 ---
- Added a meta-field to the subscribers' post-type for the last interaction and updated it after an email is sent.
- Added a meta-settings field to control the time between emails to the same subscriber.
  
![dont disturb settings](readme-assets/dont-disturb-threshold.png)

### --- 1.0.10 ---
- Implemented a setting to skip actual email sending for testing/debugging purposes.
- Displayed settings output on the test page.

![Settings output in the test page](readme-assets/settings-output-in-test.jpg)

### --- 1.0.9 ---
- Introduced a dedicated settings page in the admin interface to provide a centralized location for configuration.
- Added options to control email intervals and enable debugging with IP restrictions.
- Added the ability to toggle database logging via the settings page.
- Testing/Shout-out to [coderabit.ai](https://coderabit.ai) for the help with the code. Will see how it goes, but for now it seems helpful.
  
![Settings page](readme-assets/settings.jpg)

### --- 1.0.8 ---
- Saved click time for statistics, allowing analysis of the most "active" times for opening emails.
- Fixed a logical issue where all subscribers were flagged as having already been sent an email to that address.

### --- 1.0.7 ---
- Updated some logging mechanisms and added logging for skipped emails.

### --- 1.0.6 ---
- Fixed nonce issues for AJAX requests.

### --- 1.0.5 ---
- Fixed an issue where two messages were sent simultaneously during the unsubscribed process.

### --- 1.0.4 ---
- Fixed an issue with registering visits from link statistics.

### --- 1.0.3 ---
- Removed some debug code.
- Fixed an issue with WPML translations, likely caused by the plugin registration order. Adjusted the email template request to go through a REST request to ensure WPML initialization. 

### --- 1.0.2 ---
- added to the log function that it adds extra data to the content of the log
- fixed issue that in some cases was sending twice to the same email, issue was that in the source there was the same address  
used with some letters capitalized

### --- 1.0.1 ---
- Added a minimal action logger for debugging purposes to trace the flow of sending out campaigns.

### --- initial MVP ---
- Implemented minimal functionality to meet specific needs. Potential for making it more universal in the future.
![Mvp version](readme-assets/mvp.jpg)

