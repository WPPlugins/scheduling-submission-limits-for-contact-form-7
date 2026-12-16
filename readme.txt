=== Scheduling & Submission Limits for Contact Form 7 ===
Contributors: monirulalom
Tags: contact form 7, scheduling, submission limits, time slots, rate limit
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Schedule form open/close dates, set business hours, limit total or per-user submissions, and manage capacity time slots for Contact Form 7.

== Description ==

**Scheduling & Submission Limits for Contact Form 7** gives you complete control over when your Contact Form 7 forms accept submissions, who can submit them, and how many entries are allowed.

= Key Features =

* **Schedule & Business Hours:** Set global open and close date/times, configure weekly recurring business hours per weekday, add holiday/exclusion dates, and enforce minimum booking lead times.
* **Limits & Quotas:** Cap total form submissions, apply rolling rate limits per IP hash, email address, or logged-in User ID, and schedule automated counter resets (Daily, Weekly, Monthly) via WP-Cron or reset manually with one click.
* **Date Picker & Capacity Time Slots:** Restrict `.wpcf7-date` fields with bundled Flatpickr (min/max day offsets, disabled weekdays, disabled holidays) and add `[slcf7_slot]` capacity-limited time slot dropdowns (e.g. `10:00 AM|5`).
* **Access Control & Overflow Handling:** Restrict forms to logged-in users or specific WordPress roles with per-role caps, filter email domains via whitelist/blacklist, and choose overflow actions (custom notice, URL redirect, or fallback Waitlist CF7 form).
* **Submission Logs & CSV Export:** View submission logs (Date, Form ID, Slot, IP Hash, Email) and export to CSV in one click.

= How to Use =

1. **Open Form Settings:** Go to **Contact → Contact Forms**, edit any form, and click the **Scheduling & Limits** tab.
2. **Configure Schedule & Hours:** Set optional **Open Date/Time** and **Close Date/Time** (using your WordPress site timezone), enable **Weekly Business Hours** per weekday, list **Holidays / Exclusion Dates** (`YYYY-MM-DD`), and set a **Minimum Lead Time** in hours.
3. **Set Limits & Quotas:** Enter a **Total Submission Cap**, choose an **Automated Counter Reset** (`None`, `Daily`, `Weekly`, or `Monthly`), or reset manually at any time. Optionally configure **Rolling Rate Limits** per IP hash, email address, or logged-in User ID.
4. **Restrict Date Pickers:** In the **Date Picker** tab, set min/max day offsets, disable specific weekdays, or automatically disable your holiday dates on `.wpcf7-date` fields.
5. **Control Access & Overflow:** In **Access & Email**, restrict the form to logged-in users, specific WordPress roles (with optional per-role caps), or allowed/blocked email domains. In **Overflow Behavior**, choose whether closed/capped forms show a custom notice, redirect to a URL, or swap to a fallback Waitlist CF7 form.
6. **Add Capacity Time Slots:** In the CF7 **Form** tab, click the **Time Slot** tag generator button and enter one slot per line in `Label|Capacity` format (for example, `10:00 AM|5`). Choose whether full slots are disabled or hidden.
7. **View & Export Logs:** Go to **Contact → Scheduling Logs** to filter submissions by form or search by email/slot, and click **Export CSV** to download the logs.

== Installation ==

1. Upload the `scheduling-submission-limits-for-contact-form-7` folder to `/wp-content/plugins/`, or install via the WordPress Plugins screen.
2. Activate the plugin through the **Plugins** menu in WordPress (requires Contact Form 7).
3. Edit any Contact Form 7 form and open the **Scheduling & Limits** tab to configure rules.
4. Use the **time slot** tag generator button in the Form tab to insert `[slcf7_slot]` fields.

== Frequently Asked Questions ==

= Does this plugin store raw IP addresses? =
No. Client IP addresses are hashed with HMAC-SHA256 using your site's `auth` salt before being stored or queried for rate limiting.

= What happens when a form reaches its submission cap or is outside business hours? =
You can choose to display a custom HTML/text notice, redirect visitors to a custom URL, or automatically swap the form with a fallback Waitlist Contact Form 7 form.

== Changelog ==

= 1.0.0 =
* Initial release.
