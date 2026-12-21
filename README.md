# Multianswer JP Script (qtype_majpscript)

**Languages:** English · [Español](README.es.md)

**Repository:** [moodle-qtype_majpscript](https://github.com/juacas/moodle-qtype_majpscript) ·
**Issue tracker:** [MAJPScript issues](https://github.com/juacas/moodle-qtype_majpscript/issues)

MAJPScript uses **JPScript — JavaScript for Problem Scripting**, a JavaScript-like scripting language interpreted securely in PHP for generating parametric Moodle questions.

A Moodle question type that extends standard Multianswer (Cloze) questions with a shared JPScript context, per-attempt values, and plots. Numerical JPScript owns the complete JPScript runtime, context model, editors, plot renderers, assets, and execution services. MAJPScript depends on Numerical JPScript and owns only the Cloze question integration and its Tiny Cloze adaptations.

## Rationale

- Generate values from a selected JPScript context when an attempt starts.
- Substitute placeholders like `[varname]` inside the Cloze text with those values.
- Reuse parsing, subquestion composition, rendering, and grading from `qtype_multianswer` to minimize maintenance.
- Store the per-attempt variables in the attempt state so rendering and grading are consistent.

## Key features

- Per-attempt execution of the selected JPScript context.
- Placeholder substitution in question text fragments using `[var]` syntax.
- Variables are persisted in the attempt step; no recomputation during review/grade.
- Reuses all subquestion/behaviour logic from core `qtype_multianswer`.

## Requirements

- Moodle 4.5 or later, as required by Numerical JPScript.
- A PHP version supported by that Moodle release and Numerical JPScript (the shared snapshot uses PHP 8.1 readonly properties).
- Core `qtype_multianswer` enabled and Numerical JPScript version `2026102700` or later installed.

## Installation

1. Place this plugin at:
   ```
   question/type/majpscript
   ```
2. Visit Site administration → Notifications to install.
3. Purge caches: Site administration → Development → Purge caches.

## Authoring a question

The editing form includes the shared JPScript context selector. Create a context in the Numerical JPScript manager, edit its script and plots in the IDE, and select that context in the majpscript question. Several question definitions can select the same context UUID. The question keeps its own Cloze text and answer fields; the context supplies values and plots.

Placeholders:
- Use `[varname]` in your question text. Example:
  ```
  The rectangle has width [w] and height [h]. {1:NUMERICAL:=[area]:[tolerance]#Area?}
  ```
- Compute `[area]` in JPScript and expose it as an output variable. Core Cloze markers like `{1:...}` remain unchanged.

Plots use the same JPScript context, IDE, PHP substitution functions and JavaScript
renderers as `numericaljps`. Define them in the context's `plots` section and insert
`[plot-identifier]` in the question text, for example `[plot-url-plot-2]` for a plot
named `url-plot-2`. Plot records and output variables are saved together in the
attempt, including the state shared with embedded numerical questions. Older
previews without saved plot records must be restarted.

## Shared context and attempt snapshot architecture

Commit `e4792005e64fab5d8d73055a53c1604128c96b2c` in Numerical JPScript introduced `qtype_numericaljps\local\attempt_render_snapshot` and expanded `jps_context_service`. The snapshot holds the final output variables, saved plots, context version and local ID, and the MathPlot function definitions and scalar scopes needed to render a specific attempt. Its six saved Moodle step fields are defined by the snapshot, and the service exposes their names to consumers.

The majpscript integration uses the service at each point where the context crosses into a Cloze question:

| Stage | majpscript call | Effect |
| --- | --- | --- |
| Editing | `add_question_context_selector()` | Adds the shared context picker to the question form. |
| Saving/importing | `map_question()`, `unmap_question()`, `from_json()`, `get_or_store()` | Maintains the question-context link and imports a context through the canonical model. |
| New attempt | `run_for_attempt()`, `snapshot_from_context()`, `write_attempt_snapshot()` | Executes JPScript and saves a complete render snapshot with the parent question attempt. |
| Cloze rendering | `render_snapshot_text()`, `render_snapshot_question()` | Substitutes context values and plot markers in text fragments, question fields and non-numerical subquestions. |
| Restore/review | `snapshot_from_attempt()` | Restores saved values and plots, including compatibility recovery for missing function metadata in old attempts. |
| New question version | `merge_attempt_state()`, `merge_subquestion_attempt_state()` | Keeps one complete root snapshot and prefixes only state owned by an embedded answer. |
| Embedded answer | `attempt_state_fields()`, `is_attempt_state_field()` | Lets the subquestion adapter expose the parent's JPScript fields without duplicating them under subquestion prefixes. |

This is a dependency boundary around Numerical JPScript's context storage and render-state protocol. majpscript still depends on that plugin and its numerical subquestion type; it also retains its own Cloze parsing, grading, and `qtype_multianswer` behavior. The full before/after explanation, saved field contract, lifecycle diagram, legacy-attempt behavior, and remaining coupling are in the [Numerical JPScript architecture document](https://github.com/juacas/moodle-qtype_numericaljps/blob/main/docs/attempt-snapshot-architecture.md).

## Supported Cloze types

Standard Cloze subquestions use Moodle's `multianswer` parser and renderers:

| Types | Display |
| --- | --- |
| `MULTICHOICE`, `MULTICHOICE_S` (`MC`, `MCS`) | Dropdown, one answer |
| `MULTICHOICE_V`, `MULTICHOICE_VS` (`MCV`, `MCVS`) | Vertical radio buttons |
| `MULTICHOICE_H`, `MULTICHOICE_HS` (`MCH`, `MCHS`) | Horizontal radio buttons |
| `MULTIRESPONSE`, `MULTIRESPONSE_S` (`MR`, `MRS`) | Vertical checkboxes |
| `MULTIRESPONSE_H`, `MULTIRESPONSE_HS` (`MRH`, `MRHS`) | Horizontal checkboxes |
| `SHORTANSWER`, `SHORTANSWER_C` (`SA`/`MW`, `SAC`/`MWC`) | Text, optionally case sensitive |
| `NUMERICAL`, `NM` | JP Script numerical field with placeholder support |

The `S` suffix enables shuffling. Standard weights, fractions, feedback and
escaped delimiters follow `multianswer`. For example:

```text
{2:MULTICHOICE_S:=[correct]#Correct~[wrong]#Try again}
{1:MULTIRESPONSE_HS:=[first]~=[second]~[wrong]}
{3:NM:=[result]:[tolerance]}
```

Headers without a weight (`{SHORTANSWER:=answer}`), the legacy extra weight
(`{position:TYPE:weight:=answer}`), and the previous long aliases such as
`MULTIRESPONSE_SHUFFLED` remain supported. Validation and saving use the same
parser. On load, choice subquestions recover their layout and shuffle setting
from the saved Cloze source. This also corrects questions saved before `_S` was
parsed correctly, without requiring them to be re-saved.

Run the parser, rendering and grading regressions from the Moodle root:

```bash
vendor/bin/phpunit -c public/question/type/majpscript/phpunit.xml
```

## TinyMCE Cloze integration

When the installed `tiny_cloze` plugin is enabled, the majpscript editing form
maps its `tiny_cloze/plugin` dependency on `tiny_cloze/commands` to
`qtype_majpscript/tiny_cloze_commands`. The form registers the `qtype_majpscript/tiny_cloze_bootstrap` AMD module
with `js_call_amd()` before the editor initialises.
Moodle continues to load and configure the existing Tiny plugin, including its
permissions, toolbar, translations, icons and styles. No extra Tiny plugin is
installed. If Tiny Cloze is absent or disabled, no mapping is added.

The adapted commands allow `body#page-question-type-majpscript` and still limit
the button to the question-text editor. The adapted dialogue accepts numeric
answers and tolerances containing a single placeholder such as `[result]`,
`[tolerance_1]`, `[param.m]` or `[param.tolerances.0]`. Object attributes and array
indices are separated by dots. Each path segment uses ASCII letters, digits and
underscores, matching `qtype_numericaljps_answer_processor`. Ordinary numeric validation, grades,
feedback and escaping are retained. For example:

```text
{1:NUMERICAL:=[result]:[tolerance]#Expected [result]}
{1:NUMERICAL:=[param.m]:[param.tolerances.0]#Expected [param.m]}
```

In Tiny Cloze 1.15 the detector in `cloze.js` already accepts square brackets;
it is the numeric dialogue validation that rejects these values. The original
parser is reused, including its capture groups and handling of escaped Cloze
characters. Short-answer and multiple-choice placeholders need no parser patch.
The adapter does not evaluate expressions such as `[a]+[b]` as numeric values.

### Alternatives considered

- Editing `tiny_cloze` directly would be lost on plugin updates.
- Changing the body ID or registering buttons after TinyMCE initialisation would
  interfere with page identity or miss the editor's setup and init lifecycle.
- Redirecting the entire `tiny_cloze` path would duplicate all its modules and
  bypass Moodle's AMD build and cache URLs. The previous `js_init_code()` attempt
  also ran in the YUI queue, too late to reliably intercept AMD dependencies.
- A page-local dependency map preserves the original plugin lifecycle and limits
  the maintained copies to commands and the dialogue. The dialogue's numeric
  validator is private, so it cannot be extended through an exported API.

### Development

`amd/src/tiny_cloze_commands.js` and `amd/src/tiny_cloze_ui.js` are adapted from
Tiny Cloze **1.15 / 2026031700**. When upgrading that plugin, compare these files
with upstream and re-run the browser checks. All JPScript IDE, plot, context,
Monaco, MathJax, and visualization resources are loaded from the Numerical
JPScript dependency; MAJPScript does not vendor or build those shared assets.

From the Moodle root, build with its standard toolchain:

```bash
npx grunt amd --files=public/question/type/majpscript/amd/src/tiny_cloze_commands.js,public/question/type/majpscript/amd/src/tiny_cloze_ui.js
php admin/cli/purge_caches.php
```

Ship both AMD source and generated `amd/build` files. Purge Moodle caches after
deployment so an existing combined RequireJS bundle cannot hide the new modules.

Regression scenarios are in `tests/behat/tiny_cloze.feature` (requires the
optional `tiny_cloze` plugin in the Behat site). They cover insertion, reopening,
and rejection of malformed placeholders and invalid tolerances without saving a
question. Other question types continue using the original Tiny Cloze modules.

For the release-candidate manual validation flow, see
[`docs/MANUAL_TESTS.md`](docs/MANUAL_TESTS.md). The Moodle Marketplace readiness
review and remaining external gates are tracked in [`docs/MOODLEHQ_REVIEW.md`](docs/MOODLEHQ_REVIEW.md).
