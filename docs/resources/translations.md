# Translations

Formie REST API's Control Panel UI is translated into 12 languages out of the box. (API responses themselves are data, not translated.)

## Supported languages

| Language | Code |
|----------|------|
| English | `en` |
| German | `de` |
| French | `fr` |
| Dutch | `nl` |
| Spanish | `es` |
| Arabic | `ar` |
| Italian | `it` |
| Portuguese | `pt` |
| Japanese | `ja` |
| Swedish | `sv` |
| Danish | `da` |
| Norwegian Bokmål | `nb` (also `no`) |

Translations are applied automatically based on the user's preferred language in Craft's Control Panel settings.

Choose **Norwegian Bokmål** in your Craft account. For custom wording in the control panel, use `translations/nb/formie-rest-api.php`. Sites using `nb-NO` also fall back to `nb`. Existing `no` and `no-NO` sites keep their `no` overrides. Nynorsk (`nn`) is a separate language.

## Overriding translations

Override any string by creating a static translation file in your project:

```
translations/
└── de/
    └── formie-rest-api.php
```

```php
<?php

return [
    'API Keys' => 'API-Schlüssel',  // Override the default
];
```

Only the keys you include are replaced — everything else uses the plugin's built-in translations.

See [Craft's Static Translation Strings](https://craftcms.com/docs/5.x/system/sites.html#static-message-translations) for details.

## Contributing translations

Found a translation issue? [Open an issue](https://github.com/LindemannRock/craft-formie-rest-api/issues) with the language, the current string, and your suggested correction.
