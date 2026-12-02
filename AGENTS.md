# Quarry Package — AI Development Guide

This file is the source of truth for AI agents working on `developerawam/quarry`. Read it before exploring the package from scratch. `README.md` is the user-facing documentation; keep it accurate when behaviour changes.

## What this package is

- A **copy-in UI registry**, in the style of shadcn/ui. Components are copied into the host application's `resources/views/components/{prefix}` directory, so the host owns and can edit every line. Nothing is loaded from `vendor` at runtime.
- Blade + Alpine.js + Livewire 4, styled with Tailwind CSS v4.
- The core (`Installer`, `Registry`, `Lockfile`, `LineDiff`) is deliberately **plain PHP with no Laravel dependency** so it can be tested without a framework.
- The package is developed in `quarry/`. The host app sees it as `vendor/developerawam/quarry` through a Composer path repository (symlink). **Edit `quarry/`, never the vendor copy.**

## Hard rules for agents

These rules override any generic guideline that says to run Pint, tests, Artisan, or build commands.

1. **Never run commands.** Do not use the shell, Artisan, Composer, npm, Pest, PHPUnit, Pint, migrations, or any other command. Ask the user to run the verification command and paste the result. Reading files is allowed.
2. **Ask before deciding.** If a task has more than one reasonable implementation, present the options and wait for the user's choice.
3. **Ask before writing code when anything is unclear.** Do not guess requirements, naming, or behaviour. Ask first, then implement.
4. **Edit the package source, not the vendor copy.** Changes under `vendor/developerawam/quarry` are discarded.
5. **Never remove tests or test files** without explicit approval. They are part of the deliverable, not scratch files.
6. **Keep the registry and stubs in sync.** Every file listed in `registry/registry.json` must have a stub, and every stub must be registered. A test enforces this.
7. **Use the `__PREFIX__` token in stubs.** Never hard-code `ui`; the prefix is configurable and is replaced by the installer at copy time.
8. **Declare dependencies.** If a stub renders another Quarry component, add that component to `dependencies` in the registry. A test enforces this.
9. **Theme tokens only.** Do not use raw Tailwind palette classes (`bg-gray-100`, `text-red-500`, etc.) or legacy tokens. Use the tokens defined in `stubs/theme/quarry.css.stub`. A test enforces this.
10. **Keep README/config comments truthful.** Do not document features that are not wired up.

## Repository map

| Path | Purpose |
| --- | --- |
| `src/Installer.php` | Copy/add/update/diff/status logic, prefix replacement, theme install, CSS import |
| `src/Registry.php` | Parses `registry/registry.json`, resolves dependencies (dependencies first) |
| `src/Lockfile.php` | Reads/writes `quarry-lock.json` (versions + sha256 hashes per file) |
| `src/LineDiff.php` | Small LCS line diff used by `quarry:diff` |
| `src/QuarryServiceProvider.php` | Binds the `Installer` singleton, registers commands, publishes config, adds `about` info |
| `src/Console/AddCommand.php` | `quarry:add` (interactive picker when no names) |
| `src/Console/InitCommand.php` | `quarry:init` (theme + `@import` in the CSS entry) |
| `src/Console/ListCommand.php` | `quarry:list` (table of all components and their state) |
| `src/Console/DiffCommand.php` | `quarry:diff` (coloured unified diff, `-` yours, `+` package) |
| `src/Console/UpdateCommand.php` | `quarry:update` (skips edited files unless `--force`) |
| `src/Console/FormatsResults.php` | Shared status labels/result printing for commands |
| `config/quarry.php` | Published configuration |
| `registry/registry.json` | The component catalogue (single source of truth) |
| `stubs/components/*.blade.php.stub` | Component stubs (`.stub` suffix keeps linters/Blade away) |
| `stubs/theme/quarry.css.stub` | Theme tokens copied to the host app |
| `tests/*.php` | PHPUnit tests for the core and static stub integrity |
| `phpunit.xml.dist` | PHPUnit config; bootstrap falls back to a tiny PSR-4 loader without Composer |
| `tests/bootstrap.php` | Uses Composer autoload if present, otherwise a local PSR-4 loader |

## Command surface

| Command | Signature | What it does |
| --- | --- | --- |
| `quarry:init` | `[--force]` | Writes `resources/css/quarry.css`, injects `@import` after `@import "tailwindcss"`, publishes `config/quarry.php` if missing |
| `quarry:add` | `{components?*} [--force]` | Resolves dependencies, copies files, warns about non-stable components/the missing theme; opens a multiselect picker when non-interactive with no names fails |
| `quarry:list` | — | Table: Component, Type, Version, Maturity, state in this app |
| `quarry:diff` | `{component}` | Per-file state (`missing`/`identical`/`different`) and unified diff |
| `quarry:update` | `{components?*} [--force]` | Defaults to all installed components; throws for components not in the lock file |

## How the pieces fit

1. `QuarryServiceProvider` binds `Installer` from config: `quarry.prefix`, `quarry.paths.components`, `quarry.paths.css`, and `quarry.livewire.emoji` (falls back to Livewire's `livewire.make_command.emoji`).
2. `Registry::resolve()` expands requested names with dependencies, dependencies first, and rejects unknown names and circular dependencies.
3. `Installer::target()` maps a registry file to `componentsPath/{prefix}/{file}`. For `type: livewire`, the **first path segment** gets a `⚡` prefix when emoji mode is on (the filename for single-file components, the directory for multi-file components).
4. `Installer::render()` reads the stub, throws `RuntimeException` when missing, and replaces `__PREFIX__`.
5. `Installer::sync()` decides the file status (`created`, `unchanged`, `overwritten`, `updated`, `missing`, `exists`, `modified`) and records the new hash in the lock file when the file is in sync. Edited files keep their old hash and the component version is not bumped.
6. `Lockfile` stores `{components: {name: {version, files: {relativePath: "sha256:..."}}}}`, sorted for stable JSON.
7. `quarry:list` derives the app state from file contents **and** the lock file: `available`, `up-to-date`, `update-available`, `modified`, `missing`.

## File states

Install results (`sync()`):

`created`, `unchanged`, `overwritten` (`--force`), `updated` (untouched file brought to the new package version), `missing` (deleted on purpose; `update` does not restore it), `exists` (add found a file it will not touch), `modified` (edited; `update` skips it).

List states (`status()`): `available`, `up-to-date`, `update-available`, `modified`, `missing`.

Theme results: `created`, `unchanged`, `overwritten`, `exists`. CSS import results: `added`, `present`, `missing-entry`, `no-tailwind-import`.

## Registry schema

```json
{
  "components": {
    "name": {
      "type": "blade | livewire",
      "version": "0.1.0",
      "status": "stable | beta | experimental",
      "description": "Shown by quarry:list and the add picker",
      "dependencies": ["field"],
      "files": ["name.blade.php"]
    }
  }
}
```

- `type` defaults to `blade`; only `livewire` gets the `⚡` filename prefix.
- `status` defaults to `stable`; `quarry:add` warns when it is not stable.
- `version` defaults to `0.0.0`.
- Each `files` entry is relative to `stubs/components/` and has a matching `<file>.stub` on disk.

## Component reference

All Blade components are used as `<x-{prefix}.name>`. Livewire components are used as `<livewire:{prefix}.name>`.

| Component | Type | Key props / behaviour |
| --- | --- | --- |
| `field` | blade | `id` (required), `label`, `hint`, `error`, `required`, `inline`; renders label + slot + error (error wins over hint) |
| `button` | blade | `variant` (default/secondary/outline/ghost/destructive/link), `size` (sm/md/lg/icon), `type`, `href` (renders `<a>`), `loading` (disables + spinner) |
| `input` | blade | `label`, `hint`, `error`, `type`, `name`, `id`; auto error key from `name` or `wire:model`; depends on `field` |
| `textarea` | blade | Same as `input` plus `rows`; depends on `field` |
| `checkbox` | blade | Inline label; auto error key; depends on `field` |
| `toggle` | blade | Native checkbox with `role="switch"`, no JS; depends on `field` |
| `badge` | blade | `variant` (default/secondary/outline/success/warning/destructive) |
| `alert` | blade | `variant` (info/success/warning/destructive), `title`, `dismissible` (Alpine `x-show`); `role=alert` for warning/destructive, `status` otherwise |
| `modal` | blade | `name` (required), `title`, `description`, `size` (sm/md/lg/xl), `closeable`, `show`; native `<dialog>` |
| `select` | livewire | Eloquent `model` mode or client `endpoint` mode; single or multiple; see below |
| `editor` | livewire | Quill 2 rich text; see below |

### Form-control error convention

`input`, `textarea`, `checkbox`, and `toggle` resolve the validation key from `name=""` or the first `wire:model*` attribute:

```php
$model = $attributes->whereStartsWith('wire:model')->first();
$key = $name ?? $model;
$message = $error ?? (isset($errors) && $key ? $errors->first($key) : null);
```

They then derive a stable `id`, set `aria-invalid` and `aria-describedby`, and add the destructive border. Keep this behaviour when adding new form controls; it is the reason these components work without extra wiring in host apps.

### `modal`

- Built on the native `<dialog>` element: top layer, focus trap, Esc, and `::backdrop` come from the browser.
- Open/close from the browser with `$dispatch('open-modal', { name: 'confirm' })` / `$dispatch('close-modal', { name: 'confirm' })`.
- Open from Livewire with the **named-argument** form: `$this->dispatch('open-modal', name: 'confirm')`.
- The payload is read as `e.detail?.name ?? e.detail`, so both shapes work.
- `wire:ignore.self` keeps the dialog's `open` attribute across parent re-renders.
- `closeable` controls Esc/backdrop/close button. The theme locks page scroll with `body:has(dialog:modal)`.

### `select`

Livewire 4 single-file component (starts with `<?php`, `new class extends Component`).

- **Model mode** (`model` prop): server-driven search and load-more.
- **Endpoint mode** (`endpoint` prop): Alpine + `fetch`; calls `GET {endpoint}?q=&page=&per_page=` and accepts `data.data`, `data.results`, or a bare array. Selection writes through `$wire.set('value', ...)`.
- Mount aborts (500) when neither `model` nor `endpoint` is given.
- Model mode requires the class to exist, extend `Illuminate\Database\Eloquent\Model`, and be listed in `config('quarry.select.allowed_models')`; otherwise it aborts 403. If a policy exists, `viewAny` is authorised. **Never weaken or bypass this allowlist.**
- `perPage` is clamped to 1–50. `searchMode` is `contains` (leading wildcard) or `prefix`; `contains` cannot use a normal B-tree index. `minSearchLength` must be ≥ 0. `orderBy` must match `^[A-Za-z0-9_]+$`.
- `labelKey` supports comma-separated columns (`"code,name"`) joined with ` - ` and dot-notation relations (eager loaded); each part is limited to 80 characters.
- `filters` keys are only applied when allowlisted by `filterable` (defaults to the `filters` keys). Dot notation filters use `whereHas`.
- `allLabel`/`allValue` add a synthetic "all" option in single mode; `clearSelection()` returns to `allValue` when set, otherwise `null`. They are ignored when `multiple` is set.
- `multiple` binds an array of values. The mount normalises a scalar to a one-item array; selected values render as removable chips; clicking an option toggles it and keeps the dropdown open. `selectItem()` toggles, `removeSelected()` removes one chip, and `clearSelection()` returns `[]`.
- Model mode `selectedLabelsResolved` resolves labels for every selected value, including values outside the current page (one extra `whereIn` query). `selectedLabels` is an optional `value => label` fallback.
- Endpoint mode keeps a client-side selected array and writes the array through `$wire.set('value', ...)`. Pass `selected-labels` (`value => label`) for initial labels; otherwise the raw value is shown.
- `required` means at least one value in multiple mode. There is no native HTML validation; the host must validate the array (`'ids.*' => 'integer'`).
- `selectItem()` re-checks existence through the base query before accepting a value.
- `hasMore` is a heuristic: `count(items) === page * perPage`; the query limit is `page * perPage`.

### `editor`

- Quill 2.0.2 is loaded from jsDelivr by `@assets` by default (`quarry.editor.load_quill` = `true`). Set it to `false` when the host loads Quill globally via npm + Vite or a CDN tag in the layout; the component waits up to ~5s for a global `Quill`. Use exactly one loader: switching from npm to a CDN tag also means removing the `quill` imports from `resources/js/app.js`, otherwise Vite still resolves the package. Apps with a strict CSP must allow `cdn.jsdelivr.net` or self-host Quill. See README and https://quilljs.com/.
- Props: `placeholder`, `uploadEndpoint` (default `/api/uploads/image`), `minHeight`.
- `wire:ignore` and an init guard prevent double initialisation; it waits up to ~5s for `Quill` to appear.
- Do **not** store the Quill instance in Alpine reactive state (`this.quill`). Alpine proxies it, and Quill's selection internals then throw `Cannot read properties of null (reading 'offset')` on undo/redo. Store it on `this.$refs.editor._quill` and call methods on that raw instance.
- The editor `x-data` attribute is double-quoted. Never use a raw `"` inside it, including inside `//` comments, or the HTML attribute is truncated and Alpine reports `Unexpected token ')'`. Use single quotes or no quotes in comments and strings.
- The initial value is loaded with `quill.clipboard.convert({ html: @js($value) })`, **not** `innerHTML`, so scripts and event attributes in stored HTML are dropped. Do not replace this with `innerHTML`.
- Value written back on a 500ms debounce with `$wire.set('value', quill.root.innerHTML)`.
- **The value is raw browser HTML.** Host apps must sanitize it server-side before storing or rendering with `{!! !!}`. Keep that warning in the stub and README.
- The toolbar root must not use `overflow-hidden`; Quill's link tooltip and header picker are positioned inside the editor and would be clipped. Toolbar buttons are `type="button"`; undo/redo guard against `quill` being null.
- The link button follows Quill's default: it requires a selected text range; the inline tooltip opens near the selection.
- The image toolbar button is intentionally commented out. The handler POSTs multipart to `uploadEndpoint` with `X-CSRF-TOKEN` from `meta[name=csrf-token]` and expects `{ "url": "..." }`. Uncomment it and provide an endpoint to enable it.
- Quill Snow dark mode is not verified.

## Stub conventions

- A stub is `stubs/components/<name>.blade.php.stub`; the registry file is `<name>.blade.php`.
- Start Blade stubs with `@props([...])` and use `$attributes->class([...])` so caller classes append (Quarry does not replace conflicting utilities).
- Use the theme tokens (`bg-primary`, `border-border`, `text-muted-foreground`, `ring-ring`, …), never raw palette colours.
- Keep Blade directives balanced; the integrity test counts `@if/@endif`, `@isset/@endisset`, `@php/@endphp`, `@foreach/@endforeach`, `@assets/@endassets`, `@script/@endscript`, `{{ }}`, `{!! !!}`.
- Any stub using `x-cloak` requires the `[x-cloak]` rule in the theme (the test checks this).
- No Font Awesome classes or legacy tokens (`border-line`, `bg-surface`, `text-ink`, `text-mist`, `bg-card`, `focus:ring-amber`); the test checks this.
- Livewire stubs must start with `<?php`, contain `new class extends Component`, and include `#[Modelable]` (the test checks this).

## Theme

`stubs/theme/quarry.css.stub` is Tailwind v4 CSS-first configuration:

- `@custom-variant dark (&:where(.dark, .dark *));` — dark mode is class based (`<html class="dark">`).
- `:root` / `.dark` define `--background`, `--foreground`, `--primary`, `--secondary`, `--muted`, `--border`, `--input`, `--ring`, `--destructive`, `--success`, `--warning` (plus `-foreground` variants) and `--radius`.
- `@theme inline` maps them to Tailwind colours and radius utilities.
- `@layer base` hides `[x-cloak]`, sets the page background/text colour, and locks scroll behind an open modal.

Changing a token re-themes every component in the host app.

## Configuration

| Key | Default | Notes |
| --- | --- | --- |
| `quarry.prefix` | `ui` | Must match `^[a-z][a-z0-9-]*$`; used for `<x-{prefix}.*>` and the directory |
| `quarry.paths.components` | `resources/views/components` | Relative to the app base path |
| `quarry.paths.css` | `resources/css/quarry.css` | Theme output |
| `quarry.paths.css_entry` | `resources/css/app.css` | Where `quarry:init` injects the import |
| `quarry.editor.load_quill` | `true` | `true` loads Quill from jsDelivr via `@assets`; `false` expects a global `Quill` (npm + Vite or a CDN tag) |
| `quarry.select.allowed_models` | `[]` | Empty means every model is refused (403) |
| `quarry.livewire.emoji` | `null` | `null` follows Livewire's `make_command.emoji`; `true`/`false` forces it |

`quarry:init` calls `vendor:publish --tag=quarry-config` silently when `config/quarry.php` is absent. The `about` command reports the prefix and installed component names.

## Testing reality

- The suite is **PHPUnit**, not Pest, even though `README.md` and `composer.json` still mention Pest. Do not assume `vendor/bin/pest` works.
- Tests need no Laravel and no Blade rendering:
  - `InstallerTest` — add/update/diff/status/theme/lock/CSS import in temp directories.
  - `RegistryTest` — dependency order, unknown components, cycles, shipped registry consistency.
  - `LineDiffTest` — unified diff output.
  - `StubIntegrityTest` — registry/stub parity, declared dependencies, balanced directives, no raw colours/legacy tokens, `x-cloak` theme rule, Livewire single-file shape, select allowlist config, editor no-`innerHTML`, CDN opt-out, toolbar form safety, no popover clipping, and non-reactive Quill state.
- `tests/bootstrap.php` uses Composer's autoloader when available, otherwise a local PSR-4 loader, so the core can be tested standalone.

Verification commands are for the **user** to run (agents must not run them). From the host app root:

```bash
# Package tests (PHPUnit config lives in the package)
vendor/bin/phpunit -c quarry/phpunit.xml.dist

# Or standalone, if the package has its own vendor directory
cd quarry && vendor/bin/phpunit -c phpunit.xml.dist

# PHP formatting for changed package files (user runs; agents must not)
vendor/bin/pint quarry/src quarry/config --format agent
```

## Known debt / likely next work

- **Pest/PHPUnit mismatch.** README and `composer.json` say Pest; the tests are PHPUnit classes. Either migrate the tests or remove Pest and fix the docs.
- **No render tests.** Nothing exercises the Blade/Livewire stubs inside a Laravel app. Add Orchestra Testbench tests (and browser/Dusk or Pest browser tests for Alpine/`<dialog>` behaviour).
- **Host lock can lag.** The host app's `quarry-lock.json` only records files the installer has written; use `quarry:list` to see what is actually installed. Do not infer package coverage from the lock file.
- **No `quarry:remove`.** Uninstalling a component is manual.
- **Maturity is cosmetic.** `status` exists and `quarry:add` warns, but every shipped component is `stable`.
- **`select` performance.** `contains` search uses a leading `%` wildcard; search columns should be indexed and `prefix` should be preferred where possible. The result window grows as `page * perPage`.
- **`select` API mode contract is loose.** It accepts three response shapes and does not validate them.
- **Editor CSP/CDN and dark mode.** Quill defaults to jsDelivr; hosts can load it globally via npm + Vite or a CDN tag; Snow dark mode is untested; the upload endpoint is an app responsibility.
- **Class conflicts are by design.** `class="px-8"` appends, it does not replace `px-4`; use Tailwind's `!` important modifier or edit the copy.
- **Stale README details.** The README uses `quarry:diff {name}` while the command argument is `{component}`; align wording when touching it.
- **`Installer::ensureCssImport` is line-based.** It only understands `@import "tailwindcss";` on its own line; other entry files require manual wiring (the command warns).

## Change checklist

- [ ] Stub changes keep `__PREFIX__` and the registry file mapping intact.
- [ ] New components are added to `registry/registry.json`, have a stub, and declare their dependencies.
- [ ] Theme tokens only; no raw palette colours or legacy tokens.
- [ ] Livewire components remain single-file with `#[Modelable]` where `wire:model` is supported.
- [ ] `select` still enforces the model allowlist and `viewAny`.
- [ ] `editor` still loads initial HTML through `clipboard.convert`, never `innerHTML`.
- [ ] Tests were updated for new behaviour, and the user was asked to run them.
- [ ] README/config comments match the actual behaviour and limitations.
- [ ] Package-scoped rules in `.ai/rules/quarry.md` were respected (no commands, ask first).
