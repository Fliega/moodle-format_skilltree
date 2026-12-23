# Skill Tree user guide

How students and teachers work with the Skill Tree course format. Installation and settings are described in the
[README](../README.md).

## Skill map for students

A status strip above the map shows overall mastery, completed skills, XP, the mastered tiers and the next recommended
skill.

- Drag the background to move the map. Zoom with the buttons, or with Ctrl and the mouse wheel.
- Search for a skill, or select **Fit to screen** or **Next skill**.
- Select a skill to open its details: summary, prerequisites, activities with their completion, and the skills it
  unlocks.
- **Structured list** shows the same skills as an outline. The choice is remembered.

## Map editor for teachers

With editing turned on, the map can be arranged above the usual sections.

- Drag skills, or focus a skill and use the arrow keys.
- To link a prerequisite, select the filled dot on its right and then the skill it unlocks.
- Select a skill to set its name, XP, tier, mastery rule, unlock condition, enforcement, colour and icon.
- **Auto-layout** proposes positions for the chosen layout.

Nothing changes for students until **Save map** is selected.

## Tier achievements and badges

Every skill belongs to a tier: foundation, core, elective or capstone. A learner masters a tier when every visible skill
of that tier is mastered. The status strip above the map shows each tier as a medal, filled once it is mastered, and the
learner progress overview lists the tiers each learner has mastered.

When a learner masters a tier, the format records it once, logs the event `\format_skilltree\event\tier_mastered` and
issues the course badge linked to that tier. Badges are linked under *Course settings > Course format > Badge for the
... tier*. The list shows the badges of the course. Only active badges are issued, and a learner never receives the same
badge twice. Learners who mastered the tier before the badge was linked receive it from an ad hoc task shortly
afterwards. The badge fields appear when course badges are enabled on the site.

## Learner progress overview

Teachers open **Learner progress** from the skill map or from the *More* menu of the course. The page shows:

- the number of learners, the average mastery, how many learners are stuck and how many have mastered every skill
- the skill on which most of the stuck learners are working
- one bar for each skill with the learners who have mastered it, are working on it, can start it or are still locked
  out, and the names of those working on it
- a table of learners with their status, mastered skills, XP, current skills and last progress, with filters by status
  and group and a download in any enabled data format

With separate groups, teachers who cannot access all groups see only their own groups.

A learner counts as stuck after starting but completing nothing for 14 days. Administrators can change the number of
days in the plugin settings. The overview evaluates prerequisites and the visibility of sections; other access
restrictions apply on the course page as usual.

## Skill map templates

A template keeps the structure of a skill map so that other courses can start from it: the skills in course order with
their names, positions, tiers, icons, colours, XP and mastery rules, the links between them and the layout of the map.
Activities and section content are never part of a template. Templates are shared with every teacher on the site,
including the names of the skills and the name of the author.

- **Save:** open **Skill map templates** from the map editor or the *More* menu of the course, enter a name and an
  optional description, and save.
- **Start a new course:** when creating a course in this format, choose a template under *Course format > Start from a
  skill map template*. The course gets one section for each skill, named and placed as in the template.
- **Apply to an existing course:** choose **Apply template** in the library. The skills are assigned to the first
  sections of the course, and sections are added if there are not enough. Existing section names are kept, empty ones
  are filled in, and the links and layout of the map are replaced.
- **Move between sites:** choose **Export** on a template card to download it as a JSON file, and **Import a template
  file** in the library of another site to add it there. The file contains the template name, the description and the
  map only, without user, course or section ids. Every value is checked on import as if it had been entered in the map
  editor.

Each template card shows a preview of the map, the number of skills and links, the layout and the skills in each tier.
Authors can delete their own templates; managers can delete any.

## Custom reports

The report source **Skill progress** lists one row for each learner and skill in every course that uses this format.
Reports are created under *Site administration > Reports > Report builder > Custom reports*.

A new report shows the course, the learner, the skill, its tier, the state (locked, available, in progress or mastered),
the progress percentage and the XP earned. Further columns are the position of the skill in the course, its XP reward
and mastery rule, the activities completed and tracked, whether it is mastered, the time of the last change, and any
course or user field. Every column can be grouped and aggregated, for example to count the learners who mastered each
skill, and filtered or used as a condition.

The rows come from stored progress. The rows of a learner change when their completion or grades change. A background
task refreshes the whole course when the skill map, the activities or the enrolments change and after a restore. Only
active learners who are counted in completion reports appear. After an upgrade from a version before 1.3.0, the
background task fills the rows for existing courses.
