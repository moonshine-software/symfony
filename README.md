# MoonShine for Symfony (Experimental)

This is an **experimental base implementation** of the [MoonShine](https://github.com/moonshine-software/moonshine) admin panel core adapted for the **Symfony framework**.

The purpose of this package is to provide a starting point for integrating MoonShine into Symfony-based projects. It’s not a production-ready solution yet and comes with **multiple limitations and missing features**. Use with caution.

## Requirements

- PHP **8.4+**
- Symfony **7.4+**
- MoonShine **5.x**
- Composer 2.5+

## Installation

The package is not published to Packagist yet, so point Composer at it first:

```json
"repositories": [
    {
        "type": "vcs",
        "url": "https://github.com/moonshine-software/symfony"
    }
]
```

For local development use a `path` repository with `"options": {"symlink": true}` instead.

```shell
composer require moonshine/symfony:5.x-dev
php bin/console moonshine:install
```

Symfony Flex enables `MoonShineSymfonyBundle` in `config/bundles.php` automatically.
`moonshine:install` publishes `config/routes/moonshine.yaml`, links the MoonShine assets
to `public/vendor/moonshine` and creates `src/MoonShine` with a `Dashboard` page.
Resources and pages in `App\MoonShine` are registered automatically. Open `/admin`.

## Contributing

We welcome contributions from the community! If you’re interested in improving this integration, feel free to open issues, submit PRs, or suggest improvements.

Let’s build something amazing together 💫