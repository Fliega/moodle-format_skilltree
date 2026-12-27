# Upgrading

Notes for administrators and developers moving between releases of `format_skilltree`.

## 2.1.1

* New fields `syncblock` and `countsubsections` in `format_skilltree_nodes`, created by the upgrade. The first keeps the last access restriction written for each section, the second a copy of the course setting for courses that use another format for a while.
* The upgrade deletes rows of courses and sections that no longer exist, and queues the background task of each course that uses the format, which measures the learners again and rewrites the enforced restrictions.
* New course format option `countsubsections` (*Activities in subsections count*). New courses start with yes. The upgrade stores no in existing courses with tracked activities in subsections, where these activities did not count before, and yes in all others. Backups made before this version are restored with no when the course has such activities. Switching it on in a running course can take a skill back from learners who have not done these activities, until they have; tiers stay.
* Skills with hidden activities can be mastered without them. A skill whose tracked activities are all hidden no longer locks the skills behind it, provided that a learner has mastered it; otherwise it locks them as before.
* New methods `availability_sync::section_cms()`, `manager::start_map()`, `manager::with_lock()` and `manager::plain_text()`, and observers for `\core\event\course_reset_ended`, `\core\event\course_section_updated` and `\core\event\course_deleted`.

## 2.1.0

* New fields `issidequest`, `testoutcmid` and `testoutmingrade` in `format_skilltree_nodes` and the new table `format_skilltree_xpimport`, created by the upgrade.
* Skills with a minimum grade: every graded activity of the skill has to reach the grade. Until 2.0.2 the map used the average of the activities. Check courses that use this rule, since a learner with one low grade may see such a skill as not mastered.
* The enforced restrictions of these skills use grade conditions instead of completion conditions. The upgrade queues a background task for each course that rewrites them.
* New course format option and site default `mapskin` (`academic`, `metro` or `constellation`), and the site setting `format_skilltree/syllabushelper`.
* New web services `format_skilltree_autobuild_graph`, `format_skilltree_ai_generate_graph` and `format_skilltree_create_skills`. `format_skilltree_get_graph` returns additional fields for side-quests, testing out and the look.
* `availability_sync::mastery_condition()` is replaced by `\format_skilltree\graph\mastery::condition()`, and `build_block()` takes the requirements from `mastery::requirements()` instead of the module info.

## 2.0.1

* No database changes. Stored progress is corrected when the grade or completion of a learner changes, or when the course is refreshed.
* New method `\format_skilltree\output\progress_overview::visible_group()` and the constant `NO_GROUP`.

## 2.0.0

* The upgrade replaces the accent colours `#16a34a`, `#d97706` and `#0d9488` on skill nodes with `#15803d`, `#b45309` and `#0f766e`. Custom colours stored through the web service are left alone.
* New methods `\format_skilltree\templates::export()`, `export_filename()` and `import()`, the constants `FILE_FORMAT` and `MAX_IMPORT_BYTES`, and the event `\format_skilltree\event\template_imported`.
* Template files use the format marker `format_skilltree_template` and data version 1. Files from a newer data version are refused with a message to update the plugin.
* New Behat context `behat_format_skilltree` with the page names `format_skilltree > Templates` and `format_skilltree > Progress`.

## 1.4.0-beta

* New table `format_skilltree_templates`, created by the upgrade, and the capabilities `format/skilltree:savetemplate` (course) and `format/skilltree:managetemplates` (site).
* New page `course/format/skilltree/templates.php`. The new course form has an extra field `skilltreetemplate` when templates exist; the format applies the template while the course is created.
* `manager::save_graph()` is called with the source `template` when a template is applied.

## 1.3.0-beta

* New table `format_skilltree_progress`, created by the upgrade. The upgrade queues the ad hoc task `\format_skilltree\task\refresh_progress` for every course that uses the format, so the custom report source shows data once cron has run.
* New observers for `\core\event\user_enrolment_created`, `\core\event\user_enrolment_updated`, `\core\event\user_enrolment_deleted` and `\core\event\course_restored`.
* `\format_skilltree\awards::check_user()` takes an optional third argument with states that were already measured.

## 1.2.0-beta

* New table `format_skilltree_awards`, created by the upgrade. Tiers that learners mastered before the upgrade are recorded the next time they complete an activity or receive a grade in the course.
* New course format options `badgefoundation`, `badgecore`, `badgeelective` and `badgecapstone` (0 when no badge is linked).
* New observers for `\core\event\course_module_completion_updated` and `\core\event\user_graded`.

## 1.1.0-beta

* New capability `format/skilltree:viewprogress`, given to teachers, editing teachers and managers. Review custom roles that should see learner progress.
* New site setting `format_skilltree/stuckdays` (default 14).
* New API `\format_skilltree\graph\progress::get_states_for_users()` returns the states of many learners at once.

## 1.0.0-beta

* Requires Moodle 4.5 or later (2024100700) and PHP 8.1 or later; tested up to Moodle 5.3 and the main branch.
* No database changes since 0.1.0. Upgrading only replaces code, templates, styles and strings.
* Purge caches after upgrading so the new styles and JavaScript load.

## 0.4.0

* New course page: learners see the skill map, the structured list and the skill drawer instead of the section list. Single section pages (`course/section.php`) still use the standard layout.
* Skill cards are 200 pixels wide and auto-layout spaces columns 260 pixels apart. Saved positions are kept; run **Auto-layout** in the editor if cards now overlap.
* Moodle App: new Skills tab in skill tree courses (`db/mobile.php`).
* The user preference `format_skilltree_view` (map or list) is now set from the course page through `core_user_update_user_preferences`.

## 0.3.0

* Web services `format_skilltree_get_graph`, `format_skilltree_save_graph` and `format_skilltree_auto_layout`.
* Backup and restore include skills and links. Backups made with 0.2.0 or earlier restore without them; the map is then rebuilt from the section restrictions when the course is opened.

## 0.2.0

* Prerequisite links can write access restrictions to sections. Restrictions written by the format are kept in the hidden section option `skilltreesync`; restrictions added by teachers are never changed.
