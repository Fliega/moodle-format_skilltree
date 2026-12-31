# Listing for the Moodle Marketplace

## Name

Skill tree Course Format: skill map with prerequisites

## Short summary

Course format that draws your sections as a skill map with prerequisites. Students see what is open, what is locked and why. With progress overview, side-quests, XP and badges. Build a map from an existing course. For Moodle 4.5 to 5.3.

## Description

"Why can't I open Data structures?"

"Because you still have one activity left in Functions."

If you teach a course with restricted sections, you have probably answered this by email. The answer is in the settings, where students cannot see it. Skill Tree is a course format that puts it on the course page: each section becomes a skill on a map, and lines show what comes before what. Teachers draw the lines, students follow them.

**A small programming course**

Take five sections: Variables, Loops, Functions, Data structures and a final project. A student has mastered the first two and done three of the four activities in Functions. On the map, Functions is in progress and Data structures is locked. Click on it, and it says what is missing. After the fourth activity it opens.

A sixth section, Debugging, is useful but not required. Make it a side-quest: it gives extra points and never holds anybody up.

There are three kinds of lines. With "and", all skills before must be mastered. With "or", one of them is enough. "Recommended" only gives advice. The locks are ordinary access restrictions of Moodle, and restrictions you have set yourself are kept.

**Do I have to draw all this by hand?**

No. Switch your course to the format, turn editing on and choose Build it for me. The plugin looks at the order, the names and the restrictions of your sections and proposes a map. It does not read what is in them, so go through the proposal, move things around and add the lines it could not know about. Students see nothing until you select Save map.

**For the student who knows it already**

Allow testing out for a skill and name one activity, usually a quiz, with a grade. Whoever reaches it has mastered the skill, and the next ones open. For all others, a skill is mastered when its tracked activities are complete, or when the grades are high enough. That is your choice for each skill.

**Who is stuck**

The page Learner progress shows how many people have mastered each skill and who has started but completed nothing for 14 days. It also names the skill where most of them are waiting. You can filter by group and download the list.

**Things that may surprise you**

- Moodle opens a section as soon as a grade is saved, even while the grade is hidden. The map waits until students can see it.
- After you restore a course, the badges have to be linked to the tiers again.
- Without completion tracking there is no progress to show.
- I have checked the content for the Moodle app on the server, but I have not used it in the app itself.

People who do not get along with maps can switch to a structured list with the same content. It also suits screen readers and phones.

**Installation and neighbours**

The plugin runs alone. Install it, choose Skill tree as the format of a course and enable completion tracking. Cron has to run for tier badges and reports. If your course has used Level Up XP (block_xp), its points can be imported once; the block is optional and is not changed.

If you would rather have several views of one course, Atlas (format_atlas) does that. Pathway Map (format_pathway) suits a course that runs in one line. Both are separate, and you need neither for Skill Tree.

**Student data**

For each student, the plugin stores the state of the skills, points, finished tiers and the preferred view. All of this is in your Moodle database and covered by the Privacy API. Map templates are visible to other teachers of the site, with the name of the author.

There is an optional helper that turns a syllabus into a map. It appears only if your site has an AI provider, and sends it the pasted text and the section names, but nothing about students.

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
