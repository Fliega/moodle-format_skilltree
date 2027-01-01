<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * English strings for the Skill tree course format.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['activitiesdone'] = '{$a->done}/{$a->total} activities done';
$string['activitieslinked'] = 'Linked activities: {$a}';
$string['addprerequisite'] = 'Add prerequisite';
$string['addskill'] = 'Add skill';
$string['addskill_intro'] = 'Adds a section at the end of the course and places it under the map. Hidden or shown, moved or deleted, it is a normal course section.';
$string['addskill_name'] = 'Name of the new skill';
$string['addskill_saves'] = 'Your unsaved changes to the map are saved first.';
$string['aigeneration_nosections'] = 'This course has no sections to arrange yet. Choose new skills instead.';
$string['aigenerationfailed'] = 'No usable map came back this time. Try again, shorten the text, or use Auto-Build, which needs no AI.';
$string['aipolicyneeded'] = 'Accept the AI policy of this site before you use this tool.';
$string['aisyllabuslength'] = 'Paste a text of up to {$a} characters.';
$string['aiunavailable'] = 'The syllabus helper is not available in this course.';
$string['appearance'] = 'Appearance';
$string['applytemplate'] = 'Apply template';
$string['autobuild'] = 'Auto-Build';
$string['autobuild_button'] = 'Propose a map';
$string['autobuild_guide'] = 'Recommend an order';
$string['autobuild_guide_desc'] = 'New links show the way and lock nothing.';
$string['autobuild_hasprogress'] = 'Learners have already completed activities here. If you lock skills now, some may lose access to a section they were working on, so a recommended order is preselected.';
$string['autobuild_includeempty'] = 'Include sections without activities';
$string['autobuild_intro'] = 'Turns the sections of this course into a map: the order becomes a path, access restrictions between sections become links, and sections marked as optional or bonus become side-quests. You see the result first; nothing is saved until you select Save map.';
$string['autobuild_lock'] = 'Lock each skill until the one before is mastered';
$string['autobuild_lock_desc'] = 'New links are also added to the access restrictions of the sections.';
$string['autobuild_optionalwords'] = 'optional,bonus,extra,enrichment';
$string['autobuild_order'] = 'How strict should the path be?';
$string['autobuild_replaces'] = 'The {$a} links now on the map are replaced. You can take this back with Undo.';
$string['cachedef_graph'] = 'Skill tree nodes and links of each course';
$string['chooseview'] = 'Choose how to show the skills';
$string['colour'] = 'Accent colour';
$string['colour_amber'] = 'Amber';
$string['colour_blue'] = 'Blue';
$string['colour_default'] = 'Colour of the skill state';
$string['colour_green'] = 'Green';
$string['colour_indigo'] = 'Indigo';
$string['colour_purple'] = 'Purple';
$string['colour_rose'] = 'Rose';
$string['colour_teal'] = 'Teal';
$string['completed'] = 'Completed';
$string['completedskills'] = 'Completed:';
$string['confirmapplytemplate'] = 'Apply the template "{$a->name}" to this course? Its {$a->count} skills are placed on the first sections of the course, and sections are added when there are not enough. Empty section names are filled in, the map layout and every link are replaced, and activities and section content stay as they are.';
$string['confirmdeletetemplate'] = 'Delete the template "{$a->name}"? Courses that started from it keep their maps.';
$string['continue'] = 'Continue';
$string['countof'] = '{$a->done}/{$a->total} skills';
$string['countsubsections'] = 'Activities in subsections count';
$string['countsubsections_help'] = 'Whether activities in a subsection belong to the skill that holds the subsection: for mastering the skill, for a minimum grade and for the access restrictions of the skills behind it.

If you switch this on in a running course, learners who have not completed these activities lose the skill and its XP until they do, and skills behind it can lock again. Tiers they have mastered stay.

If you switch it off, a skill is mastered without these activities.';
$string['criteria_completion'] = 'Complete all {$a} tracked activities.';
$string['criteria_grade'] = 'Reach {$a}% in the graded activities of this skill.';
$string['criteria_none'] = 'Nothing to complete yet: this skill has no tracked activities.';
$string['currentsection'] = 'Current skill';
$string['defaultview'] = 'Starting view for students';
$string['defaultview_help'] = 'What students see first when they open the course. Each student can switch between the map and the list at any time, and the course remembers their choice.

* **Skill map**: the interactive map of skills and their prerequisites.
* **Structured list**: the same skills as a nested outline, easiest to use with a screen reader or on a small screen.';
$string['deletetemplate'] = 'Delete';
$string['done'] = 'Done';
$string['downloadprogress'] = 'Download learner progress';
$string['edgelabel'] = '{$a->from} is required for {$a->to} ({$a->type})';
$string['edgeshort_and'] = 'AND';
$string['edgeshort_or'] = 'OR';
$string['edgeshort_recommended'] = 'Optional';
$string['edgetype_and'] = 'Required (all of them)';
$string['edgetype_or'] = 'Required (any one of them)';
$string['edgetype_recommended'] = 'Recommended only';
$string['editingskill'] = 'Editing:';
$string['editorhelp'] = 'How to edit the map';
$string['editorhelp_inspect'] = 'Select a skill to change its name, XP, tier, mastery rule, prerequisites, colour and icon.';
$string['editorhelp_link'] = 'To link two skills, pull a line from the dot on the right of the first skill to the skill that comes next. For a whole path, choose Link skills and select one skill after the other. You can also add prerequisites in the inspector.';
$string['editorhelp_move'] = 'Drag a skill to move it, or focus it and use the arrow keys (hold Shift for bigger steps). Positions snap to a 20 pixel grid.';
$string['editorhelp_save'] = 'Nothing changes for students until you select Save map. Activities are still added and edited in the sections below the map.';
$string['editortitle'] = 'Skill map editor';
$string['emptymap'] = 'There are no skills to show yet.';
$string['emptymap_editor'] = 'Add sections to the course and they appear here as skills.';
$string['error:changed'] = 'Somebody else has saved this map since you opened it. Load the page again to see their changes. To replace them with your map, select Save map once more.';
$string['error:cycle'] = 'These prerequisite links form a loop, so none of the skills in it could ever unlock (sections {$a}). Remove one of the links.';
$string['error:duplicate'] = 'The same prerequisite link was added twice (sections {$a}).';
$string['error:selfloop'] = 'A skill cannot be its own prerequisite (section {$a}).';
$string['error:unknown'] = 'A prerequisite link points to a section that is not in this course (sections {$a}).';
$string['error:unknownsection'] = 'Section {$a} is not in this course.';
$string['eventgraphupdated'] = 'Skill tree updated';
$string['eventprogressviewed'] = 'Learner progress viewed';
$string['eventtemplateapplied'] = 'Skill map template applied';
$string['eventtemplatecreated'] = 'Skill map template saved';
$string['eventtemplatedeleted'] = 'Skill map template deleted';
$string['eventtemplateimported'] = 'Skill map template imported';
$string['eventtiermastered'] = 'Tier mastered';
$string['exporttemplate'] = 'Export';
$string['fit'] = 'Fit to screen';
$string['gridsnap'] = 'Grid snap: on';
$string['guide_linkfirst'] = 'Link skills: select the skill that comes first. Press Escape to finish.';
$string['guide_linknext'] = 'Now select the skill that comes after {$a}. Keep selecting to build a path, or press Escape to stop here. Faded skills would create a loop.';
$string['guide_proposed'] = 'Proposed map with {$a->used} skills. Check it, change what you like, then select Save map. Undo brings the old map back.';
$string['guide_proposed_leftout'] = 'Proposed map with {$a->used} skills. {$a->leftout} sections without activities or hidden from learners wait below the map. Check it, then select Save map. Undo brings the old map back.';
$string['hidefromothers'] = 'Hide skill';
$string['hint_map'] = 'Drag to move around. Ctrl + scroll to zoom.';
$string['icon'] = 'Icon';
$string['icon_default'] = 'Icon of the tier';
$string['importtemplate'] = 'Import a template file';
$string['importtemplate_button'] = 'Import template';
$string['importtemplate_help'] = 'Upload a template exported from this or another Moodle site. It is added to the library under its own name; no course changes until you apply it.';
$string['importxp'] = 'Import earlier points';
$string['importxp_already'] = 'Points of {$a->learners} learners are imported ({$a->points} points in total).';
$string['importxp_button'] = 'Import points';
$string['importxp_confirm'] = '{$a->learners} learners of this course have {$a->points} points in the Level Up XP block. Import them? They are shown next to the XP of the skills as points earned before. The block and its points stay as they are. It is a single copy: points earned in the block later are not added.';
$string['importxp_done'] = 'Imported the points of {$a} learners.';
$string['importxp_none'] = 'There are no points of the Level Up XP block in this course that you can import.';
$string['importxp_undo'] = 'Remove the imported points';
$string['importxp_undone'] = 'The imported points were removed.';
$string['inspector'] = 'Skill and prerequisite inspector';
$string['jumpnext'] = 'Next skill';
$string['linkadded'] = 'Linked: {$a->from} now comes before {$a->to}.';
$string['linkadded_sidequest'] = 'Linked: {$a->from} is recommended before {$a->to}. Side-quests never lock the main path.';
$string['linkduplicate'] = '{$a->from} is already a prerequisite of {$a->to}.';
$string['linkedsection'] = 'Linked Moodle section';
$string['linkloop'] = 'Linking {$a->from} to {$a->to} would create a loop, so neither skill could ever unlock.';
$string['linkmode'] = 'Link skills';
$string['linkremoved'] = 'Removed the link from {$a->from} to {$a->to}.';
$string['linkrequired'] = 'Required';
$string['linkself'] = 'A skill cannot be its own prerequisite.';
$string['linktype'] = 'Kind of prerequisite';
$string['lint_blockxp'] = 'Learners have points in the Level Up XP block. You can import them, so that nobody starts from zero.';
$string['lint_cycle'] = 'These skills form a loop of prerequisites, so none of them could unlock: {$a}.';
$string['lint_duplicate'] = 'The same link was added twice: {$a}.';
$string['lint_empty'] = 'No activities yet: {$a}.';
$string['lint_importlinks'] = 'Access restrictions connect these skills to others, but the map shows no link: {$a}.';
$string['lint_nocompletion'] = 'Completion tracking is off in this course or on this site, so no skill can be mastered by completing activities.';
$string['lint_nograde'] = 'Set to be mastered by grade, but without a graded activity: {$a}. Until there is one, completing all tracked activities counts.';
$string['lint_orphan'] = 'Not linked to any other skill: {$a}.';
$string['lint_selfloop'] = 'A skill is its own prerequisite: {$a}.';
$string['lint_testoutinvalid'] = 'The test-out activity is hidden, was moved, or has neither a grade nor completion tracking: {$a}.';
$string['lint_unknown'] = 'A link points to a section that is not shown on the map: {$a}.';
$string['lint_unnamed'] = 'Still without a name of its own: {$a}.';
$string['lint_untracked'] = 'No activity with completion tracking, so learners cannot master it: {$a}.';
$string['lintaction_autobuild'] = 'Build links';
$string['lintaction_bulkcompletion'] = 'Set up completion';
$string['lintaction_completion'] = 'Open course settings';
$string['lintaction_importxp'] = 'Import points';
$string['mapskin'] = 'Map look';
$string['mapskin_academic'] = 'Cards';
$string['mapskin_constellation'] = 'Night sky';
$string['mapskin_help'] = 'How the map looks to learners. The links, locks and progress are the same in each look.

* **Cards**: every skill is a card with its state, progress and XP.
* **Metro**: skills are stations on coloured lines, one colour per tier.
* **Night sky**: glowing skills on a dark sky, whatever theme the site uses.

The editor always shows cards.';
$string['mapskin_metro'] = 'Metro';
$string['maptitle'] = 'Skill map';
$string['masteryrule'] = 'Mastered when';
$string['masteryrule_completion'] = 'All activities are complete';
$string['masteryrule_grade'] = 'Every graded activity reaches a minimum';
$string['masteryrule_min'] = 'Minimum grade (%)';
$string['mobile_notskilltree'] = 'This course does not use the skill tree format.';
$string['mobile_summary'] = '{$a->mastered} of {$a->total} skills mastered';
$string['mobiletab'] = 'Skills';
$string['moved'] = '{$a->name} moved to {$a->x}, {$a->y}.';
$string['namesandmore'] = '{$a->names} and {$a->more} more';
$string['newsection'] = 'New skill';
$string['nextrecommended'] = 'Next recommended:';
$string['noactivities'] = 'No activities in this skill yet.';
$string['nobadge'] = 'No badge';
$string['nodetier'] = 'Tier';
$string['noprerequisites'] = 'No prerequisites: this skill is open from the start.';
$string['notingroup'] = 'This course uses separate groups and you are not a member of any group, so there are no learners to show.';
$string['notskilltree'] = 'This course does not use the Skill tree format.';
$string['notyet'] = 'not mastered yet';
$string['nounlocks'] = 'This skill does not unlock any other skill.';
$string['open'] = 'Open';
$string['opensection'] = 'Open the section';
$string['optional'] = 'optional';
$string['overallmastery'] = 'Overall mastery:';
$string['page-course-view-skilltree'] = 'Any course main page in Skill tree format';
$string['page-course-view-skilltree-x'] = 'Any course page in Skill tree format';
$string['percentcomplete'] = '{$a}% complete';
$string['pinhub'] = 'Pin the course hub';
$string['pinhub_help'] = 'When on, the first section (announcements and general resources) is shown as a banner above the map instead of as a skill node.';
$string['plugin_description'] = 'Shows course sections as skills on an interactive map. Skills unlock when their prerequisites are mastered, using Moodle activity completion and access restrictions.';
$string['pluginname'] = 'Skill tree';
$string['points'] = 'Points:';
$string['portin'] = 'Make {$a} need the skill you are linking from';
$string['portout'] = 'Link from {$a} to the skill it unlocks';
$string['prerequisitelogic'] = 'Prerequisites and unlock logic';
$string['prerequisites'] = 'Prerequisites';
$string['privacy:metadata:awards'] = 'Tiers a learner has mastered, so that the tier is celebrated and its badge issued only once.';
$string['privacy:metadata:awards:courseid'] = 'The course.';
$string['privacy:metadata:awards:tier'] = 'The tier that was mastered.';
$string['privacy:metadata:awards:timeawarded'] = 'When the last skill of the tier was mastered.';
$string['privacy:metadata:awards:userid'] = 'The learner who mastered the tier.';
$string['privacy:metadata:core_ai'] = 'When a teacher uses the syllabus helper, the pasted text and the names of the course sections are passed to the AI subsystem of Moodle, which sends them to the provider chosen by the site. No learner data is passed on.';
$string['privacy:metadata:preference:view'] = 'Whether the user prefers the skill map or the structured list.';
$string['privacy:metadata:progress'] = 'The current state of each skill for a learner, stored for reports.';
$string['privacy:metadata:progress:courseid'] = 'The course.';
$string['privacy:metadata:progress:done'] = 'How many tracked activities of the skill the learner has completed.';
$string['privacy:metadata:progress:sectionid'] = 'The course section of the skill.';
$string['privacy:metadata:progress:state'] = 'Whether the skill is locked, available, in progress or mastered for the learner.';
$string['privacy:metadata:progress:timemodified'] = 'When the state or counts last changed.';
$string['privacy:metadata:progress:total'] = 'How many tracked activities the skill has.';
$string['privacy:metadata:progress:userid'] = 'The learner.';
$string['privacy:metadata:progress:xp'] = 'The XP the learner earned for the skill.';
$string['privacy:metadata:templates'] = 'Skill map templates saved from a course, shared with every teacher on the site.';
$string['privacy:metadata:templates:name'] = 'The name of the template.';
$string['privacy:metadata:templates:timecreated'] = 'When the template was saved.';
$string['privacy:metadata:templates:userid'] = 'The user who saved the template.';
$string['privacy:metadata:xpimport'] = 'Points a learner earned with the Level Up XP block before the course became a skill tree.';
$string['privacy:metadata:xpimport:courseid'] = 'The course.';
$string['privacy:metadata:xpimport:timecreated'] = 'When the points were imported.';
$string['privacy:metadata:xpimport:userid'] = 'The learner who earned the points.';
$string['privacy:metadata:xpimport:xp'] = 'The number of points.';
$string['privacy:path:awards'] = 'Tier achievements';
$string['privacy:path:progress'] = 'Skill progress';
$string['privacy:path:templates'] = 'Skill map templates';
$string['privacy:path:xpimport'] = 'Points earned before';
$string['privacy:preference:view'] = 'Preferred skill tree view: {$a}';
$string['progress_average'] = 'Average mastery';
$string['progress_bottleneck'] = 'Most stuck learners are working on';
$string['progress_completed'] = 'Completed every skill';
$string['progress_current'] = 'Working on';
$string['progress_lastprogress'] = 'Last progress';
$string['progress_learner'] = 'Learner';
$string['progress_learners'] = 'Learners';
$string['progress_mastered'] = 'Skills mastered';
$string['progress_morenames'] = 'and {$a} more';
$string['progress_nolearners'] = 'No learners match this filter.';
$string['progress_noskills'] = 'This course has no skills yet.';
$string['progress_perlearner'] = 'Progress per learner';
$string['progress_perskill'] = 'Progress per skill';
$string['progress_skillhelp'] = 'Each bar shows how many learners have mastered the skill, are working on it, can start it, or are still locked out by a prerequisite.';
$string['progress_status'] = 'Status';
$string['progress_stuck'] = 'Stuck';
$string['progress_stuckhelp'] = 'Stuck means a learner has started but completed nothing in the last {$a} days.';
$string['progress_stuckhere'] = '{$a} stuck';
$string['progress_whoworking'] = 'Who is working on this skill';
$string['progress_xp'] = 'XP';
$string['progressoverview'] = 'Learner progress';
$string['rb_done'] = 'Activities completed';
$string['rb_entity_skill'] = 'Skill';
$string['rb_entity_skillprogress'] = 'Skill progress';
$string['rb_percent'] = 'Progress';
$string['rb_position'] = 'Position in course';
$string['rb_rule_grade'] = 'Grade of at least {$a}%';
$string['rb_skillname'] = 'Skill name';
$string['rb_source_skillprogress'] = 'Skill progress';
$string['rb_state'] = 'State';
$string['rb_timemodified'] = 'Last change';
$string['rb_total'] = 'Activities tracked';
$string['rb_xpearned'] = 'XP earned';
$string['removelink'] = 'Remove the prerequisite {$a}';
$string['request_noconnection'] = 'The server could not be reached. Check your connection and try again. This page keeps your changes.';
$string['request_sessionended'] = 'Your login has ended. Log in again in another tab, then try again here. This page keeps your changes.';
$string['request_timeout'] = 'The server did not answer in time. Try again in a moment. This page keeps your changes.';
$string['requires'] = 'Requires:';
$string['requiresshort'] = 'Requires {$a}';
$string['restricted'] = 'Restricted';
$string['review'] = 'Review';
$string['saved'] = 'Skill map saved.';
$string['savemap'] = 'Save map';
$string['savetemplate'] = 'Save this map as a template';
$string['savetemplate_button'] = 'Save template';
$string['savetemplate_help'] = 'Saves the {$a} skills of this course with their names, positions, tiers, icons, colours, XP and mastery rules, the links between them and the map layout. Activities are not included.';
$string['savetemplate_shared'] = 'The template library is shared across the whole site. Teachers of other courses can see and use this template, including its name, its skill names and your name.';
$string['searchskills'] = 'Search skills';
$string['section0name'] = 'Course hub';
$string['section_highlight_feedback'] = '{$a->name} highlighted.';
$string['section_unhighlight_feedback'] = 'Highlighting removed from {$a->name}.';
$string['sectioninfo'] = 'Section {$a->num} ({$a->total} tracked activities)';
$string['sectionname'] = 'Skill';
$string['settings:defaults'] = 'Defaults for new courses';
$string['settings:defaults_desc'] = 'Teachers can change each of these in the course settings.';
$string['settings:defaultview_desc'] = 'What students see first when they open a skill tree course.';
$string['settings:mapskin_desc'] = 'The look new skill tree courses start with.';
$string['settings:pinhub_desc'] = 'Show the first section as a banner above the map instead of as a skill node.';
$string['settings:syncavailability_desc'] = 'Copy each prerequisite link into the section access restrictions, so Moodle enforces the lock everywhere.';
$string['settings:treemode_desc'] = 'The layout new skill tree courses start with.';
$string['showfromothers'] = 'Show skill';
$string['showonmap'] = 'Show on map';
$string['sidequest'] = 'Side-quest';
$string['sidequest_hint'] = 'Optional: gives bonus XP and never blocks the main path.';
$string['sidequest_released'] = '{$a} is a side-quest now, so its links to the main path only recommend an order.';
$string['sidequests'] = 'Side-quests:';
$string['skilldetails'] = 'Skill details';
$string['skillinfo'] = 'Skill';
$string['skillname'] = 'Skill {$a}';
$string['skillnamefield'] = 'Name';
$string['skilloutline'] = 'Skill outline';
$string['skills'] = 'Skills';
$string['skilltree:managegraph'] = 'Arrange the skill tree and its prerequisite links';
$string['skilltree:managetemplates'] = 'Delete any skill map template';
$string['skilltree:savetemplate'] = 'Save the skill map of a course as a template';
$string['skilltree:viewprogress'] = 'View learner progress on the skill map';
$string['start'] = 'Start';
$string['start_auto'] = 'Build it for me';
$string['start_auto_desc'] = 'Proposes a path from the sections and restrictions you already have. Good for a course that used another format.';
$string['start_hand'] = 'Link skills by hand';
$string['start_hand_desc'] = 'Select one skill after the other in the order learners should take them.';
$string['start_intro'] = 'Most skills are not linked yet, so learners see separate cards. Choose how to begin; nothing changes for learners until you save.';
$string['start_syllabus_desc'] = 'Paste a syllabus and get a proposal to check.';
$string['start_template'] = 'Use a template';
$string['start_template_desc'] = 'Start from a map saved in another course.';
$string['start_title'] = 'Turn this course into a skill tree';
$string['starttemplate'] = 'Start from a skill map template';
$string['starttemplate_help'] = 'Builds the skill map of the new course from a saved template: the course gets one section per skill, named and placed as in the template, with the same links, tiers, XP and mastery rules. Activities are not copied.';
$string['starttemplate_none'] = 'Empty map';
$string['state_available'] = 'Available';
$string['state_in_progress'] = 'In progress';
$string['state_locked'] = 'Locked';
$string['state_mastered'] = 'Mastered';
$string['status_all'] = 'All';
$string['status_completed'] = 'Completed';
$string['status_notstarted'] = 'Not started';
$string['status_ontrack'] = 'On track';
$string['status_stuck'] = 'Stuck';
$string['stuckdays'] = 'Days before a learner counts as stuck';
$string['stuckdays_desc'] = 'In the learner progress overview, a learner who has started but completed no activity for this many days is marked as stuck.';
$string['suggestions'] = 'Suggestions';
$string['syllabus'] = 'From a syllabus';
$string['syllabus_addsections'] = 'Add these skills';
$string['syllabus_button'] = 'Propose a map';
$string['syllabus_check'] = 'Check the proposal. It is shown in the editor, and nothing is saved until you select Save map.';
$string['syllabus_checknew'] = 'Check the proposal. A new section is added to the course for each skill.';
$string['syllabus_existing'] = 'Arrange the sections of this course';
$string['syllabus_hint'] = 'Up to {$a} characters. The text and the section names go to the AI provider of this site, so leave out personal data.';
$string['syllabus_intro'] = 'Paste a syllabus or course outline. The AI provider set up on this site proposes skills, tiers and prerequisites. It can be wrong, so you check the result before it is used.';
$string['syllabus_mode'] = 'What should it do?';
$string['syllabus_new'] = 'Add new skills to this course';
$string['syllabus_proposal'] = 'Proposed skills';
$string['syllabus_text'] = 'Syllabus';
$string['syllabus_use'] = 'Show on the map';
$string['syllabus_wait'] = 'Working on a proposal. This can take a minute.';
$string['syllabushelper'] = 'Syllabus helper';
$string['syllabushelper_desc'] = 'Teachers can paste a syllabus and get a proposed map. It uses the AI providers of Moodle and appears only when a provider for generating text is enabled.';
$string['syncavailability'] = 'Enforce prerequisites as access restrictions';
$string['syncavailability_help'] = 'When on, every prerequisite link you draw on the map is also added to the section access restrictions. Moodle then locks the skill everywhere: in the course index, the Moodle app and direct links to its activities.

When off, links only guide students on the map and nothing is locked. You can still change this for each link.';
$string['syncavailability_hint'] = 'Moodle then locks this skill everywhere until its prerequisites are mastered.';
$string['syncavailability_short'] = 'Enforce with access restrictions';
$string['templateapplied'] = 'Template applied: {$a} skills placed on the map.';
$string['templateby'] = '{$a->author}, {$a->date}';
$string['templatedeleted'] = 'Template "{$a}" deleted.';
$string['templatedescription'] = 'Description (optional)';
$string['templatefile'] = 'Template file';
$string['templatefile_help'] = 'A JSON file created with Export in the template library. It holds the skills, links, tiers, XP and mastery rules of a map, without any user or course data.';
$string['templateimported'] = 'Template "{$a}" imported.';
$string['templateimportinvalid'] = 'This file is not a skill map template. Export a template from the template library and upload that file.';
$string['templateimportversion'] = 'This template comes from a newer version of the Skill tree format. Update the plugin on this site, then import it again.';
$string['templatelibrary'] = 'Skill map templates';
$string['templatelibrary_intro'] = 'Templates keep the structure of a skill map so that other courses can start from it. They are shared with every teacher on the site.';
$string['templatename'] = 'Template name';
$string['templatenamerequired'] = 'Give the template a name.';
$string['templatenoskills'] = 'This course has no skills on its map yet, so there is nothing to save.';
$string['templatenotfound'] = 'The template no longer exists.';
$string['templatepreview'] = 'Map preview of {$a}';
$string['templatesaved'] = 'Template saved.';
$string['templatescount'] = 'Saved templates ({$a})';
$string['templatesnone'] = 'No templates yet. Save the map of a course to start the library.';
$string['templatesummary'] = '{$a->skills} skills, {$a->links} links';
$string['templatetiers'] = 'Skills per tier';
$string['testedout'] = 'Tested out';
$string['testout'] = 'Allow testing out';
$string['testout_activity'] = 'Test-out activity';
$string['testout_hint'] = 'Learners who already know the topic master the whole skill by passing one activity of it.';
$string['testout_min'] = 'Pass from (%)';
$string['testout_missing'] = 'Activity no longer usable';
$string['testout_none'] = 'Add an activity with a grade or completion tracking to this skill first.';
$string['testout_offer'] = 'Already know this topic? Reach {$a->min}% in {$a->activity} to master this skill right away.';
$string['testout_offer_pass'] = 'Already know this topic? Pass {$a->activity} to master this skill right away.';
$string['tidied'] = 'Skills rearranged. Select Save map to keep the new layout.';
$string['tidy'] = 'Auto-layout';
$string['tier_capstone'] = 'Capstone';
$string['tier_core'] = 'Core';
$string['tier_elective'] = 'Elective';
$string['tier_foundation'] = 'Foundation';
$string['tierachievements'] = 'Tiers mastered';
$string['tierbadge'] = 'Badge for the {$a} tier';
$string['tierbadge_help'] = 'The course badge that learners receive when they master every skill of this tier. Learners who already mastered the tier receive the badge shortly after you link it. Only active course badges are issued.';
$string['tierprogress'] = '{$a->tier}: {$a->done} of {$a->total} skills mastered';
$string['tomaster'] = 'To master:';
$string['toomanyskills'] = 'Between 1 and {$a} skills can be added at once.';
$string['treemode'] = 'Map layout';
$string['treemode_dag'] = 'Prerequisite graph';
$string['treemode_help'] = 'How skills are arranged on the map.

* **Prerequisite graph**: skills flow from top to bottom; a skill unlocks when its prerequisites are mastered.
* **Specialisation tracks**: a shared trunk, then parallel coloured tracks that meet at a capstone.
* **Constellation**: a central foundation skill with rings of skills around it, for open exploration.
* **Milestone path**: one winding path with checkpoints, for step-by-step courses.';
$string['treemode_pathway'] = 'Milestone path';
$string['treemode_radial'] = 'Constellation';
$string['treemode_tracks'] = 'Specialisation tracks';
$string['undo'] = 'Undo';
$string['undone'] = 'Last change taken back.';
$string['unlockcondition'] = 'Unlock condition';
$string['unlockcondition_and'] = 'All required prerequisites';
$string['unlockcondition_or'] = 'Any one required prerequisite';
$string['unlocksnext'] = 'Mastering this skill unlocks {$a}';
$string['unsaved'] = 'Unsaved changes';
$string['view_list'] = 'Structured list';
$string['view_map'] = 'Skill map';
$string['wiringstart'] = 'Linking from {$a}. Now select the skill that needs it, or press Escape to cancel.';
$string['xp'] = '{$a} XP';
$string['xpbefore'] = '(including {$a} earned before)';
$string['xpplus'] = '+{$a} XP';
$string['xppoints'] = 'XP reward';
$string['zoomcontrols'] = 'Zoom';
$string['zoomin'] = 'Zoom in';
$string['zoomout'] = 'Zoom out';
