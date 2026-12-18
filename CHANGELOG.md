# Release Notes for Multi Translator

## 2.33.2 - 2026-12-18

### Fixed

- Never reset the slug of a Single when translating, so the slug of the homepage and other singles stays intact. (#149)

## 2.33.1 - 2026-12-09

### Fixed

- Support Vizy 4: translating a Vizy field no longer fails with "Call to undefined method VizyContentNode::serializeValue()". Vizy 3 stays supported. (fixes #148)

## 2.33.0 - 2026-12-04

### Added

- Translate Freeform forms (Freeform 5.7+ Pro with Site-Aware Forms): a new 'Freeform Forms' page translates form messages, field labels, instructions, placeholders, option labels, HTML and rich text content, page names and button labels into the per-site translations of the form builder. (#113)
- `TranslateService::translateValues()` translates the string values of any (nested) array with the configured provider.

## 2.32.1 - 2026-12-04

### Fixed

- Fix opening nested entries when "Save as draft" is on (fixes #145) (thx @ymilin)

## 2.32.0 - 2026-11-27

### Added

- Target groups: translate to a configured set of sites in one go. The groups are listed below 'All sites' in every target menu. (#120)
- Disable sites as translation target, e.g. sites that only hold source content. Disabled sites are hidden in the target menus and skipped by 'All sites' and target groups. (#133)
- 'All sites' and target groups are now also available on the 'More options...' page.
- Translate a Matrix block to sites where it doesn't exist (e.g. propagation method "Only save entries to the site they were created in"): the translation is added as a new block to the owner in the target site.

### Changed

- All target menus and controllers use the same target values: `all`, `group:<handle>` or a site id. The legacy `_ALL_` value of the bulk action still works.
- The sidebar translate links and the glossary/style rule buttons (fetch, enable, disable, delete) now send POST requests with a CSRF token instead of GET links.
- The Glossaries and Style Rules pages and subnav items require the "Translate Content" permission.

### Security

- All plugin controller actions are control panel only and require the "Access the control panel" permission. Users without control panel access can no longer reach them through site action requests.
- Translating now checks the element permissions of the current user (view, and save or create drafts) and the "Edit site" permission for the source site, in the sidebar, field and block translations, the 'More options...' page and the bulk element action.
- The 'More options...' page can only override the translation options shown on that page. Before, any provider setting (API base url, credentials file path, disabled target sites, ...) could be overridden by users without the "Manage settings" permission.
- Fix CSRF: translating, and fetching, enabling, disabling or deleting glossaries and style rules, could be triggered through a GET link.
- The review actions (field, block and 'More options...') check permissions before loading the element.

### Fixed

- Deleting a glossary now also deletes it in the DeepL account.

## 2.31.4 - 2026-11-27

### Fixed

- Fix "Invalid field handle" error when translating a Matrix field nested in a Content Block (regression in 2.31.2) (fixes #144)
- Fix internal links in Matrix entries not being updated to the target site when the block doesn't exist there yet, e.g. with propagation method "Only save entries to the site they were created in" (regression in 2.31.2) (fixes #143)

## 2.31.3 - 2026-11-13

### Changed

- Apply DeepL style rules per regional variant (DE-CH) ( #142)

## 2.31.2 - 2026-11-13

### Added

- Warn before creating translated drafts when another entry draft is still unapplied.

### Fixed

- Preserve untranslated Matrix block values on the target site when translating. (fixes #140)

## 2.31.1 - 2026-10-27

### Fixed

- Fix nested Neo blocks being flattened to the root level when translating an entry to a site it doesn't exist in yet (sections with custom propagation). The source entry was re-saved before its blocks were serialized, which lost the block levels.

## 2.31.0 - 2026-10-06

### Changed

- Use array translation for the providers that support it. Reduces character count and cost.

### Fixed

- catch case where provider settings are not read as an array (fixes #139)

## 2.30.0 - 2026-09-17

### Added

- DeepL style rules: a new Style Rules screen to fetch the style rule lists from your DeepL account and enable one per target language (fixes #135) (thanks @PhilReinking)
- DeepL custom instructions: up to 10 free-text instructions applied when translating into supported target languages (fixes #135) (thanks @PhilReinking)

## 2.29.0 - 2026-09-08

### Added

- Per-field translation: a "Translate field…" action menu item appears on each translatable field in the CP element editor (requires Craft 5.9+). Clicking it opens a modal to pick a target site and translates only that field, leaving all other field values untouched.

## 2.28.7 - 2026-08-26

### Fixed

- handle empty serialized content in ContentBlock to prevent merging issues (fixes #134)

## 2.28.6 - 2026-08-20

### Added

- use translation function to allow localization across plugin UI labels and messages
- new GPT-5.6 models in the settings list

## 2.28.5 - 2026-08-20

### Fixed

- fix Content Block inside translatable Matrix loses values for untranslatable fields (fixes #132)

## 2.28.4 - 2026-07-23

### Fixed

- fix: ensure existingSettings are array before merging (fixes #130)

## 2.28.3 - 2026-06-25

### Fixed

- fix deepl glossaries after provider refactoring (fixes #125)

## 2.28.2 - 2026-06-19

### Fixed

- fix error on advanced review: remove defaultEnglish setting

## 2.28.1 - 2026-06-19

### Fixed

- allow translation of alt field with custom altTranslationMethod
- only save rootElements to drafts when setting is enabled (fixes #123)

## 2.28.0 - 2026-06-09

### Added

- refactor api services to providers and allow for custom API provider registration

## 2.27.1 - 2026-05-29

### Fixed

- fix error when reviewing variant translations (fixes #115)

## 2.27.0 - 2026-04-24

### Added

- support OpenAI-compatible endpoints (base URL and custom model) (thanks @riccardolardi)

### Fixed

- fix error when reviewing product translations (fixes #115)
- fix translate draft products

## 2.26.0 - 2026-04-24

### Added

- add support for Doxter field translation (fixes #108)

### Changed

- split payloads after 50k characters (#75)

### Fixed

- set 'mime_type' as 'text/plain' to keep newlines in Google v3 api when translating plain text (#109)

## 2.25.2 - 2026-04-13

### Added

- add support for translating blocks to all sites (fixes #79)
- add support for Google Cloud Service Account file path configuration (fixes #110)

### Changed

- move 'all sites' options to the top (fixes #76)
- let users translate to all the sites they have access to

### Fixed

- fix: update translation model instructions to the correct format (fixes #107)

## 2.25.1 - 2026-04-09

### Fixed

- fix: google setting return type error (fixes #106)

## 2.25.0 - 2026-04-03

### Added

- Google Cloud Translation v3 API support

## 2.24.0 - 2026-04-03

### Fixed

- Handle regional Chinese and Spanish target languages supported by Deepl
- split large serialized docs in parts

## 2.23.2 - 2026-03-20

### Added

- Adding GPT models 5.1, 5.2, 5.4, 5.4 mini and 5.4 nano (thanks @birgerstoeckelmann)

## 2.23.1 - 2026-03-13

### Fixed

- fix: changed template placeholders in instructions (thanks @shoored)

## 2.23.0 - 2026-02-05

### Added

- Add support for Link (native) fields

### Fixed

- map 'no' to 'nb' for DeepL
- fix translating empty linkit fields

## 2.22.2 - 2026-01-28

### Fixed

- Fixed issue after update to craft 5.9, it's no longer possible to instantiate objects that don’t extend yii\base\BaseObject via the create() Twig function, use craft variable instead

## 2.22.1 - 2025-12-17

### Changed

- Change minimum deepl-php dependency version to ^1.15

## 2.22.0 - 2025-12-10

### Added

- Add setting to selecting DeepL language models.

### Changed

- Correct a few issues found on the Translate Review screen. (#88) (Thanks @taylordaughtry) 

## 2.21.4 - 2025-12-08

### Fixed

- Reset slug when the setting is enabled. (fixes #89)

## 2.21.3 - 2025-12-08

### Fixed

- Ensure linkText is nullable and fix linkSiteId reference in Hyper deserialization (fixes #90)

## 2.21.2 - 2025-12-03

### Fixed

- Fix "Setting unknown property: craft\behaviors\CustomFieldBehavior::id" use setElementTranslation for Drafts too (fixes #86)

## 2.21.1 - 2025-11-17

### Fixed

- TranslateService constants declaration without type to be compatible with PHP < 8.3 (fixes #83)

## 2.21.0 - 2025-11-14

### Changed

- Introduce field serializer classes to refactor translation workflow
- Convert all translatable content to HTML format before translation for improved efficiency
- Replace field-by-field translation with unified serialization approach
- Add extensible serializer system with support for custom field types via events

## 2.20.2 - 2025-10-30

### Changed

- improve draft naming and revision notes during the translation process (fixes #72)

## 2.20.1 - 2025-10-28

### Fixed

- migration column 'enabled' default value type (fixes #78)

## 2.20.0 - 2025-10-23

### Added

- fetch glossaries from the DeepL API
- enable/disable glossaries
- translate Commerce Variants from element actions and sidebar
- setting to translate disabled Commerce Variants
- setting to translate disabled Matrix Elements

### Changed

- delete/update/create glossaries in DeepL API with the new v3 endpoint

## 2.19.0 - 2025-09-19

### Changed

- restrict translation targets according to permissions; require permissions in controllers for user to editSite

## 2.18.0 - 2025-09-11

### Added

- add support for the 'Content Block' field type

## 2.17.1 - 2025-09-05

### Fixed

- translate block button label text

## 2.17.0 - 2025-09-05

### Added

- translate matrix blocks from context-menu action

### Changed

- update openai prompt use `locale_get_display_name` instead of `locale_get_display_language`

### Fixed

- handle null when translating nested entries
- change panel class to fix styling (#63)

## 2.16.1 - 2025-08-08

### Fixed

- fix translate Hyper linked entry siteId

### Changed

- remove hardcoded timeout for guzzle client for openai

## 2.16.0 - 2025-07-04

### Added

- event beforeElementTranslation
- event afterElementTranslation
- event beforeFieldTranslation
- event afterFieldTranslation

## 2.15.0 - 2025-06-20

### Added

- add custom prompt setting for openai api
- add translate to all sites from sidebar
- add translate to all sites from actions

## 2.14.0 - 2025-06-19

### Added

- new setting to choose between Translate buttons directions

### Changed

- new less confusing UI in the sidebar

## 2.13.0 - 2025-05-26

### Changed

- filter empty rows for glossaries
- catch and flash errors when saving glossaries
- update deepl supported languages for glossaries

## 2.12.0 - 2025-04-28

### Added

- Extra permission for bulk translating

### Fixed

- use multiTranslateContent permission for review template

## 2.11.0 - 2025-04-08

### Added

- translate nested Entries inside CKEditor (fixes #35)

## 2.10.7 - 2025-03-28

### Fixed

- use className(element) instead of deprecated className (fixes #44)

## 2.10.6 - 2025-03-26

### Fixed

- fix error getDisabledFields(): Return value must be of type array, string returned x2

## 2.10.5 - 2025-03-25

### Added

- Disabled fields setting

### Fixed

- fix error getDisabledFields(): Return value must be of type array, string returned

## 2.10.4 - 2025-02-06

### Fixed

- fix link-field losing type after serialisation (#38)
- fix UI padding lost after Craft update (#36)

### Changed

- Changed prompt for chat-gpt to avoid additional text in short prompts (#37) Thanks @pascal-blaser

## 2.10.3 - 2025-01-06

### Changed

- new icon-mask logo

## 2.10.2 - 2024-12-13

### Fixed

- update existing glossaries name and language pair

## 2.10.1 - 2024-12-03

### Changed

- update legend title in review template

## 2.10.0 - 2024-12-03

### Added

- Add Linkit field support (Merged PR #28)

## 2.9.0 - 2024-11-29

### Added

- on the fly settings override with "more options" button in the sidebar
- translate to another target site from the sidebar

## 2.8.0 - 2024-11-15

### Added

- setting: save as draft, to always create a new draft

### Changed

- moved settings to database

## 2.7.3 - 2024-11-14

### Fixed

- check against PropagationMethod enum instead of constant

## 2.7.2 - 2024-10-30

### Fixed

- fix overwriting neo blocks for all propagation methods

## 2.7.1 - 2024-10-21

### Fixed

- read neo propagationMethod instead of translationMethod (fixes #23)

## 2.7.0 - 2024-08-13

### Added

- added support for verbb\hyper\fields\HyperField
- more openai models in settings list
- translate alt fields for assets

### Fixed

- fix js syntax when registering action trigger
- only translate title when translatable
- use temperature setting in openai body
- fix special case to avoid neo overwriting blocks in all languages, reported by @lenvanessen in issue #16

## 2.6.0 - 2024-07-09

### Added
- added support for Asset Elements

## 2.5.3 - 2024-07-08

### Added
- added support for abmat\tinymce\Field; PR from @HigumaSan4050

## 2.5.2 - 2024-06-18

### Fixed
- glossaries table in install migration as well

## 2.5.1 - 2024-06-12

### Fixed
- supported language list glossaries

## 2.5.0 - 2024-06-12

### Added
- DeepL Glossaries

## 2.4.0 - 2024-04-19

### Added
- Update internal CKeditor links
- Support for Vizy field

## 2.3.0 - 2024-04-05

### Added
- Add support for SEO field from ether/seo
- Add support for SEO field from nystudio107/craft-seomatic

## 2.2.0 - 2024-03-27

### Added
- Commerce products support

### Fixed
- avoid html entities in google translated results

## 2.1.0 - 2024-03-15

### Added
- OpenAI API (ChatGPT) support

## 2.0.1 - 2024-02-27

### Added
- debug logging
- support for drafts
- log validation errors

### Fixed
- support voor regional pt target locales for Deepl API
- ignore revisions
- typo double $
- Check that logging dispatcher exists, to avoid error when testing
- fix Undefined variable $locale when processing empty sourceLocale

## 2.0.0 - 2024-02-09

### Updated
- Craft 5 support

## 1.19.0 - 2025-09-19

### Changed

- restrict translation targets according to permissions; require permissions in controllers for user to editSite

## 1.18.1 - 2025-06-25

### Changed

- remove hardcoded timeout for guzzle client for openai

## 1.18.0 - 2025-06-20

### Added

- new setting to choose between Translate buttons directions
- add custom prompt setting for openai api
- add translate to all sites from sidebar
- add translate to all sites from actions

### Changed

- new less confusing UI in the sidebar

## 1.17.0 - 2025-05-26

### Changed

- filter empty rows for glossaries
- catch and flash errors when saving glossaries
- update deepl supported languages for glossaries

## 1.16.0 - 2025-04-28

### Added

- Extra permission for bulk translating

### Fixed

- use multiTranslateContent permission for review template

## 1.15.8 - 2025-03-26

### Fixed

- fix error getDisabledFields(): Return value must be of type array, string returned x2

## 1.15.7 - 2025-03-25

### Fixed

- fix saving disabledFields in settings

## 1.15.6 - 2025-03-25

### Added

- Disabled fields setting

### Fixed

- fix error getDisabledFields(): Return value must be of type array, string returned

## 1.15.5 - 2025-02-06 

### Fixed

- fix link-field losing type after serialisation (#38)

### Changed
 
- Changed prompt for chat-gpt to avoid additional text in short prompts (#37) Thanks @pascal-blaser

## 1.15.4 - 2025-01-20

### Fixed

- fix matrix blocks translated content is not saved when translating to drafts (fixes issue #34)

## 1.15.3 - 2025-01-06

### Changed

- new icon-mask logo

## 1.15.2 - 2024-12-13

### Fixed

- update existing glossaries name and language pair

## 1.15.1 - 2024-12-03

### Changed

- update legend title in review template

## 1.15.0 - 2024-12-03

### Added

- Add Linkit field support (Merged PR #28)

## 1.14.0 - 2024-11-27

### Added

- on the fly settings override with "more options" button in the sidebar
- translate to another target site from the sidebar

## 1.13.0 - 2024-11-15

### Added

- setting: save as draft, to always create a new draft

### Changed

- moved settings to database

## 1.12.2 - 2024-10-30

### Fixed

- fix overwriting neo blocks for all propagation methods

## 1.12.1 - 2024-10-23

### Fixed

- read neo propagationMethod instead of translationMethod (fixes #23)

## 1.12.0 - 2024-08-13

### Added

- added support for verbb\hyper\fields\HyperField
- more openai models in settings list

### Fixed

- fix js syntax when registering action trigger
- only translate title when translatable
- use temperature setting in openai body

## 1.11.0 - 2024-07-09

### Added
- added support for Asset Elements
- added support for abmat\tinymce\Field; PR from @HigumaSan4050

## 1.10.2 - 2024-06-18

### Fixed
- glossaries table in install migration as well

## 1.10.1 - 2024-06-12

### Fixed
- supported language list glossaries

## 1.10.0 - 2024-06-12

### Added
- DeepL Glossaries

## 1.9.0 - 2024-04-19

### Added
- Update internal CKeditor links
- Support for Vizy field

## 1.8.1 - 2024-04-05

### Fixed
- typo classname

## 1.8.0 - 2024-04-05

### Added
- Add support for SEO field from ether/seo
- Add support for SEO field from nystudio107/craft-seomatic

## 1.7.1 - 2024-03-27

### Fixed
- avoid html entities in google translated results

## 1.7.0 - 2024-03-27

### Added
- Commerce products support

## 1.6.0 - 2024-03-15

### Added
- OpenAI API (ChatGPT) support

## 1.5.6 - 2024-02-27

### Fixed
- fix Undefined variable $locale when processing empty sourceLocale

## 1.5.5 - 2024-02-26

### Fixed
- Check that logging dispatcher exists, to avoid error when testing

## 1.5.4 - 2024-02-26

### Fixed
- typo double $

## 1.5.3 - 2024-02-26

### Added
- log validation errors

## 1.5.2 - 2024-02-26

### Added
- debug logging

### Fixed
- support voor regional pt target locales for Deepl API

## 1.5.0 - 2024-02-23

### Added
- support for drafts

### Fixed
- ignore revisions

## 1.4.2 - 2024-01-02

### Updated
- accept empty sourceLocales

## 1.4.1 - 2023-12-28

### Fixed
- only process text fields in table fields

## 1.4.0 - 2023-12-27

### Added
- Google Cloud Translation integration

## 1.3.2 - 2023-12-27

### Fixed
- unknown mode

## 1.3.1 - 2023-12-20

### Added
- logo

## 1.3.0 - 2023-12-18

### Updated
- renamed settings

### Removed
- copy only action

## 1.2.0 - 2023-12-15

### Updated
- renamed plugin to Multi Translator

## 1.1.1 - 2023-11-15

### Fixed
- fix keep enabled status of elements

## 1.1.0 - 2023-11-15

### Added
- copy only action

## 1.0.2 - 2023-10-18

### Fixed
- find disabled elements

## 1.0.1 - 2023-10-18

### Fixed
- only allow copy from existing sites
- create entries for some propagation methods

## 1.0.0
- Initial release
