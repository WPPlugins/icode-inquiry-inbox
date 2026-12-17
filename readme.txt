=== iCode Inquiry Inbox ===
Contributors: ilijaf
Tags: inquiries, contact form, inbox, leads, hotel
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Every form inquiry in one inbox: from all your form plugins, sorted into segments, with a reply list, reply templates and the source of each inquiry.

== Description ==

Website inquiries get lost in email. iCode Inquiry Inbox saves every submission of the form plugins you already use, sorts it into a segment (for example Room, Group, Wedding or Restaurant), shows your team a daily **Needs reply** list and tells you where each inquiry came from. It was built for hotels and works for any business that answers inquiries.

Activate it and the next form submission appears under **Inquiries**. Your forms do not change.

= Works with your form plugins =

Contact Form 7, WPForms (Lite and Pro), Elementor Pro Forms, Gravity Forms, Fluent Forms, Forminator, Ninja Forms, MetForm, SureForms, Formidable Forms and Everest Forms. A health check shows for every form plugin whether submissions arrive, and warns you after a plugin update if something stopped working. Inquiries by phone, at the desk or by email are added by hand with **+ Inquiry**.

= An inbox made for answering =

* Views for **Needs reply**, **Overdue**, **Follow up** and **Done**, combined filters with counts, saved views, search and keyboard shortcuts.
* Status, priority, notes and a complete timeline for each inquiry.
* Reply from WordPress with reply templates per segment, in the guest's language. German replies to guests always use the polite "Sie".
* Bulk actions, CSV export and a dashboard widget with the most important numbers.
* Works on phones as well as on desktop.

= Segments and industry presets =

Choose your industry (hotel, event venue, trades, real estate, B2B, education or general business) and get ready-made segments with keywords, reply targets and reply templates. Every segment can be changed, and new ones added.

= Where inquiries come from =

A small first-party script remembers the source of a visit (Google Ads, organic search, social, email, referral or direct) and stores it with the inquiry. If your site uses a cookie banner, it waits for consent. No data is sent anywhere.

= Privacy built in =

All data stays in your WordPress database. Inquiry Inbox supports the WordPress tools for exporting and erasing personal data, deletes or anonymises old inquiries automatically after a period you choose, and makes no requests to external services.

= Demo mode =

Want to see how it looks with real traffic? Demo mode adds about 120 invented inquiries (names at example.com, fictional phone numbers) and removes them again with one click.

= Inquiry Inbox Pro =

Inquiry Inbox is complete on its own. Teams that need more can add the separate, paid plugin Inquiry Inbox Pro: assignment and teams, alerts on phones and in Slack, Microsoft Teams or Telegram, reminders and escalation steps, reports with full attribution, custom inquiry fields, field mapping, webhooks and agency tools. Inquiry Inbox never installs or updates Pro by itself.

= For developers =

Inquiry Inbox offers stable actions, filters, REST routes (`inquiry-inbox/v1`) and JavaScript slots, so other plugins can extend the inbox and the settings. WP-CLI: `wp inquiry-inbox`.

== Installation ==

1. Go to **Plugins → Add New**, search for "iCode Inquiry Inbox", then click **Install Now** and **Activate**.
2. Answer the three setup questions (industry, cookie banner, currency).
3. Submit any form on your site. The inquiry shows up under **Inquiries**.

For reliable email we recommend an SMTP plugin. On sites with little traffic, a real cron job instead of WP-Cron makes the daily checks run on time.

== Frequently Asked Questions ==

= Do I have to change my forms? =

No. Inquiry Inbox listens to the form plugins you already use. Submissions keep arriving in your mailbox as before, unless you turn that off.

= My form plugin is not in the list. =

Inquiry Inbox Pro adds a universal capture for any other form and an inbound webhook for CRMs and booking tools. In the free plugin you can add inquiries by hand.

= Does Inquiry Inbox send data to anyone? =

No. Inquiry Inbox stores everything in your WordPress database and makes no requests to external services. The source tracking uses a first-party cookie on your own domain.

= Is it GDPR compliant? =

Inquiry Inbox gives you the tools: personal data export and erasure, automatic deletion or anonymisation after a period you choose, a privacy policy text for your site and consent-aware source tracking. Whether your use is compliant depends on how you use it; please check with your data protection officer.

= Which languages are available? =

English. Translations, including German in an informal (du) and a formal (Sie) version, come from translate.wordpress.org.

= I used a version before 1.0. What happens on update? =

Versions before 1.0 were called "Inquiry Inbox" and were installed by hand. Install and activate iCode Inquiry Inbox, then deactivate the old plugin (do not delete it yet). iCode Inquiry Inbox then takes over your inquiries, settings, users and scheduled tasks automatically, without copying, and a short update check shows which features of your site are now part of Inquiry Inbox Pro. After that you can delete the old plugin. On the command line: `wp inquiry-inbox migrate --status`.

= How do I uninstall it completely? =

Deactivate and delete the plugin. Deleting removes its tables, options and user settings. Deactivating keeps everything.

== Screenshots ==

1. The inbox: inquiries that need a reply, with segment, source and waiting time.
2. An inquiry: details, the message of the guest and where the inquiry came from.
3. Replying with a template in the guest's language.
4. Segments with keywords, reply target and reply templates.
5. Form plugins: a health check for every connected form plugin.
6. Privacy: retention, export and erasure of personal data.
7. On the phone: the inbox works on small screens, too.

== Changelog ==

= 1.0.0 =
* Inquiry Inbox is now two plugins: the free Inquiry Inbox (this plugin) and the separate Inquiry Inbox Pro.
* New: demo mode with invented inquiries.
* New: update check after updating from 0.x, also as `wp inquiry-inbox migrate`.
* New: stable actions, filters and JavaScript slots for extensions.
* Changed: all database tables, options and hooks now use the prefix `inquiry_inbox_`. Data from 0.x is moved automatically.

= 0.8.0 =
* Response assurance: escalation steps, alert teams and the response report (now part of Inquiry Inbox Pro).

= 0.7.0 =
* Agency mode, client overview and monthly report (now part of Inquiry Inbox Pro).

= 0.6.0 =
* Industry presets, inquiry fields and setup screen.

= 0.5.0 =
* Segment editor with keywords, form and field rules.

= 0.4.0 =
* Gravity Forms, Fluent Forms, Forminator, Ninja Forms, MetForm, SureForms, Formidable Forms and Everest Forms; health check.

= 0.3.0 =
* Replies with templates, saved views, keyboard shortcuts, reports.

== Upgrade Notice ==

= 1.0.0 =
Team, alerts, escalation, reports, custom fields, webhooks and agency tools moved to the separate plugin Inquiry Inbox Pro. Your data is kept; the update check shows which features your site uses.

== Privacy ==

Inquiry Inbox stores form submissions (name, email address, phone number, message and the fields of your forms) in your WordPress database, together with the source of the visit (channel, campaign parameters, referring site, landing page) when source tracking is on.

* Source tracking sets the first-party cookie `iib_attr` on your own domain for up to 90 days. With "Wait for consent" it is only set after consent through your cookie banner (Borlabs Cookie, Real Cookie Banner, Cookiebot, Complianz, CookieYes and others can signal consent with one line of code).
* Inquiry Inbox adds a suggested text to **Settings → Privacy** for your privacy policy.
* Personal data can be exported and erased with the WordPress tools (**Tools → Export/Erase Personal Data**).
* Old inquiries are deleted or anonymised automatically after the period set under **Settings → Privacy**.

== External services ==

Inquiry Inbox does not connect to any external service. It sends emails only through WordPress (`wp_mail()`), to addresses you enter.
