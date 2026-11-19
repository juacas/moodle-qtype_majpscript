# MAJPScript manual validation guide

This guide restores the MAJPScript scenarios from the previous repository's
`docs/MANUAL_TESTS.md` (commit `fd1aee8`) and makes them executable as a focused
test suite. Use a disposable Moodle site with developer debugging enabled. Record
Moodle, PHP, database, browser, `qtype_majpscript`, and `qtype_numericaljps`
versions, the tester, date, and evidence for each case. The [Numerical JPScript
manual guide](https://github.com/juacas/moodle-qtype_numericaljps/blob/main/docs/MANUAL_TESTS.md)
covers the shared context manager, IDE, plots, and execution controls in detail.

## 1. Prepare the site and fixtures

1. Install Numerical JPScript first, then MAJPScript, through Moodle's plugin
   installer. Confirm the database upgrade completes and purge caches.
2. Enable developer debugging and display debug messages.
3. Create a course named **MAJP Review**, a question category named **MAJP
   Review**, a quiz named **MAJP Review Quiz**, an editing teacher, and a student.
   Enrol both users in the course with their respective roles.
4. As the teacher, create a MAJPscript question with a JPScript context named **MAJP fixture**. Save this
   script and run it in the Numerical JPScript IDE:

   ```jpscript
   width = random(2, 9);
   height = random(2, 9);
   area = width * height;
   perimeter = 2 * (width + height);
   detail = {answer: area, tolerance: 0.01};
   ```

5. Create a **Multianswer JP Script** question named **MAJP baseline** in the
   category. Select **MAJP fixture** using **Choose script** and enter:

   ```text
   A rectangle has width [width] and height [height].
   Its area is {1:NUMERICAL:=[detail.answer]:[detail.tolerance]}.
   Its perimeter is {1:NUMERICAL:=[perimeter]:0}.
   ```

6. Save the question and add it to **MAJP Review Quiz**. Record the context UUID,
   question ID, quiz ID, and the first attempt ID. Repeat the cases below in
   Chromium and Firefox at desktop and mobile widths; repeat keyboard cases
   without a mouse.

## 2. Installation and dependency

| Case | Action | Expected result |
| --- | --- | --- |
| INST-01 | Install both plugin ZIPs on a clean supported Moodle site. | Moodle accepts both, runs their install steps, and MAJPScript appears in the question type chooser. |
| INST-02 | Try installing MAJPScript without Numerical JPScript on a separate disposable site. | Moodle reports the declared dependency; no partially working question type is exposed. |
| INST-03 | Upgrade from the previous released MAJPScript version with existing questions and attempts. | Upgrade completes; old questions, context mappings, and attempts still render and grade. |
| INST-04 | Repeat install and core flows on MariaDB/MySQL and PostgreSQL. | No database-specific query or schema error. |

## 3. Authoring and editing

| Case | Action | Expected result |
| --- | --- | --- |
| EDIT-01 | Create the baseline question above. | The context card shows the selected context, and the question saves without a warning or PHP notice. |
| EDIT-02 | Edit the saved question, change ordinary wording, and save several versions. | Each save creates one new parent version and one version per wrapped subquestion; no duplicate `question_versions` key. Old versions remain readable. |
| EDIT-03 | Add, remove, and reorder Cloze subquestions while editing a new version. | The new version has the new order; previous versions and attempts keep their answers. |
| EDIT-04 | Create choices, short text, and numerical Cloze subquestions using standard aliases and weights. | Moodle's standard Cloze syntax, grading, and feedback continue to work. |
| EDIT-05 | Choose a different shared context, save, then reopen. | The selected UUID and card are retained; both old and new contexts report their question definitions correctly. |

## 4. TinyMCE Cloze editor and plots

| Case | Action | Expected result |
| --- | --- | --- |
| TINY-01 | Use the Cloze dialogue to insert and reopen numerical answers `[area]`, `[detail.answer]`, and a nested path containing a numeric array index. | The dialogue accepts and preserves each placeholder. |
| TINY-02 | Use `[detail.tolerance]` as a numerical tolerance; then enter `invalid` and an unclosed placeholder. | Valid placeholders are accepted; malformed input is rejected with useful feedback. |
| TINY-03 | Insert a context plot marker before, between, and after text paragraphs. | Inline previews appear; the marker is editable and deletable, and typing after the last plot does not duplicate it. |
| TINY-04 | Resize and align an inline plot; edit its alternative text. | The preview follows image-like controls without corrupting the marker. |
| PLOT-01 | Preview the question and open a quiz attempt containing MathPlot, Plotly, and external URL markers. | Each plot renders from the saved context snapshot; missing or invalid definitions show a useful error, not a raw marker. |

## 5. Attempts, answers, and review

| Case | Action | Expected result |
| --- | --- | --- |
| ATT-01 | Start a student quiz attempt and answer both numerical fields. | Width, height, area, and perimeter are consistent throughout that attempt; correct answers grade correctly. |
| ATT-02 | Refresh, navigate away and back, submit, and review the attempt. | Values and plots remain identical; the JPScript context is not rerun for review. |
| ATT-03 | Create another MAJPScript question using the same context UUID and put both in the quiz. | Both questions follow the documented attempt sharing rules and retain their own answer state. |
| ATT-04 | Enter a direct numeric answer, an expression prefixed with `=`, and an invalid expression with expression answers enabled and disabled. | Enabled expressions are evaluated under Numerical JPScript's answer limits; disabled mode retains direct-value behaviour; invalid input reports an error without corrupting the attempt. |
| ATT-05 | Use numerical units and tolerances in Cloze answers. | Standard Cloze unit and multiplier behaviour remains unchanged. |
| ATT-06 | Export a question to Moodle XML, import it into a fresh category, and repeat ATT-01. | Cloze source and associated context are restored; imported question works. |

## 6. Permissions, accessibility, and localization

| Case | Action | Expected result |
| --- | --- | --- |
| ACL-01 | As a student, try to open editing URLs or change the selected context. | Editing is denied; quiz attempts remain available. |
| ACL-02 | As another teacher without context ownership, try to edit or replace the context. | Access follows Numerical JPScript's context permissions. |
| A11Y-01 | Navigate context selection, TinyMCE, question fields, and dialogs with keyboard only. | Focus is visible and actions are reachable without a pointer. |
| I18N-01 | Switch site language between English and Spanish and repeat authoring. | Labels and errors are translated; no `[[missingstring]]` markers appear. |

## 7. Release record

Record **Pass**, **Fail**, or **Not run** for every case, with a screenshot, log,
or question/attempt URL. Do not mark unrun browser, database, or upgrade cases
as passed. Record any PHP notice, JavaScript exception, accessibility defect,
and version-specific deviation with an owner and decision before release.
