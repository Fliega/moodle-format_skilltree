# Contributing

Thank you for helping to improve the Skill tree course format.

## How to contribute

1. Fork the repository and create a branch named `feature/<topic>` or `fix/<topic>`.
2. Follow the [Moodle coding style](https://moodledev.io/general/development/policies/codingstyle) and keep JavaScript in `amd/src` with the matching `amd/build` files (`npx grunt amd`).
3. Run [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/) locally: `phplint`, `phpcs`, `phpdoc`, `mustache`, `grunt`, `phpunit` and `behat`.
4. Update `CHANGELOG.md`, and `UPGRADING.md` when an API or behaviour changes. Add new strings to `lang/en/format_skilltree.php`.
5. Open one pull request per change, with a descriptive title, and fill in the pull request template.

Only the repository owner merges pull requests, as squash merges, once CI passes.

## Licence

Contributions are accepted under the GNU General Public License v3 or later, the same licence as the project.
