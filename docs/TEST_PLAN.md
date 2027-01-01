# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Browser: ______  Site: ______

Copy this file, fill in the line above and tick the boxes in the copy. The numbers of the cases never change.

## Setup

- Moodle 4.5 to 5.3 with developer debugging, PHP 8.1 or later, PostgreSQL or MariaDB
- The plugin in `course/format/skilltree` (`public/course/format/skilltree` from Moodle 5.1 on)
- Completion tracking, restricted access, badges and course badges switched on for the site
- Cron, or the ad hoc tasks by hand: `php admin/cli/adhoc_task.php --execute`
- For TP-70 to TP-72: the block Level Up XP (`block_xp`)
- For TP-28: an AI provider of Moodle that can generate text
- For TP-75: the Moodle App and the Moodle app web service

Never use a site with real people. The script below creates accounts and grades.

## Test data

```bash
php public/course/format/skilltree/tests/real/seed.php --password='<a password for the test accounts>'
```

It takes about four minutes and refuses to run without developer debugging. `--learners=30` makes a small course for the
short round.

| What | Names and sizes |
| --- | --- |
| Course | `TREETEST`, "Statistics A & B: p < 0.05 in practice", 24 skills with a reading, an exercise and a graded report each |
| Names of skills | "Mean & median 6", "Is p < 0.05? 1", "Verteilungen für Anfänger 2", "统计 3", "Σ and √ 4", "A "quoted" name 5" and so on |
| Links | Each skill needs the one four places before it. Skill 6 needs skill 2 or skill 1. Skill 3 is recommended before skill 4. Odd skills are enforced as access restrictions |
| Special skills | 2 has a hidden page, 5 a subsection, 7 needs 60% in its report, 8 can be tested out with 90%, 9 is a side-quest, 24 is hidden |
| Learners | `st_s1` to `st_s300` in 6 groups. `st_s1` is called `<b>Ann</b> Tag`, `st_s2` has a quotation mark in the first name |
| Teachers | `st_teacher` (editing), `st_tutor` (non-editing, group Lab 1), `st_nogroup` (non-editing, no group) |
| Others | `st_outsider`, not enrolled |

To start again, delete the course and the users whose names start with `st_`.

## Automatic tests

| What | Command, from the Moodle root | Passed when |
| --- | --- | --- |
| Unit tests | `vendor/bin/phpunit --testsuite format_skilltree_testsuite` | no failure; the tests of the import are skipped without `block_xp` |
| One test | `vendor/bin/phpunit --filter test_map_survives_other_format` | no failure |
| JavaScript | `node --test 'tests/js/*.test.mjs'` in the folder of the plugin, Node 22.15 or later | no failure |
| Browser | `php admin/tool/behat/cli/run.php --tags=@format_skilltree` | all scenarios pass |
| Code style | `moodle-plugin-ci phpcs --max-warnings 0` | no output |
| JavaScript, styles | `moodle-plugin-ci grunt --max-lint-warnings 0` | `amd/build` unchanged |

## Short round

About 15 minutes.

- [ ] TP-01 `st_s4` opens the course: map, overall mastery, points and *Next recommended* are there.
- [ ] TP-02 A click on a skill opens the details with activities, prerequisites and what it unlocks. *Escape* closes them.
- [ ] TP-03 *Structured list* shows the same skills. After a reload the list is still selected.
- [ ] TP-04 Complete the last activity of an open skill: it is mastered, and the next one unlocks.
- [ ] TP-05 A locked skill names what is missing.
- [ ] TP-06 `st_teacher` turns editing on, drags a skill, selects **Save map** and reloads. The skill is at the new place.
- [ ] TP-07 The sections below the map have the menus of Moodle; an activity can be dragged into another section.
- [ ] TP-08 *Learner progress* shows 300 learners, a bar for each skill and the table.
- [ ] TP-09 The same page as `st_s4`: refused.
- [ ] TP-10 The course page at 390 pixels: nothing is wider than the page, and the map can be moved with a finger.
- [ ] TP-11 The course page, *Learner progress* and the editor in dark mode: every text is readable.
- [ ] TP-12 Run the ad hoc tasks: none fails.

## Learners

- [ ] TP-15 **Subsection.** In skill 5 complete the reading, the exercise and the report: in progress, 3 of 4. Complete
  "Practice in a subsection": mastered. (`test_subsection_and_hidden_activities`)
- [ ] TP-13 **Setting for subsections.** Set *Activities in subsections count* to no: learners with the three activities of
  skill 5 have it, after the ad hoc task also in *Learner progress*. Set it to yes: everything is as before. Switch the
  format to topics and back: the setting is still the same. (`progress_store_test`)
- [ ] TP-14 **Hiding afterwards.** Hide one, then all activities of skill 3. Whoever had mastered it keeps skill and points,
  and skill 7 opens for everybody. (`test_hiding_takes_nothing_away`)
- [ ] TP-32 **Not published yet.** Hide all activities of a new skill in the foundation tier before anybody has done one, with an
  enforced link to the next skill. Master the rest of the tier: no tier, no badge, and the next skill stays locked, also with a
  minimum grade and a visible page beside the hidden reports. Show one activity and complete it: tier and next skill
  follow. (`test_activities_not_published_yet`, `test_graded_activities_not_published_yet`)
- [ ] TP-33 **Hidden test.** Pass the test of skill 8, then hide it, then hide the whole section: the skill behind it stays open
  for this learner. (`test_hidden_testout`)
- [ ] TP-16 **Hidden activity.** Skill 2 is mastered with its three visible activities.
- [ ] TP-17 **Minimum grade.** Skill 7 with 59 in the report: not mastered, also when everything is completed. With 60: mastered.
- [ ] TP-18 **Hidden grade.** Hide the report of skill 7: the grade does not count until it is shown. Then open the course.
- [ ] TP-19 **Testing out.** 90 in the report of skill 8 masters it and completes its other activities. 89 does not. (`testout_test`)
- [ ] TP-20 **Alternatives.** Skill 6 opens when one of the skills 1 and 2 is mastered.
- [ ] TP-21 **Side-quest.** Skill 9 gives points, is not needed for a tier and does not count in *Completed*.
- [ ] TP-22 **Tier.** Master all visible skills of the foundation tier: the tier is shown, once, also when the course is open in
  several windows. (`awards_test`)
- [ ] TP-23 **Looks.** Metro and night sky show the same states, also as text. (Behat with accessibility checks)
- [ ] TP-24 **Keyboard only.** Move through the skills with *Tab*, open one with *Enter*, close it, search for "median".

## Map editor

- [ ] TP-25 **Auto-Build** on a course with topics and restrictions: the proposal appears, nothing is stored before **Save map**.
  Hidden sections are left out. (Behat, `autobuilder_test`)
- [ ] TP-26 **Link skills**, a link that would close a loop: the skill is faded and cannot be selected. **Undo** takes the last
  link back. (Behat)
- [ ] TP-27 **Enforced link.** Set it and look at the section settings: a restriction for each tracked activity of the
  prerequisite. Add an own restriction, change the link, remove it: the own restriction stays. (`availability_sync_test`)
- [ ] TP-28 **Syllabus helper.** Paste a syllabus of a page: a proposal appears. Without a provider the button is not there.
- [ ] TP-29 **Add skill** with the name "Is p<0.05?": the name is not cut off. (`test_plain_text`)
- [ ] TP-30 **Two teachers** open the editor. The first links skill 1 and 3 and saves. The second moves skill 5 and saves: a message
  says that somebody else has saved the map, and nothing is stored. The second selects **Save map** again: now this map replaces
  the other one. (Behat)
- [ ] TP-39 **Deleted section.** Keep the editor open, delete skill 10 in a second tab, move skill 11 and save: stored, skill 10 is
  gone. (`test_save_after_section_was_deleted`)
- [ ] TP-31 Move, hide, show, duplicate and delete activities and sections below the map with mouse and keyboard. The map
  follows after a reload.

## Templates

- [ ] TP-35 Save the map as "Testing p<0.05", apply it to a new course: skills, links, tiers and points are the same. (Behat)
- [ ] TP-36 Download the template and import it on another site. (Behat)
- [ ] TP-37 Import a text file, a file with a loop and a file of a newer version: refused with a message. (`templates_test`)
- [ ] TP-38 A teacher cannot delete the template of somebody else, a manager can. (Behat)

## Teachers

- [ ] TP-34 **Moodle 4.5.** *Learner progress* and the map editor at 390 and 1366 pixels: only the table scrolls sideways, the
  tiers are grey, *stuck* is red, and no text for screen readers can be seen next to the medals.
- [ ] TP-40 `st_tutor` sees the 50 learners of Lab 1, also with the number of another group in the address and in the download.
  `st_nogroup` sees nobody.
- [ ] TP-41 Filter by *Stuck*, *Not started*, *On track* and *Completed*: the numbers add up to 300.
- [ ] TP-42 Download as CSV, Excel, ODS and PDF. Names with Chinese, Arabic and Cyrillic letters are complete.
- [ ] TP-43 **Badge after the tier.** Link a course badge to a tier that learners have already mastered. Run the ad hoc tasks:
  they have the badge, once.
- [ ] TP-45 **Who may link a badge.** Take the right to award badges in the course from the teachers. The course settings show
  no badge fields, saving keeps the linked badge, and the next learner who masters the tier gets it. Restore a backup with
  another linked badge into the course, course settings included: the link stays. (`test_linking_needs_permission`,
  `test_restore_keeps_linked_badges`)
- [ ] TP-44 Custom report with the source *Skill progress*, filtered by state. (Behat)

## Course administration

- [ ] TP-50 **Other formats.** Switch to weeks, social and single activity and back. Positions, tiers, points, all links and the
  restrictions are the same as before, none is there twice, and they go when the links are removed. Repeat it, and add, hide
  and delete an activity while the course has the other format. (`test_map_survives_other_format`,
  `test_restriction_recognised_after_changes`)
- [ ] TP-51 A course that never had the format: its restrictions become links. (`test_import_on_format_switch`)
- [ ] TP-52 Backup with user data, restore, *Copy course* and *Import*: skills and links are complete and point to the new
  sections. A backup made with 2.1.0 of a course with subsections has *Activities in subsections count* set to no.
  (`backup_restore_test`)
- [ ] TP-56 Unpack a backup, set `posx` of a skill to 2000000000 and `xppoints` to -75, pack and restore it: the skill is inside of
  the map with 0 points. (`test_restore_of_impossible_values`)
- [ ] TP-53 **Reset** with *Delete all completion data*: tiers are gone, after the ad hoc task no skill is mastered, and learners
  can earn everything again. The same with a skill whose activities are hidden, and with *Delete all grades*.
  (`test_course_reset`, `test_reset_of_hidden_skill`)
- [ ] TP-54 Delete a skill in the middle of a path: its links and restrictions disappear with it.
- [ ] TP-55 Delete the course, once while it has another format: no rows are left in the tables `format_skilltree_*`,
  except templates. (`test_no_orphans`)

## Import of points

- [ ] TP-70 The import is offered only when learners have points in the block of this course.
- [ ] TP-71 Import: the points are added to the total of each learner, on the map and in *Learner progress*.
- [ ] TP-73 Put `st_tutor` and a learner of Lab 2 together into a group whose setting *Show group in dropdown
  menu for activities in group mode* is off, as it is done for messages only: `st_tutor` does not get the points of this learner.
  (`test_group_without_participation`)
- [ ] TP-72 Take the import back: everybody has the points from before.

## Refused access

- [ ] TP-75 In the app, the *Skills* tab is there in this course only and shows the same states as the browser.
- [ ] TP-80 `st_outsider` and a visitor who is not logged in cannot open the course, *Learner progress* or the templates.
- [ ] TP-81 `st_s4` calls `format_skilltree_save_graph`: refused.
- [ ] TP-82 `st_teacher` saves a map with a section of another course: refused, nothing is changed.
- [ ] TP-83 A teacher without `moodle/course:overridecompletion` cannot change what tests a skill out.

## When something fails

- [ ] TP-90 Move a skill, log out in a second tab, then select **Save map**: a message above the map says that the login has ended,
  and the skill stays where it is. Log in again in the second tab as the same person and save again: stored. (Behat, JavaScript)
- [ ] TP-93 Paste a syllabus, switch the network off and send it: the text stays in the window with a message. (JavaScript)
- [ ] TP-94 `st_s4` logs out in a second tab and changes from map to list: the list opens, no login page and no error. (JavaScript)
- [ ] TP-91 A connection that needs 6 seconds for each answer: two clicks on **Save map** send the map once.
- [ ] TP-92 The same connection: select **Save map** and move another skill before the answer is there. *Unsaved changes*
  stays, and the second **Save map** stores that skill too.

## Real test

A course in the size of a lecture, once for each release that changes the rules, the links or the stored progress.

1. Seed 300 learners. Work out done, total, mastered, locked and points of every learner and skill with own queries on
   `course_modules_completion` and `grade_grades`. Compare with *Learner progress*, `format_skilltree_progress` and the
   tiers. No difference is allowed.
2. Install the previous release, seed, upgrade, run the ad hoc tasks and compare again. Only fixed faults may differ, and
   nobody may lose a skill, points, a tier or an open section.
3. Open the course page with 6 requests of one learner at once, with a tier due and with an empty table of nodes.
4. Run each ad hoc task alone, not through a page.
5. Open courses with 1, 50 and 150 sections as a learner, as a teacher and with editing on.
6. Look at the map in all looks, the editor, *Learner progress* and the templates at 390, 768, 1366 and 1920 pixels, in
   light and dark mode.

Figures of version 2.1.1, December 2026, Moodle 5.3, PHP 8.3, PostgreSQL 18, Docker on an Apple M1 Max:

| What | Measured | Limit |
| --- | --- | --- |
| States that differ from the own queries | 0 of 7,200 | 0 |
| Learners with a wrong tier | 0 of 300 | 0 |
| Learners who lost something by the upgrade from 2.1.0 | 0 of 300 | 0 |
| Refreshing the progress of 300 learners | 0.1 seconds, 158 queries | 10 seconds |
| Course page with 150 sections, learner | 0.2 seconds, 1.1 MB | 1 second |
| The same with editing on | 1.6 seconds, 14 MB | 5 seconds |

## Tracing a bug

- A skill is not mastered: which activities track completion, is one in a subsection, is there a minimum grade, is the
  grade hidden? The details of the skill say what counts.
- Map and report differ: the report uses `format_skilltree_progress`, which is refreshed by the ad hoc task
  `\format_skilltree\task\refresh_progress`. Has cron run?
- A section is locked although the skill before is mastered: compare its access restrictions with the links on the map.
- A badge is missing: is it active, is it linked in the course settings, has the ad hoc task run?
- Something fails after a click: the browser console and the answer of `lib/ajax/service.php`.

A report needs the versions of Moodle and the plugin, the role, the steps, the text of the error with developer debugging
on, and whether it also happens with the theme Boost.
