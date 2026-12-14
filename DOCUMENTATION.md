# MAWIBLAH Documentation

## Table of Contents
- [Features Overview](#features-overview)
- [User Flow Diagrams](#user-flow-diagrams)
  - [Subscription Form](#subscription-form)
  - [Campaign Lifecycle](#campaign-lifecycle)
  - [Unsubscribe Flow](#unsubscribe-flow)
- [Campaign Fields & Counters](#campaign-fields--counters)
- [Click Tracking](#click-tracking)
- [Email Templates](#email-templates)
- [Subscriber Management](#subscriber-management)
- [Scheduler](#scheduler)
- [Settings](#settings)
- [Dashboard Statistics](#dashboard-statistics)
- [Individual Campaign Statistics](#individual-campaign-statistics)
- [Subscription Form](#subscription-form-1)
- [REST Endpoints](#rest-endpoints)
- [Developer Hooks](#developer-hooks)
- [API Functions](#api-functions)
- [Send Condition Shortcodes](#send-condition-shortcodes)

## Features Overview

MAWIBLAH is a WordPress email campaign plugin that provides basic email marketing functionality without recurring costs.

## User Flow Diagrams

### Subscription Form

Shows how the shortcode / Gutenberg block renders a subscribe form and processes submissions. Includes honeypot spam protection, optional reCAPTCHA v3, multiple audience support, and re-subscribe confirmation for previously unsubscribed users.

```mermaid
flowchart TD
    A[Editor adds block or shortcode\naudiencces='hash1,hash2'] --> B[Page renders HTML form\nemail input · hidden honeypot · submit]
    B --> C{reCAPTCHA v3\nenabled in Settings?}
    C -- Yes --> D[Load reCAPTCHA v3 script\nattach token on submit]
    C -- No --> E[Plain form submit]
    D & E --> F[JS POST /wp-json/mawiblah/v1/subscribe\nemail · audienceHashes · honeypot · recaptchaToken]

    F --> G{Honeypot\nhas a value?}
    G -- Yes --> H[Silently return success\nbot rejected]
    G -- No --> I{reCAPTCHA\nenabled?}
    I -- Yes --> J[Verify token via\nGoogle reCAPTCHA API]
    J -- Score too low --> K[Return error:\nverification failed]
    J -- Score OK --> L{Valid\nemail format?}
    I -- No --> L
    L -- No --> M[Return error:\ninvalid email]
    L -- Yes --> N{Subscriber\nexists?}

    N -- No --> O[Create subscriber\ngenerate subscriberHash]
    O --> P[Add to all\ntarget audiences]
    P --> Q[Return success\nnewly subscribed]

    N -- Yes, unsubed --> R[Generate resubToken\nor reuse existing unsubToken]
    R --> S[Send re-subscribe\nconfirmation email with link\naudiences encoded in URL]
    S --> T[Return success\ncheck inbox to confirm]

    N -- Yes, active --> U{Already in\nall target audiences?}
    U -- Yes --> V[Return success\nsilently — no error]
    U -- No --> W[Add to missing\naudiences only]
    W --> X[Return success]

    H & K & M & Q & T & V & X --> Y[JS swaps form\nfor success or error message]

    T -.->|user clicks link| Z[GET confirmation URL\nresubToken · subscriberHash · audienceHashes]
    Z --> AA{resubToken\nvalid?}
    AA -- No --> AB[Show: invalid or\nexpired link page]
    AA -- Yes --> AC[Clear unsubed flag\nrestore unsub_time=null\nadd to target audiences]
    AC --> AD[Show: resubscribed\nsuccess page]
```

### Campaign Lifecycle

From creation through test, approval, and final send to all subscribers. For recurring schedules (daily/weekly/monthly), `Scheduler::resetCampaignForResend()` clears the locked template copy before each re-send when `rerender_on_recurring` is enabled (default on), so the template is re-fetched and re-rendered fresh on the next cron batch.

```mermaid
flowchart TD
    A[Admin creates campaign\ntitle · subject · template · audiences] --> B[Campaign saved as WP post]
    B --> B1{Any testers in\ncampaign audiences?}
    B1 -- No --> B2[Show error:\nno testers found\nblock test start]
    B1 -- Yes --> C[testStart\nsets testStarted timestamp]
    C --> D[Pre-fetch: testers + up to 100\nrandom non-testers from audiences\ngetTestModeSubscribers]
    D --> D2[JS calls REST API per\npre-filtered subscriber]
    D2 --> E{testMode?\ntestStarted AND NOT testApproved}
    E -- Yes --> F{Subscriber is a tester?}
    F -- No --> G[Skip: not a tester\n(random sample only)]
    F -- Yes --> H[Send test email via wp_mail\ndo-not-disturb threshold ignored\nlogged + noted in the send screen]
    G & H --> I{Last subscriber?}
    I -- No --> D2
    I -- Yes --> J[testFinish\nsets testFinished timestamp]
    J --> K{Admin reviews test emails}
    K -- Redo --> L[testReset\nclears all test timestamps]
    L --> C
    K -- Approve --> M[testApprove\nsets testApproved timestamp]
    M --> N[campaignStart\nsets campaignStarted\nstatus = sending-in-progress]
    N --> O[JS calls REST API per subscriber\nfor all audiences]
    O --> P{Unsubscribed?}
    P -- Yes --> Q[Skip\nincrement emailsUnsubed]
    P -- No --> P2{Failing Email\naudience?}
    P2 -- Yes --> P3[Skip\nincrement emailsSkipped]
    P2 -- No --> R{Already sent?}
    R -- Yes --> S[Skip: already sent]
    R -- No --> T{Do-not-disturb\nthreshold active?}
    T -- Yes --> U[Skip\nincrement emailsSkipped]
    T -- No --> V{Email sending\nenabled in settings?}
    V -- No --> W[Skip: emails disabled]
    V -- Yes --> X[Lock template\nFill placeholders\ncampaignHash · subscriberHash · email]
    X --> Y[wp_mail with PHPMailer\nexceptions enabled]
    Y -- Success --> Z[Mark subscriber as sent\nincrement emailsSent\nupdateCounters]
    Y -- Failed --> AA[Capture error reason\nStore in sent_{id}_error meta\nincrement email_fail_count\nincrement emailsFailed\nupdateCounters]
    AA --> AA2{email_fail_count\n>= threshold?}
    AA2 -- Yes --> AA3[Add to Failing Email audience\nskipped in all future sends]
    AA2 -- No --> AA4[Continue]
    Q & P3 & S & U & W & Z & AA3 & AA4 --> AB{Last subscriber?}
    AB -- No --> O
    AB -- Yes --> AC[campaignFinish\nsets campaignFinished timestamp]
```

### Unsubscribe Flow

Two separate entry points share the same end state: subscriber marked `unsubed`, added to the Unsubed audience, campaign counter incremented.

**Entry 1 — Mail client one-click (RFC 8058)**

Every campaign email includes `List-Unsubscribe` and `List-Unsubscribe-Post: List-Unsubscribe=One-Click` headers. Gmail, Apple Mail, and other RFC 8058-compliant clients use these to show a native "Unsubscribe" button that sends a `POST` directly to the endpoint — no browser, no confirmation page.

**Entry 2 — Human click (link in email body)**

The `[mawiblah_unsubscribe]` shortcode in the email body renders a link with `?subscriber=hash&unsubscribe=email&campaign=hash`. Clicking it opens a confirmation page in the browser.

```mermaid
flowchart TD
    MC[Mail client sends\nPOST /wp-json/mawiblah/v1/unsubscribe\nsubscriber · token · campaign] --> V1{subscriberHash\nfound?}
    V1 -- No --> E1[Return 404]
    V1 -- Yes --> V2{unsubToken\nvalid?}
    V2 -- No --> E2[Return 403]
    V2 -- Yes --> UNS[Mark unsubed\nadd to Unsubed audience\nincrement emailsNewlyUnsubed]
    UNS --> OK[Return 200 OK]

    HL[Subscriber clicks link in email\n?subscriber=hash&unsubscribe=email] --> B{unsubToken\nin URL?}
    B -- No --> C[unsubscribe called]
    C --> D{Found in Subscribers\nor Gravity Forms?}
    D -- No --> E[Show: not-found page]
    D -- Yes --> F{Exists in\nSubscribers table?}
    F -- No --> G[Add subscriber to DB]
    F -- Yes --> H[Get unsubToken]
    G --> H
    H --> I[Show: are-you-sure\nconfirmation page]
    I --> J[Subscriber submits confirmation\noptional feedback field]
    J --> B
    B -- Yes --> K[unsubscribeAprooved called]
    K --> L{Subscriber found?}
    L -- No --> M[Show: not-found page]
    L -- Yes --> N{Already\nunsubscribed?}
    N -- Yes --> O[Show: already-unsubed page]
    N -- No --> P{unsubToken valid?}
    P -- No --> Q[Show: not-found page]
    P -- Yes --> R[Mark unsubed=true\nstore unsub_time]
    R --> S[Add to Unsubbed audience]
    S --> T{Feedback\nsubmitted?}
    T -- Yes --> U[Store unsubed_feedback\non subscriber post]
    T -- No --> V{campaignHash\npresent?}
    U --> V
    V -- Yes --> W[Increment emailsNewlyUnsubed\non campaign]
    V -- No --> X[Show: unsubed success page]
    W --> X
```

## Campaign Fields & Counters

Each campaign in MAWIBLAH tracks various metrics and metadata stored as WordPress post meta fields:

### Basic Campaign Information
- **`campaignHash`** - Unique MD5 hash identifier for the campaign (generated from post ID, stored as `campaignHash` meta)
- **`contentTitle`** - Internal title/name for the campaign
- **`subject`** - Email subject line
- **`template`** - Email template to use
- **`audiences`** - Array of WordPress taxonomy term IDs representing subscriber audiences (uses `mawiblah_subscriber_category` taxonomy)
- **`status`** - Current campaign status (draft, sending-in-progress, completed, etc.)
- **`rerender_on_recurring`** - Boolean (`'1'`/`'0'`). When `'1'` (default), the locked template copy is cleared before each daily/weekly/monthly scheduled send so dynamic content (shortcodes, WP queries) is re-evaluated fresh. Has no effect on `once`-type schedules.
- **`dnd_threshold_override`** - Do-not-disturb threshold, in seconds, for the send currently running. Written by `SchedulerCron` when the schedule that started the send overrides the global setting, and deleted by `CronSend` when the send finishes. Absent means "use the global setting"; an explicit `0` means "no do-not-disturb check for this run".
- **`backgroundLastActivity`** - Unix timestamp of the last moment a batch of the running background send did work: set when a batch starts, every 30 seconds while it sends, and just before it queues the next batch. Cleared by `backgroundSendStart()` and `backgroundSendStop()`. `CronSend::resumeStalled()` reads it to tell a lost hand-off from a batch that is still busy — see [Resuming a stalled send](#resuming-a-stalled-send).
- **`backgroundStallReported`** - Unix timestamp; set once when a send idle for more than a day is logged as too old to resume, so the error is not repeated on every check. Cleared with `backgroundLastActivity`.
- **`send_condition_shortcode`** - Optional shortcode name (string, no brackets, no attributes). When set, `SchedulerCron` calls `do_shortcode("[{name} campaign_id='{id}']")` before every scheduled send. Empty/whitespace-only output → send is skipped and logged. Non-empty output → send proceeds normally. A name that is not a registered shortcode → send is skipped and logged. Leave blank to always send. Both the save and the scheduler reduce the value with `Campaigns::sendConditionShortcodeName()`, so a whole `[name campaign_id="5"]` counts as `name`.

### Email Delivery Counters
- **`emailsSend`** - Total number of emails successfully sent
- **`emailsFailed`** - Number of emails that failed to send
- **`emailsSkipped`** - Number of emails skipped (e.g., due to throttling, duplicates, or "don't disturb" threshold)
- **`emailsUnsubed`** - Number of recipients who were already unsubscribed when campaign ran
- **`emailsNewlyUnsubed`** - Number of recipients who unsubscribed after receiving this specific campaign

### Click Tracking Counters
- **`linksClickedTotal`** - Total number of all link clicks (includes repeat clicks from the same subscriber)
- **`linksClicked`** - Unique link clicks: each subscriber counts once per URL
- **`uniqueUserClicks`** - Number of unique users/subscribers who clicked any link in the campaign (counted once per subscriber)
- **`links`** - JSON object tracking individual URL click counts: `{"https://example.com": 5, "https://example.com/page": 3}`
- **`clicked_by`** / **`clicked_link`** - Which subscribers already clicked, and which URLs each of them clicked (one meta row each); cleared with the counters
- **`click_time`** - Timestamps of when links were clicked (stored as multiple meta entries for timing analysis)

### Campaign Workflow Status
- **`testStarted`** - Timestamp when test phase was initiated (or `false` if not started)
- **`testFinished`** - Timestamp when test phase completed (or `false` if not finished)
- **`testApproved`** - Timestamp when test was approved (or `false` if not approved)
- **`campaignStarted`** - Timestamp when actual campaign sending began (or `false` if not started)
- **`campaignFinished`** - Timestamp when campaign sending completed (or `false` if not finished)

## Architecture & Data Models

### Campaign Identification
The plugin uses two different identifiers for campaigns to ensure security and separation of concerns:

- **`campaignPostId` (int)**: The internal WordPress Post ID. Used exclusively in the admin dashboard, database operations, and internal logic.
- **`campaignHash` (string)**: A public-facing unique identifier (MD5 hash of the ID). Used in:
  - Unsubscribe links
  - Tracking URLs
  - Public-facing shortcodes
  - Email template placeholders (`{campaignHash}`)

### Counter Usage Examples

**Calculating unique user engagement rate:**
```
User Engagement Rate = (uniqueUserClicks / emailsSend) * 100
```

**Calculating engagement rate (unique link clicks):**
```
Link Engagement Rate = (linksClicked / emailsSend) * 100
```

**Calculating total interactions:**
```
Total Interactions = linksClickedTotal
```

**Calculating average clicks per engaged user:**
```
Avg Clicks Per User = linksClickedTotal / uniqueUserClicks
```

**Calculating campaign effectiveness:**
```
Delivery Rate = (emailsSend / (emailsSend + emailsFailed + emailsSkipped)) * 100
```

**Tracking unsubscribe impact:**
```
Unsubscribe Rate = (emailsNewlyUnsubed / emailsSend) * 100
```

## Click Tracking

MAWIBLAH tracks link clicks in three different ways to provide comprehensive engagement metrics:

### linksClickedTotal
**Total clicks including duplicates**

This metric counts every single click on links in your campaign, including multiple clicks from the same subscriber. It represents the total engagement with your campaign links.

- Incremented on every link click
- Includes duplicate clicks from same subscriber
- Useful for measuring overall engagement and interest
- Example: If one person clicks a link 5 times, this counts as 5

### linksClicked
**Unique clicks per subscriber and URL**

This metric counts each URL once per subscriber. If a subscriber clicks the same link several times -- on the same day or a week later, on their phone or their laptop -- it counts once.

- Incremented only for a subscriber's first click on a URL
- Repeat clicks by the same subscriber are ignored
- Remembered in the campaign's `clicked_link` meta (md5 of `subscriberHash` and URL), not in a PHP session
- Useful for measuring unique link engagement
- Example: If one person clicks 3 different links, this counts as 3

### uniqueUserClicks
**Unique visitors/users**

This metric counts the number of unique subscribers who clicked any link in the campaign. Each subscriber is counted only once, regardless of how many links they click.

- Incremented only once per subscriber per campaign
- Tracks unique visitors who engaged with the campaign
- Session is tracked using PHP sessions with `campaignHash` and `subscriberHash`
- Useful for measuring reach and user-level engagement
- Example: If one person clicks 5 different links multiple times, this counts as 1

### Implementation Details

When a link is clicked:
1. `linksClickedTotal` is always incremented (every click)
2. Session is checked for existing campaign/subscriber visit
3. If new subscriber (no `campaignHash` or `subscriberHash` in session), `uniqueUserClicks` IS incremented
4. If URL was not clicked in this session (`$_SESSION[$url]` not set), `linksClicked` IS incremented
5. If session already exists for that URL, only `linksClickedTotal` is updated

This triple-tracking approach gives you:
- **Total engagement** (linksClickedTotal: how many times content was accessed)
- **Unique link engagement** (linksClicked: how many different links were clicked across sessions)
- **Unique user reach** (uniqueUserClicks: how many different subscribers engaged)

## Email Templates

Email templates are created using shortcodes and can include HTML content. Templates are processed through WordPress's shortcode system before being sent.

### Shipped templates

| File | Purpose |
|---|---|
| `email_templates/mawiblah-newsletter-template.html` | The default newsletter. Logo, campaign title and content, the latest 3 articles via `[mawiblah_newest_articles count="3"]`, a sign-off, social profiles and the unsubscribe link. Pick it in the campaign's Template field, or override it from a theme. |
| `email_templates/mawiblah-all-variables-test.html` | A diagnostic letter, not a letter to send. It carries every variable Mawiblah supports exactly once — all built-in `mawiblah_` shortcodes and all six static placeholders — each wrapped in an element that names it: `<li data-mawiblah-marker="mawiblah_title">[mawiblah_title]</li>`. Render it and any marker still holding its own token is a variable that was not replaced, named. |

There is no shipped HTML default for `resubscribe-confirm`, the subscription confirmation letter:
without a theme file of that name the plain-text letter is sent.

The diagnostic template is what the automated checks render — `tests/Integration/EmailTemplateTest.php`
under `composer test`, and the **Default Email Templates** scenario on the Mawiblah → Tests page.
Both assert that no marker still contains its token, so adding a shortcode to
`ShortCodes::register()` without adding a marker to the template fails the suite.

### Template Placeholders

The following placeholders can be used in email templates and will be automatically replaced with actual values:

**Current Naming Convention:**
- `{campaignHash}` - The campaign's unique hash identifier
- `{subscriberHash}` - The subscriber's unique hash identifier  
- `{email}` - The subscriber's email address
- `%7BcampaignHash%7D` - URL-encoded version of campaignHash
- `%7BsubscriberHash%7D` - URL-encoded version of subscriberHash
- `%7Bemail%7D` - URL-encoded version of email

### Shortcodes

There is no fixed list of supported shortcodes. **Any shortcode registered in WordPress** — by
Mawiblah, your theme, or any other plugin — is evaluated in the email template and in the
campaign content, and is replaced by whatever that shortcode returns. If it works in a post, it
works in a letter.

Shortcodes are evaluated twice: once when the template is locked for the campaign
(`Campaigns::lockTemplate()`), and once per recipient just before sending
(`Campaigns::fillTemplate()`). The second pass is what expands shortcodes that came in with the
campaign content, and what lets a shortcode render something different per subscriber.

The built-in `mawiblah_` shortcodes are examples rather than the whole vocabulary:

| Shortcode | Renders |
|---|---|
| `[mawiblah_title]` | The campaign's `contentTitle` (falling back to the campaign post title) |
| `[mawiblah_content]` | The campaign's content |
| `[mawiblah_subject]` | The campaign's e-mail subject; `emoji="0"` leaves out its emoji (for `<title>`, where WordPress's emoji images would show as text) |
| `[mawiblah_unsubscribe]` | The unsubscribe link for this recipient |
| `[mawiblah_logo_src]`, `[mawiblah_logo_alt]` | Site logo image and alt text |
| `[mawiblah_website_url]` | Site URL |
| `[mawiblah_social_profiles]` | A fixed Facebook link -- register your own shortcode for real profile links |
| `[mawiblah_newest_articles_title]`, `[mawiblah_newest_articles_paragraph]` | The heading and intro line above the newest articles (translated) |
| `[mawiblah_newest_articles count="3"]` | `<li>` items for the newest posts, each link carrying the campaign's tracking parameters (`count` defaults to 5) |
| `[mawiblah_end_title]`, `[mawiblah_end_content]` | The sign-off heading and paragraph (translated) |
| `[mawiblah_subscribe_form]` | The subscription form |
| `[mawiblah_new_posts_since_last_sent]` | A send condition, not letter content -- see [Send Condition Shortcodes](#send-condition-shortcodes) |

`[mawiblah_title]` and `[mawiblah_content]` know which campaign is being rendered, so they work in
an email template even though it is rendered outside the WordPress loop. Outside a campaign send
they fall back to the current post, then to a generic default.

> **Removed in 1.0.42:** `[gdlnks_newsletter_title]` and `[gdlnks_newsletter_content]` were
> replaced by a hardcoded `str_replace` specific to one site's theme. They are no longer special —
> use `[mawiblah_title]` and `[mawiblah_content]` instead. A custom template still containing the
> old tags will now render them literally.

## Subscriber Management

### Audience/Category Management
Subscribers are organized using WordPress taxonomy (`mawiblah_subscriber_category`). This provides:
- **Native WordPress integration** - Uses standard WordPress taxonomy system
- **Flexible categorization** - Create unlimited audience segments
- **Easy management** - Manage audiences through WordPress admin interface
- **Campaign targeting** - Select multiple audiences when creating campaigns

### Import Sources
- **Gravity Forms**: Automatically imports from form entries (legacy support maintained)
- **Manual Import**: Add subscribers directly
- **Mailchimp Import**: Import unsubscribed users from Mailchimp

### System Audiences

Three audiences are created automatically by the plugin and cannot be deleted safely:

| Audience | Purpose |
|---|---|
| **Unsubed** | Subscribers who have unsubscribed. All sends are skipped. |
| **Testers** | Subscribers who receive test emails when a campaign is in test mode. |
| **Failing Email** | Subscribers whose email address has failed to deliver `N` times (configurable threshold, default 3). All sends are skipped. |

### Failed Email Tracking

Each time `wp_mail()` fails for a subscriber, the plugin:
1. Stores the mailer error reason in `sent_{campaignId}_error` post meta.
2. Increments the `email_fail_count` meta counter on the subscriber.
3. Once `email_fail_count` reaches the configured threshold, automatically adds the subscriber to the **Failing Email** audience.

The threshold is configurable under **Settings → Failing Email**. Subscribers in the Failing Email audience are skipped in all future campaign sends (counted as `emailsSkipped`).

### Bounced Emails

`wp_mail()` only knows whether the outgoing mail server accepted a message. A dead mailbox at a live
domain is accepted, reported as sent, and bounced minutes later by the receiving server — as an
e-mail, a delivery status notification (RFC 3464), to the sender. `Bounces` reads that mailbox over
IMAP (`directorytree/imapengine`, no PHP `imap` extension needed) and holds every bounce for approval.

```mermaid
flowchart TD
    A[Hourly cron or "Check mailbox now"] --> B[Read headers above the saved UID cursor]
    B --> C{multipart/report?}
    C -- No --> D[Skip, advance cursor]
    C -- Yes --> E[Fetch whole message, BODY.PEEK]
    E --> F{message/delivery-status part?}
    F -- No --> D
    F -- Yes --> G[One pending row per failed recipient]
    G --> D
    G --> H[Bounced Emails page]
    H -- Count as failure --> I[email_fail_count + 1, bounce meta, delete report]
    I --> J{Reached the failure threshold?}
    J -- Yes --> L[Failing Email audience]
    J -- No --> M[Still receives campaigns]
    H -- Move to Failing Email --> N[Failing Email audience, bounce meta, delete report]
    H -- Dismiss --> K[Delete report only]
```

- **Decisions.** Per row or in bulk. *Count as failure* goes through `Subscribers::countFailure()`,
  the same path a failed `wp_mail()` takes via `sentEmailFailed()`, so both reach Failing Email at the
  one threshold. *Move to Failing Email* calls `Subscribers::moveToFailingEmail()` directly. The row's
  `resolution` records which happened: `counted`, `counted_moved`, `moved` or `no_subscriber`.
- **Kinds.** `BounceParser::classify()` labels each failed recipient, in this order:
  - `quota` — permanent or temporary, an `x.2.2` status or a diagnostic saying over quota, mailbox
    full or storage allocation (e.g. iCloud's `552 5.2.2 … user is over quota`). The mailbox exists
    and has no room.
  - `inactive` — permanent or temporary, an `x.2.1` status or a diagnostic saying inactive user,
    account disabled, deactivated or suspended (e.g. inbox.lv's `554 5.2.1 … Inactive user`). The
    mailbox exists but is switched off, and can take mail again if its owner signs in.
  - `soft` — any other 4.x.x.
  - `spam` — a permanent failure with a 5.7.x security/policy status, or a diagnostic naming spam, a
    block list, Spamhaus, a DNSBL/RBL or reputation (e.g. amavisd's `554 5.7.0 Reject, id=… - spam`).
    The mailbox works and only the message was refused.
  - `hard` — any other 5.x.x.

  The page filters by kind. The 1.1.3 migration runs `Bounces::reclassify()`, which puts every stored
  row back through the current rule, so rows recorded before a kind existed are relabelled.

- **Read-only until approved.** A check never flags, moves or deletes; messages stay unread.
- **Matching.** Campaign e-mails carry `X-Mawiblah-Campaign` and `X-Mawiblah-Subscriber` (hashes). A
  report quotes them back; mail sent before 1.1.0 is matched by the address in `Original-Recipient`
  or `Final-Recipient`.
- **Storage.** `{prefix}mawiblah_bounces`, one row per recipient, unique on
  `(mailbox, uidvalidity, uid, recipient)` so re-reading a report inserts nothing. The cursor lives
  in the `mawiblah_bounce_cursor` option and resets when the mailbox or its `UIDVALIDITY` changes.
- **Subscriber meta** written on approval: `bounce_hard_count`, `bounce_inactive_count`, `bounce_quota_count`, `bounce_soft_count`, `bounce_spam_count`,
  `bounce_last_at`, `bounce_last_status`, `bounce_last_reason`, `bounce_last_campaign`.
- **Deleting a report** stores `\Deleted` on its UID and runs `UID EXPUNGE` for that UID only
  (UIDPLUS); a plain `EXPUNGE` would also remove anything else flagged in the folder. Refused when the
  mailbox settings or `UIDVALIDITY` differ from those the report was read under.
- **Credentials** are set under **Settings → Bounced Emails**; the password is encrypted with a key
  derived from the wp-config.php salts (`Secrets`). `MAWIBLAH_BOUNCE_HOST`, `MAWIBLAH_BOUNCE_USER`
  and `MAWIBLAH_BOUNCE_PASS` constants take precedence.

### Subscriber Features
- Unsubscribe functionality with confirmation page (human click) and RFC 8058 one-click (mail client)
- `List-Unsubscribe` + `List-Unsubscribe-Post` headers on every campaign email
- Last interaction tracking (first and last interaction timestamps)
- Email throttling (configurable time between emails to same subscriber)
- Duplicate detection (case-insensitive email matching)
- Taxonomy-based audience assignment
- Automatic "Failing Email" flagging after repeated delivery failures

## Scheduler

A schedule is its own post (`mawiblah_scheduler`) pointing at one campaign. One WP-Cron event,
`mawiblah_scheduler_check`, walks every active schedule at the interval configured under
**Settings → Sending → Scheduler check interval** and starts a background send for any that is due.

### Scheduler fields

| Field | Type | Purpose |
|---|---|---|
| `campaign_id` | int | Campaign post ID to send |
| `status` | string | `active`, `paused` or `completed` |
| `schedule_type` | string | `once`, `daily`, `weekly` or `monthly` |
| `run_history` | array | The last 50 runs, test runs included: started, finished, campaign_id, campaign, sent, failed, skipped, unsubed, and `skipped_reason` for an occurrence that did not send; a test run also has `test` (`true`) and `test_for` (the `next_send` it tested) |
| `send_time` | string | `H:i` in the site timezone |
| `send_day` | int | Day-of-week (`0`=Sun…`6`=Sat) for weekly; day-of-month (`1`-`31`) for monthly |
| `send_date` | string | `YYYY-MM-DD`, for `once` schedules |
| `next_send` | int | Unix timestamp of the next occurrence |
| `end_date` | string | Optional `YYYY-MM-DD` cutoff for recurring schedules; empty = forever |
| `last_sent` | int | Unix timestamp of the last occurrence that fired |
| `override_dnd` | bool | `1` when this schedule replaces the global do-not-disturb threshold |
| `dnd_threshold` | int | Threshold in seconds used when `override_dnd` is on; `0` means no do-not-disturb check |
| `test_run` | bool | `1` to send a test run before each occurrence. Absent counts as on |
| `test_run_days` | int | Days before `next_send` the test run is due, `1`–`30`, default `1` |
| `test_run_for` | int | The `next_send` last tested, so each occurrence is tested once |

### Test run

With **Send a test run to the campaign's testers before each send** ticked (the default),
`SchedulerCron::check()` calls `maybeRunTest()` for every active schedule before deciding whether it
is due. A test run is due from `test_run_days` calendar days before `next_send` (site timezone, same
time of day) until `next_send` itself, unless `test_run_for` already holds that occurrence or it
falls after the `end_date`.

```mermaid
flowchart TD
    A[SchedulerCron::check] --> B{test_run on and\ndue_at <= now < next_send?}
    B -- No --> Z[nothing]
    B -- Yes --> C{test_run_for == next_send?}
    C -- Yes --> Z
    C -- No --> D[write test_run_for]
    D --> E{send condition\nrefuses?}
    E -- Yes --> F[recordTestRun with reason]
    E -- No --> G[CronSend::sendTestRun\ntesters only, subject '[Test] …']
    G --> H[recordTestRun with counts]
```

`CronSend::sendTestRun()` sends synchronously to the testers in the campaign's audiences
(`Subscribers::getTestModeSubscribers($audiences, 0)`), renders with `lockTemplate($campaign, true)`
and has no open-tracking pixel. It leaves the real send untouched: no campaign counters, no
`campaignStarted`/`campaignFinished`/`backgroundStarted`, only the test-mode `sent_test_{id}` key
(cleared first), and **no `lastInteraction` stamp** — otherwise the do-not-disturb window would keep
the testers out of the real send. Testers ignore the do-not-disturb threshold as in a manual test;
unsubscribed and failing addresses are skipped, and nothing is sent while e-mail sending is off. A
failed test e-mail is logged as an error and not counted against the address.

The campaign need not be test-approved for a test run; the real send still requires it.

### Send test e-mail

The **Send test e-mail** box on a schedule's edit screen sends the next send's letter to one address,
now: the address field starts as the site admin's (`admin_email`). `Scheduler::sendTestEmail($scheduler,
$email)` picks the letter -- for an active schedule with `next_send` ahead, the occurrence's run campaign
from `prepareRunCampaign()` (made now if the test run has not made it, then used by the test run and the
real send), so the "Next send only" changes are in it; otherwise the schedule's campaign as it stands --
and `CronSend::sendTestEmail($campaignId, $email)` sends it with `[Test]` before the subject.

It changes nothing: no counters, no `campaignStarted`/`backgroundStarted`, the campaign's `status` is put
back after `lockTemplate()`, nothing is added to `run_history`, and the address is marked as sent under
neither key, so the scheduled test run and the real send treat it as before. An address that belongs to a
subscriber is filled in as that subscriber (their hash, unsubscribe headers); any other gets a stand-in with
`subscriberHash` `test`. Refused, with the reason on the screen, for an invalid address or while e-mail
sending is off. Each attempt is logged under `scheduler`.


### Do-not-disturb override

By default a scheduled send obeys the global **Don't Disturb Threshold** — the minimum time
before the same subscriber may be contacted again. A schedule that needs its own cadence (a
daily alert next to a monthly newsletter, say) can override it: tick **Override the global
threshold for this schedule** on the schedule form and enter the number of seconds. The field
is prefilled with the current global value.

The override belongs to the *run*, not to the campaign:

```mermaid
flowchart TD
    A[SchedulerCron::check\nschedule is due] --> B{override_dnd?}
    B -- Yes --> C[Write dnd_threshold_override\nto the campaign]
    B -- No --> D[Delete dnd_threshold_override\nfrom the campaign]
    C & D --> E[Reset campaign\nbackgroundSendStart\nCronSend::schedule]
    E --> F[CronSend::processBatch]
    F --> G{campaign has\ndnd_threshold_override?}
    G -- Yes --> H[Use it — 0 disables\nthe check for this run]
    G -- No --> I[Use Settings::dontDisturbThreshold]
    H & I --> J[Send / skip each subscriber]
    J --> K{More subscribers?}
    K -- Yes --> F
    K -- No --> L[campaignFinish\nclearDoNotDisturbOverride]

    style C fill:#15803d,color:#fff
    style D fill:#dc2626,color:#fff
    style H fill:#f59e0b,color:#000
    style L fill:#15803d,color:#fff
```

Resolution order in `CronSend::doNotDisturbThreshold()`:

1. The campaign's `dnd_threshold_override` meta, if it exists — including a value of `0`, which
   turns the check off for that run.
2. Otherwise the global `Settings::dontDisturbThreshold()`.

Because the meta is written immediately before the send and deleted when the send finishes, no
other path is affected: `/send-email` (browser-driven sends), test sends and the campaign list
all keep reading the global setting. A schedule whose override is later switched off deletes the
meta on its next occurrence, so a stale number cannot survive.

The resolved threshold and where it came from (`schedule` or `global`) are recorded in the
`scheduler` log entry written when the send starts:

```
[2026-09-02 09:00:01] [scheduler] Scheduled campaign started: Weekly digest | {"schedulerId":12,"campaignPostId":42,"scheduleType":"weekly","dndThreshold":86400,"dndSource":"schedule"}
```

### Resuming a stalled send

A background send moves from batch to batch through one WP-Cron event, `mawiblah_background_send`,
which each batch queues for the next. WP-Cron keeps its whole queue in a single option, and every
cron run reads it, changes its part and writes all of it back. A concurrent run that read the queue
just before a batch queued its successor writes the older copy back and the event is lost. Nothing
else would ever wake the send: it stays started and not finished, and the scheduler skips every
later occurrence of its schedule as "previous send still running".

`SchedulerCron::check()` therefore calls `CronSend::resumeStalled()` on every run, for every
background send — scheduled or started by hand:

```mermaid
flowchart TD
    A[SchedulerCron::check] --> B[CronSend::resumeStalled]
    B --> C{backgroundStarted\nand not campaignFinished?}
    C -- No --> Z[leave it]
    C -- Yes --> D{next batch queued?}
    D -- Yes --> Z
    D -- No --> E{idle since\nbackgroundLastActivity}
    E -- "< 10 min: a batch is busy" --> Z
    E -- "10 min – 1 day" --> F[queue the next batch\nlog 'Stalled send resumed']
    E -- "> 1 day" --> G[log once as an error\nleave it for a person]

    style F fill:#15803d,color:#fff
    style G fill:#f59e0b,color:#000
```

A batch that is sending has no event queued either, which is why `backgroundLastActivity` is
refreshed every 30 seconds while it works. The resumed batch skips everyone already recorded
under `sent_{campaignId}`, so nobody is sent the letter twice. How soon a lost hand-off is caught
depends on the **Scheduler check interval**: at 15 minutes a send loses 10–25 minutes, at the
hourly default up to 70.

## Settings

The Settings page is split into tabs, one per section of `config/settings.json`: **Sending**,
**Failing Email**, **Bounced Emails**, **Subscription Form**, **Open Tracking** and **Logging**.
A setting is stored under its field id (`_mawiblah-<id>`), never under its tab, so moving a field
between tabs keeps its saved value.

### Sending

| Setting | Option | Default | Purpose |
|---|---|---|---|
| Don't Disturb Threshold | `dont-disturb-threshold` | `2592000` (30 days) | Minimum seconds before the same subscriber is e-mailed again |
| Time between emails | `time-between-emails` | `1` | Seconds between two e-mails of a browser-driven send |
| Email sending | `dont-send-emails` | -- | `send-emails` sends; anything else runs every step without sending (`Settings::sendEmails()`) |
| Subscribers per cron batch | `background-batch-size` | `100` | Subscribers one background batch handles |
| Scheduler check interval | `scheduler-interval` | `3600` | How often `mawiblah_scheduler_check` runs, 1 minute to 1 day |

The **Don't Disturb Threshold** set here is the site-wide default. An individual schedule can
override it — see [Scheduler](#scheduler) — in which case the override applies only to the sends
that schedule starts.

### Failing Email
- **Failure threshold** — number of failed sends before a subscriber is moved to the Failing Email audience (default: 3, minimum: 1)

### Logging
- Enable debugging with IP restrictions
- Skip actual email sending for testing (on the **Sending** tab)
- **File logging** — when enabled (option value `enable-file-log`; the legacy `enable-db-log` still counts), log entries are written to daily files at `{uploads}/mawiblah/logs-{random}/mawiblah-YYYY-MM-DD.log`. Each entry is a single line: `[timestamp] [action] message | {json context}`. Use the **Logs** page to view file list and clear all logs. Files can also be read directly via SSH or the hosting file manager.

- **Slack webhook URL** and **Send to Slack** (`logs_slack_webhook`, `logs_slack_level`: `errors` or `all`) — log entries posted to a Slack incoming webhook, errors even with file logging off. The button beside the field sends a test message.

### Open Tracking
- **Enable open tracking** (`open-tracking-enabled`: `disabled` / `enabled`) — adds a 1×1 pixel
  (`GET /wp-json/mawiblah/v1/open`) to real sends and records unique opens per subscriber per
  campaign. `Settings::openTrackingEnabled()`. From 1.0.40 to 1.1.12 the field offered the reCAPTCHA
  choices by mistake and could not be switched on; 1.1.13 restores Disabled / Enabled.

### Click Timing
Campaign click times are logged to analyze when subscribers are most active, helping optimize send times.

## Dashboard Statistics

The dashboard provides comprehensive analytics to help optimize campaign performance. These statistics are available on the main plugin dashboard and as WordPress dashboard widgets.

### Overall Active Days & Campaign Start Days
Compares two datasets to identify alignment between sending schedules and user activity:
- **Active Days:** Aggregates click timestamps by day of the week for the last 12 campaigns.
- **Start Days:** Aggregates campaign start timestamps by day of the week for the last 12 campaigns.

### Activity Rating
A calculated metric to evaluate the efficiency of sending days:
```
Activity Rating = Active Days Count / Campaign Start Days Count
```
- **High Rating (>1):** Users are more active on these days than you are sending campaigns (Opportunity).
- **Low Rating (<1):** You are sending more campaigns than users are engaging with (Potential oversaturation).

### Overall Active Hours
Aggregates click timestamps by hour of the day (0-23) for the last 12 campaigns to identify peak engagement hours.

### Subscriber & Unsubscribe Growth
Visualizes the growth of your subscriber base and unsubscribe trends over the last 12 months, helping you track list health and retention.

## Individual Campaign Statistics

When viewing or editing a specific campaign, detailed statistics are provided to analyze its performance:

### Campaign Raw Stats
A breakdown of the campaign's delivery status, including sent, failed, and skipped emails.

### Campaign Conversion Rate
A visual comparison of key metrics:
- **Delivery:** Sent, failed, and skipped counts.
- **Engagement:** Unique user clicks ("User opened") and total unique link clicks.
- **Attrition:** Total unsubscribed and newly unsubscribed users for this campaign.

### Link Performance
Shows which specific links in the campaign received the most clicks.

### Activity Timing
- **Activity by Day:** Shows which days of the week generated the most engagement for this campaign.
- **Activity by Hour:** Shows the time of day when subscribers were most active.

## Subscription Form

### Shortcode

```
[mawiblah_subscribe_form audiences="hash1,hash2"]
```

- `audiences` — comma-separated `audienceHash` values (plural, matches campaign field naming). Omit to subscribe without audience assignment.
- The admin does not list audience hashes. The block's settings panel lists the audiences by name and stores their hashes for you; from code, `Subscribers::getAllAudiences()` returns each audience with its `audienceHash`.

### Gutenberg Block

Block name: `mawiblah/subscription-form`. Add via the block inserter under **Widgets**. Select target audiences in the block settings panel (Inspector Controls). The block is server-side rendered — identical output to the shortcode.

### HTML Structure & Class Reference

```html
<div class="mawiblah-subscribe-form">
  <form class="mawiblah-subscribe-form__form">
    <input type="text" name="website" style="display:none" tabindex="-1" autocomplete="off" />
    <div class="mawiblah-subscribe-form__field">
      <label class="mawiblah-subscribe-form__label" for="mawiblah-email">Email</label>
      <input class="mawiblah-subscribe-form__input" type="email" id="mawiblah-email" />
    </div>
    <div class="mawiblah-subscribe-form__actions">
      <button class="mawiblah-subscribe-form__button" type="submit">Subscribe</button>
    </div>
  </form>
  <div class="mawiblah-subscribe-form__message mawiblah-subscribe-form__message--success" hidden></div>
  <div class="mawiblah-subscribe-form__message mawiblah-subscribe-form__message--error"   hidden></div>
</div>
```

**JS state modifiers on wrapper:**
- `mawiblah-subscribe-form--loading` — while fetch is in flight
- `mawiblah-subscribe-form--submitted` — after success (theme can hide the form with `.mawiblah-subscribe-form--submitted .mawiblah-subscribe-form__form { display: none }`)

### Settings — reCAPTCHA

| Option key | Type | Purpose |
|---|---|---|
| `mawiblah-recaptcha-enabled` | select (`disabled` / `v2` / `v3`) | `v2` is the "I am not a robot" checkbox, `v3` is invisible and passes from a score of 0.5. The stored `enabled` of older versions reads as `v3` |
| `mawiblah-recaptcha-site-key` | text | Google site key (public) |
| `mawiblah-recaptcha-secret-key` | text | Google secret key (private) |

The key pair has to be of the version chosen. PHP getters: `Settings::recaptchaVersion()`,
`Settings::recaptchaEnabled()`, `Settings::recaptchaReady()` (a version and both keys),
`Settings::recaptchaSiteKey()`, `Settings::recaptchaSecretKey()`.

### REST Endpoints

All routes are under `/wp-json/mawiblah/v1` and registered in `Init::setup_api_routes()`.

| Route | Method | Access | Purpose |
|---|---|---|---|
| `/subscribe` | POST | public | The subscription form (below) |
| `/unsubscribe` | GET, POST | public | Unsubscribe link and RFC 8058 one-click (below) |
| `/open` | GET | public | Open-tracking pixel: `subscriber`, `campaign` hashes; records a unique open when open tracking is on and always answers a 1×1 GIF |
| `/send-email` | POST | `edit_others_posts` | One e-mail of a browser-driven send: `campaignPostId`, `subscriberId`, `email`, `lastItem` |
| `/background-progress` | GET | `edit_others_posts` | Counters of a background send for the progress screen: `campaignPostId` |
| `/get-html-template` | POST | `edit_others_posts` | The template loopback `Templates::copyTemplate()` uses to render a letter in the campaign's language |
| `/test` | GET | `edit_others_posts` | Answers `{"status":"ok"}`; a connectivity check |

`POST /wp-json/mawiblah/v1/subscribe` — public, no authentication required.

**Request body:**
```json
{
  "email": "user@example.com",
  "audienceHashes": ["hash1", "hash2"],
  "audienceSignature": "…",
  "honeypot": "",
  "recaptchaToken": "..."
}
```

**Responses:**
```json
{ "status": "ok",    "message": "You are now subscribed!" }
{ "status": "ok",    "message": "Check your inbox to confirm your subscription." }
{ "status": "error", "message": "Invalid email address." }
{ "status": "error", "message": "Verification failed. Please try again." }
```

`audienceSignature` is the HMAC the rendered form carries for its audience list
(`SubscriptionForm::audienceSignature()`); a list without a matching signature is refused with
"Verification failed", so a request cannot add itself to audiences the form did not offer. Code that
subscribes from PHP calls `mawiblah_subscribe()` / `SubscriptionForm::subscribeByEmail()` instead.

`GET|POST /wp-json/mawiblah/v1/unsubscribe` — public, no authentication required. Only `GET` and `POST` are accepted; other verbs return `405`.

| Method | Used by | Behaviour |
|---|---|---|
| `POST` | Mail client (RFC 8058 one-click) | Validates `subscriber` + `token` query params, immediately unsubscribes, returns `200 OK`. |
| `GET` | Human clicking header link | Redirects to `?subscriber=...&unsubscribe=...&unsubToken=...` confirmation page. |

**Query parameters (both methods):**
- `subscriber` — `subscriberHash` of the recipient
- `token` — `unsubToken` of the recipient
- `campaign` — `campaignHash` of the campaign (used to increment `emailsNewlyUnsubed`)

These parameters are automatically included in the `List-Unsubscribe` header attached to every campaign email.

### Audience Hash

Each audience (taxonomy term) has a stable `audienceHash` — an MD5 of its `term_id`, stored as term meta. Generated lazily on first access via `Subscribers::appendAudienceMeta()`. Use `Subscribers::getAudienceByHash(string $hash)` to resolve a hash back to an audience object.

## Developer Hooks

| Hook | Type | Arguments | When |
|---|---|---|---|
| `mawiblah_subscribed` | action | `string $email, array $audienceHashes, object $subscriber` | After every successful subscription: the form, `mawiblah_subscribe()` or `SubscriptionForm::subscribeByEmail()` |
| `mawiblah_campaign_finished` | action | `int $campaignPostId` | When a campaign's send is over, however it was started (`Campaigns::campaignFinish()`). The scheduler closes its run history entry here |
| `mawiblah_recaptcha_pre_verify` | filter | `?bool $verified, string $token` | Before the subscription form's captcha is checked with Google: return `true`/`false` to decide, `null` to proceed. Used by the self-tests |
| `mawiblah_bounce_mailbox` | filter | `array $config` | The IMAP connection settings (`host`, `port`, `encryption`, `username`, `password`, `folder`) |
| `mawiblah_bounce_folder` | filter | `null` | Return an `ImapEngine` `FolderInterface` to read bounces from it instead of connecting. Used by the tests |

## API Functions

### Campaign Statistics
**`Campaigns::getClickTimesByDayOfWeekForLastCampaigns(int $limit = 12): array`**

Aggregates click data by day of the week for the specified number of recent campaigns:
```php
$stats = Campaigns::getClickTimesByDayOfWeekForLastCampaigns(12);
// Returns ['Monday' => 50, 'Tuesday' => 30, ...]
```

**`Campaigns::getCampaignStartTimesByDayOfWeek(int $limit = 12): array`**

Aggregates campaign start times by day of the week:
```php
$stats = Campaigns::getCampaignStartTimesByDayOfWeek(12);
// Returns ['Monday' => 2, 'Tuesday' => 1, ...]
```

**`Campaigns::getClickTimesByHourOfDayForLastCampaigns(int $limit = 12): array`**

Aggregates click data by hour of the day (0-23):
```php
$stats = Campaigns::getClickTimesByHourOfDayForLastCampaigns(12);
// Returns [0 => 5, 1 => 2, ..., 14 => 150, ...]
```

### Audience Management
**`Subscribers::getAllAudiences(): array`**

Retrieves all available taxonomy audiences:
```php
$audiences = Subscribers::getAllAudiences();
// Returns array of audience objects with term_id, name, description
```

**`Subscribers::getSubscribersByAudience(int $audienceId): array`**

Gets all subscribers for a specific audience using WordPress tax_query:
```php
$subscribers = Subscribers::getSubscribersByAudience($audienceId);
// Returns array of subscriber objects
```

**`Subscribers::validateAudiences(array $audiences): bool`**

Validates that audience IDs exist in the taxonomy:
```php
$isValid = Subscribers::validateAudiences([1, 2, 3]);
// Returns true if all audience IDs are valid taxonomy terms
```

### Table Rendering
**`Templates::renderTable(array $headers, array $data): void`**

Renders a styled data table using the `campaign/table-stats.php` template:
```php
$headers = ['Campaign', 'Sent', 'Failed', 'Opened'];
$data = [
    ['Summer Sale', '1000', '5', '750'],
    ['Winter Newsletter', '850', '3', '620']
];
Templates::renderTable($headers, $data);
```

## Send Condition Shortcodes

A campaign can define an optional **Send Condition Shortcode** (Campaign Details → "Send Condition Shortcode" field). Before every scheduled send `SchedulerCron` evaluates the shortcode and decides whether to proceed:

| Shortcode output | Outcome |
|---|---|
| Non-empty string | Send proceeds normally |
| Empty / whitespace only | Send is skipped; reason logged as `scheduler` with action detail |
| Not a registered shortcode | Send is skipped; reason logged and recorded in the schedule's run history |

The field holds the shortcode **name only** — e.g. `mawiblah_new_posts_since_last_sent`. The brackets and `campaign_id` are added by the scheduler, so a value entered as a whole shortcode used to be wrapped twice, and the text left around the answer made it non-empty: the condition could never block a send.

`Campaigns::sendConditionShortcodeName(string $value): ?string` reads the name out of a value (`[name campaign_id="5"]` → `name`, blank → `''`, no readable name → `null`). It is applied:

- **On save** (`Campaigns::saveMetaBoxData()`): the name is stored. A value that had to be reduced, or a name no shortcode is registered under, leaves a warning notice; a value with no readable name leaves the stored condition unchanged with an error notice. Notices are kept per user in the `mawiblah_send_condition_notice_{user_id}` transient and shown by `Campaigns::showSendConditionNotices()` on the next admin page.
- **Before each scheduled send** (`SchedulerCron::check()`): so a campaign stored before validation existed still behaves. A name `shortcode_exists()` does not know is skipped rather than evaluated — WordPress would print it back as text, which reads as "send".

### Shortcode contract

The shortcode is called as `[shortcode_name campaign_id="N"]`, where `N` is the campaign post ID. This is what the scheduler builds from the field, not what goes into it. The handler must:
- Accept `campaign_id` as an attribute.
- Return a **non-empty string** to allow the send.
- Return an **empty string** (or nothing) to block the send.

Leave the field blank to always send, regardless of conditions.

### Built-in example: `mawiblah_new_posts_since_last_sent`

Returns `"yes"` when at least one `post` has been published since the campaign's last send, otherwise `""`. Ideal for digest newsletters that should only go out when there is fresh content.

- The last send is `Campaigns::lastFinished()`: the newest `campaignFinished` of the campaign and of the run campaigns its schedules sent. With no send yet it returns `"yes"`, so the first occurrence goes out.
- `lang="lv"` counts only posts in that WPML language; left out, empty or `all`, every new post counts. The scheduler adds the campaign's own language when WPML knows it.

```php
// Example: in a scheduler entry for campaign ID 42
// Send Condition Shortcode field value: mawiblah_new_posts_since_last_sent
//
// SchedulerCron will call:
//   do_shortcode("[mawiblah_new_posts_since_last_sent campaign_id='42' lang='lv']")
// → "yes"  if new posts exist  → send proceeds
// → ""     if no new posts     → send is skipped and logged
```
