# MultiLingual

A WordPress plugin that translates a whole site (any theme or page builder, including Avada) into several languages.

## How it works

| Part | What it does |
|---|---|
| **Language URLs** | Every extra language gets a prefix: `/ar/`, `/fr/about-us/`. The default language keeps clean URLs. The language is read from the URL before WordPress parses the request, and `home_url()` is filtered so permalinks, menus and canonical URLs stay in the current language. `/en/...` (the default language's slug) redirects to the clean URL. |
| **Page translation** | The final HTML of each front-end page is captured and split into tags and text. Only text, a few attributes (`alt`, `title`, `placeholder`, `aria-label`, button values) and SEO meta (`description`, `og:*`, `twitter:*`) are replaced. All other markup is left byte for byte as it was. Hard-coded internal links in content get the language prefix. |
| **String collection** | When a translated page is viewed, any new text is added to the translation list. Each page's texts are looked up in one query. |
| **Editor** | *MultiLingual → Translations* lets you filter by language, status, search text or page, edit translations inline, delete strings, machine-translate the selected ones, and import or export CSV. The **Translate Page** item in the admin bar opens the editor filtered to the page you are viewing. |
| **SEO** | `hreflang` alternates plus `x-default`, the `<html lang>` attribute, and `og:locale`. |
| **RTL** | Each language has a right-to-left flag. It sets `dir="rtl"`, makes `is_rtl()` true (so the theme loads its RTL styles), and adds the body classes `mlg-rtl` and `mlg-lang-xx`. |
| **Locale** | The WordPress locale switches to the language, so any installed `.mo` files for the theme and plugins are used. |
| **Switchers** | A floating switcher, a menu item in any theme menu location, the shortcodes `[multilingual]` / `[multilingual style="list"]`, and `mlg_language_switcher()`. |
| **Machine translation** | Optional, through Google Cloud Translation v2 or DeepL (free and pro keys). It can be run on demand from the editor, or automatically on page view (at most 60 strings per request). Machine translations are flagged and never overwrite your own edits. |

## Visual translation editor

Open it from **MultiLingual Editor** in the admin bar, from *MultiLingual → Settings → Translate Site*, or with *Open visual editor* on the Translations screen.

* The left sidebar has a **Translation Editor** tab and a **String Translation** tab. On the right, the live page loads in an iframe.
* Hover any text, image alt, placeholder or button and click the **pencil** to select it. You can also pick it from the *Strings on this page* dropdown, which is grouped into texts, attributes and SEO/page title and can be filtered.
* **From original string** shows the source text. There is one **To {language}** box per language, each with a status (translated, machine or not translated) and **Discard changes**. If an engine is configured, a **Machine translate** suggestion is available.
* **Save** (or Ctrl+S) stores the translation. The page in the iframe updates live while you type.
* **Undo / redo** apply to saved changes. Arrows step to the previous or next string. **View website in** switches the iframe's language, and **View website as** shows the page as the current user or a logged-out visitor.
* Links clicked inside the preview stay in the editor, so you can browse and translate page after page.
* **String Translation** searches every collected string on the site, filtered by status and language, and edits it in the same form.
* Preview mode requires `manage_options` and a nonce. It is never cached and sends `noindex`.

## Settings (tabs)

| Tab | Options |
|---|---|
| General | Default language; all languages (add from 40+ or a custom code, display name, slug, RTL, order, remove); language names (native, English or code); force language in custom links |
| Language Switcher | Floating switcher on/off, type (dropdown or side by side), position; menu location; open on click or hover; opposite-language button; size, colors, border width and radius; custom CSS; live preview |
| Automatic Translation | Enable; engine (Google or DeepL) and API key; test API credentials; block crawlers; daily character limit with today's usage; exclude words (kept untranslated inside sentences); exclude classes from machine translation only |
| Translate Site | Opens the visual editor |
| Advanced | Exclude classes; do-not-translate paths (with `*` wildcard); collect strings; translate numbers; x-default language; HTML lang format; hreflang format; date format per language; force trailing slash on home; delete data on uninstall |

## Excluding content

Add the class `notranslate` or the attribute `data-no-translation` (or `translate="no"`) to any element. You can list more classes under *Settings → Never translate*. The contents of `<script>`, `<style>`, `<code>`, `<textarea>` and `<svg>` are never translated.

## Template API

```php
mlg_current_language();            // 'ar'
mlg_default_language();            // 'en_US'
mlg_get_languages();               // code => [name, english, slug, rtl, ...]
mlg_url_for_language( 'ar' );      // current page in Arabic
mlg_language_switcher( [ 'style' => 'list', 'display' => 'code' ] );
mlg_translate( 'Read more' );      // string from the translation table
```

Filters: `mlg_should_translate`, `mlg_filter_home_url`, `mlg_normalized_string`, `mlg_language_catalog`.

## Data

* `{prefix}mlg_strings` stores the original texts (unique by md5).
* `{prefix}mlg_translations` stores one row per string and language, with status 1 for machine and 2 for human.
* Settings live in the `mlg_settings` option. Tables are only dropped on uninstall if *Settings → Uninstall* is checked.

## Known limits (v1)

* Text is translated node by node. `Click <a>here</a> now` is three separate strings, which matters for languages with different word order.
* URL slugs are not translated: `/ar/about-us/` keeps the English slug.
* There are no flag icons. The switcher shows language names or codes.
* The default language cannot have its own subdirectory (`/en/`).
* There is no translation memory: similar strings are not reused.
* Content loaded by AJAX is not passed through the translator, but it inherits the language from the referring page's URL (locale and links).
* Don't run it alongside another translation plugin such as TranslatePress. An admin notice warns you if one is active.

## Development

Clone into `wp-content/plugins/multilingual`, or link it there:

```powershell
New-Item -ItemType Junction -Path <site>\wp-content\plugins\multilingual -Target <this repo>
```
