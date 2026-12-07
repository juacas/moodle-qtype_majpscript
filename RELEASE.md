# MAJPScript changes

## 1.0.0

Initial stable release of **Multianswer JP Script** (`qtype_majpscript`). It
extends Moodle's Multianswer (Cloze) question type with values and plots from a
shared JPScript context.

### Highlights

- Run the selected JPScript context when a question attempt starts. Save its
  output variables and plot data with the attempt so review and grading use the
  same values.
- Substitute `[variable]` placeholders in question text and Cloze content,
  including nested object attributes and array indices such as `[param.m]` and
  `[param.values.0]`.
- Render MathPlot, Plotly and external URL plots through Numerical JPScript's
  shared plot system using markers such as `[plot-constellation]`.
- Retain standard Cloze choices, short answers, numerical answers, grading,
  feedback and question behaviours. Numerical answers can use context variables
  in answers and tolerances.
- Let multiple questions select the same context UUID. Each attempt keeps its
  own saved values, including the state needed by embedded numerical answers.
- Adapt the optional Tiny Cloze editor to accept JPScript placeholders in its
  numerical-answer dialogue without changing Moodle core or installing another
  TinyMCE plugin.
- Support question versioning, backup and restore, Moodle XML transfer, and
  Moodle Privacy API operations for the context data managed through Numerical
  JPScript.

### Requirements and installation

- Moodle 4.5 or later, with the standard `qtype_multianswer` question type.
- Numerical JPScript (`qtype_numericaljps`) version `2026102700` or later.
  Install and upgrade that dependency before MAJPScript. It provides the
  interpreter, context manager, IDE, plot renderers and execution services.
- Install MAJPScript in `question/type/majpscript`, complete the Moodle database
  upgrade, then purge caches. The optional `tiny_cloze` plugin enables the
  adapted visual Cloze dialogue; question editing also works without it.

Existing attempts retain their saved context values and plots. Restart an old
preview if it predates the saved plot metadata and does not display a plot.

See [README.md](README.md) for authoring instructions and examples.
