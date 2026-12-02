# Quarry

Cut UI components out of the package and into your Laravel app: **Blade + Alpine.js + Livewire 4**, styled with **Tailwind CSS v4**.

Components are copied into *your* application (like shadcn/ui), so you own and can edit every line.
Nothing is loaded from `vendor` at runtime.

## Requirements

PHP 8.2+, Laravel 12 or 13, Livewire 4, Tailwind CSS v4. No npm packages are required by default; the editor can optionally use Quill from npm.

## Install

```bash
composer require developerawam/quarry
php artisan quarry:init            # installs the theme and imports it from resources/css/app.css
php artisan quarry:add button input
```

## Commands

| Command | What it does |
|---|---|
| `quarry:init` | Copies the theme (design tokens) to `resources/css/quarry.css` and adds `@import "./quarry.css"` after `@import "tailwindcss"`. |
| `quarry:add {names*}` | Copies components (and their dependencies). Without arguments it opens an interactive picker. Existing files are never overwritten unless `--force`. |
| `quarry:list` | Shows every component and its state in your app. |
| `quarry:diff {name}` | Shows how your copy differs from the package version (`-` yours, `+` package). |
| `quarry:update {names*}` | Updates installed components. Files you edited are skipped unless `--force`. |

States in `quarry:list`: `available`, `up-to-date`, `update-available`, `modified` (you edited it), `missing`.

Installed components are tracked in `quarry-lock.json` (commit it). It stores the hash of each file as it was written,
which is how the package knows whether you changed it.

## Components

Used as `<x-ui.name>` (the prefix is configurable in `config/quarry.php`).

```blade
<x-ui.button>Save</x-ui.button>
<x-ui.button variant="destructive" size="sm" wire:click="delete" wire:loading.attr="disabled">Delete</x-ui.button>
<x-ui.button href="/docs" variant="outline">Docs</x-ui.button>

<x-ui.input label="Email" type="email" wire:model="email" hint="We never share it." />
<x-ui.textarea label="Notes" wire:model="notes" rows="5" />
<x-ui.checkbox label="Accept the terms" wire:model="accepted" />
<x-ui.toggle label="Email notifications" wire:model.live="notify" />

<livewire:ui.select wire:model="employee_id" :model="App\Models\Employee::class" :search-columns="['name', 'code']" label-key="code,name" />
<livewire:ui.select wire:model="employee_ids" :model="App\Models\Employee::class" :search-columns="['name', 'code']" label-key="code,name" multiple />
<livewire:ui.editor wire:model="body" placeholder="Write something..." :min-height="300" />

<x-ui.badge variant="success">Active</x-ui.badge>
<x-ui.alert variant="warning" title="Heads up" dismissible>Your trial ends in 3 days.</x-ui.alert>

<x-ui.button x-on:click="$dispatch('open-modal', { name: 'confirm' })">Open</x-ui.button>

<x-ui.modal name="confirm" title="Delete project?" description="This cannot be undone.">
    Everything inside will be removed.

    <x-slot:footer>
        <x-ui.button variant="outline" x-on:click="$dispatch('close-modal', { name: 'confirm' })">Cancel</x-ui.button>
        <x-ui.button variant="destructive" wire:click="delete">Delete</x-ui.button>
    </x-slot:footer>
</x-ui.modal>
```

Notes:

- `input`, `textarea`, `checkbox` and `toggle` find their validation error automatically from `name=""` or `wire:model=""`.
- `input`, `textarea`, `checkbox` and `toggle` depend on `field`, which `quarry:add` installs for you.
- `modal` is built on the native `<dialog>` element (focus trap, Esc, backdrop and top-layer come from the browser).
  Open it from the server with `$this->dispatch('open-modal', name: 'confirm')`. Use the named-parameter form.
- `select` and `editor` are Livewire single-file components (`<livewire:ui.select>`, `<livewire:ui.editor>`), not Blade components.

### select

Server-driven select (Eloquent `model` mode with search and load-more) or client-driven (`endpoint` mode, Alpine + fetch).
Models must be allowlisted, otherwise the component answers 403:

```php
// config/quarry.php
'select' => [
    'allowed_models' => [App\Models\Employee::class],
],
```

Add `multiple` to bind an array of values:

```blade
<livewire:ui.select
    wire:model="employee_ids"
    :model="App\Models\Employee::class"
    :search-columns="['name', 'code']"
    multiple
/>
```

```php
public array $employee_ids = [];

protected $rules = [
    'employee_ids' => ['array'],
    'employee_ids.*' => ['integer'],
];
```

In multiple mode selected values render as removable chips. Clicking an option toggles it and keeps the dropdown open.
`all-label`/`all-value` are single-select only and are ignored when `multiple` is set. Model mode resolves the selected
labels server-side; endpoint mode accepts a `selected-labels` map (`value => label`) for initial values, because the
client has no other way to label selections that are not in the first response.

Other props: `multiple`, `selected-labels`, `value-key`, `label-key` (`"code,name"` joins columns), `filters`, `filterable`,
`scope`, `scope-params`, `all-label`, `all-value`, `search-mode` (`contains` or `prefix`), `min-search-length`, `order-by`,
`per-page`, `required`, `placeholder`.
Search columns should be indexed: `contains` uses a leading wildcard.

### editor

Rich text editor on [Quill 2.0.2](https://quilljs.com/). Props: `placeholder`, `upload-endpoint`, `min-height`.

- The value is **raw HTML from the browser**. Sanitize it on the server before storing it or rendering it with `{!! !!}`.
- The image button is commented out in the stub. To enable it, uncomment `ql-image` and make `upload-endpoint` return `{ "url": "..." }`.
- The editor loads its initial value through Quill's clipboard conversion (not `innerHTML`), so scripts and event attributes in stored HTML are dropped.
- The link button follows Quill's default: select text first, then click the link icon. The inline tooltip opens next to the selection.
- Apps with a strict Content-Security-Policy must allow the CDN or self-host Quill.

#### Loading Quill

By default the stub loads Quill 2.0.2 from jsDelivr via `@assets`; no npm install is required. To load Quill yourself, set:

```php
// config/quarry.php
'editor' => [
    'load_quill' => false,
],
```

Then choose one:

**npm + Vite**

```bash
npm install quill
```

```js
// resources/js/app.js
import Quill from 'quill';
import 'quill/dist/quill.snow.css';

window.Quill = Quill;
```

The normal `@vite(['resources/css/app.css', 'resources/js/app.js'])` in your layout is enough. The editor instance is still created per component; only the library is global.

**CDN in the layout**

```blade
{{-- resources/views/layouts/app.blade.php --}}
<link href="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.snow.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.js"></script>
```

Use **one** approach. If you switch from npm to the CDN, remove the `quill` imports from `resources/js/app.js` (and the dependency) or Vite will still try to resolve the package.

With either option, the component waits up to ~5 seconds for a global `Quill` before giving up. See the [Quill documentation](https://quilljs.com/) for toolbar modules, formats, and themes.

## Theming

`quarry:init` creates `resources/css/quarry.css` with CSS variables (`--primary`, `--border`, `--radius`, ...) mapped to Tailwind
colours (`bg-primary`, `border-border`, ...). Edit the values to re-theme every component. Dark mode is class based
(`<html class="dark">`). The theme also hides `[x-cloak]` elements and sets the page background and text colour in `@layer base`.

## Limitations (by design, for now)

- **Class conflicts.** Passing `class="px-8"` appends to the component's classes; it does not replace `px-4`. Use the
  Tailwind important modifier (`px-8!`) or edit your copy of the component, which is the point of copy-in.
- **Updates are never automatic.** `quarry:update` only overwrites files you haven't touched; for edited files use `quarry:diff` and merge by hand.
- **CSP.** Alpine expressions are inline. Apps with a strict Content-Security-Policy need Alpine's CSP build (not tested).

## Development

The installer, registry, lock file and diff are plain PHP and covered by PHPUnit tests that need no Laravel:

```bash
vendor/bin/pest          # or: phpunit -c phpunit.xml.dist
```

Stubs live in `stubs/components/*.stub` (not `.php`/`.blade.php`, so linters and Blade ignore them). `__PREFIX__` is replaced with
the configured prefix when a stub is copied. Register a component in `registry/registry.json`.
Not yet covered: rendering the Blade/Livewire stubs inside a Laravel app, Quill's Snow theme in dark mode, and browser tests for Alpine/`<dialog>` behaviour
(add them with Orchestra Testbench + Dusk or the Pest browser plugin).
