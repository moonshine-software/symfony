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

## Authentication

Without `symfony/security-bundle` the admin panel is open. With it, MoonShine shows the login page,
the user profile and the logout button. Configure a firewall for `/admin` with any user provider:

```yaml
# config/packages/security.yaml
security:
    firewalls:
        moonshine:
            pattern: ^/admin
            provider: your_user_provider
            form_login:
                login_path: moonshine.login
                check_path: moonshine.authenticate
                username_parameter: username
                password_parameter: password
                enable_csrf: true
                csrf_parameter: _token
                csrf_token_id: moonshine
                default_target_path: moonshine.index
            logout:
                path: moonshine.logout
                target: moonshine.login
    access_control:
        - { path: ^/admin/login, roles: PUBLIC_ACCESS }
        - { path: ^/admin, roles: ROLE_ADMIN }
```

## CSRF

Requests to `moonshine.*` routes are checked with `symfony/security-csrf` (token id `moonshine`).
Forms send the `_token` field, async requests send the `X-XSRF-TOKEN` header from the `XSRF-TOKEN` cookie.

## Contributing

We welcome contributions from the community! If you’re interested in improving this integration, feel free to open issues, submit PRs, or suggest improvements.

Let’s build something amazing together 💫