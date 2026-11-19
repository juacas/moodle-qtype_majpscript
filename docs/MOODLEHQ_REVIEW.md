# MAJPScript: Moodle Marketplace conformance review

**Review date:** 19 November 2026  
**Component:** `qtype_majpscript` · release `0.1.0` · version `2026102700`  
**Assessment:** **Conditionally ready for a release candidate; Marketplace conformance is not yet demonstrated.**

## Executive assessment

MAJPScript has the expected Moodle plugin structure, an explicit dependency on Numerical JPScript, GPL licensing, English language strings, backup and restore code, and automated tests. The local Moodle Plugin CI checks that can run against this installation pass for PHP syntax, Moodle coding style, plugin validation, upgrade savepoints, AMD and CSS, and PHPUnit. Its TinyMCE Behat scenarios also pass when run with the site's browser profile. The release archive has been inspected for structure, source AMD files, generated AMD files, and exclusion of source maps.

This is **local evidence**, not a Moodle HQ approval or a complete cross-version result. A clean installation from the actual release ZIP, the proposed CI matrix on Moodle 4.5 and 5.3 with both MariaDB and PostgreSQL, the complete manual test guide, and the Marketplace listing review remain open. The local PHPDoc check is inconclusive because Moodle cannot load the temporary `local_moodlecheck` renderer; the CI command misleadingly exits with status zero after that error.

The [former plugin contribution checklist](https://moodledev.io/general/community/plugincontribution/checklist) is explicitly labelled **legacy** by Moodle. Current submission follows the [Moodle Marketplace process](https://docs.moodle.org/502/en/Plugins_FAQ#How_do_I_submit_my_own_plugin_to_Moodle_Marketplace.3F): submit a valid ZIP and listing material, complete automated checks, and respond to review findings. The linked [current submission guidelines](https://moodle.atlassian.net/wiki/external/ODRhYjAyNTY4NDVmNGJlNjljN2ViMzkwYzdmYmIwMGI) could not be independently inspected from this environment, so this report does not claim to certify every Marketplace rule.

## Evidence and status

| Area | Status | Evidence and boundary |
| --- | --- | --- |
| Identity and dependencies | **Pass, static** | `version.php` declares `qtype_majpscript`, Moodle 4.5 minimum, and dependencies on `qtype_multianswer` and `qtype_numericaljps`. `README.md` explains the dependency and installation path. |
| License and release contents | **Pass, structural** | `LICENSE` is present. A candidate archive uses the `majpscript/` root, contains AMD source and build files, and excludes `.map` files through `.gitattributes`. Installation of that ZIP through Moodle's installer is **not yet tested**. |
| PHP syntax and Moodle coding style | **Pass, local** | Moodle Plugin CI 4.5.11: `phplint` checked 18 files; `phpcs --max-warnings 0` checked 18 files with no violations. |
| Plugin and upgrade validation | **Pass, local** | Moodle Plugin CI `validate` found the required component files and Behat tags; `savepoints` confirmed upgrade version ordering. `mustache` found no relevant templates. |
| JavaScript, CSS and Gherkin | **Pass for this plugin** | Moodle Plugin CI Grunt `amd` and `stylelint` tasks pass. The plugin's Behat feature passes direct Gherkin lint. A full-site `gherkinlint` task fails on unrelated installed plugins, so the unfiltered Grunt command is **not a clean site-wide result**. |
| PHPUnit | **Pass, local** | Moodle Plugin CI: **104 tests, 443 assertions**, on Moodle 5.3, PHP 8.3.36 and MariaDB. Includes question versioning, answer rendering, backup/restore, XML export, and attempt rendering regressions. |
| Browser tests | **Pass, local** | Moodle Plugin CI Behat: **4 scenarios, 84 steps** for the TinyMCE Cloze integration with the site's `default` Chrome profile. This does not replace the broader manual guide. |
| PHPDoc checker | **Unverified** | `moodle-plugin-ci phpdoc --max-warnings 0` reports `Invalid component specified in renderer request: local_moodlecheck`. Its zero exit status is not a valid pass. Re-run in an isolated CI installation with the checker properly registered. |
| Privacy | **Review needed** | `question_majpscript` has no direct user ID field and the plugin declares a Privacy API `null_provider`; generated attempt data is handled through Moodle's question engine and Numerical JPScript. However, `tests/privacy/provider_test.php` is a Numerical JPScript provider test copied into this plugin and does not directly verify MAJPScript's privacy declaration. |
| Compatibility and deployment | **Open** | `.github/workflows/moodle-ci.yml` defines Moodle 4.5/MariaDB and Moodle 5.3/PostgreSQL jobs, but neither job has been observed passing. Its Numerical JPScript checkout uses the moving `dev` branch; pin an appropriate release or commit for reproducible results. |
| User-facing validation | **Open** | The scenarios in [MANUAL_TESTS.md](MANUAL_TESTS.md), including clean ZIP install, upgrade from an existing version, teacher/student permissions, accessibility, language switching, and quiz attempts, require a recorded manual run. |
| Marketplace listing | **Open** | Marketplace description, installation instructions, screenshots, supported-version declarations, and submission review are outside the repository and have not been verified. |

## Release decision and next actions

**Do not describe this build as Moodle HQ approved or fully conformant.** It is suitable for a release candidate once the working tree is committed and the CI workflow is run. To move to a submission-ready claim:

1. Run the GitHub CI matrix against a pinned Numerical JPScript revision and retain both job logs, including PHPDoc, PHPUnit, and Behat.
2. Install the generated release ZIP on a clean supported Moodle site, with Numerical JPScript installed first; repeat on both database engines or retain the CI installation logs as equivalent evidence.
3. Complete [MANUAL_TESTS.md](MANUAL_TESTS.md), recording pass/fail evidence for upgrade, question authoring, attempts, plots, permissions, accessibility, and localization.
4. Replace or move the copied Numerical JPScript privacy test and add a focused assertion for MAJPScript's own Privacy API declaration.
5. Review the final Marketplace listing and current submission guidelines with an authenticated provider account, then submit the ZIP for Moodle's automated and human review.

## Source of criteria

- [Moodle Plugins FAQ: Marketplace submission and archive checks](https://docs.moodle.org/502/en/Plugins_FAQ#How_do_I_submit_my_own_plugin_to_Moodle_Marketplace.3F).
- [Moodle Plugin CI command guidance](https://github.com/moodlehq/moodle-plugin-ci/blob/main/docs/Help.md).
- [Legacy plugin contribution checklist](https://moodledev.io/general/community/plugincontribution/checklist), used only as a technical cross-check because Moodle marks it obsolete for new submissions.
