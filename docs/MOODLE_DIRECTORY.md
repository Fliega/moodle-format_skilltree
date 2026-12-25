# Listing for the Moodle plugins directory

## Name

Skill tree Course Format: skill map with prerequisites

## Short summary

Course format that shows sections as a skill map with prerequisites, progress, XP and badges. Teachers draw learning paths, students see what is open and what comes next. For Moodle 4.5 to 5.3.

## Description

In a long course page, topic 7 looks just like topic 2. Nothing tells a student that topic 7 builds on topics 2 and 5, or that three topics can be studied in any order. Teachers can set access restrictions, but the structure behind them stays hidden in the settings.

This course format draws the structure. Each section becomes a skill on a map, and lines show what has to be mastered first.

### How students use the map

They see which skills are mastered, in progress, available or locked, and which one is recommended next. A click opens the summary, the prerequisites and the activities of a skill. Those who prefer text switch to a structured list with the same content; it also suits screen readers and small screens. In the Moodle App, a Skills tab shows the progress.

Skills give experience points and belong to a tier: foundation, core, elective or capstone. A finished tier can award a course badge.

### How teachers build it

- Turn editing on, move the skills with the mouse or the arrow keys, and connect them.
- Choose whether all linked skills are needed, one of several is enough, or a link is only a recommendation.
- Decide whether completed activities or a minimum average grade count as mastery.
- Pick a layout: prerequisite graph, specialisation tracks, constellation or milestone path.

Students see changes only after Save map. A finished map can be saved as a template, used in other courses or moved to another site as a file. Templates contain the structure of the map but no activities.

### Using it in an existing course

The format uses ordinary sections, activity completion and access restrictions, so gradebook and reports work as before. When you switch a course to it, existing completion restrictions are shown as links. When a prerequisite is enforced, the format adds the matching restriction to the section and keeps the ones you have set yourself.

### Following the progress of a class

The Learner progress page lists how far each student is, which skill most people are stuck on, and who has started something but completed nothing for 14 days. The list can be filtered by group and downloaded. For analyses across courses, the plugin adds the source Skill progress to custom reports.

### Rights in the course

Editing teachers and managers arrange the map and save templates. Non-editing teachers can view the progress of students but not change the map. Only managers can delete templates of other people. With separate groups, teachers without access to all groups see only their own.

### Stored data

For each student, the format stores the state of each skill, points, finished tiers and the preferred view. Templates keep the name of their author and are visible to other teachers of the site. All data stays in your Moodle database, and no external service is used. The Privacy API covers export and deletion; after a deletion request, a template remains without its author.

### Setting up a course

1. Install the plugin. It has no dependencies.
2. In the course settings, set the course format to Skill tree and enable completion tracking.
3. Give the activities completion conditions. Without them, a skill cannot be mastered by completion.
4. Turn editing on, link the skills and select Save map.

Defaults for new courses are under Site administration > Plugins > Course formats > Skill tree.

### Limits

- The enforced restriction checks activity completion. If a skill is mastered by grade, the map and the restriction can differ.
- The progress page considers prerequisites and hidden sections, but no other access restrictions.
- Course backups include the map. Finished tiers are not included and are recorded again as students continue; badges must be linked again.
- Reports and badges for earlier achievements depend on cron.

## Tags

course format, skill tree, prerequisites, learning path, gamification, badges, progress tracking, learning map

## Links

- Source code: https://github.com/Fliega/moodle-format_skilltree
- Documentation: https://github.com/Fliega/moodle-format_skilltree#readme
- Issue tracker: https://github.com/Fliega/moodle-format_skilltree/issues
