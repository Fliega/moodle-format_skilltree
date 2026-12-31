# Listing for the Moodle Marketplace

## Name

Skill tree Course Format: skill map with prerequisites

## Short summary

Course format that draws your sections as a skill map with prerequisites. Students see what is open, what is locked and why. With progress overview, side-quests, XP and badges. Build a map from an existing course. For Moodle 4.5 to 5.3.

## Description

`Course format [course/format/skilltree]`

"Why can't I open this yet?" Skill Tree answers on the course page itself: each section is a skill on a map, and lines show what comes before what. The course format needs no other plugin.

**Highlights**

- **Skill map**: mastered, in progress and locked skills, with the next one recommended
- **What is missing**: a click on a locked skill shows the open activities
- **Three kinds of lines**: all skills before, one of them, or only a recommendation
- **Build it for me**: proposes a map from the sections you have; you check it before students see it
- **Testing out**: who passes the quiz you name can skip the skill
- **Side-quests**: extra skills with bonus points that never hold anybody up
- **Learner progress**: who is stuck, and at which skill most people wait
- **Works with**: points from Level Up XP (block_xp) can be imported once. Related formats are **format_atlas** with several views and **format_pathway** with one path; each works alone

*Limits: Progress needs completion tracking. The view for the Moodle app is not yet tried in the app itself.*

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Skill Tree. Variables and Loops are mastered, Functions is in progress with three of four activities. Data structures waits for Functions, and the final project is locked. Debugging is a side-quest that never blocks.
2. A course as a skill map: green skills are mastered, blue ones are open, grey ones are locked until the skill before is done.
3. The details of one skill: a quiz to show that one knows the topic already, the activities that belong to it, and what it unlocks.
4. The same idea drawn like a metro map, with coloured lines for the specialisations and one final project where they meet.
5. The editor for teachers: select one skill after the other to connect them. Skills that would create a loop are faded.
6. The Auto-Build dialog turns the sections of an existing course into a map, as a recommended order or with locks.

## Tags

course format, skill tree, prerequisites, learning path, gamification, badges, progress tracking, learning map

## Links

- Source code: https://github.com/Fliega/moodle-format_skilltree
- Documentation: https://github.com/Fliega/moodle-format_skilltree#readme
- Issue tracker: https://github.com/Fliega/moodle-format_skilltree/issues
