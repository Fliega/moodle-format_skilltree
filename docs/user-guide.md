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
- Skills with a star and a dashed outline are side-quests. They give bonus XP and are never needed for the main path.
- If the details of a skill say *Already know this topic?*, passing the activity named there masters the whole skill.

## Turning an existing course into a map

Switch the course to the format under *Course settings > Course format > Skill tree* and turn editing on. Sections,
activities, grades and completion stay as they are. A course that had the format
before gets its old map back. As long as most skills are not linked, a start panel offers these
ways to begin:

- **Build it for me** opens Auto-Build. It puts the sections into a path in their order, turns access restrictions between
  sections into links, and makes sections named *optional*, *bonus*, *extra* or *enrichment* side-quests. Hidden sections
  are left out, and so are sections without activities unless you include them.
- **From a syllabus** opens the syllabus helper, see below. It is only shown when it is available on the site.
- **Use a template** opens the template library.
- **Link skills by hand** starts the link mode.

Auto-Build asks how strict the path should be. *Recommend an order* locks nothing. *Lock each skill until the one before
is mastered* also adds the links to the access restrictions. If learners have already completed activities, the first
choice is preselected, because locking could take away a section they are working on.

The proposal is shown in the editor. Change it, take it back with **Undo**, or select **Save map**.

## Map editor for teachers

With editing turned on, the map can be arranged above the usual sections.

- Drag skills, or focus a skill and use the arrow keys.
- **Link skills** connects skills by selecting them one after the other, in the order learners should take them. Skills
  that would create a loop are faded. Press Escape to stop.
- A single link can also be drawn from the filled dot on the right of a skill, or added in the settings of a skill.
- **Add skill** adds a skill with a section of its own at the end of the course and places it below the map.
- Select a skill to set its name, XP, tier, mastery rule, unlock condition, enforcement, colour and icon.
- **Auto-layout** proposes positions for the chosen layout. **Undo** takes back the last changes.
- **Suggestions** list what could keep learners from progressing, for example a skill without completion tracking, with a
  button that shows the skill or fixes the problem.

Nothing changes for students until **Save map** is selected.

### Side-quests

Mark a skill as a side-quest in its settings. It keeps its own prerequisites, gives bonus XP and does not count for the
overall mastery or for tiers. Links from a side-quest to the main path only recommend an order.

### Testing out

Turn on **Allow testing out** in the settings of a skill, choose one of its activities, usually a quiz, and set the grade
that is needed. A learner who reaches it masters the skill: the other tracked activities of the skill are marked as
complete and the next skills open. A lower grade changes nothing. The skill itself has to be open to the learner first.

### Looks

*Course settings > Course format > Map look* changes how learners see the map. **Cards** shows XP and progress on each
skill. **Metro** draws lines in the colours of the tiers and suits specialisation tracks. **Night sky** uses a dark
background. Links, locks and progress are the same in each look, and the editor always shows cards.

### Syllabus helper

The helper is shown when an administrator has enabled an AI provider for generating text. Paste a syllabus and choose
whether to arrange the existing sections or to add new skills. The proposal appears as a list first. It can be wrong, so
check names, tiers and prerequisites before you use it.

The text and the section names go to the AI provider of the site. Leave out names and other personal data.

## Importing points from the Level Up XP block

A course that used the Level Up XP block (`block_xp`) can keep the points learners earned there. The suggestion *Import
points* appears in the editor when the block is installed and learners of the course have points. You need the capability
`block/xp:viewreport` as well.

1. Select **Import points**. The page shows how many learners and points will be imported.
2. Confirm. Learners see the points next to the XP of the skills, marked as earned before.
3. To take the import back, open the page again and select **Remove the imported points**.

The block and its points are only read. The import runs once and is not repeated when points change later. With separate
groups, only learners of your own groups are included.

## Tier achievements and badges

Every skill belongs to a tier: foundation, core, elective or capstone. A learner masters a tier when every visible skill
of that tier is mastered. The status strip above the map shows each tier as a medal, filled once it is mastered, and the
learner progress overview lists the tiers each learner has mastered.

When a learner masters a tier, the format records it once, logs the event `\format_skilltree\event\tier_mastered` and
issues the course badge linked to that tier. Badges are linked under *Course settings > Course format > Badge for the
... tier*. The list shows the badges of the course. Only active badges are issued, and a learner never receives the same
badge twice. Learners who mastered the tier before the badge was linked receive it from an ad hoc task shortly
afterwards. The badge fields appear when course badges are enabled on the site and you may award badges in the course.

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
