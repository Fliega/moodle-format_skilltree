# Changelog

All notable changes to `format_skilltree` are listed here. Versions follow semantic versioning.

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
