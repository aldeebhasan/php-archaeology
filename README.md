# Code Archaeology

[![CI](https://github.com/aldeebhasan/php-archaeology/actions/workflows/ci.yml/badge.svg)](https://github.com/aldeebhasan/php-archaeology/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/aldeebhasan/php-archaeology)](https://packagist.org/packages/aldeebhasan/php-archaeology)
[![PHP](https://img.shields.io/packagist/dependency-v/aldeebhasan/php-archaeology/php)](composer.json)
[![License](https://img.shields.io/packagist/l/aldeebhasan/php-archaeology)](LICENSE)

Dig through the git history of your PHP project. Find **fossils** (code nothing uses any more), **living fossils** (old code everything still depends on) and **erosion zones** (files that never stop changing).

```
$ vendor/bin/archaeo report

Expedition report: acme/shop
============================

A summary of the last dig: how old the code is, what looks dead, and where it keeps changing.

Dug on:                2025-05-31
Artifacts found:       13
Oldest artifact:       Acme\Legacy\FaxGateway  (born 2018-01-15)
Fossils:               6 (6 high, 0 medium, 0 low)
Living fossils:        1
Top erosion zone:      src/Billing/Invoice.php  (4 changes)
```

It is a dev-only Composer package with a small footprint: its only runtime dependencies are `symfony/console`, `symfony/process` and `nikic/php-parser`, in wide version ranges, so it fits into your existing `vendor/`.

## Requirements

- PHP 8.2 or newer with `pdo_sqlite`
- `git` on the `PATH`, and a project with its full git history (not a shallow clone)
- Symfony Console/Process 6.4, 7 or 8 and php-parser 4.18 or 5 (whatever your project already has)

## Install

```bash
composer require --dev aldeebhasan/php-archaeology
vendor/bin/archaeo init        # creates archaeology.php (with the Laravel or Symfony preset if detected) and .archaeology/
```

## Usage

```bash
vendor/bin/archaeo excavate    # dig the history into .archaeology/dig.sqlite
vendor/bin/archaeo report      # the expedition report
vendor/bin/archaeo fossils     # probably dead code
vendor/bin/archaeo serve       # the age map in your browser
```

Each dig reads the committed code at `HEAD`, so uncommitted changes are not part of it. Run `excavate` again whenever you want fresh results; every dig rebuilds the data from scratch.

| Command | What it does | Options |
|---|---|---|
| `init` | Creates `archaeology.php` from a commented template, creates `.archaeology/` and adds it to `.gitignore`. Leaves an existing config alone. | |
| `excavate` | Reads `git log` and `git blame`, parses every PHP file, and stores files, artifacts (classes, interfaces, traits, enums, functions, methods), line ages and references. Files that fail to parse are skipped with a warning. | |
| `report` | Summary of the last dig, the 10 oldest artifacts and the top erosion zones. | `--format=text\|json` |
| `fossils` | Table of fossils, oldest first, with confidence and `path:line`. | `--confidence=high\|medium\|low` minimum level (default `low`), `--limit=50` (table only), `--format=text\|json`, `--fail-above=N`, `--baseline[=FILE]`, `--generate-baseline[=FILE]` |
| `serve` | Starts PHP's built-in server with three screens: the **age map**, a treemap of your files sized by lines and colored by the average age of their lines; the **fossil map**, the same treemap colored by the share of each file's lines inside fossils; and **fossils**, a searchable list of fossils and living fossils, filterable by artifact type and confidence. | `--host=127.0.0.1`, `--port=8080` |

A Composer script makes it a one-liner for the whole team:

```json
"scripts": {
    "dig": ["archaeo excavate", "archaeo report"]
}
```

## JSON and CI

`--format=json` prints machine-readable JSON on stdout (warnings and errors go to stderr), for scripts, dashboards and AI agents. `fossils` lists every match, `report` gives the summary, the oldest artifacts, fossil counts per confidence, living fossils and erosion zones.

`fossils --fail-above=N` exits with code 1 when more than N fossils match, so a pipeline can stop dead code from piling up:

```yaml
- run: vendor/bin/archaeo excavate
- run: vendor/bin/archaeo fossils --confidence=high --fail-above=20
```

The job needs the full history: use `fetch-depth: 0` with `actions/checkout`.

### Baseline: fail only on new fossils

An existing project usually starts with hundreds of fossils, so a fixed number is too blunt. Accept today's fossils once, then let CI catch only new ones:

```bash
vendor/bin/archaeo fossils --generate-baseline   # writes archaeology-baseline.json, commit it
```

```yaml
- run: vendor/bin/archaeo fossils --baseline --fail-above=0
```

`--baseline` hides every fossil listed in the file (matched by FQN, so moving code keeps it valid) and tells you on stderr when entries no longer match anything, so you can regenerate the file as dead code gets deleted. Both options take another file name, relative to the project root.

## Configuration

`archaeology.php` in the project root returns an array. Every key is optional; unknown keys and wrong types are reported with a clear error.

| Key | Default | Meaning |
|---|---|---|
| `paths` | `['src']` | Folders (or files) to dig, relative to the project root. `*` wildcards allowed. |
| `exclude` | `['vendor']` | Folders or files to skip. `*` wildcards allowed. |
| `preset` | `null` | `'laravel'` or `'symfony'`: adds that framework's conventions to `entry_points` (see below). `init` sets it from `composer.json`. |
| `entry_points` | `['*Test']` | FQN patterns for code that is called for you, on top of the preset. They and their methods are never fossils. Patterns use `fnmatch`, so `App\\Legacy\\Api\\*` or `*::handle*` work. |
| `fossil_min_age_days` | `365` | A fossil must be unchanged for at least this many days. Also the "rarely changed" rule for living fossils. |
| `living_fossil_min_years` | `3` | A living fossil must be at least this many years old. |
| `living_fossil_min_refs` | `5` | A living fossil needs at least this many references from other code. |
| `erosion_top_percent` | `10` | Erosion zones are the top N% of files by number of commits (1–100). |

```php
<?php

return [
    'paths' => ['app'],
    'exclude' => ['vendor', 'storage', 'bootstrap/cache'],
    'preset' => 'laravel',
    'entry_points' => ['*Test', 'App\\Legacy\\Api\\*'],
];
```

### Presets

Frameworks call a lot of code by convention, so nothing in your code references it. A preset lists those conventions. Its patterns ignore your app's namespace, so `*\Policies\*` matches `App\Policies\PostPolicy` and `Domain\Billing\Policies\InvoicePolicy` alike.

| Preset | Never fossils |
|---|---|
| `laravel` | HTTP controllers and middleware, console commands, service providers, policies, listeners, observers, Blade view components, Livewire components, broadcast channels, the HTTP/console kernels and exception handler, query scopes (`scope*`), old-style accessors and mutators (`get*Attribute`, `set*Attribute`), trait `boot*` / `initialize*` methods |
| `symfony` | Controllers, commands, event subscribers and listeners, Messenger handlers, Twig extensions, security classes (voters, authenticators), data fixtures, the kernel, Doctrine migrations, entity accessors (`get*`, `set*`, `is*`, `has*`, `add*`, `remove*`) |

On a real Laravel project, the preset cut the fossil list from 500 to 197. Methods that a framework class calls on your subclass (`handle()`, `rules()`, `toArray()`…) need no preset. They are recognised from the class's parent (see below).

## How it decides

The **age** of an artifact comes from `git blame`: it was *born* with its oldest surviving line and *last changed* with its newest.

A **fossil** is an artifact that

1. has no reference from anywhere else in the dug code (references from inside itself, like recursion or a class's own methods, don't count),
2. has not changed for `fossil_min_age_days`, and
3. is not a magic method (`__construct`, `__get`…) and does not match `entry_points`, and
4. is not a non-private method of a class that extends, implements or uses a type from outside the dug code (a framework or vendor class). Such methods are often hooks the framework calls, like `handle()`, `boot()` or Scout's `searchableAs()`.

References are found by static analysis only: `new X`, `X::method()`, `X::CONST`, `X::class`, `extends`, `implements`, trait `use`, `instanceof`, `catch`, type hints, attributes, callables like `[X::class, 'method']`, and Laravel real-time facades (`Facades\App\X`). A call like `$anything->send()` cannot be resolved without type inference, so it counts as a use of **every** method named `send`, and a property read `$post->author` counts as a possible call of `author()` (Eloquent relations, `__get`). Both keep false fossils down.

Because PHP can call code in ways no static tool can see, every fossil gets a **confidence**:

| Confidence | When |
|---|---|
| **high** | Nothing suggests a hidden caller. |
| **medium** | Something could call it dynamically. For a **method**: its own class calls methods by variable name (`$this->$method()`, `$fn()`, `call_user_func`). For a **class, interface, trait or enum**: the project uses classes by variable name somewhere (`new $class`, `$class::create()`). For a **function**: the project calls something by variable name somewhere (`$fn()`, `call_user_func`). |
| **low** | Its name appears in a string, in its exact case: the FQN or short class name (`'App\Legacy\FaxGateway'`, `'FaxGateway'`), `'FaxGateway::send'` for a method, or the method name alone when it is distinctive (`'forceDeleteBills'`, `'send_fax'`, but not a plain word like `'send'`). This catches callables, config arrays, permission names and container bindings. |

A **living fossil** was born at least `living_fossil_min_years` ago, has not changed for `fossil_min_age_days`, and still has at least `living_fossil_min_refs` references from other code. These are the old foundations: touch them with care.

An **erosion zone** is a file in the top `erosion_top_percent` by number of commits that changed it.

## The `serve` screens

`archaeo serve` binds to `127.0.0.1` by default. Use `--host=0.0.0.0` only if you want others on your network to see it (you get a warning). The server opens the dig database read-only and serves only the map page, its data and D3; it never serves your project's files. Press Ctrl+C to stop it.

## Known limits

- **"Probably dead", never "dead".** Framework conventions, magic methods, reflection and string callbacks hide real callers. Use `entry_points` and the confidence levels.
- **Conventions outside the presets** (custom plugin loaders, classes named in config files or YAML) need your own `entry_points` patterns. Hook methods are recognised automatically only when their class extends, implements or uses an outside type.
- **Strings that are not plain names**, like `withCount('posts as total')` or `'Controller@action'`, are not matched.
- **Code used only from outside `paths`** (for example a class only referenced from `routes/` or `config/`) looks unused unless those folders are dug too.
- **Inherited static calls**: `Child::create()` does not count as a use of `ParentClass::create`.
- **Renames and moves** look like new code; history before the rename is not followed.
- **Speed**: `git blame` runs once per file, so the first dig of a large project takes a while.
- **Shallow clones** (`--depth=1`, common in CI) have no history; `excavate` warns about them. Run `git fetch --unshallow` first.

## Vocabulary

| Term | Meaning |
|---|---|
| Dig / excavation | One run of `excavate` over the project's history. |
| Artifact | A class, interface, trait, enum, function or method. |
| Fossil | An old artifact nothing references: probably dead code. |
| Living fossil | An old, unchanged artifact much of the code still depends on. |
| Erosion zone | A file that changes far more often than the rest. |

## License

MIT. The age map bundles [D3](https://d3js.org) (ISC license, see `resources/web/LICENSE-d3`).
