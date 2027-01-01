<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Skill Tree. Variables and Loops are mastered, Functions is in progress with three of four activities. Data structures waits for Functions, and the final project is locked. Debugging is a side-quest that never blocks."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-format_skilltree/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/user-guide.md"><img src="docs/images/button-guide.svg" width="132" alt="User guide"></a>
</p>

**Why is *Data structures* still closed?** Because *Functions* has one activity left. In a list of sections nobody sees that.
Here it is the picture of the course.

Skill Tree is a course format for Moodle 4.5 to 5.3. Each section is a skill, and you draw the links between them:

| Link | Two skills lead to a third |
|---|---|
| **And** | both have to be mastered |
| **Or** | one of them is enough |
| **Recommended** | a hint, it locks nothing |

The locks are normal access restrictions of Moodle, so they also hold in the course index and in the Moodle App.

<table>
<tr>
<td width="50%" valign="top"><b>"My course exists already."</b><br>Switch the format. <i>Build it for me</i> reads the order and the restrictions of the sections and proposes a map. It does not read the content, so check it before you save.</td>
<td width="50%" valign="top"><b>"I know this topic."</b><br>Allow testing out: whoever reaches the grade you set in one activity has mastered the skill, and the next ones open.</td>
</tr>
<tr>
<td width="50%" valign="top"><b>"Who is stuck, and where?"</b><br>The progress overview shows learners without progress for 14 days, and one bar for each skill. The number of days can be changed.</td>
<td width="50%" valign="top"><b>"Maps are hard for me."</b><br>The same skills are there as a structured list, for screen readers, phones, and everybody who prefers it.</td>
</tr>
</table>

<details>
<summary><b>When is a skill mastered?</b> When all its tracked activities are complete, or graded high enough</summary>

<br>

You choose for each skill: completion, or a minimum grade in every graded activity. Side-quests give bonus points (XP) and
never hold anybody up. Skills belong to tiers from foundation to capstone, and a finished tier can award a course badge.

What hidden activities and subsections do is described in the
[reference](docs/reference.md#prerequisites-and-mastery).

</details>

<details>
<summary><b>Can it look different?</b> Cards, metro lines or a night sky</summary>

<br>

The look changes for learners only; the editor always shows cards. Maps can be saved as templates, used in other courses, and
moved to another site as a file. Templates never contain activities.

</details>

<details>
<summary><b>What to know before you rely on it</b></summary>

<br>

- Moodle opens a section as soon as a grade is saved, even while that grade is hidden. The map may show it as mastered later.
- After a restore, progress is calculated again, and badges have to be linked to the tiers again.
- Tier badges and progress reports need cron.
- The syllabus helper needs an AI provider in Moodle and can be wrong. The other parts work without AI.

[All limits](docs/reference.md#known-limitations)

</details>

<details>
<summary><b>Is a tree right for my course?</b></summary>

<br>

If the course is one line from start to finish, [Pathway Map](https://github.com/Fliega/moodle-format_pathway) fits better. If you
want several views and figures for teachers, look at [Atlas](https://github.com/Fliega/moodle-format_atlas).
[Comparison](docs/reference.md#which-course-format-fits)

</details>

**Install:** upload the [ZIP](https://github.com/Fliega/moodle-format_skilltree/releases) under *Site administration > Plugins >
Install plugins*, or copy it to `course/format/skilltree` (from Moodle 5.1 on `public/course/format/skilltree`). In the course
settings choose *Skill tree*, and switch on activity completion.

## Quality

<details>
<summary>153 unit tests, and an update with 300 learners in which nobody lost a skill. The Moodle App itself was not used.</summary>

<br>

| What | How much (version 2.1.2; rows marked * are from 2.1.1 on Moodle 5.3) |
|---|---|
| Unit tests | 153 tests with 1,693 checks on Moodle 5.3, and on 4.5, each with PostgreSQL and MariaDB; two of them need the block Level Up XP and were skipped |
| JavaScript tests | 37 tests in Node.js 22 for the map editor and the map of the learner |
| Browser tests | 19 scenarios with 259 steps in Chrome on Moodle 4.5 and 5.3, with accessibility checks of the editor and the three looks |
| Realistic trial * | 300 learners in 6 groups, 24 skills; states, points and tiers compared with separate database queries, no difference |
| Large courses * | 1, 50 and 150 sections, 0.2 seconds for the page of a learner |
| Other formats * | switched to topics, weeks, social and single activity and back without loss |
| Update * | from 2.1.0 with 300 learners: nobody lost a skill, points, a tier or an open section |

The import of points was tried with version 21.1 of Level Up XP. For the Moodle App, only the content was checked on the server.
The figures do not replace a trial on your own site; the [test plan](docs/TEST_PLAN.md) shows how to repeat them.

</details>

---

[Reference](docs/reference.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Upgrading](UPGRADING.md) | GPL v3 or later, by [Fliega](http://fliega.com), no warranty
