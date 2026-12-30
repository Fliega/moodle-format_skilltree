# Skill Tree course format for Moodle

A course format that presents a course as a map of skills. Each section is a skill, and prerequisite links between
skills determine when a skill unlocks.

[![CI](https://github.com/Fliega/moodle-format_skilltree/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-format_skilltree/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-format_skilltree?include_prereleases&label=release)](https://github.com/Fliega/moodle-format_skilltree/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Which format fits](#which-course-format-fits) · [Compatibility](#compatibility) · [Installation](#installation) · [User
guide](docs/user-guide.md) · [Changelog](CHANGELOG.md) · [Upgrading](UPGRADING.md) · [Support](SUPPORT.md)

![Skill map of a student with the details of one skill open](docs/screenshots/student-skill-map.png)

## Overview

The standard course formats list sections in a fixed order and do not show how topics depend on each other. Skill Tree
turns the course page into a map: teachers arrange skills and link their prerequisites, and students see what they have
mastered, what is open to them and what to work on next.

Unlocking uses the activity completion and access restrictions of Moodle, so the gradebook, the course index, reports
and the Moodle App keep working as usual. An existing course can be switched to the format; its completion restrictions
are read and drawn as links.

## Features

### Students

- Skill map with overall mastery, completed skills, experience points (XP) and the next recommended skill
- Details for each skill: summary, prerequisites, activities with their completion, and the skills it unlocks
- Search, zoom, and a structured list with the same content as the map. The choice of view is remembered.
- Tiers (foundation, core, elective, capstone) that are recorded as achievements when every visible skill is mastered
- Side-quests: optional skills with bonus XP that never block the main path
- Testing out: learners who already know a topic master the skill by passing one activity
- A *Skills* tab in the Moodle App

### Teachers

- Auto-Build: turns the sections and restrictions of an existing course into a map proposal, shown before anything is
  saved
- Map editor with drag and drop, keyboard control, automatic layout and undo. **Link skills** connects skills by selecting
  them one after the other and fades the ones that would create a loop.
- Suggestions next to the map, for example skills without completion tracking, with a button that fixes them
- Required, alternative and recommended prerequisite links, and mastery by completion or by a minimum grade
- Three looks for learners: cards, metro and night sky
- One-time import of points from the Level Up XP block, only offered when the course has such points
- Optional syllabus helper that uses the AI providers of Moodle. It is hidden on sites without a provider.
- Course badges linked to tiers, issued when a learner masters the tier
- Learner progress overview with learners who are stuck, filters by status and group, and downloads
- Skill map templates that can be reused in other courses and moved between sites as files

### Reporting

- Report source *Skill progress* for custom reports, with one row for each learner and skill in every course that uses
  the format

## Screenshots

**Map editor with the settings of a skill**

![Map editor of a teacher with the skill inspector open](docs/screenshots/teacher-map-editor.png)

**Course with branches and side-quests**

![Skill map with two branches, side-quests with a dashed outline and a final project](docs/screenshots/map-branches.png)

**Testing out of a skill**

![Details of a skill with the offer to master it by reaching 80% in one quiz](docs/screenshots/test-out.png)

**Looks for learners: metro and night sky**

| Metro, specialisation tracks | Night sky, milestone path |
| --- | --- |
| ![Skill map drawn as metro lines, one colour for each tier](docs/screenshots/map-metro.png) | ![Skill map with glowing cards on a dark sky](docs/screenshots/map-night-sky.png) |

**Turning an existing course into a map**

![Start panel with four ways to begin: build it for me, from a syllabus, use a template, link by hand](docs/screenshots/start-panel.png)

![Auto-Build dialog with a recommended or a locked order](docs/screenshots/auto-build.png)

**Linking skills one after the other**

![Editor in link mode; skills that would create a loop are faded](docs/screenshots/link-mode.png)

**Learner progress overview**

![Learner progress overview with figures, a bar for each skill and the table of learners](docs/screenshots/learner-progress.png)

**Custom report**

![Custom report on the Skill progress source, grouped by course and skill](docs/screenshots/custom-report.png)

**Template library**

![Library of skill map templates with a preview of each map](docs/screenshots/template-library.png)

## Which course format fits

Three course formats by the same author cover different needs:

| You need | Format | What it offers | Moodle |
| --- | --- | --- | --- |
| Several views of one course, with insights for teachers | [Atlas](https://github.com/Fliega/moodle-format_atlas) | Cards, syllabus, timeline, focus view and skill map; mastery and review questions from quiz answers; rules between sections; master courses and learner records | 4.5 to 5.3 |
| A map of sections that teachers draw, with prerequisites | **Skill Tree** (this format) | Auto-Build from an existing course, side-quests, testing out, experience points, tiers with badges, map templates, a source for custom reports | 4.5 to 5.3 |
| One path of activities with points and rewards | [Pathway Map](https://github.com/Fliega/moodle-format_pathway) | Experience points, levels, streaks, a review queue, study plans, an optional leaderboard, team challenges and a teacher dashboard | 5.0 to 5.3 |

They are separate plugins, and none of them needs another. Several can be installed on one site; each course uses one format.
Sections, activities, grades and completion stay when a course changes its format. Points, maps and settings of a format are
not carried over to another one. If only the look of the section list should change, formats such as Tiles, Grid or Onetopic
are enough.

## Compatibility

| | |
| --- | --- |
| Component | `format_skilltree` |
| Install path | `course/format/skilltree` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 2.1.1 (stable) |
| Dependencies | None. Works with the Level Up XP block (`block_xp`) when it is installed. |

## Quality

Figures of version 2.1.1 on Moodle 5.3:

| What | How much |
| --- | --- |
| Unit tests | 146 tests with 1,684 checks, on PostgreSQL and MariaDB, and on Moodle 4.5 |
| Browser tests | 17 scenarios with 229 steps in Chrome, with accessibility checks of the editor and the three looks |
| Trial with realistic data | 300 learners in 6 groups and 24 skills; states, points and tiers compared with separate database queries, no difference |
| Large courses | Courses with 1, 50 and 150 sections, 0.2 seconds for the page of a learner |
| Other formats | Switched to topics, weeks, social and single activity and back without loss |
| Upgrade | From 2.1.0 with 300 learners: nobody lost a skill, points, a tier or an open section |

The import was tried with version 21.1 of the Level Up XP block. The Moodle App itself was not used; the content for it was
checked on the server. The figures do not replace a trial on your own site. The [test plan](docs/TEST_PLAN.md) describes
how to repeat the tests.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-format_skilltree/releases) and upload
   it under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to
   `course/format/skilltree` (`public/course/format/skilltree` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. In the course settings, set *Course format* to *Skill tree*, enable activity completion, and set completion
   conditions for the activities.

## Configuration

Site defaults are under *Site administration > Plugins > Course formats > Skill tree*. Teachers can change the first
six in the course settings.

| Setting | Default | Purpose |
| --- | --- | --- |
| Map layout | Prerequisite graph | Prerequisite graph, specialisation tracks, constellation or milestone path |
| Starting view for students | Skill map | Skill map or structured list. Students can switch at any time. |
| Map look | Cards | Cards, metro or night sky. Applies to learners; the editor always shows cards. |
| Pin the course hub | Yes | Shows section 0 as a banner above the map instead of as a skill |
| Enforce prerequisites as access restrictions | Yes | Copies prerequisite links into the access restrictions of the sections |
| Activities in subsections count | Yes | Tracked activities in a subsection belong to the skill that holds it. Course setting only. |
| Days before a learner counts as stuck | 14 | Used by the learner progress overview. Site setting only. |
| Syllabus helper | Yes | Appears only when an AI provider for generating text is enabled on the site. Site setting only. |

When course badges are enabled on the site, the course settings also contain *Badge for the ... tier* for each tier.
These fields need the permission to award badges in the course (`moodle/badges:awardbadge`). Teachers have it by default.

## Prerequisites and mastery

By default a skill is mastered when all its activities with completion tracking are complete. The course setting
*Activities in subsections count* decides whether those in its subsections belong to it. It is on in new courses, and off
in courses that had such activities before version 2.1.1.

Hidden activities do not count while others in the skill are visible, and hiding one does not take a mastered skill away. If
all activities of a skill are hidden, it depends on whether a learner has mastered it: if so, it no longer holds up a tier or
the skills behind it. If nobody has, the activities are treated as not published yet, and tier and next skills wait for them.

A minimum grade can be set instead, which every graded activity of the skill has to reach; grades that are hidden from the learner do not count until
they are released. If **Allow testing out** is on for a skill, passing the chosen activity masters the whole skill and
completes its other tracked activities.

| Link | Effect |
| --- | --- |
| And | Every skill linked this way has to be mastered |
| Or | One of the skills linked this way is enough |
| Recommended | Shown as a hint; never locks a skill |

If enforcement is on for a link, the format adds completion or grade conditions for the activities of the prerequisite
skill to the access restrictions of the section, so that Moodle applies them everywhere. Restrictions added by teachers
are kept. Links from a side-quest to the main path only recommend an order.

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `format/skilltree:managegraph` | Editing teacher, manager | Arrange the map and its links, apply templates, use Auto-Build and the syllabus helper, import earlier points |
| `format/skilltree:viewprogress` | Non-editing teacher, editing teacher, manager | View the learner progress overview |
| `format/skilltree:savetemplate` | Editing teacher, manager | Save and import templates, delete own templates |
| `format/skilltree:managetemplates` | Manager (site level) | Delete any template |

Importing points from the Level Up XP block also requires `block/xp:viewreport`, and adding skills requires
`moodle/course:update`.

## Web services

| Function | Access | Purpose |
| --- | --- | --- |
| `format_skilltree_get_graph` | Everyone who can open the course, also in the Moodle App | Skills, links and the progress of the current user. Editors also receive the results of the design checks. |
| `format_skilltree_save_graph` | `format/skilltree:managegraph` | Save positions and styles and replace the links. Loops are refused. |
| `format_skilltree_auto_layout` | `format/skilltree:managegraph` | Propose positions for a layout without saving them |
| `format_skilltree_autobuild_graph` | `format/skilltree:managegraph` | Propose a map from the sections and restrictions of the course without saving it |
| `format_skilltree_ai_generate_graph` | `format/skilltree:managegraph` | Propose a map from a syllabus through the AI providers of the site |
| `format_skilltree_create_skills` | `format/skilltree:managegraph`, `moodle/course:update` | Add skills, each with its own section, at the end of the course |

## Security and privacy

- The format stores the preferred view of each user, the tiers each learner has mastered with the time, and the progress
  of each learner for each skill (state, completed activities, XP and time of the last change). Imported points of the
  Level Up XP block are stored as one number for each learner. All are included in privacy exports. Mastered tiers, stored
  progress and imported points are deleted on request.
- Nothing leaves the site unless an administrator enables an AI provider and a teacher uses the syllabus helper. The
  pasted text and the names of the course sections then go to that provider through the AI subsystem of Moodle, which asks
  each teacher to accept its policy first. No learner data is passed on.
- Templates are visible to teachers of other courses, including the names of the skills and the name of the author. On a
  deletion request, the template stays in the library and loses its author.
- Template files contain no user, course or section ids. Every value is checked on import.
- With separate groups, teachers who cannot access all groups see only their own groups in the progress overview.

## Other formats and course reset

A course that is switched to another format keeps its map in the database and shows it again when it returns. Moodle itself
deletes the settings of the format, such as the layout, the look and the badges of the tiers; set them again. Only
*Activities in subsections count* comes back by itself. The
restrictions written by enforced links stay in the sections while another format is used.

A reset that deletes the completion data also deletes the mastered tiers. Imported points stay.

## Backup and restore

Skills and links are part of every course backup, with or without user data. On restore, duplication and import they are
linked to the restored sections, and enforced restrictions and test-out activities to the restored activities. Imported
points are included with user data. Mastered tiers and stored progress are not part of the backup, see [Known limitations](#known-limitations).

## Accessibility

The format is developed against WCAG 2.2 AA. Every skill on the map is a button that can be reached with the keyboard,
and the structured list offers the same content as a nested outline for screen readers and small screens. Titles, state
labels and muted text are designed for a contrast ratio of 4.5:1, link handles in the editor have a target size of 24
pixels, and animations stop when the system asks for reduced motion. In every look the state of a skill is written as text
and not only shown by its colour. Automated accessibility checks with axe cover the editor, the three looks, the template
library and the custom report.

## Known limitations

- Access restrictions of Moodle use the grade a teacher has entered as soon as it is saved, also while it is hidden. A
  section can therefore open before the map shows the skill as mastered.
- Auto-Build reads section names, order and restrictions, not the content of activities. Check the proposal before saving.
- The syllabus helper can be wrong. Its proposal is only shown until a teacher uses it.
- The learner progress overview evaluates prerequisites and the visibility of sections. Other access restrictions apply
  on the course page but are not considered in the overview.
- In a restored course, stored progress is rebuilt by a background task, mastered tiers are recorded again as learners
  progress, and badges have to be linked to the tiers again.
- Progress reports and badges for tiers mastered earlier depend on background tasks, so cron has to run regularly.
- Templates never contain activities or section content.

## Roadmap

- Skill progress block for the Dashboard
- Skill certificates for learners for each tier

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Tests: [test plan](docs/TEST_PLAN.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](http://fliega.com). Licensed under the [GNU General Public License v3 or
later](LICENSE). Provided without warranty; use at your own risk.
