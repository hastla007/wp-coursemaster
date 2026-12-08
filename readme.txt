=== Course Captain ===
Contributors: coursecaptain
Tags: lms, courses, e-learning, quiz, education
Requires at least: 7.0
Tested up to: 7.1
Requires PHP: 8.5
Stable tag: 1.0.0-dev
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Neutral learning management for WordPress: courses, lessons, exams and certificates without required add-ons.

== Description ==

Course Captain is a learning management plugin for any kind of course provider. It works on its own: WooCommerce and other plugins are optional.

This is a development build and not meant for production sites. It contains:

* Courses, modules and lessons with immutable course revisions, course templates and duplication, and a publish check with stable codes.
* A question bank with nine neutral question types and a question editor, exams with blueprints, fixed exam forms, a server-side timer and an exam room that keeps answers on the device while the connection is lost.
* Learning: a smart trainer, flashcards, favorites and collections, private learning notes, text and file assignments with grading, and a learning area for learners.
* Course access with drip release, partial access and prerequisites; groups with seats, invitations and group links; self-enrollment.
* Notifications with editable mail texts and opt-out, basic certificates with public verification, a basic progress report with CSV export.
* Settings pages with a setup assistant and country profiles, imports with a dry run, privacy export and erasure with self-service requests, configurable retention periods, login hardening, Site Health checks and an audit log.

The documentation in the plugin repository (docs/user/) describes every feature.

== Installation ==

1. Install the plugin from the plugin directory or upload the ZIP file under "Plugins > Add New".
2. Make sure the site meets the requirements: WordPress 7.0 or newer, PHP 8.5 or newer, MariaDB 12.3+ or MySQL 9.7+ with InnoDB and JSON functions (older database servers from MariaDB 10.6 / MySQL 8.0 work with a warning in the system status), and the PHP extension intl (without it the system status shows a warning, and certificate checksums and import fingerprints can differ between servers).
3. Activate the plugin. If a requirement is not met, activation stops with a message and nothing is changed.

Multisite: activate Course Captain on each site individually. Network activation is blocked.

== Frequently Asked Questions ==

= What happens to my data when I delete the plugin? =

By default all course data stays in the database, so a later reinstall continues where you left off. Only scheduled tasks, temporary data and rewrite rules are removed. Data is deleted only if an administrator switched on the setting "Remove all data when the plugin is deleted" beforehand (it needs the typed confirmation word DELETE or LÖSCHEN). Then the own tables, settings, roles, courses, modules and lessons, submitted files and export files are deleted. Files in the media library and import packages stay.

= Does the plugin need WooCommerce or an add-on? =

No. Course Captain works without any other plugin.

= Where do I get support? =

Support for the free plugin is given in the WordPress.org support forum of this plugin. Please never post passwords, database dumps or personal data there. Questions about a commercial add-on belong to the support channel of that add-on.

= How do I report a security issue? =

Please do not report security issues in the forum. Report them privately to the security contact named in the plugin repository.

== Changelog ==

= 1.0.0-dev =
* Plugin core: requirements check, activation and deactivation, network activation blocked, uninstall manifest.
* Courses, modules, lessons, course revisions, publish check with stable codes.
* Question bank, exams with blueprints and attempt snapshots, smart trainer, flashcards, favorites.
* Course access, groups and seats, learning area, notifications with opt-out, basic certificates.
* Privacy exporter and eraser, retention jobs, Site Health checks, audit log.
* Settings pages, setup assistant with country profiles, question and exam editors, group management, imports, learning area with lesson, quiz, exam and assignment views.
* Private learning notes, text and file assignments, self-service privacy requests, configurable retention periods, login hardening, basic progress report with group filter and pass rate per exam.

== Upgrade Notice ==

= 1.0.0-dev =
Development build, not for production sites.

== Privacy ==

Course Captain stores personal data of logged-in learners in its own database tables: learning progress, learning answers, exam attempts, private learning notes, assignment submissions with their files, course access and its history, group seats and invitation addresses, favorites, notifications and certificates. Administrative actions are written to an audit log. The plugin does not send telemetry.

Cookies and browser storage of the plugin:

* ccap_device: set after a successful login while the login limit of the hardening settings is active and "known device" is on (default on). It contains the account number, an expiry time and a signature and is kept for 180 days by default (setting "known_device_days").
* ccap_exam_purge: set on logout for at most 30 days, without personal data; it makes the browser delete unsent exam answers on the device.
* localStorage/sessionStorage: during an exam, answers that could not be sent yet are kept in the browser until they are sent, the attempt ends or the learner logs out. If learners choose to always load videos of a service, this choice is stored in the browser without personal data.

Personal data can be exported and erased with the WordPress privacy tools (Tools > Export Personal Data / Erase Personal Data) and logged-in learners can request an export or erasure themselves. Erasure keeps the audit log and course content. Retention periods can be changed under Settings > Privacy. By default, learning answers and assignment submissions are deleted automatically 2 years after the end of the course; exam attempts and ended course access after 10 years; certificates 10 years after their last revision; invitation addresses 30 days after an invitation expired; the audit log after 4 years.

== External services ==

The plugin itself does not call any external services. If authors add a video lesson with an address on another host (for example a video platform), the browser of the learner loads that video from the host. The host then receives the IP address and browser data of the learner. In the privacy mode "click to load" nothing is loaded before the learner clicks "Load video" (or agrees in a consent tool that supports the WP Consent API). Which hosts are used depends on the content of the site.

Video platforms that are embedded:

* YouTube (Google Ireland Limited / Google LLC): embedded from youtube-nocookie.com. Transferred: IP address, browser data, the page that embeds the video. Terms: https://www.youtube.com/t/terms, privacy policy: https://policies.google.com/privacy
* Vimeo (Vimeo.com, Inc.): embedded from player.vimeo.com with "do not track" (dnt=1). Transferred: IP address, browser data, the page that embeds the video. Terms: https://vimeo.com/terms, privacy policy: https://vimeo.com/privacy
* Video files on other hosts are played with the browser's video player; the host receives IP address and browser data.
