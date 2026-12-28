# Requirements

## System Requirements

| Requirement | Version |
|-------------|---------|
| [Craft CMS](https://craftcms.com/) | 5.12.7+ |
| [PHP](https://php.net/) | 8.2+ |

## Dependencies

Composer pulls these packages automatically. Craft plugin dependencies also need to be installed in the Control Panel.

| Package | Version | Purpose |
|---------|---------|---------|
| [verbb/formie](https://verbb.io/craft-plugins/formie) | 4.7.0+ | Required in Craft; provides the forms and submissions exposed by this API |
| [lindemannrock/craft-plugin-base](https://github.com/LindemannRock/craft-plugin-base) | 5.43.0+ | Shared base plugin utilities (helpers, traits, layouts) |
| [lindemannrock/craft-logging-library](https://github.com/LindemannRock/craft-logging-library) | 5.21.3+ | Required by Composer; install in Craft to enable log viewing |

The API exposes Formie data over HTTP, so Formie must be installed and enabled. Every API request is written to an access log through the Logging Library; install it in the Control Panel to view those logs there.

## Upgrading to Formie 4.7.0

If you previously disabled a field type, preview existing forms before going live. Formie now keeps saved fields of that type on the form, so inputs that were hidden may reappear. Disabling the type prevents editors from adding new fields of that type. Remove any unwanted fields from the form itself. Review the fields your API clients display.
