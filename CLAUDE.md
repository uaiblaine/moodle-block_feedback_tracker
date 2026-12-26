# Claude instructions for `block_feedback_tracker`

This file is auto-loaded as context whenever Claude works in this plugin's
directory tree. It captures the **Moodle development standards** this plugin
follows so future edits stay in the same style and pass CI on the first try.

Plugin context: a Moodle block plugin that measures teacher response time
for `mod_assign` submissions using business/academic time. **One branch per
Moodle version**: this checkout, `MOODLE_502_STABLE`, is the Moodle 5.2 branch
(`$plugin->requires = 2026042000`, `$plugin->supported = [502, 502]`); `main` is the
Moodle 5.3 branch, the same commit as `MOODLE_503_STABLE`; `MOODLE_501_STABLE` is 5.1 and `MOODLE_405_STABLE` is 4.5 (`20241007XX`). New
work lands on `main` and is backported here. Releases follow the fleet
pattern: one per branch, tagged `v<moodle>.0.<N>` (this branch: `v5.2.0.5`; `v5.2-r4` and older kept their names), the
same name in `$plugin->release`, with the `git archive` zip of the tag
attached. CI is the
**moodle-an-hochschulen/moodle-workflows** reusable workflow, one call in
each branch's `.github/workflows/ci.yml` naming that branch's core.

**Version numbers live in the range of the Moodle version a branch requires**
(4.5 `20241007XX`, 5.1 `20251006XX`, 5.2 `20260420XX`, 5.3 `20261005XX`), the fleet rule: the
first release is the `requires` value and each change on that branch counts up
inside it. 1.1.0 (`2026100902`) was the last date-numbered release; its upgrade
steps were removed in 1.2.0, and `CHANGELOG.md` says how a site switches.

## Agent orchestration budget (fleet rule, repeated here on purpose)

Section 6 of `~/dev/CLAUDE.md` (`moodle-dev/CLAUDE.fleet.md`) is the authority and says why.
This short copy reaches sessions that do not load that file: cloud sessions and checkouts
outside `~/dev`. Every subagent gets the model and effort of its role from its agent
definition, and none runs on the session model.

| Role | model | effort | agent |
|---|---|---|---|
| Mechanical sweeps, greps, renames, counts, log reading | `haiku` | `medium` | `fleet-sweeper` |
| Checklists against evidence (handoff counts, spec lines against a sweep log, lang lockstep) | `haiku` | `high` | `fleet-checker` |
| Readers, measurers, graders | `sonnet` | `medium` | `fleet-reader` |
| Refuters and verifiers of a blocking finding | `sonnet` | `high` | `fleet-verifier` |
| Well-scoped implementation (established cause, settled design, written recipe) | `sonnet` | `medium` | `fleet-fixer` |
| Non-trivial implementation (open design, several files, long tasks) | `opus` | `medium`, `high` for tier 3 | `fleet-implementer` |
| Consolidators, critics, estimators, ADR and documentation drafters | `opus` | `medium` | `fleet-synthesist` |

- Launch the `Agent` tool with `subagent_type: "fleet-*"`; the definition carries the role's
  model and effort (`mdl claude-setup` installs them). Where they are not installed, pass
  `model` and `effort`. Aliases only; never `fable`; raise an implementer to `high` for a tier-3
  change (SQL, upgrade steps, privacy, web services, authentication, capabilities, file serving),
  to `xhigh` only for a long-horizon task whose prompt says why; never `xhigh`/`max` on Sonnet or
  Haiku.
- No long command inside a subagent: `mdl ci --matrix`, `mdl mutate` and Behat run from the
  main session in a background Bash command; a subagent runs the fast gate its prompt names and
  reports the command with its counts.
- Workflows only on the user's opt-in, every `agent()` with `agentType: 'fleet-*'`, under 10
  agents. Advisor off by default.
- Check once, in proportion: the tests of what you changed once, the tier's gate once on the
  final head, no benchmark or re-run of a passing test unless asked. Checks a rule requires
  (refusal tests, mutation sweep) stay, and a tier-3 change or a bug that is hard to reproduce
  gets as much checking as it needs.
- Do what was asked; list other work worth doing at the end and leave it alone. The same defect
  at a sibling is part of the fix.
- Think independently: another agent's finding or objection is a claim to check against the
  source, not an order, and only the owner authorises a commit, a push or a merge.

## Commands

Run from the plugin repo (`~/dev/moodle-block_feedback_tracker-502`). It is
bind-mounted at `blocks/feedback_tracker` into every stack whose branch
`$plugin->supported` covers (this 5.2 branch: `m502` and its twin `m502b`), and
that mount only exists **inside the container** — on
the host, `~/dev/moodle-501/public/blocks/feedback_tracker` is an empty
directory.
A linter pointed at the stack checkout therefore scans nothing and passes
vacuously; target the repo itself, or go through `mdl`.

This plugin's own CLIs sit at `cli/*.php`, three levels below the webroot,
so they resolve core through `__DIR__ . '/../../../config.php'` — which
lands on `public/config.php` under the 5.x split layout and on the webroot's
`config.php` on 4.5. That relative depth is what keeps them runnable on both
mounted stacks.

| Command | What it does |
|---------|--------------|
| `mdl grunt m502 blocks/feedback_tracker` | Rebuild `amd/build/**/*.min.js` from `amd/src/`. Core's `amd` task is `eslint:amd` + `rollup`, so this lints the JS on the way. Required before committing JS. |
| `mdl ci moodle-block_feedback_tracker --only grunt` | The CI JS/CSS gate itself: `grunt --max-lint-warnings 0` (ESLint + Stylelint). |
| `xmllint --noout --schema ~/dev/moodle-502/public/lib/xmldb/xmldb.xsd db/install.xml` | Validate the XMLDB schema. Core libs sit under `public/` on the 5.x split layout. |

CI runs the fleet-standard gate set (static leg, then PHPUnit and Behat per
runtime leg), with Behat faildumps uploaded as artifacts on failure. One
detail is local to this repo: `.moodle-plugin-ci.yml` filters
`node_modules`/`vendor`, because the install step npm-installs **inside**
the plugin and phpcs would otherwise scan the result. Reproduce the whole
pipeline locally with `mdl ci moodle-block_feedback_tracker` before pushing
— see *Debugging CI failures* for this plugin's invocations.

PHPUnit runs as `mdl phpunit m502 block_feedback_tracker`. Its `phpunit.xml`
is generated at the **stack checkout root** (`$CFG->root`, above `public/`),
never `public/phpunit.xml`; `mdl phpunit-init <stack>` regenerates it, which
is required after the mounted plugin set changes.

## Code layout

```
block_feedback_tracker.php   Block class (get_content / instance config)
lib.php                      Procedural hooks + bootstrapping guard
settings.php                 Admin settings tree — its "Tools" heading is the
                             only index of the pages/ admin UIs
classes/
  event/                     Custom plugin events (cal_*_updated)
  external/                  Web-service functions (one class each)
  form/                      moodleform subclasses (+ calendar_editor_forms, the
                             calendar editor page's set of forms)
  output/                    Empty plugin renderer: the block asks for one
                             (get_renderer), and it renders nothing itself
  privacy/                   GDPR provider
  task/                      Scheduled + adhoc tasks (drain, backfill, recompute, prune)
  local/
    admin/                   Custom admin setting (ordered threshold triples)
    audit/                   Recompute audit log
    calendar/                Academic-time engine (business/effective hours)
    output/                  JS bootstrap payloads (bootstrap), the vendor
                             bundle's name and loader (vendor_bundle), the
                             drill-down's cell text (drilldown_cells), count
                             formatting (numfmt), bulk-removal rows
    payload/                 responsiveness_payload (block + WS share this)
    score/                   responsiveness_calculator (5-term formula) + peer_stats
                             + course_score (the one mean of the group scores)
    sla/                     Ledger, rollup, observer, course_access gate
cli/                         reset / recompute_all / recompute_one / backfill_* /
                             dismiss_legacy_pending maintenance scripts
pages/                       Admin + teacher UIs (dashboard, calendar editor, drilldown)
templates/                   Mustache (server-rendered UI)
amd/src/                     Preact UI — see "React conventions"
  *_app.js                   Per-surface entrypoints (block_app, dashboard_app,
                             pending_report_app, simulator_app); spike_react
                             mounts the smoke-test page
  bulk_remove.js,            Plain AMD modules for the bulk-removal page and
  pending_table.js           the drilldown's sortable table (no Preact)
  views/                     Entrypoint orchestrators (BlockView, DashboardView,
                             PendingReportView, SimulatorView)
  components/                Leaf components (one per file, PascalCase)
  lib/                       preact shim + helpers (aggregate, api, bands,
                             format, score, trend)
db/                          install.xml, upgrade.php, events, tasks, caches, access
tests/                       PHPUnit (local/ external/ task/ privacy/ db/ event/
                             form/ lockstep/, plus lib_test and ci_matrix_test
                             at the root) + behat/ + generator/ (lib.php for
                             PHPUnit, behat_*_generator.php for Behat)
```

The runtime **data model**: the ledger (`_sub`, one row per submission
cycle) feeds the materialised rollup (`_group`, one row per course and
group) through the dirty queue (`_queue`); `_trend` and `_site` hold daily
series; the calendar configuration is `_cday`, `_chours` and `_cpause`;
`_log` is the recompute audit log and `_bfcursor` the per-course backfill
cursor. Pause windows are not stored: the calendar engine derives them on
demand.

## Coding style

### File header

Every PHP file starts with:

```php
<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software... [full GPL block]
// ...

/**
 * <One-line file description>.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);   // for namespaced classes

namespace block_feedback_tracker\<sub>;
```

Procedural files (settings.php, lib.php, db/*.php) skip `declare(strict_types=1)`
and `namespace`. `defined('MOODLE_INTERNAL') || die()` goes only in files with
top-level code that runs on include (`require_once`, globals, procedural code);
a file holding nothing but one class must omit it (rule 9 below).

### PHPDoc

Moodle's `phpdoc --max-warnings 0` enforces:

- Every class, method, property, and constant has a `/** */` docblock
- `@param`, `@return`, `@throws` declared explicitly (even when types are
  fully implied by signatures)
- Type hints in PHPDoc use `int|null`, `?int` — match the actual PHP type
- **`@param` array types must be plain `array`** — `local_moodlecheck`
  (the engine behind `phpdoc`) can't pair the `$var` to its parameter when
  the type is a generic (`array<int, string>`) or a shape
  (`array{key: type}`), and reports `<function> has incomplete parameters
  list (error)`. Put the shape detail in the description prose instead:
  `@param array $rows Resolved rows keyed by id.` This only bites `@param`
  (which is matched to the signature); `@return array{...}` / `array<...>`
  is fine because there is no variable to pair. (The old catalyst phpdoc
  tolerated generics; the migrated workflow does not.)
- File-level docblock has `@package`, `@copyright`, `@license`
- No `@author` tags (Moodle convention)

### Naming

- Classes: `lower_snake_case` (Moodle convention, not PSR-4 PascalCase)
- Methods: `lower_snake_case`
- Constants: `UPPER_SNAKE_CASE`
- Properties: `lowercase` (no camel/snake mixing — single lowercase word
  where possible)
- Frankenstyle prefix on globals: `block_feedback_tracker_*`

### Table prefix

Database tables use the **full frankenstyle**: `block_feedback_tracker_*`.
Core allows 53 characters (`xmldb_table::NAME_MAX_LENGTH`, 63 minus the
10-character maximum prefix, on 4.5 and 5.2); the longest name here is
`block_feedback_tracker_bfcursor` at 31. The three calendar tables carry a
`c` prefix (`_cday`, `_chours`, `_cpause`).

### Lang strings

`lang/en/block_feedback_tracker.php` strings are **alphabetically sorted**.
The CI's `moodle-plugin-ci validate` step enforces ordering. Insert new
strings in the correct alphabetic position.

Required strings:
- One per capability: `feedback_tracker:<capname>` (`block/` prefix is dropped
  in the lang key)
- One per scheduled / adhoc task: `task_<classname>`
- One per custom event: `event_<eventname>`
- One per cache definition: `cachedef_<name>`
- One per admin setting: `settings_<key>` and `settings_<key>_desc`

### Dynamic string references

The PHPDoc / string-checker can't statically verify dynamically-constructed
string IDs. **Don't** do `get_string('band_' . $band, ...)`. **Do** use a
literal switch / match:

```php
private static function band_label(string $band): string {
    switch ($band) {
        case 'excellent': return get_string('band_excellent', 'block_feedback_tracker');
        case 'good':      return get_string('band_good',      'block_feedback_tracker');
        // ...
        default:          return '';
    }
}
```

### CodeSniffer rules that bite

Eight rules from `moodle.*` / `PSR2.*` / `PSR12.*` standards routinely break
CI on this plugin. Pre-empt them at write time.

**1. Variables are lower-case only.** No camelCase, no snake_case — a single
lower-case word (concatenated if needed). Sniff:
`moodle.NamingConventions.ValidVariableName.VariableNameLowerCase`.

```php
// ✘ $cmA, $studentA, $cm_a, $student_a
// ✓ $cma, $studenta
```

**2. PSR-2 multi-line function call layout.** When a call spans lines:
opening `(` is the last content on its line; one argument per line; closing
`)` on its own line at the call's indent level. Sniffs:
`PSR2.Methods.FunctionCallSignature.{ContentAfterOpenBracket,MultipleArguments,Indent,CloseBracketLine}`.

```php
// ✘ Two args on the wrap line:
$DB->set_field('block_feedback_tracker_sub', 'groupid', $groupa->id,
    ['userid' => $studenta->id, 'courseid' => $course->id]);

// ✓ One arg per line, ) on its own line:
$DB->set_field(
    'block_feedback_tracker_sub',
    'groupid',
    $groupa->id,
    ['userid' => $studenta->id, 'courseid' => $course->id]
);
```

**3. Inline `//` comments — one space, capital first letter, no inline
indentation.** The sniff fires on the **first line** of any `//` comment
block that starts with a lowercase letter, digit-preceded-by-letter (`v1.0`),
or lacks terminal punctuation. Need multi-line or version-tagged commentary?
Use a block comment (`/* ... */`) — the sniff does not apply inside `/* */`.
Sniffs: `moodle.Commenting.InlineComment.{NotCapital,InvalidEndChar,SpacingBefore}`.

```php
// ✘ Starts with lowercase 'v':
// v1.0.9 — sub-day event window. Only meaningful when daytype is
// 'optional'; hideIf hides the inputs otherwise.

/* ✓ Block comment — 'v' prefix and multi-line content allowed: */
/* v1.0.9 — sub-day event window. Only meaningful when daytype is
 * 'optional'; hideIf hides the inputs otherwise. */

// ✘ Trailing inline comment starting with lowercase, no punctuation:
backfill_cursor::get_or_create(3);   // active

// ✓ Remove trivial trailing comments — the method call speaks for itself:
backfill_cursor::get_or_create(3);
```

**4. Property docblocks need `@var`.** A `/** ... */` on a class property
*must* declare the type even when PHP's typed-property syntax already does.
Sniff: `moodle.Commenting.VariableComment.MissingVar`.

```php
// ✘ /** Memo keyed by "courseid:userid". */
//   private static array $memo = [];

/** @var array<string, int[]|null> Memo keyed by "courseid:userid". */
private static array $memo = [];
```

**5. Ternary operator alignment spaces.** The operator-spacing sniff requires
**exactly one space** before `!==`, `===`, `?`, `:` etc. Aligning columns
with extra spaces breaks it. Sniff:
`Squiz.WhiteSpace.OperatorSpacing.SpacingBefore`.

```php
// ✘ Alignment spaces trigger "3 found" / "6 found" errors:
$starttime = $params['starttime'] !== null ? (int) $params['starttime'] : null;
$endtime   = $params['endtime']   !== null ? (int) $params['endtime']   : null;

// ✓ One space everywhere — no column alignment:
$starttime = $params['starttime'] !== null ? (int) $params['starttime'] : null;
$endtime = $params['endtime'] !== null ? (int) $params['endtime'] : null;
```

This also applies inside array literals built from DB rows:

```php
// ✘
'endtime' => $r->endtime   !== null ? (int) $r->endtime   : null,
'note'    => $r->note      !== null ? (string) $r->note   : null,

// ✓
'endtime' => $r->endtime !== null ? (int) $r->endtime : null,
'note' => $r->note !== null ? (string) $r->note : null,
```

**6. PSR-12 multi-line `if` layout.** When an `if` condition spans lines, the
first expression must be on the line **after** `(` and the closing `)` on the
line **after** the last expression. Sniffs:
`PSR12.ControlStructures.ControlStructureSpacing.{FirstExpressionLine,CloseParenthesisLine}`.

```php
// ✘ First expression on the same line as (:
if ($type === calendar::DAYTYPE_OPTIONAL
    && $starttime !== null && $endtime !== null
    && $endtime > $starttime) {

// ✓ Expression on next line; ) on its own line:
if (
    $type === calendar::DAYTYPE_OPTIONAL
    && $starttime !== null && $endtime !== null
    && $endtime > $starttime
) {
```

**7. Line-length limits.** Hard max is **180 characters** (error); soft max is
**132 characters** (warning). Both matter — the warning count feeds
`phpdoc --max-warnings 0`. Long `@return` type annotations in PHPDoc are the
most common offender; wrap them at a natural boundary:

```php
// ✘ 183 characters — exceeds the hard limit:
// @return array{type:string, ..., optional_window:?array{startmin:int,...}}

// ✓ Wrapped after a comma:
// @return array{type:string, dayofweek:int, is_weekend:bool, business_hours:array,
//               is_active:bool, day_note:?string,
//               optional_window:?array{startmin:int,endmin:int,note:?string}}
```

**8. Squiz "commented-out code" false positive.** The sniff
`Squiz.PHP.CommentedOutCode.Found` fires when a trailing `//` comment
contains text that looks like PHP (e.g. `// active=0`). Fix: remove trivial
trailing comments entirely (the code is self-documenting), or rephrase to
avoid `=` inside the comment text.

**9. `defined('MOODLE_INTERNAL')` not needed in pure namespaced class files.**
The sniff `moodle.Files.MoodleInternal.MoodleInternalNotNeeded` fires when a
namespaced PHP file has no side-effects (no `require_once`, no globals, only a
single class/interface/enum definition). Pure constant-holder or enum-like
classes fall into this category. Remove the guard from those files; the
namespace itself prevents direct instantiation outside Moodle.

```php
// ✘ Pure class with no require_once or global assignments:
namespace block_feedback_tracker\local\sla;

defined('MOODLE_INTERNAL') || die();   // ← sniff fires: not needed

final class submission_status { ... }

// ✓ Guard removed — namespace is sufficient:
namespace block_feedback_tracker\local\sla;

final class submission_status { ... }
```

Files that DO need the guard: any file with side-effects — `require_once`,
`global $CFG`, multiple class definitions, or procedural top-level code
(`settings.php`, `db/*.php`, form classes with `require_once`). The sniff
applies to **any pure-declaration file, namespaced or not** (a `lib.php`
holding only functions counts), and since CI runs
`phpcs --max-warnings 0`, this warning **fails the build** — it is not
advisory anymore.

**10. `@var` on inline comments inside array literals inside `external_*`
structures.** This sniff fires on `/** */` property docblocks; it does NOT
fire on `// …` inline comments inside method bodies. However, inline `// v…`
comments that are the **first** line of a standalone comment block inside an
array literal (e.g. inside `execute_returns()` structure definitions) still
hit rule 3 (NotCapital). Convert them to `/* */` exactly as with any other
standalone lowercase comment.

## Database (XMLDB)

- Every `<FIELD>` element needs `SEQUENCE="true"` or `SEQUENCE="false"`
  explicitly. Missing → XSD validation fails.
- Validate locally with the `xmllint` invocation in *Commands* (the schema
  lives in a stack checkout, not in this repo).
- `db/install.php`'s `xmldb_<plugin>_install()` function uses raw
  `set_config()` and direct `$DB->insert_record()` — these **don't fire
  setting update callbacks**, so they're safe for default seeding.
- `block_feedback_tracker_group` is a **materialized** rollup: after changing
  any rollup computation, existing rows stay stale until recomputed — run
  `cli/recompute_all.php` (or let `drain_queue` process re-enqueued tuples).
- A rollup column computed over a time window changes with no event. The hourly
  `recompute_pending` queues, through `local\sla\expired_rollups`, each tuple
  not recomputed for a day that still carries one. A new windowed column must
  be null (or 0) when its window is empty, and is added to that query when it
  can hold a value while the ones listed there do not; otherwise a finished
  class keeps it for ever, or is queued every day.

### Upgrade savepoints

Each upgrade step ends with:
```php
upgrade_block_savepoint(true, <version>, 'feedback_tracker');
```
Match `<version>` to the version.php bump, inside the branch's own range
(see the plugin context above). `upgrade.php` starts with a schema check that
refuses a site which never reached 1.1.0; a new step goes below it.

- **Write the step and the `version.php` bump in the same edit, before running
  anything.** This tree is mounted live on every stack, so a savepoint above
  `version.php` is recorded by the next `mdl upgrade` any session runs, and
  that stack then reads `version.php` as a downgrade and stops.
  `upgrade_test::test_no_savepoint_is_ahead_of_version_php` fails on that
  state. A code-only bump needs no step.
- Anything a new step needs is written out inside it, as the rules stand at
  that version, rather than read from a class that may change later; a class
  a step does call by name is frozen from then on.
- A step that writes a setting with `set_config()` fires no
  `set_updatedcallback`, and `block_feedback_tracker_invalidate_rollups()`
  returns early while `$CFG->upgraderunning` anyway (see *Install / upgrade
  guards*). A step that changes a setting the rollups depend on does the
  callback's work itself: a new calver, and every rollup re-queued with
  `dirty_queue::REASON_BULK`.

### Cross-DB SQL

CI runs against both PostgreSQL 15 and MariaDB 10. Patterns that break:

- `SELECT :literal FROM table` — PG infers the placeholder as text and
  comparisons against bigint columns fail. **Fix**: select from `{context}`
  with `EXISTS()` predicates instead:

  ```sql
  SELECT ctx.id
    FROM {context} ctx
   WHERE ctx.id = :sysctxid
     AND (EXISTS (SELECT 1 FROM {plugin_table} WHERE ...))
  ```

- `ORDER BY col ASC NULLS FIRST` — PG-only. Use `COALESCE(col, 0) ASC`
  for cross-DB.

- `\moodle_database::get_records()` returns string values for numeric
  columns under both drivers. Cast to `(int)` / `(float)` when typing matters.

## Forms (moodleform)

Each form class file sits under `classes/form/` and starts with:

```php
namespace block_feedback_tracker\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');   // moodleform is not autoloaded

class my_form extends \moodleform { ... }
```

Conventions:

- Use moodleform's default button label (`add_action_buttons(false)` →
  "Save changes") unless the form genuinely needs a unique verb (e.g.
  "Import" for bulk CSV).
- **The submit-button label must differ from the form's section-header
  label**: the collapsible header toggle is exposed as `role=button` with
  the section name and precedes the real button in the DOM, so identical
  strings make screen readers and Behat hit the toggle instead of
  submitting.
- **Two or more moodleforms on one page**: `add_action_buttons()` hardcodes
  the element name `submitbutton`, duplicating `id_submitbutton` in the DOM.
  Use named submit elements instead
  (`$mform->addElement('submit', 'mysavebutton', ...)` +
  `$mform->closeHeaderBefore('mysavebutton')`). Named submits still leave
  every other element id repeated when the same form class renders twice, or
  two classes share an element name; build such forms with core's
  `data-random-ids` attribute, as `classes/form/calendar_editor_forms.php`
  does for the calendar editor's ten forms. Element names, and so what the
  forms post, stay the same.
- For float fields where users may type non-canonical strings (e.g.
  `"0.40"`), **don't use `PARAM_FLOAT`** — its validator strict-string-
  compares against the `clean_param` result, which normalises `"0.40"` to
  `"0.4"`. Use a regex paramtype: `'/^[0-9]+(\.[0-9]+)?$/'`.
- Custom validation in `validation($data, $files)` — return an array of
  `field => errormsg` strings.

## Custom events

```php
class my_event extends \core\event\base {
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        // Do NOT set 'objecttable' unless EVERY caller will pass an objectid.
        // The two must appear together or not at all — bulk-operation
        // callers that have no single object id need the event to omit
        // objecttable.
    }
}
```

Pair: `objectid` + `objecttable` must both be present or both absent in
`::create()` data. If you set one without the other, Moodle throws a
`coding_exception`.

### View / access-logging events

User access to the pages is logged with two read events (`crud = 'r'`):
`event\report_viewed` (`LEVEL_PARTICIPATING`, the teacher-facing data
surfaces — `other['report']` = `dashboard`/`pending`/`drilldown`) and
`event\tool_page_viewed` (`LEVEL_OTHER`, the admin tool pages —
`other['page']` = `calendar`/`audit`/`reset`/`bulkremove`; `manage` is a legacy
slug kept only so historic log rows still resolve to a URL). They exist as two
classes only because `edulevel` is fixed in `init()` and can't vary per
instance. Conventions when adding/extending view logging:

- **Fire server-side at page render, immediately before
  `$OUTPUT->header()`** — once per navigation. Placing it after any
  POST-process `redirect()` means form submits/cancels don't double-log.
- **Never fire from a web service `execute()`.** The full-page surfaces ship
  a null bootstrap and fetch via WS on mount + on every refresh / filter /
  sort / page — logging there would multiply rows per view and grow the log
  table non-linearly. The page-view event is the single access signal.
- **No `db/events.php` observer is needed.** `logstore_standard` subscribes
  to every event, so `->trigger()` is all that's required for the access to
  appear in *Reports → Logs*. (The `cal_*` events have observers only because
  they drive plugin side-effects — calver bump + rollup recompute — not for
  logging.) Origin (userid/IP/origin/timecreated) is captured automatically;
  we only supply `context`, `courseid` and `other`.
- **No plugin privacy-provider change.** The rows live in
  `logstore_standard_log`, whose own privacy provider handles GDPR
  export/delete; the plugin that *fires* the event declares nothing extra.

## Processing scope (course_access gate)

Since v1.0.0 the plugin is **strict opt-in**: nothing happens for a
course unless a `feedback_tracker` block instance lives on that course's
own context (category- and system-context blocks deliberately don't
count — they don't render on courses). Hidden courses are also skipped
unless the `process_hidden_courses` admin setting is on.

The gate lives in
[`classes/local/sla/course_access.php`](classes/local/sla/course_access.php).
`course_access::is_processable($courseid)` is the single decision
point — call it whenever you add a new event observer or batch job that
writes ledger / rollup data. Don't reimplement the check.

The gate is applied at every **write-path entry**:
- Event observers in `classes/local/sla/observer.php`
  (submission_changed / submission_graded / workflow_state_changed /
  identities_revealed / course_module_updated / marker_changed (which also
  feeds the per-marker slot table) / gradebook_changed /
  group_membership_changed / group_deleted).
- Batch jobs through `course_access::processable_course_ids()`:
  `backfill_history` and `reconcile_ledger` restrict their scans to those
  courses.
- Adhoc workers re-check `is_processable()` when they run, since the block
  may have gone since they were queued: `backfill_one_submission`,
  `stamp_allocations`, `reattribute_users`.

Cleanup paths (`course_deleted`, `course_module_deleted`,
`enrolment_changed`, `user_deleted`) skip the gate so previously-tracked
data still gets garbage-collected when its course, its participant or its
account goes away. `rollup_service::recompute_group()` deliberately does NOT
gate — it's downstream of the observer + queue and gating there would
force a wide test-fixture rewrite without closing any leak.

The gate's memos, like every static memo in the plugin (`course_access`,
`dashboard_scope`, `group_access`, `group_resolver`, `submission_ledger`, the
calendar lookups, `peer_stats`), live as long as the PHP process: one request
on the web, but many tasks in one cron process. Every scheduled and adhoc task
therefore starts with `local\sla\process_memos::reset()`; a new memo belongs
in that method, and a new task calls it first.

When adding a PHPUnit test that fires assign events or invokes
backfill, add a block instance to the course in your setup helper:
```php
$coursectx = \context_course::instance($course->id);
$this->getDataGenerator()->create_block('feedback_tracker', [
    'parentcontextid' => $coursectx->id,
]);
course_access::reset_memo();  // flush memo for recycled courseids
```

## Observer cost contract (`db/events.php`)

Every observer runs inside the request of whoever caused the event: a
student handing in, a teacher grading or saving an activity, an admin editing
the calendar or deleting a group. **What a handler does in that request may
depend on one person's rows or on the groups it touches, never on how many
rows an activity, a course, a group or the site holds.** Work that does goes
to an adhoc task.

Every handler falls in one of four shapes; a new one must too.

- **One person's rows.** `submission_changed`, `submission_graded`,
  `workflow_state_changed`, `marker_changed`, `gradebook_changed` and
  `group_membership_changed` write one student's (or
  one team's) rows of one activity or course; `enrolment_changed` and
  `user_deleted` delete one person's rows. Each refreshes only the rollup
  tuples those rows report under.
- **A bulk walk, queued.** An assign settings save (`course_module_updated`),
  `identities_revealed` and `group_deleted` queue one `rederive_activity` or
  `reattribute_users` task, and a calendar edit or a rule-changing settings
  save (`local\calendar\observer`, `block_feedback_tracker_invalidate_rollups()`)
  one `requeue_rollups` task. Each is queued with core's duplicate check, so
  repeated saves share one walk. The activity and group walks page through
  their rows with no ceiling and re-check `is_processable()` when they run;
  `requeue_rollups` re-queues the scope's rollup tuples through one recordset
  and walks again while the calendar version moves under it. Each task
  starts with `process_memos::reset()` (see *Processing scope*), so a walk
  reads the course as it stands when the task runs, not as an earlier task
  of the same cron process memoised it.
- **Set-based cleanup.** `course_deleted` deletes the course's rows with one
  statement per table. `course_module_deleted` deletes the activity's rows the
  same way and re-queues each touched (course, group) tuple once, so its
  statements grow with the groups, not the rows.
- **One tuple.** A group-scoped pause re-queues that group's rollup inline.

No assign override or extension event is observed at all: rule dates are
resolved by the writer and frozen at close (see *Rule dates freeze at close*).

Two tests hold the bulk handlers to a cost that does not grow with the rows:
`tests/local/sla/observer_cost_test.php` and
`tests/local/calendar/observer_cost_test.php`. Each counts the request's
statements (`perf_get_reads() + perf_get_writes()`) over 3 and over 60 rows
or rollup tuples after one warm-up run (the first run in a test fills caches),
asserts the two counts are equal, and then runs the queued task to prove it
reaches all 60. A handler that gains a bulk path gets a case there and one
in `tests/perf/observer_cost_bench.php`, which measures the request and the
background walk up to 100,000 rows. Judge a handler by those counts, not by
how many loops or queries its source contains: a loop over one person's
attempts or over a course's groups is within the contract.

## The dirty queue's order (`local/sla/dirty_queue.php`)

The drain gives up to half of each batch to the newest of `NEW_WORK` (`submission`,
`grade`), and the rest to the oldest rows of the whole queue, in turns, so a run cut short
serves both. So the reason is part of the contract: **a walk over many tuples never queues with
those two.** The hourly pass (`window`) also leaves a queued row where it is: it reaches every
waiting tuple, and re-stamping them would starve those the drain had not reached. A walk names another reason, or runs inside `dirty_queue::in_bulk()` when it writes
through the methods a person's action uses (the backfill, the reconciler's repairs, the
re-attribution of a deleted group).

## What a calendar change recalculates (`local/sla/graded_recomputer.php`)

Every new `calver` makes the hourly task measure the pending rows again. The
answered rows inside `rollup_service::window_days()` (owner decision,
2026-12-23), and then the stored daily figures of those days, follow
`calendar::site_version()`, which only a change that reaches every course
moves: a pause of one course or group marks its own rows (`remeasure_scope`,
ten minutes later, for writers that had read the old pauses). Rows go in the
order they were last measured and the days never wait for the last row, so
frequent edits delay a figure and never starve it; keep both properties. Older answers keep
their hours: no headline reads them, and the calendar rows they were measured
with may be purged. A new measure of an answered row goes in
`submission_ledger::measure_again()` too, or a calendar change leaves it behind.

## Reconciliation sweeps (`classes/task/reconcile_ledger.php`)

Every sweep goes through `walk()`: a cheap **window** query fetches up to
`reconcile_batch_size` driving ids after the cursor, a **probe** runs only
over those ids, and the cursor moves to the end of the window whether or not
the probe returned anything. Three rules follow, each of which was a live
defect once:

- **The batch bounds the rows examined, never the rows returned.** A `LIMIT`
  over a predicate that is false for almost every row (drift, orphans, missing
  rows — all rare by design) does not page: the engine walks to the end of the
  driving set to prove there are fewer than `$batch` matches, and
  `count($rows) < $batch` then reads as "pass complete". Measured before the
  window: 24.5 s and 66.7 M rows discarded to return nothing, every tick. Put
  every predicate on the *driving* row into the window query and only the
  expensive half into the probe.
- **Exhaustion is a claim about the window** — shorter than the batch, or
  empty — and only `walk()` makes it. A sweep stopped by its time share keeps
  its cursor; deriving the claim from the probe result wraps the cursor to 0
  on every drift-free window and the sweep rescans the head of the table for
  ever, indistinguishable from a converged ledger in every log.
- **Never join `{assign_submission}` with an `OR` between the individual and
  team conditions.** Each arm mixes columns of three tables, so neither
  PostgreSQL nor MariaDB can use more than `assignment` of the unique key
  `(assignment, userid, groupid, attemptnumber)` and reads every submission of
  the activity per ledger row; no index fixes it. Two `LEFT JOIN`s, one per
  mode, gated on the live `teamsubmission` flag and read through `COALESCE`,
  are each a point lookup. The individual arm leaves `groupid` unconstrained
  because the writer's lookup in `submission_ledger` does; selector and writer
  must agree row for row or a repair is dispatched on every pass.

Resolve the activity through `{course_modules}` → `{modules}` → `{assign}` in
the ledger probes, as the writer does. Joining `{assign}` straight from
`l.iteminstance` is faster and selects rows the writer cannot repair (module
row gone, activity row alive).

The two sweeps that drive on `{assign_submission}` (`missing`, `team`) follow
three rules measured on 5 million submissions, on PostgreSQL and MariaDB:

- **The window is a bare primary-key range** (`submission_window()`), and the
  rows a sweep is about are kept in PHP (`tracked_submissions()`). Every
  filter tried in SQL made one engine read every submission of the tracked
  courses per window: by course through joins on PostgreSQL (1.3 s per
  window), by a list of assignment ids on MariaDB (1.6 s).
- **The probe drives from the window's primary keys**: `{course_modules}` by
  instance and module id, no `{assign}` join. With `{assign}` joined,
  PostgreSQL drove from the activity and scanned every submission of each one.
- **"Active participant" is one predicate**, `active_participant_sql()`, shared
  with the departed-participant sweep, written as a correlated EXISTS on the user
  and course columns. Core's `get_enrolled_sql()` fixes the course as a constant,
  and PostgreSQL then compared every ledger row of the course with every
  participant. Keep it in step with `get_enrolled_join()`.

`idx_course_id (courseid, id)` serves a
single-course equality only; with the processable-course `IN` list the planner
walks the primary key and filters, which is fine at the window size but is
why a per-course cursor (the `bfcursor` table `backfill_history` already
uses) is the structural next step, not a bigger window.

Testing a sweep's paging: call the private sweep through `ReflectionMethod`
with `sweepdeadline` set to 0 (one window per call) and a batch smaller than
the fixture, and read `reconcile_cursor_<key>` between calls. A fixture
smaller than the batch pages nothing, so a test that only runs `execute()`
cannot see a paging regression; the paging tests lower
`reconcile_batch_size` (to 2) instead.

## Dismissed cycles (`local/sla/legacy_dismissal.php`)

`cli/dismiss_legacy_pending.php` takes out of every population the cycle-0
rows that lost their response before the cycle model (2026080202): it sets
`timedismissed` and `iscurrent = 0`, never `timegraded`. No reader names the
column. Pending reads require `iscurrent = 1` and graded reads require
`timegraded`, so the row falls out of both; the reconciler sweeps that
re-derive rows window on `iscurrent = 1` and skip it too. Two rules keep it
that way:

- **A new pending or graded read keeps one of those two predicates.** A read
  over `timegraded IS NULL` alone would list dismissed rows again.
- **The writer never rewrites a dismissed cycle.** `build_and_store()` returns
  early for one, and opens a new cycle only when the live hand-in postdates
  `timedismissed`. A mark made after the dismissal measures nothing.

Retention (`prune_ledger`) deletes closed rows by `timegraded`, which a
dismissed row never gets, so it prunes dismissed rows by `timedismissed` in a
query of its own.

## Rule dates freeze at close (`local/sla/submission_ledger.php`)

Each ledger row stores the open, due and cut-off dates its student was judged
against (`timeopens`, `timecloses`, `timecutoff`, `hasrule`), resolved by
`rule_resolver::resolve_rule()`: the student's override, then the governing
group override, then the activity, with any extension on top. Nothing in the
plugin reads them yet; they are kept as a record, because core keeps no
history of overrides and extensions.

- **The writer is the only path that writes them.** While a cycle is open,
  `build_and_store()` resolves them from live state at every write; once the
  cycle has closed (`timegraded` stored before this write and still set), it
  keeps the stored values. So the write that closes a cycle records the dates
  in force when the teacher answered, and a re-grade, a settings save or a
  reconciler repair never moves them. A withdrawn grade opens the cycle
  again, and it follows live state until it closes again.
- **No override, extension or group event re-dates rows.** An open cycle
  takes a new override at its next write. Don't add an observer or a sweep
  that rewrites these columns: one that reached closed cycles would erase the
  record, and one over open cycles only would run a group-sized write in a
  teacher's request for columns nothing reads.
- **Whose work a mark is for is decided in one place, `local\sla\team_cycles`.** Core keeps
  one mark, one release and one gradebook grade per student, whatever team the work was handed
  in with, so an answered row stays its team's and the writer, `follow_team()` and the
  reconciler's selectors all ask `team_cycles`. A new selector over team rows asks it too, or
  it dispatches a repair the writer refuses on every pass; a filter that asks the writer costs
  statements per row, so it runs through `keep_in_time()`, which stops inside the window.
- **`assign_grades.timemodified` does not say when a mark was given.** Under marking workflow core also
  restamps it on a release, a workflow change and, in quick grading, a marker allocated or a marker's own mark
  (the batch allocation and the marker's own page do not). So each row keeps the mark (`markvalue`, `markmax`): the
  one that answered it, or, while `timemarked` is null, the one its hand-in found. `grading_state::is_restamped()` is
  the one test of an old mark with a new date; the writer, the divergence sweep and `gradebook_changed()` ask it.
- **What answers work handed in again** (owner decision, 2026-12-25; it was core's rule, the date
  alone): another mark; the same mark, when core reports that somebody saved it
  (`submission_graded`) or moved the work past its marking (`workflow_state_updated` to `inreview`
  or later). Not an answer: an allocation, one marker's own mark (manual method; under maximum and
  average core makes a new agreed grade at the first new mark, which answers), an empty grade row nobody signed
  (`is_unsigned()`, repeated in SQL by the divergence sweep; the offline worksheet leaves one too when it stores comments,
  so a save core reports makes it an answer, unless a batch state before the marking takes it back), and a save that moves the state back or to `inmarking`.
  A new caller of the writer passes `$stands` only for a fact core reported about that student, with its reason (the
  `STANDS_*` constants): work that moved past its marking is dated then, not by the grade row, and stands even on a row
  nobody signed (a batch release without a numeric grade). The form may save no grade at all then (no numeric grade,
  comment untouched): `is_answered_by_its_state()` keeps that answer, in the writer and in the divergence sweep.
- **The state and the save are two events of one request, in either order.** The form and quick
  grading report a changed state, then save (`$leftopen`); the batch action saves, then reports the
  state, changed or not (`$stoodby`, `take_back_save()`), and so does a marker's own page when its save changes the
  overall state. Both memos last one request, and only a save (`STANDS_SAVED`) is ever taken back.
- **In 5.2 quick grading saves the grade for every row it touches, and `submission_graded` fires.** 5.3 saves it only when
  the grade or the state changed, so these two exist on this branch alone:
    - an allocation: `marker_updated` follows the save and takes it back (`marker_changed()`). The form fires it before the
      save, so a mark kept in the form with another marker answers. Known limit: taking a marker off without naming
      another fires nothing, and quick grading then answers the work;
    - a marker's own mark, stored after the save, or their own state in a batch, stored just before it:
      `marking_progress::meaning_of_save()` tells it from the marks this hand-in has.
- **Known limits of 5.2, where core reports two acts alike.** Where they cannot be told apart the work keeps waiting,
  because a list that loses work is the worse error; a state past marking or another value always ends the wait.
    - A marker who keeps the agreed grade is heard only once every marker has marked the new hand-in (manual) or has a mark
      of any hand-in (maximum, average).
    - Under maximum and average, a new mark that leaves the agreed grade at its value waits when the marker saves it as
      "Not marked" or "In marking" and the state of the work follows: a marker who only sets that state sends the same
      events. "Marking completed" answers.
    - One quick grading save that changes a comment and the marker counts as the allocation.
    - Wrongly answered: under the manual method, a marker who corrects their own mark in quick grading after every mark was
      in is taken for one who agrees.
- **The grade history cannot replace `markvalue`.** Core pushes nothing to the gradebook before the
  release, and marker allocation needs marking workflow, so the history is empty exactly there; under
  anonymous marking it is empty and `submission_graded` never fires. `team_cycles` still reads it for
  work handed in *before* the old team's answer, where a new mark opens a cycle, by value and
  grader; with no history, the recorded answer stands and nothing opens. Quick grading and the
  grading form write the saving teacher as the grader whatever was changed there, so an old mark whose release is
  taken back, saved again that way and released again reads as a new one.
- **Without marking workflow the date decides**, event or not: core moves it only on a save there.
  A null `markvalue` means no earlier mark is known, and the date decides too. Known limit: under
  anonymous marking, a mark kept as it was with no change of state stays waiting until a later state.
- **A reader asks the ledger whether a hand-in was answered** (`timemarked`), never the grade's
  value alone: an attempt keeps its old mark when the work is handed in again. The grade's date is
  read only where no earlier mark is known (`marking_progress::is_agreed()`), for marks core reports late. A marker's
  own mark counts from the hand-in on; only their save moves `assign_mark.timemodified`.
- **It also keeps its marker.** `stamp_allocation_for_user()` skips an answered row that had
  one, on single-marker activities as decision D1 does on multi-marking ones: `allocmarkerid`
  follows core's allocation only while the row is open. The writer reads the marker again when
  a withdrawn mark opens the row.
- **Group changes move rows, not dates.** `group_member_added` /
  `group_member_removed` run `submission_ledger::reattribute_user()` for the
  one user; `group_deleted` queues one `reattribute_users` task for the
  course and group (core's duplicate check), which walks the users whose rows
  reported under the group in pages, with no ceiling.

## Anonymous marking (`local/grading/anonymity.php`)

`anonymity` is the one rule for naming a student: it mirrors
`assign::is_blind_marking()` and `assign::fullname()`, so without
`mod/assign:viewblinddetails` a viewer gets "Participant N" until the
identities are revealed.

- **A surface that names a student goes through `anonymity::identities()`**,
  never `fullname()` on a ledger row. An anonymous row carries `userid` 0 and
  the number in `blindid`; a named one the other way round. No other field may
  carry the id.
- **A search, a sort or a filter over `{user}` leaves out the activities of
  `anonymity::hidden_in_course()`**, tie-breaks included: a match or a position
  names the student as well as a column does.
- **Grade links name the student through `graderUrl()` and
  `grader_filters::open()`.** Under anonymity a user id is refused, even beside
  a valid number: any answer that depends on both says whose number it is.
- **A grade link is drawn by `components/GradeLink`**, never by hand: a gated
  one posts the session key to `pages/open_grader.php`, which changes nothing
  for any other request. No address carries the key (`js_php_lockstep_test`).
- Missing numbers are created here, for the listed rows, under a lock. Core's
  `get_uniqueid_for_user()` writes `$SESSION->activegroup`, which a service
  declared `readonlysession` must not, and numbers the whole class.
- Groups stay visible, because core shows them under anonymous marking.

## Refused activities (`local/grading/activity_access.php`)

The plugin's capabilities are per course. A list of submissions, and anything
that opens one, also leaves out the activities `activity_access` says are
refused to the viewer, before it counts (owner decision, 2026-12-23: only an
explicit refusal, what the course gives and the activity takes, or a hidden
activity). Whoever lacks `mod/assign:grade` in the course is refused nothing.
The figures about a whole class still count those submissions, and the README
says so: the totals of the block, of the dashboard and at the top of the course
report (the class rollup), and the report's academic-days strip.

## Submission-status scope (submitted-only)

Only `assign_submission.status = 'submitted'` counts toward the SLA. `draft`
(saved, not submitted), `new`, and `reopened` are awaiting the *student*, not
the teacher, so they must never enter pending counts, response time, score,
compliance, or trend. The ledger still **stores** every status (the row
transitions new→draft→submitted on later events, and drafts must exist to be
displayed) — filtering is **read-time only**.

[`classes/local/sla/submission_status.php`](classes/local/sla/submission_status.php)
is the single source of truth (`SUBMITTED`/`DRAFT`/`REOPENED`/`NEW`, mirroring
mod_assign's `ASSIGN_SUBMISSION_STATUS_*`). Every SLA read binds
`submissionstatus = :substatus`. When adding a new query over
`block_feedback_tracker_sub`, add that filter — the existing sites are
`rollup_service` (pending / graded / trend), `pending_recomputer`,
`responsiveness_calculator` (momentum), `site_stats_service`, `trend_service`,
`submission_browser` (behind `get_pending_submissions` and
`get_graded_submissions`), `get_grader_priority_list` and
`get_academic_days`. The `idx_status_graded (submissionstatus, timegraded)`
and `idx_status_cur_graded` indexes cover them.

Drafts are surfaced read-only and de-emphasised (report + drilldown only) via
`get_pending_submissions`' optional `status` param (`submitted` default |
`draft`); they never reach the block/dashboard counts.

## Calendar engine conventions

- **Day of the week is ISO, counted from Monday as 0**, everywhere the plugin
  stores or tests it (`{block_feedback_tracker_chours}.dayofweek`,
  `calendar::is_weekend()`, the weekend mask). Derive it with
  `(int) $date->format('N') - 1`, never `format('w')`, whose 0 is Sunday:
  that mistake shifted the whole weekend by a day in `paused_aggregator` once,
  and a test over whole weeks cannot see it.
- **Stored minutes since midnight are wall-clock time** (business hours and
  the window of a sub-day optional day). Build an instant from the day's local
  midnight with `modify('+N minutes')`, never `midnight + N * 60`: on a DST
  day the second is an hour off. Pinned by
  `academic_time_test::test_business_hours_are_wall_clock_on_dst_days()` and
  `upcoming_pauses_test::test_subday_event_is_wall_clock_on_a_dst_day()`.
- A manual pause's reason slug comes from its scope through
  `pause_lookup::reason_for_scope()`, the one mapping; each slug has a
  `pause_reason_*` string.
- The setting `show_paused_today_indicator` switches the upcoming
  scheduled-pause notice on the block, dashboard and report. The key keeps an
  older name for what it controls; its strings describe the notice.

## Data reset and privacy

- The data reset (`block_feedback_tracker_reset_data()` in `lib.php`,
  behind `pages/reset.php` and `cli/reset.php`) deletes the ledger, slot, rollup,
  trend, site and queue rows and bumps `calver`. It keeps the calendar
  configuration and the recompute audit log, where it records itself.
- The allocated marker (`allocmarkerid` on the ledger) is a data subject of
  its own: the privacy provider finds, exports and, on an erasure request,
  clears it while the student's row stays. `submission_ledger::delete_for_user()`
  (account deletion) keeps it, as core keeps
  the allocation row in {assign_allocated_marker}.
- The per-slot table `block_feedback_tracker_alloc` (multi-marking, written
  only by `local\sla\slot_ledger`) holds two data subjects: the student
  (`userid`) and the marker (`marker`). Every path that deletes ledger rows
  deletes their slot rows in the same place (`slot_cleanup_test` pins the
  paths); a new ledger delete path must do the same. Erasing a marker deletes
  the rows where they marked; deleting a marker's account keeps them, as for
  `allocmarkerid`. On 5.2 the `slots` reconcile sweep, not an event, closes a
  removed marker's slot and stamps each completion (core reports neither).

## Backup and restore (`backup/moodle2/`)

`block_feedback_tracker/backup_ledger` decides what a course backup carries:
nothing (`rederive`, the default) or, in backups with user data, every
`_sub` and `_alloc` row of the course (`full`). The restore follows the file,
and every restore queues `task\rederive_course`, which walks the course's
submissions through `backfill_history::dispatch_course_chunk()`.

- **Core restores the course's blocks before its activities**, so the
  restore step parks each row in `backup_ids_temp` and writes it in its
  `after_restore()`, once the ids map. Don't move the writes into the
  `process_*()` methods: no activity has a new id there.
- **A new column** goes into `SUB_FIELDS` / `ALLOC_FIELDS`
  (`backup_restore_test` pins them to `install.xml`), and a new column that
  holds a user, group or activity id is mapped in `after_restore()` as well.
  The rule dates are moved with `apply_date_offset()`; every other instant is
  when something happened and is kept.

## Files `moodle-plugin-ci validate` parses

`validate` bootstraps core in its own process and, on 5.2, dies with a PHP
fatal over any member declared with two or more modifiers (`private static`,
`public static`) in the files it parses itself: for this block,
`block_feedback_tracker.php`, `db/upgrade.php` and
`lang/en/block_feedback_tracker.php`. Keep single-modifier members there, and
put static state in a `classes/local/` helper.

## MUC caches

Keys must avoid characters that are unsafe in file paths (no `:`).
Convention used in this plugin: `"{calver}_{<id>}"`. The `calver` site
setting is bumped on every calendar-affecting save, so a stale entry is never
read again. It is not removed either: `calendar_effective_day` and
`pause_windows_by_course` have no `ttl`, so every calendar change also purges
both definitions (the calendar observer, and `lib.php`'s invalidate and reset
functions); a new calver-keyed application cache needs the same purge at the
same three places.

## Mustache templates

Every `templates/*.mustache` file must include an `Example context (json):`
block in its docblock. The Mustache lint renders the template against
that context and validates the resulting HTML.

```mustache
{{!
    @template    block_feedback_tracker/my_template

    Description.

    Context variables required:
    * field   Type   What it represents

    Example context (json):
    {
        "field": "example value"
    }
}}
<div>{{field}}</div>
```

When a template renders a table whose `<thead><tr>{{#cols}}<th>...</th>{{/cols}}</tr></thead>`
loop would produce empty `<tr></tr>` with empty cols, the example context
**must** supply non-empty cols — otherwise the HTML validator rejects the
preview render.

For raw HTML insertion (form HTML from `moodleform::render()`), use
triple-stash: `{{{form_html}}}`.

## Renderables

Server-side rendering uses the `templatable` + Mustache pattern, **not**
inline `html_writer`:

```php
class my_renderable implements \renderable, \templatable {
    public function export_for_template(\renderer_base $output): array {
        return [...];
    }
}

// In the renderer:
protected function render_my_renderable(my_renderable $r): string {
    return $this->render_from_template('block_feedback_tracker/my_template',
        $r->export_for_template($this));
}
```

**Zero `html_writer` calls** in plugin code. The only exceptions are
moodleform's own internal markup (which Moodle controls).

`classes/output/renderer.php` has no render methods today: the block's card
UI is the Preact app, and `pages/` render their templates through
`$OUTPUT->render_from_template()`. The class stays because
`block_feedback_tracker.php` calls `$this->page->get_renderer()`, which throws
without one.

## Web services

- All function classes under `classes/external/` extend
  `\core_external\external_api`
- Function parameters: `execute_parameters()` returns an
  `external_function_parameters`
- Return shape: `execute_returns()` returns an `external_single_structure`
- Every read function calls `validate_context()` and authorises the caller:
  with `require_capability()` for a course-scoped read, and through
  `local\sla\dashboard_scope` for the cross-course ones (`get_dashboard`,
  `get_grader_priority_list`, `get_insights`), which filter to the courses the
  user teaches. Every write function checks a capability and fires an event.
- Don't call WS classes from within `block_base::get_content()`: the WS's
  `validate_context()` runs `$PAGE->reset_theme_and_output()` (which puts
  `$COURSE` back to the site course and clears the page's course and
  context), `require_login()` and `$PAGE->set_context()`, rewriting the state
  of the page being rendered. Use a separate data-loading helper (e.g.
  `responsiveness_payload::for_course()`) that both the WS and the block call
  directly.
- `get_dashboard`'s per-course return shape is read key-by-key by
  `aggregate()` in `amd/src/lib/aggregate.js`; a field `aggregate()` reads but
  the WS omits silently becomes `null` (no error). Keep them in sync and bump
  the WS `CACHE_KEY_VERSION` on any shape change. A WS that emits localised
  strings (e.g. `get_insights`) must also include `current_language()` in its key.
- Registering a new function in `db/services.php` requires a `version.php`
  bump — services install only on upgrade.
- Full-page surfaces (`teacher_dashboard.php`, `pending_report.php`) ship a
  null-data bootstrap (i18n + config + prefs + URL params only) and fetch via
  WS after mount, main content first. Never call
  `responsiveness_payload::for_course()` synchronously from a page — it builds
  per-group trend/peer/activity data; when only headline numbers are needed,
  read the rollup columns directly (see `get_report_scopes`).
- Per-course group visibility has one decision point:
  `local\sla\group_access::visible_group_ids()` — `null` = unrestricted, `[]` =
  nothing visible (short-circuit), `int[]` = whitelist that **never** includes
  groupid 0 ("ungrouped" is unrestricted-only). Don't reimplement.
- A service that names a group asks `group_access::unnamed_group_ids()` too: a
  group core hides from the viewer is shown by its number
  (`responsiveness_payload::fallback_group_name()`), its order included. The
  figures and rows of that group stay, unrestricted or not. Every file that reads
  group records asks it or has its reason in `hidden_group_names_test`.
- A cached answer built from what a viewer may see carries that in its key
  (`dashboard_scope::digest()`, or `responsiveness_payload::groups_stamp()`,
  which covers the names too and which the browser's kept pages use), or it
  outlives a lost course, group or name.

## Capability checks

- Always pass an explicit `\context` — never rely on `$PAGE->context`
- `has_capability('mod/assign:grade', $context, $userid)` respects the
  user's **real** role assignments, not Moodle's "Switch role to..."
  temporary state — useful for filtering role-switched test submissions
- `get_user_capability_course($cap, $uid, $doanything, ...)`: the 3rd arg
  is **`$doanything`** (not "onlyactive"), so it returns *every* course for
  a site admin. To scope an admin like a normal teacher, enumerate with
  `enrol_get_users_courses($uid, true)` and filter with
  `has_capability($cap, $ctx, $uid, false)` (doanything off). The dashboard
  read-path scope lives in `classes/local/sla/dashboard_scope.php`.

## Install / upgrade guards

Any function called from a setting's `set_updatedcallback` (the most common
trigger: `block_feedback_tracker_invalidate_rollups`) must short-circuit
while the plugin is bootstrapping. Otherwise `admin_apply_default_settings()`
runs the callback **before** the plugin's MUC stores are registered, and
cache calls fail with a `debugging()` notice that breaks `phpunit
--fail-on-warning`.

The canonical guard is in [`lib.php`](lib.php):
`block_feedback_tracker_is_bootstrapping()`, combining three checks:

1. `during_initial_install()` — first-run Moodle install.
2. `!empty($CFG->upgraderunning)` — any plugin install/upgrade (including
   `admin/tool/phpunit/cli/util.php --install`).
3. `!$DB->get_manager()->table_exists('block_feedback_tracker_group')` —
   belt-and-suspenders for partial installs / restored backups.

## PHPUnit tests

- Every test file in `tests/<area>/<thing>_test.php`
- Class: `block_feedback_tracker\<namespace>\<thing>_test extends \advanced_testcase`
- `@covers \block_feedback_tracker\...` annotation on the class docblock
- Call `$this->resetAfterTest()` in every test that touches the DB
- DB rows from `$DB->get_records()` and `getDataGenerator()->create_*()`
  return **string** ids under both drivers. Cast to `(int)` when passing
  to typed-int method signatures, e.g.
  `submission_ledger::upsert_for_cm_user_attempt((int) $cm->id, (int) $student->id, 0)`.
- `submission_graded` events must be constructed via
  `\mod_assign\event\submission_graded::create_from_grade($assigninst, $grade)` —
  direct `::create()` throws `cannot be called directly`. Requires
  `require_once($CFG->dirroot . '/mod/assign/locallib.php')` + instantiating
  `new \assign($context, $cm, $course)`.
- `submission_ledger::upsert_for_cm_user_attempt()` requires an existing
  `{assign_submission}` row — without one it returns `null` and creates
  no ledger row.
- `assertContains` is strict (`===`) by default. When asserting against
  DB-derived arrays (which carry string ids), normalise the haystack:
  `array_map('intval', $contextlist->get_contextids())`.
- **A race between two writers is testable with one connection.**
  `tests/local/sla/concurrent_insert_test.php` replaces `$DB` with a PHPUnit
  mock of the live driver class carrying the real instance's state (the open
  connection included), which answers the chosen calls of one read method with
  nothing and runs everything else for real, so the insert that follows
  collides with a row the test wrote first. It needs
  `preventResetByRollback()` (on PostgreSQL a collision aborts the test's
  wrapping transaction) and a stubbed `dispose()`. Reuse it for any other
  read-then-insert writer rather than calling a race untestable.
- **Suite-level guards** — each fails on a change no single-feature test sees:
  `process_memos_test` (a static memo added in `classes/` must also be reset by
  `process_memos::reset()`), `ci_matrix_test` (the branches of
  `$plugin->supported` and the jobs of `.github/workflows/ci.yml` are the same
  set; skipped in a release archive, which has no `.github`),
  `upgrade_test::test_no_savepoint_is_ahead_of_version_php`,
  `vendor_bundle_test` (see *Vendor layout*) and `stylesheet_contract_test`
  (see *Component conventions*).

### Clock-dependent tests — the width rule

This defect class has shipped twice in `gradebook_response_test.php` alone
(`0026f08`, then the marker-clock test on 2026-08-27), and push-triggered CI
structurally cannot catch a window that only opens on a Sunday night. The rules
below are what stops a third.

- **A fixture anchored to `time()` must span a whole number of weeks.** The
  academic-time engine counts only business hours, so what an interval is worth
  depends on which weekday the suite runs — and the longest business-hour-free
  stretch is Friday 18:00 to Monday 08:00 UTC, **62 hours**. Any window shorter
  than that collapses to zero effective hours somewhere in the weekend, and an
  assertion resting on it flips. A width of exactly `7 * 86400` is immune: the
  partial head day and the partial tail day are the same weekday and their two
  fragments sum to one whole day of it, so the window covers every weekday once
  whatever the hour, and is worth a constant **50.0 hours** — five ten-hour
  days under the Mon-Fri 08:00-18:00 that `db/install.php` seeds. Measured over
  2688 phases spanning four weeks: a 2-day window fails 14.25 h every week, a
  7-day window never, with min and max both exactly 50.00. **8 days is not
  safe** — its minimum is also 50.00 but its maximum is 60.00, so it is not
  invariant, and 1 day is dead for 38.25 h a week.
- **Two techniques exist and only one fits any given test.** When BOTH ends of
  the interval are fixture-controlled, pin an absolute instant:
  `recent_weekday_at($hour)` in `grading_cycle_test.php` returns last Tuesday at
  a given hour UTC. When the far end is `time()` — anything measured against
  "now", such as `allochours` on a row the activity has not graded — pinning an
  instant settles nothing, and only the width rule works. Freezing the clock is
  not on the table: the plugin calls bare `time()` in over a hundred places and never goes
  through `\core\clock`, so `mock_clock_with_frozen()` would leave every plugin
  computation reading the real one.
- **A test that asserts an hours figure must set the working hours itself.**
  In `gradebook_response_test.php`, `seed_calendar()` switches
  `enablebusinesshours` on but leaves the `{block_feedback_tracker_chours}` rows
  `db/install.php` seeded, so the width of a working day would arrive silently
  from the install defaults; call `seed_business_hours()`, which deletes those
  rows and inserts the test's own. `grading_cycle_test.php`'s `seed_calendar()`
  does both. Delete before inserting: `business_hours_lookup` unions every row
  of a weekday, so a test's own hours added beside the installed ones only
  ever widen the day. (Several other suites insert the installed hours again
  beside them, which changes nothing.) Tests asserting only on closure instants
  do not need any of this.
- **Assert the figure, not only the band or the direction.** An
  `assertNotEquals` between two business-hours measures passes for free whenever
  the calendar makes them coincide — precisely the weekend case the width rule
  exists to prevent — and a bare inequality survives any regression that stops a
  clock somewhere short of now. Name the expected number beside it
  (`assertEqualsWithDelta(50.0, ...)`) so a future drift in the window shows up
  as a wrong figure instead of silently re-banding.
- **Read the closed value through the same entry point production uses.**
  `elapsed_effective_hours()` takes a fast path that `elapsed_with_audit()` does
  not; comparing one against the other puts the two sides of an assertion on
  different code paths for no benefit, since the audit trail is discarded.
- **A green local run proves nothing here.** Verify by construction — sweep the
  phases of a full week and check the invariant holds at every one — not by
  re-running once and seeing green on a Wednesday.

## Behat scenarios

Features under `tests/behat/` **actually run in CI** on every runtime
PHP × DB leg (they were dormant while the old catalyst snapshot workflow
had `disable_behat`); a failing scenario uploads a faildump artifact.

- Multi-line text into fields: use the `... to multiline:` step + PyString,
  not `\n` escapes in a quoted string (Behat treats `\n` as literal).
- `I press "Save changes"` matches moodleform's default submit-button label
  (`add_action_buttons(false)` with no second arg).
- Mink matches field labels by **substring** (`contains()`): a bare
  locator like "Language" also matches "Preferred language". Scope lookups
  to a container — `I set the field "X" in the "Section name" "fieldset"
  to "Y"` — whenever the page may carry similar labels.
- `tests/generator/behat_block_feedback_tracker_generator.php` gives scenarios
  one entity, `the following "block_feedback_tracker > site days" exist`: rows
  of `{block_feedback_tracker_site}` with a required `daysago`, counted back
  from today in `calendar::timezone()`, the zone `get_school_comparison`
  measures its window in. Add further entities there rather than a custom step.
- `vendor_bundle_smoke.feature` opens every surface that loads the Preact
  bundle (the block, the teacher dashboard, the pending report, the score
  simulator and `spike_react.php`) and fails when one renders no Preact tree:
  run it after any change to the bundle or to `vendor_bundle`.
- A **new** `.feature` file is invisible to a stack until its behat config is
  refreshed (`admin/tool/behat/cli/util.php --enable`, or `mdl behat-init`);
  editing an existing one needs nothing.

## Settings (settings.php) reset pattern

- Per-form-write settings carry `set_updatedcallback('block_feedback_tracker_invalidate_rollups')`
- The five score weights do **not** chain through any normalisation
  callback. Normalisation happens at read time in
  `responsiveness_calculator::load_weights()`, not at save time —
  save-time normalisation races with `admin_apply_default_settings()`
  and corrupts values mid-install.
- Default-ON checkboxes: never read with `get_config(...) ?: 1` — the
  stored off-state is the string `'0'`, which is falsy, so the toggle can
  never turn off. Treat unset (`false`/`null`) as the default and only an
  explicit `'0'` as off (pattern: `bootstrap::config_bundle()`'s
  `show_peer_context` read).
- The three cutoff triples (`bucket_thresholds_days`, `bucket_thresholds_eff`,
  `score_thresholds_band`) are `local\admin\thresholds_setting`s: three
  numbers, none below 0 (and none above 100 for the score bands), strictly
  ascending (buckets) or descending (score bands). `settings.php` builds each
  from its entry in `thresholds_setting::SETTINGS` (default, order, range), and
  `thresholds_setting_test` fails if the page builds one any other way. The parsers
  (`bucket::parse_thresholds_eff()` / `parse_thresholds_days()`,
  `responsiveness_calculator::parse_thresholds_band()`) stay tolerant of any
  stored value, so one saved before the setting validated it still parses.

## Score formula

Normalisation is **read-time only**, in two steps. `load_weights()`
rescales the stored values to sum 1.0 only when their sum is outside
`[0.95, 1.05]`; `effective_weights()` then drops the terms with no data and
rescales the rest to sum exactly 1.0, whatever the sum was. Stored values are
kept as the admin typed them. The simulator starts from `load_weights()`
(through `bootstrap::config_bundle()`), so it shows the weights the rollup
uses.

## Dashboard display conventions (trend, medians, sparkline)

`trend_pct_30d` (% change in median effective hours, **negative = faster**) is
shown as **speed** on every surface: faster = `▲` green, slower = `▼` red,
`|pct| < 2` = `→` muted; magnitude is **unsigned** (direction = arrow + colour
+ word, never `+/−`). The only classifier is
[`amd/src/lib/trend.js`](amd/src/lib/trend.js) (`classifySpeed` /
`speedLabel`), used by `TrendRow` / `ResponsivenessHero` /
`ResponsivenessHeroSlim` / the simulator; route any new trend display through
it rather than deriving the sign again.

**Median families — never conflate:** `median_eff_h` is graded-only and feeds
the **score** (don't repurpose it for display). `cur_median_eff_h` /
`cur_median_raw_h` (hours) and `cur_median_eff_days` / `cur_median_perc_days`
(date-based day counts) are graded ∪ currently-pending medians that drive the
**display** headline. The `display_time_unit` setting ('hours' |
'business_days') only selects which family the UI shows (`usesDays(config)` in
`lib/format.js`) — both are always computed by the rollup, so the toggle is
display-only, no recompute. Day counts come from
`local\calendar\day_counter` (day boundaries crossed, time-of-day ignored;
business days skip weekend/holiday/recess) — **never** derive days by dividing
hours. Per-submission rows get `effective_days`/`perceived_days` at read time
(`submission_browser`, `get_grader_priority_list`).

The block renders once, as a Preact app (`block_app.js` → `BlockView` →
`GroupCard` → `TrendRow`); without JavaScript its `<noscript>` shows only the
empty-state hint. The sparkline is `amd/src/components/Sparkline.js` alone, on
a **speed** Y axis: fewer hours = higher, green "desired-speed" zone anchored
at the top.

**Band slug ≠ visible label:** the slugs `excellent/good/regular/critical/pending/nodata`
and the `bft-*-tone-<slug>` CSS classes are frozen identifiers; relabel a band by editing
only its `band_*` lang string (e.g. `regular` → "Up Next" / "Atenção", `critical` →
"Priority" / "Prioridade"). Labels resolve via literal switches, so no code change is needed.

Two vocabularies share these slugs: the **score** gauge shows the `band_*` strings
(Excelente / Bom / …); **pending/priority** surfaces (group-card stat tiles,
`PriorityCard`) show the `card_pending` / `card_overgoal` / `card_critical` trio
(Aguardando / Atenção / Prioridade). To fix a pending-surface label, remap the slug
to a `card_*` string in that component (e.g. `PriorityCard::priorityLabel`) — never
relabel `band_*` globally, which would change the score gauge too.

**Count formatting (thousands separator):** every integer submission count is
grouped with the active language's separator — `numfmt::count()`
([`classes/local/output/numfmt.php`](classes/local/output/numfmt.php)) in PHP,
`formatCount()` in [`amd/src/lib/format.js`](amd/src/lib/format.js) in JS. The
separator is `langconfig`'s `thousandssep` (comma in en, dot in pt_br): the PHP
helper reads it directly; the JS helper is fed it via
`bootstrap::config_bundle()` → `config.thousandssep`. Each `*_app.js`
entrypoint pins the page's number and date context once, before it renders:
`setGroupingSeparator(config.thousandssep)`, `setDecimalSeparator(config.decsep)`
and `setDateContext(config.locale, config.timezone)` (never read these inside a
component). Both count helpers coerce non-numeric input to `0`, so they take
**integer counts only**: never feed them an already-formatted string or an
hours/%/score value (hours and fractions go through `formatHours` /
`formatDecimal`, which use the decimal separator). `Counts.js` stays
**generic** (its `value` may be a pre-formatted metric string like `"8.4 h"`),
so the caller formats, not the component. Hours/percent/score/dates are
deliberately left ungrouped.

**Site benchmarks (school comparison).** The teacher dashboard ends with
`amd/src/components/SchoolComparison.js`: the site-wide daily series of
`get_school_comparison` as a table (newest day first) under a compact median
sparkline, for a 7, 30 or 90-day window. Its gate is one helper,
`bootstrap::can_view_school_comparison()`
(`block/feedback_tracker:viewschoolcomparison` at system context, the check the
web service makes on every call). It feeds `config.school_comparison` in
`config_bundle()`, which is the only thing `DashboardView` reads to render the
section, and it decides whether `dashboard_i18n()` ships the
`dashboard_comparison_*` strings at all; don't add another check of the
capability on the page side. The section is collapsed on load and fetches only
when opened, then keeps each window's rows for the page load; a request counter
stops a slow answer for an abandoned window from changing the loading or error
state. The site table stores hours only, so the section stays in business hours
when `display_time_unit` is business days and says so in a note (days are never
derived from hours). Its day column comes from `formatYmd()` in `lib/format.js`,
which formats the YYYYMMDD key in UTC in the user's locale: the key is a
calendar day the server already resolved, and passing it through the user's time
zone would move it by a day far from UTC.

## React conventions

Moodle 4.5 and 5.1 don't ship React. The plugin vendors **Preact + htm**
(API-compatible with React, no JSX build step) and exposes them through
a single AMD shim. **Every branch keeps Preact while `MOODLE_405_STABLE` is
supported** (Moodle 4.5 LTS security support runs to October 2027), even the
5.2+ branches whose core ships React: one JS tree on every branch is what lets
a UI fix merge or cherry-pick from `main` to 501 and 405 unchanged. The shim
hides where Preact comes from; it does not make a move to core React a
shim-only change (see *Forward migration*).

### Vendor layout

- Vendored UMD code lives in [`js/vendor/`](js/vendor/), **never** under
  `amd/`. Moodle's grunt only globs `amd/src/**/*.js`, so anything in
  `js/vendor/` is left alone by ESLint and Babel.
- The bundle is Preact **10.29.8** + htm **3.1.1**,
  `js/vendor/bft-vendor-10.29.8-3.1.1.min.js`. Its file name is spelt in one
  PHP place only, `local\output\vendor_bundle::FILENAME`; the block and every
  page that mounts a Preact root call `vendor_bundle::load($PAGE)`, which adds
  it to `<head>` (`$PAGE->requires->js(..., $inhead = true)`) so its globals
  are set before the AMD loader resolves any module. Never write the file name
  or a hand-rolled `requires->js()` for it anywhere else.
- Declared in [`thirdpartylibs.xml`](thirdpartylibs.xml) (three library
  entries, all pointing to the single concatenated bundle, with the SHA-384
  values as XML comments). [`js/vendor/README.md`](js/vendor/README.md) holds
  the hashes and the script that rebuilds the bundle for a new version.
- `tests/local/output/vendor_bundle_test.php` fails when the named file is
  missing, when another bundle ships beside it, when any other PHP file outside
  `tests/` spells a bundle name, when `thirdpartylibs.xml` names another file
  or version, or when the file's hash differs from the README's. So an update
  touches `FILENAME`, the README tables and `thirdpartylibs.xml` together, and
  `vendor_bundle_smoke.feature` then proves every surface still renders.
- The bundle is wrapped in an outer IIFE that shadows `define`, forcing
  the upstream UMDs to take their global-script branch instead of
  registering as anonymous AMD modules.

### AMD shim ([`amd/src/lib/preact.js`](amd/src/lib/preact.js))

The only file that reads `window.bftPreact` / `window.bftPreactHooks` /
`window.bftHtm`. Every component imports through it:

```js
import {html, useState} from 'block_feedback_tracker/lib/preact';
```

Never import from a `preact` / `react` specifier (that path doesn't
exist) and never reach for `window.bft*` directly outside the shim.

### Markup syntax

`htm` tagged templates — no JSX, no Babel preset:

```js
return html`
    <div class="bft-card">
        <${ScoreGauge} score=${score} band=${band} />
        ${items.map((it) => html`<span key=${it.id}>${it.label}</span>`)}
    </div>
`;
```

Component references use `<${ComponentName}>`. Children that are
arrays must carry a `key` attribute (Preact's reconciliation rule).

ESLint caps `amd/src/**` lines at **132** (`max-len`); when an htm element's
attributes push a line over, break the child/label onto its own line or grunt fails.

CI runs `grunt --max-lint-warnings 0`, so **every ESLint warning fails the
build** — there is no warning tier. The rules that bite this codebase:
`no-nested-ternary` (unwind into `if`/`else` or a lookup map — see
`lib/trend.js` `TONEARROWS`/`TONECOLOURS`; don't nest `? :`),
`complexity` (max 20 — the large orchestrator views/components carry a
documented `// eslint-disable-next-line complexity` with a refactor-pending
note rather than a silent disable), `camelcase` (WS payload keys like
`overall_score`/`total_pending` must be quoted string literals, not bare
identifiers), and `promise/always-return` (every `.then()` returns a value;
non-critical fetches use `.catch(() => null)`). Run
`mdl ci moodle-block_feedback_tracker --only grunt` before pushing — it is
the CI gate verbatim, and unlike a bare `eslint --fix` it corrects nothing,
so the mechanical offenders (spacing, `async()`) are fixed by hand here.

### Component conventions

- Files in `amd/src/components/*.js` are default-exported function
  components. One component per file. PascalCase filenames match the
  component name.
- Components are **stateless** unless local state is genuinely needed.
  Where state is required, use hooks from the shim
  (`useState`, `useEffect`, `useReducer`, etc.).
- Props match the **existing** payload shape from
  `responsiveness_payload::group_payload()`, so a component takes a card
  straight from the web service without transforms. Don't invent new keys.
- CSS classes are `bft-*` BEM from [`styles.css`](styles.css). No
  inline styles except SVG geometry attributes (cx, r, viewBox, etc.).
- Band slugs and their light-mode colours are defined in
  [`amd/src/lib/bands.js`](amd/src/lib/bands.js) (`BAND_COLOURS`).
  `colourFor(band)` returns the band's `--bft-band-<slug>-fg` token from
  `styles.css`, with the `BAND_COLOURS` value as the fallback, so inline
  colours follow the theme into dark mode. The light `-fg` tokens equal
  `BAND_COLOURS` except `nodata` (darker, to pass as text);
  `tests/lockstep/stylesheet_contract_test.php` pins that, the per-band
  classes the JS builds (`bft-badge-`, `bft-rh-tone-`,
  `bft-overall-score-tone-`, `bft-sim-tone-`) and that every `--bft-*` token
  read is declared.
- Colour tokens in `styles.css` are declared on `body` (so core's modals and
  anything else appended to `document.body` see them, and body sees the
  `--bs-*` set wherever the theme puts `data-bs-theme`), with a dark-mode
  rule anchored at body (`body[data-bs-theme="dark"], [data-bs-theme="dark"] body`),
  so a dark navbar deeper in the page does not match. Colours that sit under white
  text use the `-fill` tokens, which keep their value in both modes. Every
  text colour keeps at least 4.5:1 against the surfaces it is painted on, in
  both modes.
- **Don't dim text with `opacity`:** it fades a label and its background
  together, which is how three labels fell under 4.5:1. A dimmed or disabled
  state (`:disabled`, or a class ending in `-dim`, `-off`, `-busy`,
  `-disabled` or `-muted`) declares its own text colour instead, and a glyph
  that is the only sign of what a control does (the drill-down's sort arrow)
  sets its own colour and background for 3:1, since plugin CSS cannot rely on
  beating the theme's rules around it. `tests/lockstep/stylesheet_contract_test.php`
  enforces all three: an opacity below 1 is allowed only on the selectors
  listed in `DECORATIVE_OPACITY` (non-text decoration) and on keyframe steps; a
  dimmed or disabled state must declare a colour keeping 4.5:1 on its
  background; and each glyph in `INDICATORS` (add new ones there) must own a
  colour and background pair of 3:1. Both ratios are measured on the
  light-mode literal fallbacks. Dark mode rests on the theme's `--bs-*` values,
  which no static test can resolve; check it in the browser.

### Mount-point convention

Entrypoints find their roots via a `data-bft-<role>-root` attribute and
mount each one found. The block itself allows one instance per page
(`block_base::instance_allow_multiple()` is false), but mounting every root
costs nothing and keeps each entrypoint free of that assumption:

```js
document.querySelectorAll('[data-bft-spike-root]').forEach((el) => {
    render(html`<${App} />`, el);
});
```

### Idempotent init

Mirror the existing pattern from
[`amd/src/block_app.js`](amd/src/block_app.js):

```js
export const init = () => {
    if (window.bftXxxInitDone) { return; }
    window.bftXxxInitDone = true;
    // ...
};
```

### Web-service calls

Always through [`amd/src/lib/api.js`](amd/src/lib/api.js) — one named
export per WS a view calls (a service no view calls has no wrapper). An
application error goes through `core/notification.exception()` and is
re-thrown; a connectivity failure (no Moodle `errorcode`, or the browser
offline) is tagged `bftNetwork` and re-thrown **without** a toast, so the view
can show its inline retry notice. Don't call `Ajax.call([...])` inline in a
component.

`Ajax.call([...])[0]` resolves a **jQuery promise** — it has `.then()` /
`.catch()` but **no native `.finally()`**. `api.js::call()` wraps the
result in `Promise.resolve(...)` so callers can chain `.finally()` (e.g.
a mount-time loader) without `TypeError: finally is not a function`.

### Build artefacts

Every new `amd/src/**/*.js` file must have its `amd/build/**/*.min.js`
counterpart committed in the same PR. Build with
`mdl grunt m502 blocks/feedback_tracker`.

`amd/build/**` is **tracked** in git (not gitignored) — Moodle serves the
compiled bundle, not `amd/src`. When resolving a cherry-pick conflict,
never drop the `.min.js` / `.map` files; a source-only fix won't take
effect. Compiled output is branch-agnostic: `git checkout <branch> --
amd/build/...` is a valid way to restore it.

### Dev loop

- The stacks serve `amd/build/*.min.js`, not `amd/src`, even with
  `cachejs = false`: Moodle reads `amd/src` only when the `.map` beside the build
  is missing. An edit is therefore live only after
  `mdl grunt m502 blocks/feedback_tracker`, and a mutation test that skips the
  rebuild silently tests the old build.
- Visit `/blocks/feedback_tracker/pages/spike_react.php` as site admin
  (e.g. http://localhost:8501/…) for a quick smoke test of the Preact
  vendoring: it mounts six of the components (`ScoreGauge`, `Sparkline`,
  `Badge`, `Counts`, `MetricsRow`, `BreakdownPanel`), not the views.

### Forward migration (Moodle 5.2+)

Not before every supported branch is 5.2+, i.e. after `MOODLE_405_STABLE`
and `MOODLE_501_STABLE` stop taking fixes; then do it once, on every 5.2+
branch together. It is a port of the client, not a shim swap, because the
two module systems cannot see each other in either direction:

- **An AMD module cannot import `react`.** Core's React reaches the page
  through the import map (`lib/classes/output/requirements/import_map.php`),
  which RequireJS never consults, so `amd/src/lib/preact.js` cannot
  re-export it. The shim goes with the bundle.
- **A React module cannot import an AMD one.** The import map has no AMD
  key, so `components/`, `views/`, `lib/` and the four `*_app.js` entry points
  move to `js/esm/src/**/*.tsx|ts`, built into `js/esm/build/` by
  `mdl grunt` and committed like `amd/build/`. The three core services the
  client uses (`core/ajax` in `lib/api.js`, `core/notification` and
  `core_user/repository` in the dashboard and report views) go through one
  `window.require` wrapper; the reference is `block_compass`
  (`js/esm/src/amd.ts`, `docs/adr/006-react-client.md`).
- **Mounting changes.** The `*_app.js` initialisers and the bootstrap
  payloads become `{{#react}}` Mustache blocks whose props carry the payload;
  core auto-mounts every `[data-react-component]`, including the spike
  page's roots.
- **The markup changes.** htm is part of the vendored bundle, so the 177
  `html\`...\`` templates become JSX, and Preact's DOM spellings become
  React's: 422 `class=` attributes to `className`, the 7 `onInput` handlers
  re-checked against React's `onChange`.
- **The gates change.** `tsc --noEmit` becomes a gate, and leaving `amd/src`
  drops core's `jsdoc/require-jsdoc` override, so the docblock rule needs its
  own enforcement.
- **Removed:** `js/vendor/`, its `thirdpartylibs.xml` entry,
  `local\output\vendor_bundle` and its `load()` calls (the block and four
  pages), `vendor_bundle_test`; `vendor_bundle_smoke.feature` is rewritten to
  assert the React roots mounted.

Component logic, hook usage, props shapes and CSS classes carry over.

## CI workflow

The plugin uses **moodle-an-hochschulen/moodle-workflows** as a reusable
workflow. [`.github/workflows/ci.yml`](.github/workflows/ci.yml) calls it
once per supported Moodle branch (see the Commands section for what it
gates on). It runs on pushes to `main` and `MOODLE_*_STABLE`, on every pull
request and on `workflow_dispatch`, with the fleet's `concurrency` block (a
newer push supersedes a running pull-request run, never one on `main`), and
has no protected-ref gate — unlike the previous catalyst workflow, whose gate
silently **skipped every job** on pushes to unprotected refs (historical
"passing" runs on unprotected branches were skip-successes), and whose
snapshot images could not run plugin Behat at all (no chrome behat profile in
the snapshot config, no `MOODLE_START_BEHAT_SERVERS`, `behat.yml` generated
before the plugin was copied in — the reason `disable_behat` was set here for
a while).

The plugin is its **own git repo** (branch `main`) at
`~/dev/moodle-block_feedback_tracker`, a sibling of the stack checkouts
rather than a directory inside one. The stacks' branches
(`MOODLE_501_STABLE`, `MOODLE_502_STABLE`) are core's, unrelated to this
repo's; git run from a stack checkout never sees plugin changes.

`version.php` **diverges by branch on purpose**: each branch carries its own
`$plugin->version`, `requires` and `supported` (`main` and
`MOODLE_502_STABLE`: 5.2; `MOODLE_501_STABLE`: 5.1; `MOODLE_405_STABLE`: 4.5). A fix lands on `main`
and is merged or cherry-picked into the other branches; keep each branch's own
`version.php` lines when resolving, then bump that branch's counter. Check all
five `$plugin->` lines afterwards. **`.github/workflows/ci.yml` and the
README's requirements line diverge the same way**: each branch names its own
`moodle-core-branch` in a single job.

### Debugging CI failures

- Read a failed job's raw log with
  `gh api repos/uaiblaine/moodle-block_feedback_tracker/actions/jobs/<jobid>/logs`
  (get `<jobid>` from `gh run view <runid> --json jobs`). For the MAH
  reusable-workflow jobs `gh run view --log-failed` often returns empty —
  use the API endpoint. Failures cluster in the "Static checks" job
  (phplint/phpcs/phpdoc/grunt/leftover) since runtime legs rarely break.
- **The whole gate runs locally — don't push to find out whether phpcs
  passes.** The repo dir is `moodle-block_feedback_tracker-502` (`MOODLE_502_STABLE`, 5.2); it
  mounts at `blocks/feedback_tracker` on `m502` and its twin `m502b`. This plugin's
  invocations:

  ```sh
  mdl ci moodle-block_feedback_tracker --only phpcs,phpdoc   # fast static pass
  mdl ci moodle-block_feedback_tracker --only grunt          # ESLint + Stylelint
  mdl ci moodle-block_feedback_tracker                       # full static + PHPUnit
  mdl ci moodle-block_feedback_tracker --behat               # add the Behat leg
  mdl phpunit m502 block_feedback_tracker                    # this plugin's testsuite
  mdl behat m502 @block_feedback_tracker                     # this plugin's scenarios
  mdl grunt m502 blocks/feedback_tracker                     # rebuild amd/build
  ```

- `mdl ci` defaults to the 5.1 leg (`--branch MOODLE_501_STABLE --php 8.3
  --db pgsql`) and skips Behat unless asked: for `main` pass
  `--branch MOODLE_502_STABLE --php 8.4`, or run `--matrix`. The MariaDB leg
  (`--db mariadb`) is worth a run whenever the change touches SQL.

## MDL Shield reviews

Pull request reviews by MDL Shield are **manual only**. Comment `!mdlshield review` (what is
new since the last review) or `!mdlshield review full` (the whole pull request) on a pull
request; the commands work for the repository owner and the `trusted_users` of
`.mdlshield/config.yml`, and a forced command ignores the filters and a draft's silence.
Nothing runs on its own because `include.branches` names a branch no pull request targets
(a non-empty include list is a requirement; an empty one was measured NOT to stop automatic
reviews).

- **A review is a counted resource, so ask for one on purpose.** The monthly quota is shared by every
  repository, and only a completed review uses one. The owner posts the command; a session never
  does without being told to for that pull request. Keep a pull request at or under **3,000 effective
  changed lines** (additions plus deletions after `exclude.paths`; the limit is MDL Shield's own
  and 12,000 is the hard one, forced reviews included): `mdl mdlshield size <repo-dir>` estimates it.
  One `review full` per pull request, after the local matrix is green. The rule and its reasons are
  in the fleet CLAUDE.md (section 4, "MDL Shield review budget").

- `.mdlshield/config.yml` and `.mdlshield/context.md` are read **from the default branch
  only** (`main`), so a pull request cannot change the rules that judge it, and the pull
  request that first adds them is judged by the website settings instead. Both are
  `export-ignore`d and never reach the release zip. The file overrides the website for each
  key it names; an invalid file stops reviews for the repository until it is fixed, and an
  unknown key only raises a warning on the summary comment.
- **One Moodle version per repository.** There is no per-branch mapping, so the file pins
  `moodle.versions: ["5.3"]`, the core of `main` (the file is read from `main` only). The plugin also runs on older cores, so read a finding about a core API with that in mind.
- `fail_on.severity` is `high`: the check fails on an open finding at or above it. Code
  quality findings never block, only security findings do.
- The context file is project knowledge that **influences** the reviewer and is not a
  filter. Keep it in step with the code it states: capabilities, the web service list and
  the facts it calls deliberate. The website's own review context is replaced entirely by
  this file, not merged.
- On the website the repository still needs *Enable pull request reviews* and a granted
  preview access; the file cannot do either.

## When in doubt

Follow the patterns in existing files. The codebase is internally
consistent — if a new file feels like it doesn't match any existing
shape, that's a signal to re-examine the approach.
