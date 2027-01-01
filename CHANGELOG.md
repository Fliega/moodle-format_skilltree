# Changelog

All notable changes to `format_skilltree` are listed here. Versions follow semantic versioning.

## 2.1.3 - 2027-01-01

* Every template and stylesheet names its copyright holder and licence, as Moodle asks for. Nothing changes in use.

## 2.1.2 - 2027-01-01

Fixed

* When two teachers arrange the same map, the second one is told that somebody else has saved it. Before, the map of the first was replaced without a word. Saving once more replaces it on purpose.
* Changes in the map editor stay on the page when the login has ended or the connection is lost. Before, the login page opened and they were gone. After a login in another tab, **Save map** works again.
* The text of the syllabus helper and the name of a new skill stay in their window when they cannot be sent.
* A double click on **Add skill**, **Auto-Build** or the syllabus helper opens one window.
* A map can be saved after a colleague has deleted one of its sections. Before, every attempt was refused until the page was loaded again.
* A minimum grade of 0 stays 0. Before, opening and saving the map made it 80.
* Renaming a skill in the map keeps the text after a "<", as in "p<0.05".
* The panel of the editor shows the links of the skill selected last when the server is slow.
* Groups that are only for messages no longer give teachers access to the imported points of their members.
* Learners stay on the page when the choice between map and list cannot be stored.
* Deleting a template that a colleague has just deleted is no error any more.
* A backup with impossible positions, points or restrictions can be restored, and no skill lies outside of the map.

## 2.1.1 - 2026-12-26

Fixed

* Activities in subsections can count for the skill that holds the subsection, for mastery, minimum grades and enforced links. Before, learners could always master the skill without them. The new course setting *Activities in subsections count* decides. It is on in new courses. The update switches it off in existing courses that have such activities, so nobody loses a skill, points or an open section; teachers can switch it on.
* Hidden activities do not count. Before, a skill with a hidden activity that tracks completion could not be mastered by anybody. Learners who mastered a skill keep it when activities of it are hidden, and such a skill does not hold up a tier or the skills behind it when all its activities are hidden. If nobody has mastered it yet, its hidden activities are treated as not published, and tier and next skills wait for them.
* A course that is switched to another format and back keeps its map. Before, tiers, XP, positions, recommended links, side-quests and mastery rules were lost. The access restrictions of enforced links are recognised again, also when activities were added, hidden or deleted in the meantime. Before, they could be there twice and stay after the link was removed.
* Hiding or showing a section updates the stored progress of the learners.
* Deleting a course also deletes its map, stored progress and mastered tiers. The update removes what earlier versions left behind.
* Badges linked to a tier that learners had already earned are issued. The background task stopped with an error.
* Resetting a course with its completion data also removes the mastered tiers, and the reports show the new state. Before, learners could not earn a tier again. Resetting completion data or grades also takes skills whose activities are hidden.
* Two people opening a course for the first time at the same moment no longer get a database error.
* Names and descriptions with a "less than" sign, as in "p<0.05", are not cut off in templates, new skills and proposals of the syllabus helper.
* Course pages in courses with many sections load faster, because sections that are only on the map are no longer prepared. This also removes a script error in the browser console for teachers.
* *Learner progress* on Moodle 4.5: labels such as *Stuck* and *Hidden from students* have their colour, and the page is not wider than the screen of a phone. The select boxes of the map editor have a border.
* The map can be read through the web service when section names have tags and the site keeps them.
* Changes made in the map editor while the map is being saved stay marked as unsaved. Before, they were lost without a warning when the server was slow.
* The link *Who is working on this skill* is readable in dark mode.
* Only people who may award badges (`moodle/badges:awardbadge`) can choose the badge of a tier, in the course settings, through web services and when a backup is restored into a course. Before, the right to change the course was enough. Badges that are already linked go on being issued.

## 2.1.0

New for teachers

* **Auto-Build** proposes a map from the order, names and access restrictions of the sections. The proposal is shown in the editor and saved only with **Save map**.
* A start panel helps with courses that used another format before, and suggestions next to the map point out what could keep learners from progressing.
* **Link skills** connects skills by selecting them one after the other. Skills that would create a loop are faded. New buttons **Add skill** and **Undo**.
* **Side-quests**: optional skills with bonus XP that never lock the main path and do not count for tiers.
* **Testing out**: learners master a skill by reaching a set grade in one activity of it.
* **Map look** for learners: cards, metro or night sky.
* Points of the Level Up XP block can be imported once, with a preview and a way back.
* Optional syllabus helper that proposes a map through the AI providers of Moodle. It is hidden on sites without a provider.

Changed

* Skills mastered by a minimum grade are now locked by grade: every graded activity has to reach the grade, on the map and in the access restrictions. Before, the map used the average and the restrictions used completion.
* Minimum grade restrictions of an existing course are read and drawn as links, as completion restrictions are.
* The milestone path puts side branches into rows of their own. The overview map is hidden while the whole map is visible.

Fixed

* The learner progress page stopped with an error in courses with a hidden section.
* The name field in the settings of a skill was empty when it opened.
* The first row of skills could lie under the buttons above the map.

## 2.0.2

* A course can be restored with the command line tools of Moodle while this format is installed. Restoring stopped with "Class format_skilltree not found" before, whatever the format of the course.
* The states of the skills are read with a few queries for the whole course instead of several for each activity.
* Names of skills with characters such as `&` are shown correctly on the map, in the drawer and in the progress overview, and as plain text in messages of the editor.
* Layout: more space above the map, search field in full height, "Next recommended" in line with the other fields on phones.

## 2.0.1

Security release. Updating is recommended for every site.

* Learner progress overview: in a course with separate groups, teachers who are in no group and cannot access all groups no longer see or download every learner.
* Skills with a grade mastery rule ignore hidden grades until they are released, for the learner, the overview and the reports. Tiers and their badges follow when the learner next opens the course.
* The form for saving a template says that the template, its skill names and the name of its author are visible to teachers of other courses.

## 2.0.0

First stable release.

* Skill map templates move between sites: **Export** downloads a template as a JSON file without user, course or section ids, and **Import a template file** in the library adds it on another site after checking every value. New event `template_imported`.
* Accessibility pass to WCAG 2.2 AA: darker mastered state and accent colours (green, amber and teal) so that white node titles reach 4.5:1, stronger muted text on tinted cards, 24 pixel targets for the link handles in the map editor, template actions that name their template for screen readers, and reduced motion for the link handles. The upgrade moves nodes that use the old accent colours to the new ones.
* Behat scenarios for the template library (save, apply, delete permissions and import) and the custom report source, with axe accessibility checks; page names `format_skilltree > Templates` and `format_skilltree > Progress` for Behat.
* Maturity set to stable.

## 1.4.0-beta

* Skill map templates: save the map of a course with its skill names, positions, tiers, icons, colours, XP, mastery rules, links and layout, then start new courses from it in the course form or apply it to an existing course. Activities are never copied.
* Template library page with a preview of each map, skill and link counts and skills per tier, linked from the map editor and the course navigation.
* New capabilities `format/skilltree:savetemplate` and `format/skilltree:managetemplates`, the events `template_created`, `template_applied` and `template_deleted`, the table `format_skilltree_templates` and privacy support for template authors.

## 1.3.0-beta

* Custom report source **Skill progress** with the entities *Skill* (name, position, tier, XP reward, mastery rule) and *Skill progress* (state, mastered, activities completed and tracked, progress percentage, XP earned, last change), joined with the course and user entities.
* Stored progress per learner and skill in the new table `format_skilltree_progress`, refreshed when completion or grades change and by the ad hoc task `\format_skilltree\task\refresh_progress` when the map, the activities or the enrolments change and after a restore. The upgrade queues the task for every course that uses the format.
* Privacy support for the stored progress.

## 1.2.0-beta

* Tier achievements: learners master a tier when every skill of it is mastered. The status strip shows a medal per tier and the learner progress overview and its download list the mastered tiers.
* A course badge can be linked to each tier in the course settings. It is issued when a learner masters the tier, and to earlier learners through the ad hoc task `\format_skilltree\task\issue_tier_badges`.
* New event `\format_skilltree\event\tier_mastered`, table `format_skilltree_awards` and privacy support for mastered tiers.
* Tier badge links that point to another course are cleared on restore.

## 1.1.0-beta

* Learner progress overview for teachers: totals, the skill where most stuck learners are working, a progress bar per skill with the learners working on it, and a learner table with status, skills mastered, XP, current skills and last progress. Filters by status and group, paging, and downloads in every enabled data format with spreadsheet formulas neutralised.
* New capability `format/skilltree:viewprogress`, a link in the course navigation and on the skill map, the event `\format_skilltree\event\progress_viewed` and the site setting for the number of days before a learner counts as stuck.
* Skill states for many learners are computed in bulk from completion and grade records.

## 1.0.0-beta

* Behat scenarios for the skill drawer, the map and list toggle with its saved preference, and saving skills and links in the map editor.
* CI ends with a single `ci-result` check; workflows use read-only default permissions, timeouts, concurrency and actions pinned to commit SHAs.
* Release packages are built with `git archive`, so repository-only files stay out of the installable zip.
* Security policy, contribution guide, code of conduct, support guide, upgrade notes, issue and pull request templates, code owners and Dependabot updates for GitHub Actions.

## 0.4.0

* Course page: a status strip (overall mastery, completed skills, XP, next recommended skill) and an interactive skill map with pan, zoom, fit to screen, search, a mini-map and a jump to the next skill. Skill cards show their state, progress, XP and missing prerequisites.
* Skill drawer with the summary, prerequisites, activities and their completion, and what mastering the skill unlocks. Links such as `#section-3` from the course index open the matching skill.
* Structured list view with the same details, for screen readers and small screens. The choice between map and list is kept per user.
* Keyboard support: skills follow the prerequisite order, arrow keys move along links, Escape closes the drawer.
* Map editor in edit mode: drag skills on a 20 pixel grid (or move them with the arrow keys), link skills with their ports or from the inspector, choose the unlock condition, enforcement, tier, XP, mastery rule, accent colour and icon, rename skills, auto-layout in any of the four layouts and save. Loops are refused while editing.
* Light and dark colour modes through the Bootstrap colour tokens; reduced motion is respected.
* Skills tab in the Moodle App with the skills in prerequisite order, their state and what they still need.
* Wider skill cards (200 pixels) and more room between layout columns (260 pixels).
* README screenshots of the student map and the teacher editor.

## 0.3.0

* Web services `format_skilltree_get_graph` (skills, links, the user's progress and, for editors, linter findings; also available to the Moodle app), `format_skilltree_save_graph` and `format_skilltree_auto_layout` (layout preview, nothing saved).
* Backup and restore of skills and links, including course duplication and import. Links and synced restrictions follow the restored sections and activities.

## 0.2.0

* Graph engine: cycle detection, topological order, a linter (unknown sections, self links, duplicates, loops, unlinked skills) and automatic layout for all four map layouts.
* Prerequisite links are copied into the section access restrictions. "And" links require every tracked activity of the prerequisite, of several "or" links one is enough, and recommended links never lock. The teacher's own restrictions are kept.
* Restrictions are refreshed when activities are added, changed or deleted, and when a section is deleted its skill and links go with it.
* Switching an existing course to the format builds the map from its completion restrictions.
* Learner states per skill: locked (with the missing prerequisites), available, in progress and mastered, with completion or minimum-grade mastery rules and XP.
* Event `\format_skilltree\event\graph_updated`, graph cache, and privacy support for the preferred view (map or list).

## 0.1.0

* New course format `format_skilltree`: course sections are skills, section 0 is the course hub.
* Course settings for map layout (prerequisite graph, specialisation tracks, constellation, milestone path), starting view (map or list), pinned course hub and enforcing prerequisites as access restrictions, with site-wide defaults.
* Database tables `format_skilltree_nodes` (position, tier, icon, colour, XP, mastery rule) and `format_skilltree_edges` (prerequisite links of type and, or or recommended).
* Capability `format/skilltree:managegraph` for arranging the map.
* Skill tree data is removed when its course is deleted.
