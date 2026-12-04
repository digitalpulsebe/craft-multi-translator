# Multi Translator

Translate your site content using Deepl, Google Translate or ChatGPT.

## Requirements

This plugin requires Craft CMS 5.6 or later.

## Installation

You can install this plugin from the [Plugin Store](https://plugins.craftcms.com/multi-translator) or with Composer.

#### From the Plugin Store

Go to the Plugin Store in your project’s Control Panel and search for “Multi Translator”. Then press “Install”.

#### With Composer

Open your terminal and run the following commands:

```bash
composer require digitalpulsebe/craft-multi-translator -w && php craft plugin/install multi-translator
```

when using DDEV:

```bash
ddev composer require digitalpulsebe/craft-multi-translator -w && ddev exec php craft plugin/install multi-translator
```

## Translation Services

For now, we support these API services:

- Deepl - Create your account at [Deepl](https://www.deepl.com/nl/pro-api) to get an API Key
  - with support for [Glossaries](#manage-glossaries)
- Google Cloud Translation v2 - Create an API key in your [Cloud Console](https://console.cloud.google.com/)
- Google Cloud Translation v3 - Create a Service Account your [Cloud Console](https://console.cloud.google.com/iam-admin/serviceaccounts)
- OpenAI (ChatGPT) - Create an API key in at [OpenAI](https://platform.openai.com/)
  - also supports any [OpenAI-compatible endpoint](#openai-compatible-providers) (Azure OpenAI, Ollama, Groq, Mistral, Infomaniak AI Service, …)

### OpenAI-compatible providers

The **OpenAI API** provider supports a configurable base URL and custom model name, allowing you to point it at any OpenAI-compatible endpoint.

| Setting | Description | Default |
|---------|-------------|---------|
| **API Base URL** | Base URL of the API endpoint | `https://api.openai.com/v1` |
| **API model** | Model dropdown, or select "Custom" to enter a free-text model identifier | `gpt-4o` |
| **Custom model name** | Free-text model identifier (shown when "Custom" is selected) | — |

Both the base URL and model fields support Craft environment variables (e.g. `$OPENAI_BASE_URL`).

#### Example: Infomaniak AI Service

In your `.env`:

```bash
OPENAI_BASE_URL="https://api.infomaniak.com/2/ai/{product_id}/openai/v1"
OPENAI_API_KEY="your-infomaniak-api-token"
```

In the plugin settings: set Base URL to `$OPENAI_BASE_URL`, API Key to `$OPENAI_API_KEY`, select **Custom** as the model and enter e.g. `mistral3` or `qwen3`.

## Roadmap

Please let us know which API's and features are desired for this plugin!

## Plugin Settings

Configure options in the Craft control panel settings

![Screenshot](resources/img/screenshot_settings.png)

### Translation targets

- **Target sites**: switch off the sites that should never be overwritten by a translation, e.g. a site that only
  holds the source content. Disabled sites are hidden in every target menu (sidebar, bulk action, block/field modals,
  'More options...') and are skipped by 'All sites' and target groups. They can still be used as source.
- **Target groups**: named sets of sites to translate to in one go. They are listed right below 'All sites' in the
  target menus. Sites that are disabled as target, that the user cannot edit or that the element doesn't support are
  skipped.

  ![Screenshot](resources/img/screenshot_targetGroups.png)

## Permissions

For non-admin users, enable permissions under the 'Multi Translator' section:

- 'Manage settings'
  - this will allow CMS users to enter an API key and edit general settings
- 'Translate Content'
  - enables the element actions to [translate one-by-one](#translate-one-by-one), [per field](#translate-a-single-field) and [per block](#translate-a-block)
- 'Translate Content in bulk (element action)'
  - enables the bulk actions to [translate in bulk](#translate-in-bulk)

Translating [Freeform forms](#translate-freeform-forms) requires 'Translate Content' and Freeform's permission to manage the forms.

## Supported field types

- craft\fields\PlainText
- craft\fields\Table
- craft\redactor\Field
- craft\ckeditor\Field
- abmat\tinymce\Field
- craft\fields\Link
- presseddigital\linkit\fields\LinkitField
- verbb\doxter\fields\Doxter
- verbb\vizy\fields\VizyField
- craft\fields\Matrix (recursive)
- craft\fields\ContentBlock (recursive)
- benf\neo\Field (recursive)
- verbb\supertable\fields\SuperTableField (recursive)
- verbb\hyper\fields\HyperField
- nystudio107\seomatic\fields\SeoSettings
- ether\seo\fields\SeoField

## Usage

There are several ways to trigger a translation.

### Translate one-by-one

1. Navigate to the entry on the desired source site/language.
2. Use the buttons in the sidebar and select the target language, 'All sites' or a [target group](#translation-targets).

(you can reverse this flow by setting the default direction in the configuration)

![Screenshot](resources/img/screenshot_sidebar.png)

### Translate in bulk

1. Navigate to overview of entries you want to get translated.
2. Select the entries in the source language.
3. Use the 'Translate to' dropdown in the actions bar and choose the target language, 'All sites' or a [target group](#translation-targets)
4. A queue job will be started

![Screenshot](resources/img/screenshot_actions.png)

### Translate a single field

Use 'Translate field…' in the action menu of a field and pick the target site. Only that field is translated. Requires Craft 5.9+.

![Screenshot](resources/img/screenshot_translateField.png)

### Translate a block

Use 'Translate to…' in the action menu of a Matrix block and pick the target site. If the block doesn't exist in the target
site (e.g. propagation method "Only save entries to the site they were created in"), it is added as a new block.

![Screenshot](resources/img/screenshot_translateBlock.png)

### Manage Glossaries

When using DeepL API, you can add a glossary for [supported language pairs](https://developers.deepl.com/docs/api-reference/glossaries).
When translating, the plugin will search a glossary for the appropriate source and target language.
There can only be **one glossary for each language pair**.

![Screenshot](resources/img/screenshot_glossaries.png)

### DeepL style rules and custom instructions

When using the DeepL API, you can apply the [style rules](https://developers.deepl.com/docs/api-reference/style-rules) configured in your DeepL account.
Style rules are created and edited in your DeepL account. On the Style Rules screen you can fetch them and enable **one style rule per target language**;
when translating into that language, the plugin passes the style rule along.

You can also configure up to 10 free-text **custom instructions** (max 300 characters each) in the DeepL provider settings.
They are applied when translating into the target languages supported by DeepL (German, English, Spanish, French, Italian, Japanese, Korean and Chinese).

Custom instructions require DeepL's next-generation language model. If the plugin is configured to use the classic model,
translations using custom instructions are upgraded to the next-generation model automatically.

### Translate Freeform forms

With [Freeform](https://plugins.craftcms.com/freeform) 5.7+ **Pro** and *Site-Aware Forms* enabled, a 'Freeform Forms'
page appears in the Multi Translator section. Select one or more forms, a source site and a target (a site, a target group
or 'All sites'), and the translation runs in the queue. The result is stored in the per-site translations of the form
builder, exactly as if they were entered in its 'Translations' mode. Link to a form directly with
`admin/multi-translator/freeform?formId=<id>`.

Translated: form name and messages (success, error, processing, pending, expired, limit reached), field labels,
instructions, placeholders, default values, error messages, labels of custom options, HTML and Rich Text content,
page names and button labels.

- Existing translations of the target site are overwritten, other sites are left untouched.
- Forms are only translated to the sites they are available in.
- Freeform only uses the translations of a form when 'Enable Translations' is on in its settings: the page can switch it on.
- Not translated: texts containing Twig, code-like values (e.g. placeholders like `ORD-12345`, `https://` or an email address), options from elements or predefined lists, Table, Cards and Opinion Scale
  layouts, email notification templates (these are not site-aware in Freeform) and Freeform's static messages
  (use Craft's [static message translations](https://craftcms.com/docs/5.x/system/sites.html#static-message-translations) for these).
- Close a form in the form builder while it is being translated: saving a form that was opened before overwrites the new translations.

Requires the 'Translate Content' permission, the 'Edit site' permissions for the source and target sites and the
permission to manage the form in Freeform.

## Extending with events

You can add your own logic by listening to these events:

### The `beforeElementTranslation` event

Example:

```php
use digitalpulsebe\craftmultitranslator\events\ElementTranslationEvent;
use digitalpulsebe\craftmultitranslator\services\TranslateService;

Event::on(
    TranslateService::class,
    TranslateService::EVENT_BEFORE_ELEMENT_TRANSLATION,
    function (ElementTranslationEvent $event) {
        $sourceElement = $event->sourceElement;
        $sourceSite = $event->sourceSite;
        $targetSite = $event->targetSite;
    
        if ($sourceSite->handle == 'disabledSite') {
            $event->isValid = false; // cancel translation for this scenario
        }
    }
);
```

### The `afterElementTranslation` event

Example:

```php
use digitalpulsebe\craftmultitranslator\events\ElementTranslationEvent;
use digitalpulsebe\craftmultitranslator\services\TranslateService;
use digitalpulsebe\craftmultitranslator\MultiTranslator;

Event::on(
    TranslateService::class,
    TranslateService::EVENT_AFTER_ELEMENT_TRANSLATION,
    function (ElementTranslationEvent $event) {
        $event->targetElement->slug = MultiTranslator::getInstance()->translate->translateText(
            $event->sourceSite->language,
            $event->targetSite->language,
            $event->sourceElement->slug
        );
    }
);
```

### The `beforeFieldTranslation` event

Example:

```php
use digitalpulsebe\craftmultitranslator\events\FieldTranslationEvent;
use digitalpulsebe\craftmultitranslator\services\TranslateService;

Event::on(
    TranslateService::class,
    TranslateService::EVENT_BEFORE_FIELD_TRANSLATION,
    function (FieldTranslationEvent $event) {
        if ($event->field->handle == 'fieldTable') {
            $event->isValid = false; // cancel translation for this field
        }
    }
);
```

### The `afterFieldTranslation` event

Example:

```php
use digitalpulsebe\craftmultitranslator\events\FieldTranslationEvent;
use digitalpulsebe\craftmultitranslator\services\TranslateService;

Event::on(
    TranslateService::class,
    TranslateService::EVENT_AFTER_FIELD_TRANSLATION,
    function (FieldTranslationEvent $event) {
        if ($event->field->handle == 'body') {
            $event->translatedValue = 'CUSTOM VALUE';
        }
    }
);
```

### Registering a custom API provider

The `EVENT_REGISTER_API_PROVIDERS` event on `TranslateService` lets you add your own translation provider without forking the plugin. This makes it possible to integrate services like Gemini, Claude, Azure AI, or any internal translator.

#### 1. Create a provider class

Extend `digitalpulsebe\craftmultitranslator\providers\Provider` and implement the required methods:

```php
<?php

namespace myplugin\providers;

use craft\helpers\App;
use digitalpulsebe\craftmultitranslator\providers\Provider;

class GeminiProvider extends Provider
{
    public static function getHandle(): string
    {
        return 'gemini';
    }

    public static function getDisplayName(): string
    {
        return 'Google Gemini';
    }

    public function getSettingsTemplatePath(): ?string
    {
        // Path to a Twig template that renders your provider's settings fields.
        // Return null if the provider needs no configurable settings.
        return 'my-plugin/_providers/gemini/_settings';
    }

    public function isConnected(): bool
    {
        try {
            // Perform a lightweight connectivity check.
            return !empty($this->getSetting('apiKey'));
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function translate(string $sourceLocale = null, string $targetLocale = null, string $text = null): ?string
    {
        if (empty($text)) {
            return null;
        }

        $apiKey = App::parseEnv($this->getSetting('apiKey', ''));
        $model  = $this->getSetting('model', 'gemini-2.0-flash');

        // ... call the Gemini API and return the translated string ...

        return null;
    }
}
```

**Key points:**

- Use `$this->getSetting(string $key, mixed $default)` to read your own settings — providers only have access to their own settings slice and cannot read settings belonging to other providers.
- Settings are stored in the database under `providers.{handle}` and are injected automatically when the provider is instantiated.
- `sourceLocale()` and `targetLocale()` helper methods are available from the base class for basic locale normalisation. Override them if your API expects a different format.

#### 2. Create a settings template

```twig
{# my-plugin/templates/_providers/gemini/_settings.twig #}
{% import '_includes/forms.twig' as forms %}

{{ forms.autosuggestField({
    label: 'Gemini API Key',
    name: 'apiKey',
    suggestEnvVars: true,
    value: settings.apiKey ?? '',
}) }}

{{ forms.textField({
    label: 'Model',
    name: 'model',
    value: settings.model ?? 'gemini-2.0-flash',
}) }}
```

The `settings` variable is your provider's own settings array.

#### 3. Register the provider

Listen for `EVENT_REGISTER_API_PROVIDERS` in your plugin or module's `init()`:

```php
use digitalpulsebe\craftmultitranslator\events\RegisterApiProvidersEvent;
use digitalpulsebe\craftmultitranslator\services\TranslateService;
use yii\base\Event;

Event::on(
    TranslateService::class,
    TranslateService::EVENT_REGISTER_API_PROVIDERS,
    function (RegisterApiProvidersEvent $event) {
        $event->providers[] = \myplugin\providers\GeminiProvider::class;
    }
);
```

Once registered, the provider will appear in the **API Provider** dropdown in the plugin settings, and its settings template will be shown automatically when it is selected.
