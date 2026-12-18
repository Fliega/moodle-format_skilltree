# Changelog

All notable changes to `format_skilltree` are listed here. Versions follow semantic versioning.

## 0.1.0

* New course format `format_skilltree`: course sections are skills, section 0 is the course hub.
* Course settings for map layout (prerequisite graph, specialisation tracks, constellation, milestone path), starting view (map or list), pinned course hub and enforcing prerequisites as access restrictions, with site-wide defaults.
* Database tables `format_skilltree_nodes` (position, tier, icon, colour, XP, mastery rule) and `format_skilltree_edges` (prerequisite links of type and, or or recommended).
* Capability `format/skilltree:managegraph` for arranging the map.
* Skill tree data is removed when its course is deleted.
