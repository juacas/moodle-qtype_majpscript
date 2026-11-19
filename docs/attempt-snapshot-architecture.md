# JPScript context and attempt rendering contract

This document describes the structural change in commit `e4792005e64fab5d8d73055a53c1604128c96b2c` and how `qtype_majpscript` consumes it. The change centralizes the **attempt render state** in Numerical JPScript. It does not make majpscript independent of the Numerical JPScript plugin: majpscript still uses its context model, execution service, numerical subquestion type, and plot runtime.

## Problem and scope

Before this change, `qtype_numericaljps_question::context_attempt_state()` built the array of `_jps_*` attempt fields itself. Both question types had to know which saved fields were needed for variables, plots, and compiled MathPlot functions. The majpscript subquestion adapter and version update path repeated parts of that protocol. Adding plot metadata could therefore leave a consumer with only some of the fields, producing a question whose JPScript outputs were present but whose function plot could not render.

Commit `e479200` introduced `qtype_numericaljps\local\attempt_render_snapshot` and moved construction, serialization, restoration, propagation, and rendering of the complete state behind `qtype_numericaljps\local\jps_context_service`. It also changed the Numerical JPScript question's start, restore, and version-update paths to use that service. The corresponding majpscript integration calls the same service from its parent question, fragments, and subquestion adapter.

The database change in the commit (`qtype_numericaljps_run.errormessage`, version `2026102603`) belongs to execution error logging. It is not a new storage table for snapshots: snapshots continue to live in Moodle's question attempt step data.

## Ownership and dependency boundary

| Component | Responsibility |
| --- | --- |
| `jpscontext` | Context document: script, inputs, attachments, saved plot definitions, outputs, UUID and version. It calculates per-plot function definitions and scalar scopes through `get_plot_render_data()`. |
| `jps_context_service` | Public PHP integration surface for context loading, mapping, execution, snapshot lifecycle, substitution, and runtime resources. It delegates internally to the context manager and Numerical JPScript question helpers. |
| `attempt_render_snapshot` | Immutable value object for one attempt's output variables, plot records, context version/id, compiled function definitions, and function scalar scopes. It defines the saved field names and `to_state()` serialization. |
| `qtype_majpscript` | Keeps the Cloze/multianswer structure, starts its subquestions, grades them, and asks the service to compute and render shared context data. |
| `question_attempt_step_with_vars_subquestion_adapter` | Makes the root attempt's JPScript state visible to embedded subquestions. It obtains the field list from the service rather than maintaining a second list. |

The service is a boundary around Numerical JPScript internals, not a standalone plugin API with no dependency. majpscript declares `qtype_numericaljps` as a plugin dependency and still includes Numerical JPScript question/type classes for wrapped numerical answers and validation.

## Snapshot contents

`attempt_render_snapshot::from_context()` takes the final output variables and persistent plots from the executed context, plus function metadata from `get_plot_render_data()`. `to_state()` writes these six fields to Moodle's question attempt step:

| Field | Stored form | Use |
| --- | --- | --- |
| `_jps_vars` | JSON | Final output variables used by text, answers, and plots. |
| `_jps_plots` | JSON | Plot records selected for this attempt. |
| `_jps_version` | Integer | Version of the executed context. |
| `_jpscontextid` | Integer | Local context record used by the attempt. |
| `_jps_plot_function_definitions` | JSON | MathPlot function definitions compiled from supported JPScript functions, keyed by plot. |
| `_jps_plot_function_vars` | JSON | Scalar values needed to evaluate those plot functions, keyed by plot. |

These are internal persisted field names. A consumer should use `attempt_state_fields()`, `is_attempt_state_field()`, `snapshot_from_context()`, `write_attempt_snapshot()`, and `snapshot_from_attempt()` rather than maintaining its own list or decoding the fields. The stored `contextid` is a local database identifier; the context UUID is the reusable authoring identity, not an attempt field.

The snapshot is immutable in PHP, but `to_state()` serializes arrays as JSON and integers as integers. It is a render snapshot for one attempt, not the whole context document: it does not contain the source script or attachments.

## New attempt lifecycle

```mermaid
sequenceDiagram
    participant Moodle as Moodle question engine
    participant Type as numericaljps / majpscript question
    participant Service as jps_context_service
    participant Context as JPScript context
    participant Step as Question attempt step
    Moodle->>Type: start_attempt(step, variant)
    Type->>Service: run_for_attempt(question, step, variant)
    Service->>Context: load, add attempt variables, execute
    Context-->>Type: executed jpscontext
    Type->>Service: snapshot_from_context(context)
    Service-->>Type: attempt_render_snapshot
    Type->>Service: write_attempt_snapshot(step, snapshot)
    Service->>Step: save six _jps_* fields
    Type->>Service: render_snapshot_question / render_snapshot_text
    Service-->>Type: substituted text and plot markup
    Type->>Moodle: start embedded questions (majpscript)
```

`run_for_attempt()` currently delegates to the existing Numerical JPScript execution helper. It loads the mapped context, adds Moodle attempt variables, executes JPScript, and returns `null` if no context is available or the version threshold prevents execution. A script runtime error raises a Moodle exception, so partially executed output is not saved as a valid new attempt. majpscript creates an empty snapshot when there is no executed context; Numerical JPScript restores any saved snapshot in that case.

For majpscript, the parent question renders its text fragments and question fields from the snapshot, then starts the Cloze subquestions. Non-numericaljps subquestion text is rendered through the same service. Wrapped numericaljps subquestions see the root attempt's JPScript state through the subquestion adapter. The browser receives plot markup/data and performs the actual plot rendering; the PHP service does not draw the charts.

## Restoring, reviewing, and regrading

On `apply_attempt_state()`, each question type obtains `snapshot_from_attempt($step, $contextid)`. The service decodes saved output variables, retrieves the saved plot records and function metadata, and returns one snapshot. `render_snapshot_question()` and `render_snapshot_text()` apply the values to the question, answers, feedback, hints, and majpscript fragments. Reviewing an attempt therefore uses the values saved for that attempt; it does not normally execute the script again.

For older steps that lack function metadata, `snapshot_from_attempt()` calls the Numerical JPScript plot recovery helper. It keeps the saved plot records and output values and attempts to compile missing MathPlot functions from the linked context's current script. This is compatibility recovery, not a replay of the old JPScript run. If the context source has changed since the attempt was made, reconstructed definitions can differ from the original; newly created attempts store the function metadata directly.

On `update_attempt_state_data_for_new_version()`, the question types may run the context for a newer version and merge the resulting attempt state. `merge_attempt_state()` fills missing root snapshot values. MAJPScript calls `merge_subquestion_attempt_state()` to retain shared JPScript fields at the root and apply Moodle's prefix only to state owned by an embedded answer. This avoids duplicating the snapshot and keeps every persisted name within Moodle's 32-character limit. These version-update paths are distinct from ordinary attempt review.

## Integration example

```php
use qtype_numericaljps\local\jps_context_service;

$context = jps_context_service::run_for_attempt($question, $step, $variant);
$snapshot = $context !== null
    ? jps_context_service::snapshot_from_context($context)
    : jps_context_service::empty_attempt_snapshot([], 0, (int)$question->jpscontextid);
jps_context_service::write_attempt_snapshot($step, $snapshot);
jps_context_service::render_snapshot_question($question, $snapshot);

// When Moodle restores the attempt later:
$snapshot = jps_context_service::snapshot_from_attempt($step, (int)$question->jpscontextid);
jps_context_service::render_snapshot_question($question, $snapshot);
```

For context selection and lifecycle outside an attempt, use `add_question_context_selector()`, `load()`, `from_json()`, `get_or_store()`, `map_question()`, and `unmap_question()` rather than querying Numerical JPScript's context tables. The [shared context API](context-api.md) lists that wider surface.

## Remaining coupling and extension points

- majpscript still extends Moodle's `qtype_multianswer` and uses Numerical JPScript for embedded numerical questions. Its parser/form still call `qtype_numericaljps::is_valid_number()` and its question type handles wrapped `question_numericaljps` records. The refactor isolates the **context and render-state protocol**, not the entire question type.
- `jps_context_service` still delegates execution and placeholder rendering to `qtype_numericaljps_question` internally. That delegation is intentional while the external call surface remains stable.
- `attempt_initializer` updates the root snapshot after Moodle assigns the persisted usage and step identifiers. Embedded MAJPScript answers read that shared root state through their adapter; they do not store prefixed snapshot copies.
- The local context ID, version, plot records, and function metadata are attempt data. Do not substitute the latest live context outputs into an existing attempt during normal review.
- majpscript requires the Numerical JPScript release containing this API (`2026102603` or newer), and the Moodle runtime must satisfy Numerical JPScript's own version requirements.

The commit's verification boundary is the shared service plus both question types: start a fresh attempt, render majpscript fragments and embedded numerical answers, restore the attempt, render MathPlot functions, and exercise version update and an older attempt missing function metadata. The implementation files are [`attempt_render_snapshot.php`](../classes/local/attempt_render_snapshot.php), [`jps_context_service.php`](../classes/local/jps_context_service.php), and [`question.php`](../question.php).
