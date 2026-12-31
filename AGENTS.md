# AGENTS.md

Read and follow the mandatory private testing and stable release policy in [SECURITY.md](SECURITY.md) before any Git, CI, packaging or publication work. For ordinary RC testing follow [docs/private-rc.md](docs/private-rc.md). Only use the main workflow with draft_rc after green CI. Never push an RC tag, publish the draft, attach a public ZIP or update Joomla for an RC. Keep undisclosed fixes in private repositories and CI.

## Scope
- Joomla 6 only.
- PHP 8.4+ only.
- Database: MySQL / MariaDB only. Raw SQL fragments (outside the Joomla Query
  Builder) must use MySQL/MariaDB syntax and grammar — no PostgreSQL/SQL
  Server/SQLite constructs. In particular, `GROUP_CONCAT(... SEPARATOR ...)`
  requires the separator to be a string literal, not a function call
  (`SEPARATOR CHAR(31)` is invalid; use a quoted literal, e.g.
  `$db->quote(chr(31))`, instead).

## Core rules
- Use native Joomla 6 APIs and modern conventions only.
- No backward compatibility for older Joomla or PHP versions.
- No legacy/deprecated APIs.
- No fallbacks, polyfills, shims, runtime version checks, or compatibility workarounds.
- Prefer clean, strict, minimal, production-ready implementations.

## Efficiency
- Do only what is explicitly requested.
- Do not assume missing requirements.
- Only inspect and modify files strictly necessary for the task.
- Keep changes minimal and targeted.
- Stop after completing the requested task.

## Verification and release candidates
- For an RC, choose at most one targeted local check for the specific change. Run the full automated suite in GitHub Actions on the pull request, and require green CI before merging or publishing a stable release.
- If a local check fails, stop the test sequence and diagnose it. Make at most one targeted correction and rerun only the affected check when the cause is understood; otherwise report the blocker and let GitHub CI provide the complete result. Never repeat an unchanged failing command.
- Before a requested local Joomla test, check that Docker Desktop can reach its engine. If it cannot, tell Gilles to start Docker Desktop. Use container PHP only when it sees the exact changed file. Do not require Windows PHP, WSL2, Docker or a package build before privately reviewing an RC; report checks not run locally.

## Local Git branches
- Use the development version agreed with Gilles; do not invent or increment it.
- Before editing files, check the active local branch and working tree status.
- Name each branch after the work it carries, not after a version: a standard
  prefix (`feature/`, `fix/`, `improvement/`, `docs/`, etc.) followed by a
  functional name in French, words separated by hyphens, with no ticket number
  and no version number. Example: `feature/historique-versions-vues`.
- Create or switch to a branch of that kind before making changes, and keep
  using it for subsequent work on the same subject. Start a new branch for a
  new subject.
- Do not work on `main`. Creating a branch only at commit or push time does
  not satisfy this workflow.
- When commit and push are requested, commit on the working branch and push
  it to the remote branch of the same name, configuring upstream tracking.
- Preserve existing uncommitted changes when switching branches.

## Joomla
- For frontend action buttons, follow `docs/specifications/frontend-graphic-charter.md`.
  Edit/Print are the typography and spacing reference. New, Edit, Print, Save,
  Apply and Article Settings use neutral outline-secondary styling and grey hover;
  preserve destructive Delete and export colours.
- Build local RC and test ZIP files with `scripts/build-package.sh`, never by
  archiving source directories directly. Validate them with
  `scripts/validate-package.sh`; reject packages larger than 10 MB until
  development dependencies or artifacts have been removed.
- Keep local package ZIP files in `build/`. Store intermediate screenshots,
  previews and diagnostic scripts in ignored `qa-artifacts/`, not in `build/`.
- Prefer native Joomla 6 admin patterns before custom markup, CSS, or JavaScript.
- Keep custom CSS and JavaScript minimal.
- Respect MVC separation strictly.
- Route all user-facing strings through translation keys.
- New admin UI should follow native Joomla behavior when applicable.
- Preserve a non-AJAX fallback when practical.

## Validated Joomla menu baseline
- ContentBuilder NG `6.1.10-RC06` is the validated UX baseline for Joomla menu
  parameters.
- Preserve the native Joomla 6 look and feel. Use Joomla fields, layouts and
  interactions instead of imitating Joomla with component-specific styling.
- Preserve every already validated menu behavior unless a task explicitly asks
  to change it.
- Before rebuilding an RC after a menu change, check for regressions in menu
  type ordering, selected-view persistence, Reset inheritance, translations,
  section layout, field sizing and required-field validation.
- Never describe lint, XML parsing or archive inspection as complete functional
  validation. Clearly distinguish automated checks from manual Joomla UI tests.
- Treat regressions reported by manual Joomla testing as missing regression
  coverage and add a focused automated check when practical.

## CBList examples
- Use ContentBuilder NG view ID `15` as the default placeholder in CBList
  documentation, descriptions, examples, tests and AI-generated instructions,
  unless a specific scenario explicitly requires another ID.
- Quote values containing `|` or spaces, for example
  `fields="Nom|Prenom|Email"` and `sort="Nom|Prenom"`.

## Translations
- Update `en-GB`, `fr-FR`, and `de-DE` together for every translation change.
- Keep wording aligned across languages.
- French must use correct spelling, grammar, typography, and accents.
- In translation conflicts, apply explicit instructions from Gilles and this
  repository's `AGENTS.md` before the translation skill, Joomla conventions and
  upstream wording. Preserve keys and placeholders.

## Changelogs and release notes
- Treat the public changelog as documentation for ContentBuilder NG users and
  Joomla administrators, not as a development or release-process log.
- Before writing a final stable-version entry, review the complete diff and
  commit history from the previous stable tag to the candidate commit. Aggregate
  every validated RC and every change merged directly during the release cycle;
  never derive the final entry only from the version-bump commit or release PR.
- Write concise plain-English entries that describe the observable problem fixed,
  behavior changed, security impact, or administrator benefit. Avoid internal
  class names, implementation details and dependency names unless an
  administrator must act on them.
- Use clear public categories such as `Fixed`, `Changed` and `Security`.
- Security entries follow SECURITY.md: write them only for the stable release,
  once the update is installable, never in an RC or pre-release changelog. Name
  the affected feature, the kind of weakness and the impact; never write a bare
  "Security update" and never omit a fix.
- Exclude RC promotion, branch/commit/PR mechanics, version synchronization,
  CI-only changes, development dependencies and internal documentation from the
  public notes. A production dependency update may be mentioned through its
  concrete user or administrator benefit.
- Keep `CHANGELOG.md`, `com_contentbuilderng_changelog.xml`, the release PR and
  the GitHub release notes semantically aligned. Rewrite automatically generated
  GitHub notes before publication; do not publish a raw commit or PR list as the
  final changelog.
- Never use generic final-release entries such as "Promote the validated release
  candidate fixes" or "Synchronize all shipped plugin versions". Name each
  delivered functional correction explicitly.
- Do not claim that the published changelog is updated until the change is merged
  into `main` and the GitHub release text has been read back and verified.

## Output
- Return final code directly when coding is requested.
- Keep explanations concise.
- No legacy alternatives.
- No pseudocode unless requested.
