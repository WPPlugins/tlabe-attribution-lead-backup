=== Tlabe Attribution and Lead Backup ===
Contributors: mohiuddintarek7955
Tags: utm, gclid, elementor attribution, form backup, offline conversions
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Capture first-party UTM, GCLID, and FBCLID into WordPress forms without breaking GA4 sessions. Includes Lead Backup backup and failure alerts.

== Description ==

Prove every ad dollar with clean first-party UTM and GCLID attribution, and never silently lose another form lead to a broken SMTP mailer or failed CRM webhook - zero code, zero GA4 session breaks.

= Why Site Owners & Agencies Choose Tlabe Attribution and Lead Backup =

* **Zero GA4 Session Breaks:** Unlike legacy UTM plugins that append `?utm_source=...` to internal links and reset Google Analytics 4 sessions mid-visit, Tlabe Attribution and Lead Backup stores first-touch and last-touch attribution strictly in first-party cookies.
* **Works With Every Major WordPress Form & WooCommerce:** Automatically injects hidden attribution fields into **Elementor Pro Forms**, **Contact Form 7**, **WPForms**, **Gravity Forms**, **Fluent Forms**, and **WooCommerce** checkout orders (HPOS compatible).
* **Full Click ID & Parameter Coverage:** Captures `utm_source`, `utm_medium`, `utm_campaign`, `utm_term`, `utm_content`, `gclid`, `fbclid`, `wbraid`, `gbraid`, `msclkid`, `ttclid`, landing page URL, and referrer/organic channel.
* **Failsafe Local Lead Backup & 1-Click Resend:** Saves submissions in a dedicated, indexed custom database table (`{prefix}tlabe_leadvault_entries`) with configurable 30, 60, or 90-day auto-purge, full lead detail inspection, and 1-click email resend if SMTP fails.
* **Instant Slack & Discord Failure Alerts:** Hooks `wp_mail_failed`, Elementor webhook responses, and outbound HTTP 4xx/5xx CRM webhook errors, logging failures in wp-admin and optionally notifying your Slack or Discord webhook immediately.
* **Google Ads Offline Conversion CSV Export:** Tag leads by stage (`New`, `Qualified`, `Won`, `Lost`) with conversion value and export GCLIDs formatted for Google Ads Offline Conversion imports.
* **wp-admin Dashboard Summary & Health Check:** View 7/30-day channel attribution on your WordPress Dashboard and run a 1-click form, mailer, and alert webhook health check in Settings.
* **GDPR Metadata-Only Mode:** Strip visitor PII (name, email, phone, message) and record only form ID, delivery status, timestamp, attribution source, and click IDs.

== Installation ==

1. Upload the `tlabe-attribution-lead-backup` folder to `/wp-content/plugins/` or install via the WordPress Plugin Directory.
2. Activate **Tlabe Attribution and Lead Backup** in the Plugins menu.
3. Visit **Tlabe Attribution and Lead Backup > Lead Backup** to view captured leads, channel attribution, delivery error logs, and CSV exports.
4. Visit **Tlabe Attribution and Lead Backup > Settings** to configure cookie retention, auto-purge, Slack/Discord failure alerts, Google Ads CSV defaults, GDPR mode, and run a Health Check.

== Frequently Asked Questions ==

= Does Tlabe Attribution and Lead Backup rewrite internal links or break GA4 sessions? =
No. Tlabe Attribution and Lead Backup never appends UTM parameters to internal anchor tags or CTA buttons. All attribution is stored in first-party cookies and injected into hidden form inputs.

= Does it work with page caching plugins like WP Rocket, LiteSpeed, or Cloudflare? =
Yes. Attribution capture runs client-side in lightweight vanilla JavaScript and populates hidden form inputs on DOM ready and inside dynamic popups (such as Elementor Popups).

= Will Tlabe Attribution and Lead Backup bloat my wp_posts or wp_postmeta tables? =
No. Tlabe Attribution and Lead Backup uses a dedicated, indexed custom table (`{prefix}tlabe_leadvault_entries`) with daily automatic purging (30, 60, or 90 days).

= Is this plugin completely free for a single website? =
Yes. All features - first-party attribution, Lead Backup backup, failure logging, 1-click email resend, Slack/Discord failure alerts, Dashboard widget, and Google Ads Offline Conversion CSV export - are 100% free.

== Screenshots ==

1. Local Lead Backup & Error Log showing 30-day channel breakdown, UTM attribution, GCLID/FBCLID, and delivery status badges.
2. Lead Detail inspection card with submitted fields, conversion stage editor, and 1-click email resend.
3. Tlabe Attribution and Lead Backup Settings screen with retention, GDPR Metadata-Only mode, Slack/Discord alerts, and Form Health Check.

== Changelog ==

= 1.1.0 =
* Added Lead Detail view with submitted fields, lead stage/value tagging, and 1-click email resend.
* Added optional single-site Slack and Discord failure alert webhooks.
* Added Google Ads Offline Conversion CSV export (`Google Click ID`, `Conversion Name`, `Conversion Time`, `Conversion Value`, `Conversion Currency`).
* Added wp-admin Home Dashboard widget and 30-day channel attribution breakdown.
* Added 1-click Form & Attribution Health Check tool and optional Exclude Logged-In Admins toggle.

= 1.0.0 =
* Initial release with first-party attribution engine (zero GA4 session breaks).
* Integrations for Elementor Pro Forms, Contact Form 7, WPForms, Gravity Forms, Fluent Forms, and WooCommerce (HPOS compatible).
* Indexed local Lead Backup table with 30/60/90-day auto-purge and CSV export.
* `wp_mail_failed` and outbound webhook 4xx/5xx error flagging.
