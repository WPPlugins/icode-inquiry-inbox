# iCode Inquiry Inbox 1.0

WordPress.org name **iCode Inquiry Inbox**, slug and text domain **`icode-inquiry-inbox`**, main file `icode-inquiry-inbox.php`. Inside the plugin, code and data keep the prefix `inquiry_inbox_` / namespace `InquiryInbox`, and the product is called *Inquiry Inbox* for short.

Website inquiries get lost in email. Inquiry Inbox saves every form submission from your existing form plugins, sorts it into a segment, shows staff a daily **Needs reply** work list and shows where each inquiry came from (Google Ads, organic search, social, email, referral, direct). It is built for hotels first and works for any business.

- Works with **Contact Form 7**, **WPForms (Lite and Pro)**, **Elementor Pro Forms**, **Gravity Forms**, **Fluent Forms**, **Forminator**, **Ninja Forms**, **MetForm**, **SureForms**, **Formidable Forms** and **Everest Forms**, plus an optional **email fallback** for any other form. Your forms do not need to change. Inquiries by phone, at the desk or by email are added with **+ Inquiry**.
- **Built for busy receptions:** combined filters with counts, saved views, bulk actions, keyboard shortcuts, replies in the guest's language (German always with "Sie"), KPI bar and dashboard widget.
- Needs no configuration: activate it and the next submission appears in **Inquiries**.
- Everything stays in your WordPress database. No external services and no tracking by default.

**Free and Pro.** This is the free plugin for WordPress.org. The paid add-on **Inquiry Inbox Pro** (separate plugin, own repository) adds team and assignment, phone/Slack/Teams/Telegram alerts, reminders, escalation and response assurance, the *Berichte* (Reports) menu with full attribution, custom inquiry fields, field mapping, webhooks, universal capture, CRM export and agency tools. Pro needs this plugin (version 1.0.0+) and extends it only through the hooks, REST routes and JS slots described in [Extending Inquiry Inbox](#extending-inquiry-inbox). The free plugin contains no Pro code, no licence checks and no locked features; it shows a small *Pro* hint with one sentence and a link where a Pro feature fits, and at most one dismissible notice on its own screens (see *Pro hints*).

Requirements: WordPress 6.4+ (tested on 7.2 RC), PHP 8.0+, MySQL 5.7+ / MariaDB 10.3+. Inquiry Inbox Pro needs WordPress 6.5+ and PHP 8.1+.

---

## Installation

1. In WordPress go to **Plugins → Add New → Upload Plugin**, choose `inquiry-inbox.zip` and click **Install Now → Activate**.
2. You are taken to a one-step setup screen with three questions:
   - **Industry:** one or more of the seven presets (Hotel is the default). This chooses the segments and reply templates.
   - **Does this site use a cookie consent banner?** The default is *Yes*. With *Yes*, source tracking waits for consent (see [Connecting a cookie banner](#connecting-a-cookie-banner)).
   - **Currency** for booking values, for example CHF for Swiss hotels.
3. Submit any form on your site. The inquiry shows up under **Inquiries**.

The `build/` folder is included, so you do not need to run `npm`. The React source is in `src/`; to change it, run `npm install && npm run build`.

Recommended:

- **Install an SMTP plugin** such as WP Mail SMTP, FluentSMTP or Post SMTP. Notifications and replies are sent with `wp_mail()`. Without SMTP many hosts send mail that lands in spam or never arrives. Replies use the site name as the From name and the replying staff member's address as Reply-To. The From address is whatever your SMTP plugin sets.
- **Use a real cron job** instead of WP-Cron on low-traffic sites, so the daily checks run on time. See [Hosting notes](#hosting-notes).

### Updating from 0.x

1.0 renames everything from the prefix `iib_` to `inquiry_inbox_` (WordPress.org requires 4+ characters) and moves the Pro features into Inquiry Inbox Pro.

Up to 0.8 the plugin lived in the folder `inquiry-inbox`; since 1.0 it is `icode-inquiry-inbox` (the name WordPress.org asked for). Both use the same PHP namespace, so they never run together: while 0.x is active, iCode Inquiry Inbox loads nothing and shows *iCode Inquiry Inbox is waiting*.

1. Install and activate **iCode Inquiry Inbox** (WordPress.org or ZIP). It waits.
2. **If the site uses Pro features** (phone or chat alerts, escalation, teams, own inquiry fields, field mapping, webhooks, universal capture, agency tools): install and activate **Inquiry Inbox Pro** now. It needs iCode Inquiry Inbox (`Requires Plugins`), sees 0.x, waits and changes nothing.
3. **Deactivate** the old *Inquiry Inbox 0.x* – **do not delete it yet** (its uninstall could remove data if *Delete all inquiries and settings* was on). On the next page load all tables, options, user settings, roles and capabilities and scheduled events are **renamed in place** (no copy, nothing deleted). Push subscriptions, VAPID keys, agency connections and tokens are kept. Old REST addresses of the inbound webhook, the capture script and agency stats keep answering with Pro.
4. Open **Inquiries → Settings**: a notice links to the **update check** (hidden page `admin.php?page=inquiry-inbox-migration`), which lists what was moved, which Pro features the site uses, the scheduled checks and the licence. *Checked – hide this notice* closes it.
5. Now delete the old plugin (its tables and options no longer exist under the old names).

Without Pro, the data of Pro features stays in the database and comes back when Pro is installed. Command line: `wp inquiry-inbox migrate --dry-run` (shows what would happen), `wp inquiry-inbox migrate` (runs it now), `wp inquiry-inbox migrate --status` (the update check as text). If old and new tables both contain data (e.g. a restored backup), nothing is moved and the update check says so; an old table that is empty is removed.

### Giving reception staff access

Create users with the **Inquiry Agent** role (**Users → Add New**). Agents can see and answer inquiries (assigning needs Pro). They cannot edit pages, posts, plugins or settings, and they land in the inbox right after logging in. Administrators always have full access. Under **Inquiries → Settings → Team access** you can also give inbox access to existing roles, for example Editor or Shop manager.

| Capability | Administrator | Inquiry Agent | Roles ticked in settings |
|---|---|---|---|
| `inquiry_inbox_view_inquiries` | ✓ | ✓ | ✓ |
| `inquiry_inbox_manage_inquiries` (status, reply, notes, export, delete) | ✓ | ✓ | ✓ |
| `inquiry_inbox_manage_settings` | ✓ | – | – |

---

---

## How it works

### Capture

Every adapter uses the plugin's own hook that fires **after** a successful, validated submission (checked against the plugin source code of the versions below). Plugins are detected automatically; there is nothing to set up. Each adapter wraps its work in `try/catch`, so a problem never breaks the form.

| Form plugin (tested version) | Hook | Spam handling | Notes |
|---|---|---|---|
| Contact Form 7 (6.2) | `wpcf7_before_send_mail` (99) | CF7 stops spam before this hook | Runs before CF7 sends mail. Labels from the `<label>` around each tag. |
| WPForms Lite/Pro (2.0) | `wpforms_process_complete` | Rejected before the hook | Lite stores no entries itself; Inquiry Inbox keeps the only copy. |
| Elementor Pro Forms | `elementor_pro/forms/new_record` ($record, $ajax_handler) | Ignored when Pro reports validation errors (honeypot, reCAPTCHA) | Form widgets are listed per page (ID "{page}-{widget}"). Tested with Elementor 4.5.0 active and a simulated Pro record built from a real Elementor page (premium plugin). |
| Gravity Forms | `gform_after_submission` ($entry, $form) | `status = spam` → Spam | Multi-input fields (name, address, checkboxes) are joined; dates stored as Y-m-d. Tested with simulated hooks (premium plugin). |
| Fluent Forms (6.2) | `fluentform/submission_inserted` | Honeypot/captcha rejected; Akismet/CleanTalk entries stored as `spam` → Spam | Labels and element types from Fluent's `FormFieldsParser`. |
| Forminator (1.58) | `forminator_custom_form_submit_before_set_fields` | Honeypot rejected; `status = spam` → Spam | Drafts and abandoned forms skipped; login/registration forms off by default. |
| Ninja Forms (3.16) | `ninja_forms_after_submission` | Honeypot, reCAPTCHA, Akismet end the request before | Preview submissions skipped; dates converted from the field's format. |
| MetForm (4.3) | `metform_after_store_form_data` | reCAPTCHA/captcha rejected before | Tested with MetForm's own form builder and with a form built in Elementor 4.5.0. Labels from MetForm's field map. |
| SureForms (2.14) | `srfm_submission_accepted` | Honeypot/captcha rejected before | Needs SureForms 2.12.9+. Labels decoded from SureForms' field keys. |
| Formidable Forms (7.1) | `frm_after_create_entry` | Spam kept by Formidable (`is_draft = 4`) → Spam | Drafts and child entries (repeaters) skipped. |
| Everest Forms (3.6) | `everest_forms_process_complete` | Honeypot rejected; `evf_spam_status = spam` → Spam | Date ranges ("… to …") become arrival and departure. |

**Spam found by the form plugin** is kept in the Spam view without alerts, or not captured at all (*Settings → Form plugins*).

**Which forms are captured** — *Settings → Form plugins* lists every detected plugin with its forms, the number of captured inquiries and *Last captured*. Capture can be switched off per plugin and per form. Forms whose name or type shows they are not inquiries (newsletter, login, registration, search, comment, password) are off by default and marked as such; switch them on if they do collect inquiries.

**Email fallback (off by default).** For forms without an adapter, Inquiry Inbox can read the admin notification email the form sends after a submission (`pre_wp_mail`, the email itself is never changed). Only emails to the site admin address, the fallback address or a team member, sent while a visitor submits a form (front-end POST, AJAX or REST — never cron, logins or comments), are read. "Label: value" lines (also HTML tables and "label line, value line" layouts) become fields; the Reply-To header is used when no email field is found. The inquiry is marked **Captured from email** and shows a hint to check the details. It is only captured at the end of the request and only if no adapter handled a submission in the same request; the same email address with the same message within 60 seconds counts as one inquiry. Each new set of field labels appears as its own "form" in the settings, with its own switch.

Each adapter turns a submission into a neutral `Submission` object. `FieldMapper` then detects **name, email, phone, message, arrival, departure and guests**. It checks the field type first (email, tel, textarea, date, WPForms name), then field keys and labels in English and German, for example *name, e-mail, telefon, nachricht, anreise, abreise, personen, vorname + nachname, erwachsene + kinder*. All raw fields are also stored as JSON and shown under "All form fields".

**Forms with generic labels** ("Text", "Text Field", "Textarea"): if no message field is found, the longest free-text value becomes the message; if no name field is found, a short text value (1–3 words, no digits, no @) becomes the name; a value with at least 7 digits in an unlabelled text field becomes the phone number. A single text value written like a name ("Test Testić") is used as the name, not as the message. Guessed values are marked **Detected automatically** in the detail view (stored as `guessed` in the *created* event).

**Form names and labels are stored as plain text.** Many form plugins return titles HTML-encoded ("Hochzeit &amp;amp; Events"); Inquiry Inbox decodes them (also double encoding) and escapes once on output. Names stored encoded before 0.4.2 are cleaned once on update.

### Connecting other forms

The **email fallback** (above) is the safety net for forms without an adapter. From PHP, `inquiry_inbox_capture( array $data )` takes an array like this and returns the inquiry ID (the existing ID for a duplicate), `0` if capture is switched off or the inquiry was dropped as spam, or a `WP_Error` for invalid data. Without a function check: `do_action( 'inquiry_inbox_capture', $data )`. See *Adding a form adapter* and `examples/adapter-template.php`.

```json
{
  "name": "Test Testić",
  "email": "test@example.com",
  "phone": "+49 30 5550123",
  "message": "Haben Sie vom 12. bis 14. Juni ein Doppelzimmer frei?",
  "arrival": "2027-06-12",
  "departure": "2027-06-14",
  "guests": 2,
  "form_name": "Buchungsmaschine",
  "form_id": "booking-engine",
  "external_id": "TEST-1001",
  "custom": { "zimmertyp": "Doppelzimmer", "haustiere": "nein" },
  "fields": { "Wie haben Sie uns gefunden?": "Instagram" },
  "source": { "utm_source": "newsletter", "utm_medium": "email", "utm_campaign": "sommer-2027" }
}
```

Keys: `name` or `first_name` + `last_name`; `email` and/or `phone` (one is required); `message`; `arrival`, `departure` (`2027-06-12` or `12.06.2027`); `guests` or `adults` + `children`; `form_name`, `form_id`; `external_id`; `custom` (inquiry fields by key, used with Pro); `fields` (more form fields, `{ "label": "value" }` or `[ { "key", "label", "value" } ]`); `source` (`utm_source`, `utm_medium`, `utm_campaign`, `utm_term`, `utm_content`, `referrer`, `landing_page`, `gclid` – used instead of the visitor cookie).

Keys: `name` or `first_name` + `last_name`; `email` and/or `phone` (one is required); `message`; `arrival`, `departure` (`2027-06-12` or `12.06.2027`); `guests` or `adults` + `children`; `form_name`, `form_id`; `external_id`; `custom` (inquiry fields by key, used with Pro); `fields` (more form fields, `{ "label": "value" }` or `[ { "key", "label", "value" } ]`); `source` (`utm_source`, `utm_medium`, `utm_campaign`, `utm_term`, `utm_content`, `referrer`, `landing_page`, `gclid` – used instead of the visitor cookie).

Inquiry Inbox Pro adds a no-code **universal capture** script and an **inbound webhook** for CRMs and booking tools.

### Adapter health

Form plugins change their hooks from time to time. Inquiry Inbox watches its connections so an update never silently stops inquiries:

- **Compatibility list** — `includes/Health/compatibility.json` holds the tested version range, the hook and the WordPress.org slug of every supported form plugin. When a newer **major** version is active, *Settings → Form plugins* shows **Not yet checked with version X** (de: *Noch nicht mit Version X geprüft*). Raise `tested_max` after testing a new version.
- **Version tracking and self-check** — installed versions are stored (`inquiry_inbox_health_versions`). After `upgrader_process_complete`, plugin (de)activation, hourly on admin pages and in the daily cron `inquiry_inbox_health_daily`, a changed version is logged and the adapter is checked: plugin detected, hook registered, hook still present in the plugin's PHP code (scanned once per version), forms readable, version within the tested range.
- **Missed captures** — a supported plugin's admin notification email is always watched (`pre_wp_mail`, unchanged). If it is sent in a request in which no adapter received a submission, the inquiry is saved from the email (marked *Captured from email*), the miss is recorded with plugin, form and plugin version, and the site admin (plus the fallback address) gets an admin notice and an email — at most one per plugin and day, never with guest data. The plugin sending the email is found from the call stack. A later direct capture or *Dismiss* closes it. This works even when the general email fallback is off, and never for forms switched off in the settings.
- **Quiet forms** — a form warns when it captured nothing for N days (default 3) although its average over the previous 30 days predicts at least 2 inquiries in that time; quiet forms never warn.
- **Overview** — status **OK / Warning / Error** per plugin and form with reasons, *Check now* per plugin (`POST /inquiry-inbox/v1/health/check {plugin?}`, capability `inquiry_inbox_manage_settings`), a history and a short summary in the dashboard widget when something is wrong.
- **CI** — `.github/workflows/form-plugins-nightly.yml` tests the latest free form plugins every night (see *Development*).

### Source attribution

`assets/js/iib-source.min.js` is 1.6 KB, vanilla JS with no dependencies, and loads with `defer` on every front-end page. It runs in the browser, so it works with page caching. On each page view it:

1. Reads `utm_source, utm_medium, utm_campaign, utm_term, utm_content, gclid, gbraid, wbraid, fbclid, msclkid`, `document.referrer` (only if it is external) and the landing page path.
2. Saves the **first touch** once; it is never overwritten.
3. Saves the **last touch**. It is only overwritten when a new campaign (any UTM parameter or click ID) or a new external referrer appears. Internal navigation and plain direct visits keep the earlier last touch.
4. Writes both to `localStorage` and to a first-party cookie `iib_attr` (path `/`, 90 days, `SameSite=Lax`, `Secure` on HTTPS).

When a form is submitted, the PHP adapter reads the cookie in the same request (CF7 and WPForms both submit via AJAX on the same origin) and stores both touches with the inquiry.

**Channel rules** live in `Attribution/ChannelClassifier.php`. The first match wins and the rule list can be changed with filters:

| # | Channel | Rule |
|---|---|---|
| 1 | Paid search | `gclid`, `gbraid`, `wbraid` or `msclkid` present |
| 2 | Paid social | `fbclid`, or a paid `utm_medium` with a social source or referrer (facebook, instagram, linkedin, tiktok, …) |
| 3 | Paid search | `utm_medium` is cpc / ppc / paid / sem / display … |
| 4 | Email | `utm_medium` is email / newsletter / mailing, or a webmail referrer (mail.google.com, outlook.live.com, web.de, gmx …) |
| 5 | Organic search | referrer is Google, Bing, DuckDuckGo, Ecosia, Yahoo, Qwant, Startpage, Brave, t-online, web.de or gmx search, or `utm_medium=organic` |
| 6 | Organic social | social referrer or `utm_medium=social` |
| 7 | Referral | any other external referrer |
| 8 | Other campaign | UTM-tagged but none of the above (for example QR codes, print) |
| 9 | Direct | the tracker ran but found no campaign and no referrer |
| – | No data | no cookie at all: no consent, script blocked, or the submission came from outside the site |

`channel`, `campaign`, `landing_page` and `gclid` come from the last touch. `first_channel` is classified from the first touch. Pro reports can switch between first-touch and last-touch attribution.

### Industry presets

Setup and **Settings → Segments & templates → Industry presets** offer seven presets. Pick one or several (e.g. Hotel + Event venue) and click *Apply presets*:

| Preset | Segments (German keywords first, English too) | Inquiry fields | Reply targets | Report words |
|---|---|---|---|---|
| Hotel | Zimmeranfrage, Gruppe/Tagung, Hochzeit/Feier, Restaurant/Tisch, Beschwerde, Bewerbung | Zimmertyp, Erwachsene, Kinder, Haustiere, Budget | default | Booked / booking rate |
| Eventlocation | Hochzeit/Feier, Firmenevent, Besichtigung Location, Beschwerde, Bewerbung | Veranstaltungsart, Gäste, Catering, Budget | Besichtigung 4 h | Booked / event date |
| Handwerk/Installateur | Angebotsanfrage, Notdienst, Wartung/Service, Reklamation, Bewerbung | Objektart, Wohnfläche/Fläche, Postleitzahl, Wunschtermin, Budget | **Notdienst 1 h**, Reklamation 4 h, Angebot/Wartung 8 h | Order placed / order value |
| Immobilienmakler | Kaufinteresse, Mietinteresse, Bewertung/Verkauf, Besichtigung | Objekt-ID, Budget, Finanzierung geklärt | Besichtigung 2 h, Kauf/Miete/Bewertung 4 h | Deal closed / commission |
| B2B/Industrie | Angebotsanfrage (RFQ), Technische Frage, Händleranfrage, Reklamation | Menge, Produkt, Liefertermin, Firma | Reklamation 4 h, RFQ/technische Frage 8 h, Händler 24 h | Order won / win rate |
| Bildung/Kurse | Kursanmeldung, Kursberatung, Firmenschulung, Stornierung/Umbuchung, Bewerbung | Kurs, Kursbeginn, Teilnehmende, Firma | Kursanmeldung 4 h, Stornierung 8 h | Enrolled / course fees |
| Allgemeines Unternehmen | Verkaufsanfrage, Support, Beschwerde, Bewerbung | – | default | Won / won value |

Every preset segment has reply templates in German (always *Sie*) and English, with placeholders such as `{phone}`, `{objekt_id}`, `{produkt}`, `{menge}`, `{kurs}`. Segment names are created in the site language and, while you keep the default name, follow the admin language.

**Switching never loses data.** Applying presets adds the missing segments, shows hidden ones again, switches the presets' inquiry fields on and the other presets' fields off (values stay stored and come back when you switch back), sets reply targets only where a segment has none yet, and **hides** – never deletes – preset segments of industries you no longer use. Your own segments, renamed labels, keywords, assignees and templates stay. *Reset segments to a preset…* is the only destructive action: it replaces all segments with those of the chosen industries.

**Reply target per segment.** Each segment has *Reply target* (Default = the global target under General, or 30 min … 48 h). Overdue badges, the *Overdue* view and count, the order of *Needs reply*, the reminder email, the dashboard widget and the report's *within target* share use the segment's target.

**Report words** follow the first chosen industry: the won status, the *Booked* view, KPI cards, funnel and charts say e.g. *Auftrag erteilt*, *Abschluss*, *Angemeldet* instead of *Gebucht*.

The *Inquiry fields* of a preset are used by Inquiry Inbox Pro (own fields); without Pro they are not shown.

### Segmentation

The rules are stored in the `inquiry_inbox_segments` option and edited under **Inquiries → Settings → Segments & templates**. Each segment has a name, colour, keywords, form-name rules, field-name rules, a *Specific topic* flag and reply templates in German and English.

Every new inquiry is **scored** against every segment and goes to the highest score (weights since 0.4.2):

| Signal | Points |
|---|---|
| Keyword in the message | 10 per distinct matched word (max. 3) |
| Keyword in a subject-like field (*Betreff, Subject, Thema, Anliegen, Art der Anfrage*) | 5 |
| Keyword in another answer (select, other text field) | 3 |
| *Specific topic* segment with a keyword in the message or subject | +30 bonus |
| Field name or label | 2 each (max. 2) |
| Form name rule | 1 (breaks ties; a matching form-name rule always qualifies) |

A segment needs **at least 3 points** or a matching form-name rule, otherwise the inquiry goes to *Other* – one matching field label ("Anreise") is not enough. On a tie the segment higher in the list wins. So "Ich möchte mich als Rezeptionistin bewerben" sent through a form called *Zimmeranfrage* lands in *Job application*, a wedding inquiry that also asks for 20 rooms lands in *Wedding/Event*, and "ich brauche massage" lands in *Other*. The timeline shows the reason and names the field, for example *Sorted into Room booking: keyword "zimmer*" in the field "Betreff" (score 5)*. When the winner found nothing in a non-empty message, the reason ends with *uncertain: nothing in the message matched, please check the segment*. Job application, Complaint, Wedding/Event and Group/MICE are *specific* by default. Spam keywords (the Spam segment) are always checked first.

**Segment names** of the presets are translatable defaults: as long as a preset still has one of its default names (German or English), it shows in the admin's language – Zimmeranfrage, Gruppe/Tagung, Hochzeit/Feier, Restaurant/Tisch, Beschwerde, Bewerbung, Sonstiges – even if it was saved while the site was English. A name you changed is kept as you wrote it.

**Your own segments.** *Settings → Segments & templates → Add your own segment* opens a new segment with name, colour, keywords, form and field rules, the *specific topic* flag and reply templates in German and English (default assignee, alert routing and inquiry fields with Pro). Preset segments can be **renamed** (a renamed preset keeps your name in every language), **hidden** (takes no new inquiries and is not offered in the inbox; existing inquiries keep it; *Hidden segments* lists them with *Show again*) or **deleted**: if inquiries are in it, you choose the segment they move to (each gets a timeline entry). *Other* and *Spam* always exist and can't be hidden or deleted.

Keyword syntax: `zimmer` matches the whole word, `zimmer*` matches words starting with it, `*zimmer` matches words ending with it (Doppelzimmer), and phrases such as `meeting room` work. Case and German umlauts are ignored.

**Spam** is scored with points; 3 or more points means spam. Points come from a filled honeypot-style field, 3 or more links, a short message with a link, a URL in the name, BBCode or HTML links, spam keywords (SEO, backlinks, crypto …), the same email and message within 5 minutes, and missing contact details. Spam is saved with status *Spam*. It sends no notification or webhook and does not appear in the badge or in Needs reply. "Not spam" moves it back and re-runs segmentation. This does not replace your form plugin's CAPTCHA or Akismet, which run before capture.

### Inbox: views, filters, bulk actions

- **Views (tabs with counts):** *Needs reply* (New or In progress without a reply, overdue first), *Overdue*, *Offer sent* (offers without an answer for more than N days, default 3, carry a *Follow up* marker), *Booked*, *All*, *Spam*. Your own **saved views** (per user, max. 30) are in the *Saved views* select next to the search.
- **Filters** (combinable, with live counts in one query): Segment, Status, Channel, Form, Received (Today, Yesterday, Last 7/30 days, This/Last month, custom range). Everything is in the URL, so a view can be bookmarked or sent to a colleague. Pro adds *Mine*, *Assigned to* and filters for inquiry fields; its report drill-downs add Campaign, Landing page and Arrival month.
- **Grouping** by date (Today, Yesterday, Earlier this week, Older; site timezone), segment or status. **Sorting** by waiting time, newest, arrival date or value.
- **Bulk actions:** status, segment, mark read/unread, spam/not spam, export selected. Each item goes through the same checks and timeline events as a single change.
- **Large lists:** 50 per page with *Load more* and automatic loading on scroll. Search covers name, email, phone (also digits only) and message.
- **Keyboard:** `j`/`k` or ↓/↑ move, `Enter` opens, `r` replies, `x` selects, `/` searches, `Esc` closes.
- **Density:** comfortable or compact (two lines), remembered per user.
- **KPI cards:** Today (vs. yesterday up to the same time), This week (vs. last week up to the same day and time), Unanswered (with overdue count), median response time (last 30 days, with the reply target).
- **Product bar** on all plugin pages: hotel name (Settings → Language & signature, else the site title), connected form plugins, a bell with the *Needs reply* count, your initials.
- **Empty inbox:** *Create a test inquiry* adds a fake-data inquiry (Test Testić, test@example.com) so the workflow can be tried at once.

### Inquiries by phone, at the desk or by email

**+ Inquiry** in the inbox header (users who may manage inquiries) opens a short form: how it came in (Phone, Walk-in, Email to the hotel, Other), name, phone, email, what the guest wants, dates, guests, segment (*Automatic* runs the normal segmentation on the message). The inquiry is stored with `form_plugin = manual` and the channel *Phone*, *Walk-in*, *Email to the hotel* or *Other (offline)*, so reports show offline demand next to web channels. It does not use the staff member's browser cookies for attribution and skips the spam check. No new-inquiry email is sent for it. The timeline says *Entered by Anna (Phone)*.

### Statuses and replies

- Statuses: New, In progress, Offer sent, Booked, Lost, Spam. Choosing *Booked* asks for an optional value and currency.
- **Reply** sends a plain-text email through `wp_mail`. From name = site name, Reply-To = your address. Templates exist per segment **in the guest's language** (Deutsch with "Sie", English); the default comes from the site language or *Settings → Replies & language*, and you can switch per inquiry. Placeholders: `{name}`, `{arrival}`, `{departure}`, `{guests}`, `{signature}`, `{sender_name}`, `{hotel_name}`, `{hotel_phone}`, `{website}`. Dates follow the guest language (12.06.2027 / 12 June 2027). Missing values show as `…` and the composer warns about them.
- **Signature:** hotel name, sender display name, phone and website, one text per language. Lines with an empty placeholder are left out.
- After a reply the inbox asks **"Was this an offer?"**: *Yes* sets *Offer sent*, *No* keeps *In progress*.
- **Mark as replied** is for replies sent by phone or from your email program.
- Every change is logged in the timeline.

### Notifications

- Team notifications are sent as a simple branded HTML email with the same text as plain-text alternative. Times are in the site timezone with its name, e.g. *20.11.2026 14:05 (Europe/Berlin)*.
- **New inquiry:** email to the segment's default assignee, or the address under *Settings → General → Email address for new inquiries*, or the admin email. It contains a summary and a direct link, never more than the form sent.
- **Assigned to you:** email when someone else assigns an inquiry to you (assignment comes with Pro).
- Reminders, escalation, phone and chat alerts and the outgoing webhook are part of Inquiry Inbox Pro.

### KPI bar, dashboard widget, CSV

- **KPI bar** above the inbox: Today, This week, Unanswered (with overdue count) and median response time with the reply target.
- **Dashboard widget:** four KPIs plus the five inquiries waiting longest; with a link to the reports when Pro is active.
- **CSV export:** *Export this view* or *Export all matching* (all tabs, same filters), or *Export selected*. UTF-8 with BOM; separator *Automatic* (`;` for German, Austrian, Swiss and Croatian sites, `,` otherwise), *Semicolon* or *Comma*. Time columns carry the timezone, e.g. *Received (Europe/Berlin)*. Formula injection is prevented. Pro adds *Export for CRM* and the inquiry-field columns.
- The **Berichte / Reports** menu (channels, funnel, response times, breakdowns) comes with Inquiry Inbox Pro. The free menu is *Inquiries* and *Settings*.

### Privacy and security

- Custom capabilities on every screen. Every REST route has a permission callback, and cookie-authenticated REST calls require the `wp_rest` nonce (`@wordpress/api-fetch` sends it). CSV export and setup use their own nonces. All SQL goes through `$wpdb->prepare()` and all output is escaped. The code passes WordPress Coding Standards with `phpcs.xml.dist` and the WordPress.org Plugin Check (0 errors, 0 warnings, see TESTING.md §27).
- IP addresses are not stored by default. You can choose to store them anonymised with `wp_privacy_anonymize_ip`.
- **Tools → Export Personal Data / Erase Personal Data** by email address. The export includes all fields and sent replies. Erasing **anonymises** by default: name, email, phone, message, all form fields, click IDs, IP, notes and reply texts are removed; segment, channel, campaign, status, value, currency, dates and guests stay, so reports remain correct. The inquiry shows as *Anonymised*. *Settings → Privacy* can switch to *Delete completely*.
- Optional retention: closed inquiries (Booked/Won, Lost, Spam) are deleted N days after their last change by a daily cron.
- A suggested text is added to **Settings → Privacy → Policy guide**.
- `uninstall.php` removes the plugin's own data – the tables `inquiry_inbox_inquiries`, `inquiry_inbox_events`, `inquiry_inbox_capture_log`, all `inquiry_inbox_*` options of the free plugin, user settings, capabilities and the Inquiry Agent role – only if **Delete all inquiries and settings when the plugin is deleted** is on. Scheduled events are always removed. Pro removes its own data in its own `uninstall.php`.
- **No external requests:** the free plugin never contacts another server. Emails go through `wp_mail()`.

---

### Pro hints

Within WordPress.org guideline 11, the free plugin shows Pro only where it helps and never blocks anything:

- A small **Pro** badge with one sentence and *Learn more* next to settings where a Pro feature continues the free one (Team, General → Notifications, Form plugins, Segments). There are no disabled or fake controls.
- At most **one dismissible notice**, only on Inquiry Inbox screens, only for administrators, and only after 10 real inquiries and 14 days of use (*Close and do not show again* is stored per user).
- The link target is `INQUIRY_INBOX_UPGRADE_URL` (constant) or the filter `inquiry_inbox_upgrade_url`; while both are empty, no link is shown. Nothing is shown when Pro is active.

---

## Connecting a cookie banner

With **Wait for consent** on (setup answer *Yes*), the tracker stores nothing until it is told consent was given. Inquiries are always saved; without consent their source is *No data*.

You can grant consent in either of two ways:

```js
window.InquiryInbox && InquiryInbox.grantConsent();          // call it
document.dispatchEvent( new Event( 'iib:consent-granted' ) ); // or fire the event
```

To revoke consent and delete the stored data, call `InquiryInbox.revokeConsent()`.

Run the line for the category you use for attribution, usually **Statistics** or **Marketing**. Banners with an "opt-in code" field are the easiest:

- **Borlabs Cookie:** add a service (Cookie), for example "Inquiry source", and put `<script>window.InquiryInbox && InquiryInbox.grantConsent();</script>` into **Opt-in Code**.
- **Real Cookie Banner:** add a service and put the same line into **Code executed on opt-in**.

For banners that fire JavaScript events, add the snippet with a small plugin or a code-snippets plugin. `wp_add_inline_script()` guarantees it runs after the tracker:

```php
add_action( 'wp_enqueue_scripts', function () {
	$js = <<<'JS'
	/* Cookiebot – fires on accept and on every page view once consent exists */
	window.addEventListener( 'CookiebotOnAccept', function () {
		if ( window.Cookiebot && ( Cookiebot.consent.statistics || Cookiebot.consent.marketing ) ) {
			InquiryInbox.grantConsent();
		}
	} );
	/* Complianz */
	document.addEventListener( 'cmplz_enable_category', function ( e ) {
		if ( e.detail && ( e.detail.category === 'statistics' || e.detail.category === 'marketing' ) ) {
			InquiryInbox.grantConsent();
		}
	} );
	/* CookieYes */
	document.addEventListener( 'cookieyes_consent_update', function ( e ) {
		if ( e.detail && e.detail.accepted && e.detail.accepted.indexOf( 'analytics' ) !== -1 ) {
			InquiryInbox.grantConsent();
		}
	} );
	if ( typeof getCkyConsent === 'function' && getCkyConsent().categories.analytics ) {
		InquiryInbox.grantConsent();
	}
	JS;
	wp_add_inline_script( 'inquiry-inbox-source', $js, 'after' );
}, 20 );
```

Keep only the block for your banner. Banner vendors change their APIs from time to time, so check the event names against your banner's current documentation.

**Server-side switch:** `inquiry_inbox_tracking_allowed` (default `true`) runs with the context `'script'` when the tracker is enqueued and `'capture'` when a submission is saved. Returning `false` disables tracking completely. Do not use it for per-visitor consent on cached pages, because the enqueue decision gets cached. Use the JavaScript hook above for that.

```php
add_filter( 'inquiry_inbox_tracking_allowed', function ( $allowed, $context ) {
	return $allowed && ! is_user_logged_in(); // example: do not attribute staff test submissions
}, 10, 2 );
```

If you are unsure whether attribution needs consent in your country, ask your data protection officer. In Germany, the TDDDG and GDPR usually lead to the "wait for consent" setup.

---

---

## Adding a form adapter

The quickest way is the developer API: call `inquiry_inbox_capture( $data )` from the form plugin's "after submission" hook (see *Connecting other forms* and `examples/adapter-template.php`, option A). A full adapter (option B, below) also lists the plugin's forms in *Settings → Form plugins* with switches and the health check (and *Map fields* with Pro).

1. Create a class that implements `InquiryInbox\Adapters\AdapterInterface`, or extend `AbstractAdapter`, which also catches exceptions so a bug never breaks a form. Implement `FormListingInterface::forms()` too if the plugin can list its forms; they then appear in *Settings → Form plugins*.
2. In `register()`, hook into the form plugin's "submission succeeded" action. Build a `Submission` from the fields (`key`, `label`, `type`, `value`) and call `$this->dispatch( $submission )`.
3. Add an instance with the `inquiry_inbox_adapters` filter. Adapters register on `init` priority 1, so add the filter from a plugin file or on `plugins_loaded`.

Fluent Forms is built in since 0.4.0; this sketch shows the minimum for any other plugin:

```php
use InquiryInbox\Adapters\AbstractAdapter;
use InquiryInbox\Capture\Submission;

class My_Forms_Adapter extends AbstractAdapter {
	public function id(): string { return 'myforms'; }
	public function label(): string { return 'My Forms'; }
	public function is_available(): bool { return defined( 'FLUENTFORM' ); }

	public function register( callable $capture ): void {
		$this->capture = $capture;
		add_action( 'fluentform/submission_inserted', array( $this, 'handle' ), 20, 3 );
	}

	public function handle( $entry_id, $form_data, $form ): void {
		$fields = array();
		foreach ( (array) $form_data as $key => $value ) {
			if ( '_' === substr( $key, 0, 1 ) ) {
				continue; // internal fields like _wp_http_referer
			}
			$fields[] = array( 'key' => $key, 'label' => '', 'type' => 'text', 'value' => $value );
		}
		$this->dispatch( new Submission( $this->id(), (string) $form->id, (string) $form->title, $fields ) );
	}
}

add_filter( 'inquiry_inbox_adapters', function ( $adapters ) {
	$adapters[] = new My_Forms_Adapter();
	return $adapters;
} );
```

Set `$submission->plugin_spam = 'myforms'` when the plugin itself flagged the entry as spam, and `$submission->form_type = 'registration'` (or `login`, `newsletter`, …) for forms that are never inquiries. Use a field `type` of `email`, `phone`, `textarea`, `date`, `number`, `select`, `name`, `consent` or `hidden` where you know it; it makes field mapping more reliable. For dates, you can pass `meta => array( 'unix' => $timestamp )`.

## Extending Inquiry Inbox

Inquiry Inbox Pro is built only on these extension points, so other plugins can use them the same way. They are stable within 1.x; a breaking change bumps `apiVersion` (JS) or the REST namespace.

### PHP actions and filters

| Hook | Type | Purpose |
|---|---|---|
| `inquiry_inbox_loaded` | action | Inquiry Inbox is ready (`plugins_loaded`). Extensions boot here; check `INQUIRY_INBOX_VERSION` |
| `inquiry_inbox_adapters` | filter | Add or replace form adapters |
| `inquiry_inbox_capture_submission` (bool, Submission) | filter | Return `false` to skip a submission (after the switches in Settings → Form plugins) |
| `inquiry_inbox_capture_sources` | filter | Extra capture methods listed under Form plugins |
| `inquiry_inbox_map_fields`, `inquiry_inbox_form_mapped` | filter | Map a submission's fields before/after the automatic detection (Pro: field mapping) |
| `inquiry_inbox_field_keywords`, `inquiry_inbox_mapped_fields`, `inquiry_inbox_slash_date_order` | filter | Field detection |
| `inquiry_inbox_inquiry_data` | filter | Change the row before insert |
| `inquiry_inbox_inquiry_saved` ($id, $submission, $mapped, $segment, $refresh) | action | After a captured inquiry was stored (also for an updated duplicate) |
| `inquiry_inbox_inquiry_created`, `inquiry_inbox_manual_inquiry_saved` | action | New inquiry (any source); inquiry entered with *+ Inquiry* |
| `inquiry_inbox_inquiry_viewed`, `inquiry_inbox_replied`, `inquiry_inbox_reply_sent`, `inquiry_inbox_status_changed`, `inquiry_inbox_segment_changed`, `inquiry_inbox_inquiry_assigned`, `inquiry_inbox_inquiry_deleted`, `inquiry_inbox_anonymize_inquiry` | action | Lifecycle of an inquiry |
| `inquiry_inbox_notification_sent`, `inquiry_inbox_form_mail_suppressed` | action | Emails |
| `inquiry_inbox_rest_item`, `inquiry_inbox_rest_items`, `inquiry_inbox_rest_detail` | filter | Add data to list rows and the detail view of the REST API |
| `inquiry_inbox_rest_update_inquiry` | filter | Handle extra keys in `PATCH /inquiries/{id}` (return a `WP_Error` to refuse) |
| `inquiry_inbox_query_extension_filters`, `inquiry_inbox_query_where` | filter | Extra list filters (URL keys) and their SQL |
| `inquiry_inbox_export_columns`, `inquiry_inbox_export_cells`, `inquiry_inbox_export_format_{format}` | filter/action | CSV columns and extra export formats |
| `inquiry_inbox_setting_defaults`, `inquiry_inbox_sanitize_settings`, `inquiry_inbox_settings_errors` | filter | Own keys in `inquiry_inbox_settings` (unknown stored keys are kept) |
| `inquiry_inbox_settings_payload`, `inquiry_inbox_settings_section_errors`, `inquiry_inbox_settings_save` | filter/action | Own sections in `GET/POST /settings`, validated together (all-or-nothing) |
| `inquiry_inbox_segments`, `inquiry_inbox_sanitize_segment`, `inquiry_inbox_segments_deleted`, `inquiry_inbox_industries_applied`, `inquiry_inbox_segment_preset`, `inquiry_inbox_segment_match` | filter/action | Segments |
| `inquiry_inbox_spam_keywords`, `inquiry_inbox_spam_score`, `inquiry_inbox_spam_threshold` | filter | Spam |
| `inquiry_inbox_template_placeholders`, `inquiry_inbox_mail_headers`, `inquiry_inbox_email_footer`, `inquiry_inbox_email_brand` | filter | Replies and team emails |
| `inquiry_inbox_tracking_allowed` (bool, context), `inquiry_inbox_internal_hosts`, `inquiry_inbox_channel_rules`, `inquiry_inbox_channel`, `inquiry_inbox_paid_mediums`, `inquiry_inbox_email_mediums`, `inquiry_inbox_search_engines`, `inquiry_inbox_social_networks`, `inquiry_inbox_webmail_hosts` | filter | Tracking and channel classification |
| `inquiry_inbox_personal_data`, `inquiry_inbox_referenced_users`, `inquiry_inbox_cleanup_user` | filter | Privacy export/erasure and deleted users |
| `inquiry_inbox_health_lines`, `inquiry_inbox_email_capture_request` | filter | Health check, email fallback |
| `inquiry_inbox_admin_menu`, `inquiry_inbox_app_data`, `inquiry_inbox_app_script_dependencies` | action/filter | Add admin pages; data and script dependencies of the React apps |
| `inquiry_inbox_help_links`, `inquiry_inbox_help_panel_html`, `inquiry_inbox_managed_by` | filter | Help panel |
| `inquiry_inbox_migration_steps`, `inquiry_inbox_prefix_migrated` | filter/action | Update check after 0.x |
| `inquiry_inbox_upgrade_url` | filter | Target of the *Pro* hints (empty = no link) |
| `inquiry_inbox_access_roles_changed`, `inquiry_inbox_schema_upgraded`, `inquiry_inbox_deactivated` | action | Access, schema, deactivation |
| `inquiry_inbox_csv_delimiter`, `inquiry_inbox_currencies` | filter | Export and currencies |

Functions: `inquiry_inbox_capture( array $data )`, `do_action( 'inquiry_inbox_capture', $data )`; `\InquiryInbox\Notifications\ReplyState::replied( $id, $at )` marks a reply from outside.

### JavaScript

The free plugin registers the shared bundle `inquiry-inbox-shared` (`build/shared.js`), which exposes `window.inquiryInbox` (`apiVersion: 1`) with `api.request( path, options )`, `errorMessage`, `format`, `vocab`, `Chips`, `Shell`, `Icon`, `Avatar` and `slot()`. Add your script as a dependency of the inbox or settings app with the PHP filter `inquiry_inbox_app_script_dependencies` and register your code with `wp.hooks.addFilter( 'inquiryInbox.<slot>', 'my-plugin', fn )`.

Slots: `header.actions`, `export.formats`, `inbox.views`, `list.chips`, `list.meta`, `filters.facets`, `filters.more`, `detail.top`, `detail.chips`, `detail.buttons`, `detail.selects`, `detail.tiles`, `detail.sections`, `detail.sectionActions`, `timeline.describe`, `bulk.menus`, `newInquiry.fields`, `page.notices`, `settings.tabs`, `settings.sections`, `settings.panel.general`, `settings.panel.access`, `segment.summary`, `segment.grid`, `segment.sections`, `forms.formActions`, `forms.panels`. Unknown timeline events are hidden unless a `timeline.describe` filter returns a text for them.

### REST API

Namespace `inquiry-inbox/v1` (cookie auth + `wp_rest` nonce): `GET|POST /inquiries` (POST = manual inquiry), `GET /inquiries/summary`, `POST /inquiries/bulk`, `GET|PATCH|DELETE /inquiries/{id}`, `POST /inquiries/{id}/notes|reply|mark-replied|not-spam`, `GET|POST /settings`, `POST /settings/reset-segments`, `POST /settings/industries`, `GET|POST /views`, `DELETE /views/{id}`, `POST /views/prefs`, `POST /health/check`. Pro adds its own routes in the same namespace.

### WP-CLI

`wp inquiry-inbox demo-data [--count=<n>] [--months=<n>] [--seed=<n>] [--delete]`, `wp inquiry-inbox migrate [--dry-run] [--status]`; `wp iib …` is an alias. Pro adds `licence-key` and `monthly-report`.

---

## Database

`{prefix}inquiry_inbox_inquiries` holds one row per inquiry, with typed columns for everything the list filters on plus `fields_json`, `first_touch_json` and `last_touch_json`. Indexes: `needs_reply (status, first_reply_at, created_at)`, `created_at`, `segment_created`, `channel_created`, `first_channel_created`, `assignee_status`, `unread (is_read, status)`, `email`, `arrival_date`, `form`, `followup`, `is_demo`, `esc_next`, `claimed`. The columns used by Pro (`alert_state`, `priority`, `seen_*`, `claimed_*`, `esc_*` …) stay in this table so that 0.x data keeps working.
`{prefix}inquiry_inbox_events` holds the timeline, with indexes `inquiry_created` and `type_created`.
`{prefix}inquiry_inbox_capture_log` is used for deduplication across capture methods, rate limits and idempotency (`method`, `fingerprint`, `inquiry_id`, `client`, `created_at`; rows older than 7 days are removed).

Pro adds `inquiry_inbox_push_subscriptions`, `inquiry_inbox_inquiry_meta` and `inquiry_inbox_deliveries` (own schema version `inquiry_inbox_pro_db_version`).

The schema version is in `inquiry_inbox_db_version` (5). `Database\Migrator` runs `dbDelta` when the code's `Schema::VERSION` is newer; `Database\PrefixMigration` moves 0.x data once (report in `inquiry_inbox_prefix_migration`). Adapter health uses the options `inquiry_inbox_health_versions`, `inquiry_inbox_health_checks`, `inquiry_inbox_health_missed` and `inquiry_inbox_health_log` (autoload off).

Measured with 50,005 inquiries (MariaDB 10.11): Needs reply page 3 ms, filtered list 4–13 ms, page 1,000 50 ms, tab counts 11 ms, full-text search 180 ms.

---

## Assumptions made in v0.1

- **Extra columns** beyond the brief: `arrival_date`, `departure_date`, `guests` (placeholders and list), `ip_address` (anonymised option), `reminded_at` (one reminder per inquiry), plus `value` + `currency` and `first_channel` as agreed.
- **"Needs reply"** means New or In progress without a logged reply. *Offer sent* counts as a reply.
- **Channel = last touch.** First touch is stored and can be used in reports. The "No data" and "Other campaign" channels were added so missing data is not mislabelled as Direct.
- `msclkid` (Microsoft Ads) counts as Paid search. `fbclid` counts as Paid social, as specified (see limitations).
- A **duplicate** (same email and message within 5 minutes) is stored as spam with the reason "duplicate:#ID", so the first copy stays in the inbox.
- **Reports** count inquiries and values by the date the inquiry arrived (cohort view). Values are summed per currency and never converted.
- **Segment names and templates** are created in the site language when they are first set up. After switching the site language, use *Reset segments to a preset* to recreate them in the new language.
- **Erasure** deletes the whole inquiry rather than anonymising it.
- The **Inquiry Agent** role also has `read`, because WordPress requires it to log in to wp-admin. Agents see all inquiries, not only their own.
- **Times** are stored in UTC and shown in the site's timezone.
- **Multisite:** activate per site. Network activation is not supported in v0.1.
- **Alerts:** the plan listed `escalated_at`; the code uses a small `alert_state` column plus `alerted_at`, which also covers held, queued and escalated. "Not opened" means `is_read = 0`, so anyone opening the inquiry stops the escalation. Chat channels get every alert of segments that are not set to *Nobody*.
- **Plugin version 0.2.0:** the alerts module adds database schema v2. Existing v0.1 installs are upgraded automatically on the next page load.

## Assumptions made in v0.3

- **Deleted users / lost access:** the user is removed as segment default assignee and from alert team and escalation; their *open* inquiries (New, In progress, Offer sent) become Unassigned with a timeline entry. Closed inquiries keep the name, shown as *Former user*.
- **Settings are saved all-or-nothing** (general, segments and alerts in one request). The error lists every problem by name.
- **Turning off the form plugins' admin emails** affects Contact Form 7's *Mail* (only if its recipient is not a form field) and WPForms notifications whose recipient is not a form field. CF7 *Mail (2)* and every notification sent to the guest's field are never touched. Other form plugins are not changed.
- **Guest-language templates** are fixed German ("Sie") and English texts stored with each segment, independent of the admin language. Untouched v0.2 templates and colours are replaced by the new defaults on update; edited ones are kept.
- **Follow up** uses `offer_sent_at` (set when the status changes to Offer sent; backfilled from the timeline on update).
- **Admin UI German:** `de_DE` uses "du" like WordPress core, `de_DE_formal` uses "Sie". Guest-facing texts always use "Sie".
- **Demo data:** `wp inquiry-inbox demo-data --count=300 [--months=18] [--seed=42]` creates invented inquiries (names from a short list, `@example.com`, fictional +49 30 555 numbers) flagged `is_demo = 1`; `wp inquiry-inbox demo-data --delete` removes only those.

## Known limitations

- **Safari / ITP:** Safari limits cookies set by JavaScript and `localStorage` to 7 days without a visit (sometimes 24 hours for visits from link decorators such as `gclid`). Long journeys in Safari can lose the first touch. Firefox's tracking protection may also clear the data.
- **Ad blockers and privacy extensions** may block the script or strip `gclid` and `fbclid`. Those inquiries are saved with *No data*.
- **The referrer usually contains only the domain.** Browsers send `https://www.google.de/`, not the search term, so organic keywords are not available. Many apps (Gmail, Outlook, WhatsApp, Instagram in-app) send no referrer at all, so those visits appear as *Direct* unless your links carry UTM parameters.
- **fbclid:** Facebook adds `fbclid` to clicks on organic posts too, so organic Facebook traffic can appear as Paid social. Tag your ads with `utm_medium=paid` and remove rule 2 with `inquiry_inbox_channel_rules` if this matters to you.
- **Consent:** visits before consent are not attributed. If the visitor clicks around before accepting, the landing URL parameters are gone.
- **No cross-device tracking:** each browser is a new visitor.
- **WP-Cron** only runs when someone visits the site, so the daily checks can be late on quiet sites. Use a real cron job.
- **A guest's answer to a reply** goes to the staff member's mailbox via Reply-To. It is not brought back into the timeline yet.
- **Search** uses `LIKE`. It is fine up to roughly 100,000 inquiries; FULLTEXT search is planned.

## Hosting notes

Real cron (recommended): add `define( 'DISABLE_WP_CRON', true );` to `wp-config.php` and run `wp cron event run --due-now` every few minutes (every minute with Pro alerts and escalations), or call `https://example.com/wp-cron.php` from your host's cron.

## Brand assets

`assets/brand/menu.svg` is the monochrome admin menu icon (solid tray, single path, repainted by WordPress like the dashicons). `assets/brand/mark.svg` (white on #1D5FD1) and `mark-on-white.svg` (#1D5FD1 on white) are the colour marks used on the setup screen, empty states and emails (`mark-64.png`). PWA icons live in `assets/icons/` (192, 512, maskable 512, Apple touch 180, Android badge 96; used by Pro's phone alerts). WordPress.org assets are in `assets/wporg/` (icon 128/256/SVG, banner 772×250 and 1544×500, `screenshot-1…7.png` made with `bin/wporg-screenshots.mjs`); the release build copies them to `dist/wporg-assets/` for the SVN `assets/` folder and leaves them out of the ZIP.

## Development

```bash
npm install
npm run build        # React apps → build/ (shared, inbox, settings), tracker → assets/js/iib-source.min.js
npm run start        # watch mode
phpcs --standard=phpcs.xml.dist   # PHP_CodeSniffer with WordPress Coding Standards 3
```

**Release.** `bin/build-release.sh` builds `dist/icode-inquiry-inbox-<version>.zip` (and `icode-inquiry-inbox.zip`, folder `icode-inquiry-inbox/`, without .po/.mo/.json) and, if the Pro repository is next to this one (`PRO_DIR`), `inquiry-inbox-pro-<version>.zip`. It checks that header, constant, `package.json`, readme *Stable tag* and changelogs have the same version and that Pro's minimum free version is met, runs `npm run build` (skip with `SKIP_JS=1`), leaves out development files (tests, bin, design, CI, phpcs, markdown other than README) but keeps `src/` (WordPress.org requires the readable source), refuses a free build that contains Pro or licence code and writes Pro's Freemius product ID and **public** key from `FS_ID` / `FS_PUBLIC_KEY` (never the secret key).

**Tests.** `bin/test-matrix.sh` runs every WP-CLI suite in the three setups *free only*, *free + Pro licensed* and *free + Pro expired* (`WP_PATH=/path/to/wp bin/test-matrix.sh [free|licensed|expired]`). Free suites: `fixes-042`, `health-simulated`, `form-adapters-simulated`, `elementor-simulated`, `core-100`; the update from 0.x: `tests/migration-100.php` (see TESTING.md §27).

**Form plugin CI.** `.github/workflows/form-plugins-nightly.yml` starts WordPress with `wp-env` (`.wp-env.json`), installs the latest Contact Form 7, WPForms Lite, Fluent Forms, Forminator, Ninja Forms, Formidable, SureForms, Everest Forms, Elementor and MetForm from WordPress.org, creates one test form per plugin (`tests/e2e/setup-forms.php`), submits each in Chromium with fake data (`tests/e2e/submit-forms.mjs`, addresses `ci-<plugin>-<run>@example.com`) and fails when an inquiry is missing, duplicated or captured only from the email, or a self-check reports an error (`tests/e2e/assert-captured.php`). It also runs the simulated free suites. The job *Free / Pro licensed / Pro expired* runs `bin/test-matrix.sh` with the Pro repository when the repository variable `PRO_REPOSITORY` and the secret `PRO_REPO_TOKEN` are set. A second job runs `node bin/check-form-plugin-versions.mjs --fail-on=major`. Elementor Pro and Gravity Forms are premium and listed as *manual*.

**Translations.** Text domain `icode-inquiry-inbox`; the WordPress.org ZIP contains only `languages/icode-inquiry-inbox.pot` – translations come from translate.wordpress.org (no `load_plugin_textdomain()`). The German files are kept in the repository (`icode-inquiry-inbox-de_DE.po/.mo/.l10n.php` = "du", `-de_DE_formal.*` = "Sie", JSON per JS bundle) to be imported on translate.wordpress.org; until then Inquiry Inbox Pro ships a copy (`languages/free/`) and loads it when no language pack is installed. Texts sent to guests always use "Sie". Pro has its own text domain `inquiry-inbox-pro`.

```
inquiry-inbox/
├── icode-inquiry-inbox.php  bootstrap, constants, autoloader, 0.x guard
├── readme.txt               WordPress.org readme
├── uninstall.php
├── includes/                namespace InquiryInbox\ (PSR-4)
│   ├── Plugin.php Activator.php Deactivator.php Capabilities.php Settings.php Status.php Autoloader.php functions.php
│   ├── Database/            Schema, Migrator, PrefixMigration (0.x → 1.0)
│   ├── Repository/          InquiryRepository, EventRepository (all SQL)
│   ├── Capture/             Submission, FieldMapper, CaptureLog, InquiryService (pipeline), FormCapture, EmailCapture (fallback)
│   ├── Adapters/            AdapterInterface, FormListingInterface, AbstractAdapter, AdapterRegistry + one adapter per form plugin
│   ├── Connect/             Payload, Api (inquiry_inbox_capture())
│   ├── Health/              compatibility.json, Compatibility, VersionTracker, SelfCheck, MissedCapture, ActivityWatch, HealthLog, HealthService
│   ├── Attribution/         TrackingScript, CookieReader, ChannelClassifier
│   ├── Segmentation/        Presets, Industries, RuleEngine, SpamDetector
│   ├── Rest/                BaseController, Formatter, Inquiries/Settings/Views/Health controllers
│   ├── Admin/               Menu, Topbar, Assets, SetupScreen, DashboardWidget, CsvExport, HelpPanel, DemoMode, Upsell, MigrationScreen
│   ├── Notifications/       Mailer, NewInquiryNotifier, ReplyService, ReplyState
│   ├── Reports/             ReportService (KPI bar, dashboard widget)
│   ├── Privacy/             PersonalData, Retention, Anonymizer, IpAnonymizer, UserCleanup
│   ├── Cli/                 Command (wp inquiry-inbox), DemoData
│   └── Support/             UrlGuard (HTTPS + SSRF guard, also used by Pro)
├── assets/js/               iib-source.js (+ .min.js)
├── assets/brand, icons/     marks, menu icon, app icons
├── assets/wporg/            WordPress.org banners, icons, screenshots (not in the ZIP)
├── examples/                adapter-template.php
├── src/                     React: shared/ (window.inquiryInbox, slots, ProHint), inbox/, settings/
├── build/                   compiled bundles (committed)
├── tests/                   WP-CLI suites with fake data; e2e/ for the nightly CI
├── bin/                     build-release.sh, test-matrix.sh, wporg-screenshots.mjs, check-form-plugin-versions.mjs
└── languages/
```
