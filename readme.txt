=== Starlight Jobs ===
Contributors: remarkablepc
Donate link: https://www.paypal.com/ncp/payment/EKH76RTYHH24S
Tags: job board, jobs, careers, hiring, listings
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.1.11
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.0.html

Lightweight, zero-bloat WordPress job board (Star for featured/pinned jobs + Light for fast performance) with categories, tags, Google Jobs JSON-LD schema, auto-archive, and Slide-Out Drawer editing.

== Description ==

**Starlight Jobs** (**Star** for 1-click `★` featured/pinned jobs + **Light** for fast, uncluttered performance) is part of the Starlight Suite alongside **Starlight Events**.

= Key Features =
* **1-Click `★` Featured Pinning:** Star any job in the admin table to pin it to the top of its category with a `★ Featured` badge.
* **1-Click Status Pill (`Open` / `Filled` / `Pending`):** Cycle job status directly in the table, with a native WordPress sidebar count badge for pending approvals.
* **Slide-Out Drawer Editor:** Edit job details, posted date, deadline, status, and description in a fast slide-out drawer without loading Gutenberg.
* **Google Jobs JSON-LD Schema & Copy Blurb:** Automatically outputs `JobPosting` structured data for open roles and provides a 1-click **Copy Blurb** helper.
* **Editable Posted Date:** Tracks when each job was posted/emailed (`_jb_posted_date`, defaulting to publish date) and displays `Posted [date]` in small print at the bottom-right of cards.
* **Non-Destructive Auto-Archive + Purge:** Old or expired jobs move safely to `Archived` status with 1-click **Restore to Published** and **Purge All Archives** controls.

== Shortcodes ==

* `[starlight_jobs]` (legacy alias: `[job_board]`) — Display the categorized job board.
* `[starlight_jobs_submit]` (legacy alias: `[job_board_submit]`) — Standalone submission button or inline form.

== Installation ==

1. Upload the `starlight-jobs` folder to `/wp-content/plugins/` or install the `.zip` file via **Plugins → Add New → Upload Plugin**.
2. Activate **Starlight Jobs** in WordPress.
3. Go to **Starlight Jobs → Settings** to configure auto-archiving, email-to-job importing, and posted date visibility.

== Changelog ==

= 1.1.4 =
* Updated documentation for Slide-Out Drawer, Google Jobs JSON-LD schema, Copy Blurb, and `[job_board]` / `[job_board_submit]` legacy aliases.
* Added automated CLI unit test suite (`tests/run-tests.php`) to `build.ps1`.

= 1.1.3 =
* Bug audit fixes: drawer redirect status, `posted_date` default, clipboard fallback, and JSON-LD edge cases.

= 1.1.2 =
* Redirected `post.php` / `post-new.php` to Slide-Out Drawer, added Google Jobs JSON-LD schema, and added Copy Blurb.

= 1.1.1 =
* Disabled public single-post View routing and routed Add New Job to Slide-Out Drawer.

= 1.1.0 =
* Rebranded to Starlight Jobs with `[starlight_jobs]` and `[starlight_jobs_submit]` shortcodes (keeping `[job_board]` / `[job_board_submit]` aliases).
* Added 1-click `★` Featured pinning, cycling `Open / Filled / Pending` Status pill, and Pending sidebar count badge.
* Added pop-up Quick Edit modal, editable `_jb_posted_date` tracking, and non-destructive `Archived` tab with Restore + Purge All Archives.
