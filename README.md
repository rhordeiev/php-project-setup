# php-project-setup

Shared Laravel Pint (`declare_strict_types`) and PHPStan level 9 + strict-rules defaults for PHP and Laravel projects.

## Install

Add the private VCS repository to `composer.json`:

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "git@github.com:rhordeiev/php-project-setup.git"
        }
    ]
}
```

Then install:

```bash
composer require --dev rhordeiev/php-project-setup
```

For Laravel projects, also install Larastan if not already present:

```bash
composer require --dev larastan/larastan
```

## Setup

New project:

```bash
vendor/bin/php-project-setup init
```

Existing project (overwrites `pint.json`/`phpstan.neon` and generates `phpstan-baseline.neon` for existing findings):

```bash
vendor/bin/php-project-setup init --existing --force
```
