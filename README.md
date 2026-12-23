# Skill tree course format for Moodle

[![Moodle Plugin CI](https://github.com/Fliega/moodle-format_skilltree/actions/workflows/ci.yml/badge.svg)](https://github.com/Fliega/moodle-format_skilltree/actions/workflows/ci.yml)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-orange)
![License GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)

`format_skilltree` turns the course page into a map of skills. Each course section is a skill node, and prerequisite links between nodes decide when a skill unlocks. Unlocking uses Moodle's own activity completion and access restrictions, so the gradebook, the course index, reports and the Moodle app keep working as usual.

Version 2.0.0 is the first stable release. It provides the course format, its settings, the prerequisite engine, the sync with Moodle access restrictions, the skill map for students, the map editor for teachers, the learner progress overview, tier achievements with badges, skill map templates that move between sites, a custom report source and a Skills tab in the Moodle App, with PHPUnit and Behat coverage on Moodle 4.5 to 5.3 and main.

## Screenshots

![Student view: skill map with the skill drawer open](docs/screenshots/student-skill-map.png)

![Teacher view: map editor with the skill inspector](docs/screenshots/teacher-map-editor.png)

![Teacher view: learner progress overview](docs/screenshots/learner-progress.png)

![Custom report built on the Skill progress source, grouped by course and skill](docs/screenshots/custom-report.png)

![Teacher view: skill map template library with map previews](docs/screenshots/template-library.png)

## Using the skill map

Students see a status strip with their overall mastery, completed skills, XP and the next recommended skill, followed by the map. Drag the background to move around, use the zoom buttons or Ctrl and the mouse wheel, search for a skill, or select **Fit to screen** and **Next skill**. Selecting a skill opens its details: summary, prerequisites, activities with their completion, and what it unlocks. **Structured list** shows the same skills as an outline; the choice is remembered.

Teachers turn on edit mode to arrange the map above the usual sections. Drag skills (or focus one and use the arrow keys), link a prerequisite by selecting the filled dot on its right and then the skill it unlocks, and select a skill to set its name, XP, tier, mastery rule, unlock condition, enforcement, colour and icon. **Auto-layout** proposes positions for the chosen layout. Nothing changes for students until **Save map**.

## Requirements

* Moodle 4.5 LTS or later (tested up to 5.3)
* PHP 8.1 or later

## Installation

1. Download the latest `format_skilltree-v<version>.zip` from the [releases page](https://github.com/Fliega/moodle-format_skilltree/releases).
2. In Moodle, go to *Site administration > Plugins > Install plugins* and upload the zip, or extract it to `course/format/skilltree` (`public/course/format/skilltree` on Moodle 5.1 and later).
3. Visit *Site administration > Notifications* to finish the installation.

## Tier achievements and badges

Every skill belongs to a tier: foundation, core, elective or capstone. A learner masters a tier when every visible skill of that tier is mastered. The status strip above the map shows each tier as a medal, filled once it is mastered, and the learner progress overview lists the tiers each learner has mastered.

When a learner masters a tier, the format records it once, logs the event `\format_skilltree\event\tier_mastered` and issues the course badge linked to that tier. Link badges under *Course settings > Course format > Badge for the ... tier*. The list shows the course's own badges; only active badges are issued, and a learner never receives the same badge twice. Learners who mastered the tier before you linked the badge receive it from an ad hoc task shortly afterwards. The badge fields appear when course badges are enabled on the site.

## Learner progress overview

Teachers open **Learner progress** from the skill map or from the course *More* menu. The page shows:

* the number of learners, the average mastery, how many learners are stuck and how many have mastered every skill;
* the skill where most stuck learners are working, so you know where to step in first;
* one bar per skill with the learners who have mastered it, are working on it, can start it or are still locked out, and the names of those working on it;
* a table of learners with their status, skills mastered, XP, current skills and last progress, filtered by status and by group, with a download in any enabled data format. With separate groups, teachers who cannot access all groups only see their own groups.

A learner is stuck after starting but completing nothing for 14 days. Administrators can change the number of days in the plugin settings. The overview reads completion and grades in bulk, so it stays quick in large courses. It evaluates prerequisites and section visibility; other access restrictions apply on the course page as usual.

## Skill map templates

A template keeps the structure of a skill map so that other courses can start from it: the skills in course order with their names, positions, tiers, icons, colours, XP and mastery rules, the links between them and the map layout. Activities and section content are never part of a template. Templates are shared with every teacher on the site, including the skill names and the name of the author.

* **Save:** open **Skill map templates** from the map editor or the course *More* menu, give the template a name and an optional description, and save.
* **Start a new course:** when you create a course in this format, choose a template under *Course format > Start from a skill map template*. The course gets one section per skill, named and placed as in the template.
* **Apply to an existing course:** choose **Apply template** in the library. The skills go onto the first sections of the course and sections are added when there are not enough. Section names you set yourself are kept, empty ones are filled in, and the links and layout of the map are replaced.

* **Move between sites:** choose **Export** on a template card to download it as a JSON file, and **Import a template file** in the library of another site to add it there. The file holds the template name, description and map only, with no user, course or section ids. Every value is checked on import as if it had been entered in the map editor.

Each template card shows a preview of the map, the number of skills and links, the layout and the skills per tier. Authors can delete their own templates; managers can delete any.

## Custom reports

The report source **Skill progress** lists one row per learner and skill in every course that uses this format. Create a report under *Site administration > Reports > Report builder > Custom reports*. A new report shows the course, the learner, the skill, its tier, the state (locked, available, in progress or mastered), the progress percentage and the XP earned. You can add the position of the skill in the course, its XP reward and mastery rule, the activities completed and tracked, whether it is mastered and the time of the last change, plus any course or user field. Every column can be grouped and aggregated, for example to count the learners who mastered each skill or the average progress per tier, and filtered or used as a condition. The screenshot above shows a report grouped by course and skill.

The rows come from stored progress that the format keeps up to date: a learner's rows change when their completion or grades change, and a background task refreshes the whole course when the skill map, the activities or the enrolments change and after a restore. Only active learners counted in completion reports appear. After the upgrade to 1.3.0 the background task fills the rows for existing courses.

## Configuration

Site defaults are under *Site administration > Plugins > Course formats > Skill tree*. Teachers can change each one in the course settings:

| Setting | What it does |
| :--- | :--- |
| Map layout | Prerequisite graph, specialisation tracks, constellation or milestone path. |
| Starting view for students | Skill map or structured list. Students can switch at any time. |
| Pin the course hub | Shows section 0 as a banner above the map instead of as a skill. |
| Enforce prerequisites as access restrictions | Copies prerequisite links into the section access restrictions. |

The site setting *Days before a learner counts as stuck* (default 14) applies to the learner progress overview. Each tier also has a *Badge for the ... tier* setting, described above.

## Capabilities

* `format/skilltree:managegraph`: arrange the skill tree and its prerequisite links (editing teachers and managers by default).
* `format/skilltree:viewprogress`: view the learner progress overview (teachers, editing teachers and managers by default).
* `format/skilltree:savetemplate`: save the skill map of a course as a template, import template files and delete your own templates (editing teachers and managers by default). Applying a template needs `format/skilltree:managegraph`.
* `format/skilltree:managetemplates`: delete any template (managers by default, site level).

## How prerequisites work

* **And** link: every activity with completion tracking in the prerequisite skill must be complete.
* **Or** links: completing one of the prerequisite skills is enough.
* **Recommended** link: shown as a hint, never locks.

When "Enforce prerequisites as access restrictions" is on for a link, the format adds the matching completion conditions to the section's access restrictions, so Moodle enforces them everywhere. Restrictions you add yourself are kept. Switching an existing course to this format reads its completion restrictions and draws them as links.

## Web services

| Function | Who | What it does |
| :--- | :--- | :--- |
| `format_skilltree_get_graph` | Anyone who can open the course (also in the Moodle app) | Skills, links and the user's progress on each skill. Editors also get the linter's findings. |
| `format_skilltree_save_graph` | `format/skilltree:managegraph` | Saves positions and styles and replaces the links. Loops are refused. |
| `format_skilltree_auto_layout` | `format/skilltree:managegraph` | Proposes positions for a layout mode without saving them. |

## Backup and restore

Skills and links are part of every course backup, with or without user data. On restore, duplication and import they are linked to the restored sections, and synced restrictions to the restored activities.

## Privacy

Skill, link and template records describe courses, not people. The format stores three kinds of personal data: each user's preferred view (map or list), the tiers each learner has mastered with the time they were mastered, and the stored progress of each learner per skill (state, activities completed, XP earned and the time of the last change). All are included in privacy exports, and mastered tiers and stored progress are deleted on privacy requests. Neither is part of course backups: in a restored course the stored progress is rebuilt by the background task, mastered tiers are recorded again as learners progress, and tier badges need to be linked again. Saved templates record who saved them; on privacy requests the template stays in the shared library and loses its author.

## Testing

PHPUnit covers the graph engine, the restriction sync, the web services, backup and restore, the course page output, the learner progress overview, tier achievements with badges, the stored progress and the custom report source, skill map templates, privacy and the Moodle App view. Behat scenarios cover the skill drawer, the map and list toggle, saving the map in the editor, the learner progress overview, the template library with saving, applying, deleting and importing, and the custom report source, with axe accessibility checks. Both run in CI for every pull request on Moodle 4.5 through 5.3 and main.

## Contributing and support

See [CONTRIBUTING.md](CONTRIBUTING.md), [SUPPORT.md](SUPPORT.md), [SECURITY.md](SECURITY.md) and the [Code of Conduct](CODE_OF_CONDUCT.md). Notes for upgrades between releases are in [UPGRADING.md](UPGRADING.md).

## Accessibility

The format targets WCAG 2.2 AA. Every skill on the map is a button reachable with the keyboard, the structured list offers the same content as a nested outline for screen readers and small screens, and node titles, state pills and muted text meet a 4.5:1 contrast ratio, including the accent colours offered in the editor. Link handles in the map editor have a 24 pixel target, focus is always visible, and animations stop when the system asks for reduced motion. The pages of the format are checked with axe in Behat.

## Roadmap

* Skill progress block for the dashboard
* Learner-facing skill certificates per tier

## License

Copyright 2026 [Fliega](https://github.com/Fliega).

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version. See [LICENSE](LICENSE).

Use at your own risk.
