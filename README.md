# MultiLingual

A WordPress plugin that translates a whole site (any theme or page builder, including Avada) into several languages.

![Visual translation editor](docs/screenshots/visual-editor.png)

## Installation

**Requirements:** WordPress 5.8 or later, PHP 7.4 or later, and pretty permalinks (*Settings → Permalinks* set to anything except "Plain").

1. Download **`multilingual-1.5.0.zip`** from the [latest release](https://github.com/sita-egypt/multilingual/releases/latest). Download the zip attached to the release, not GitHub's "Source code" archive, so the folder inside is named `multilingual`.
2. In the site's dashboard, go to **Plugins → Add New Plugin → Upload Plugin**, choose the zip, then click **Install Now** and **Activate**.
3. If another translation plugin (TranslatePress, WPML, Polylang, Weglot …) is active, deactivate it. Two translation plugins on one site fight over the URLs and the page output.
4. Go to **MultiLingual → Settings → General**. Check the default language (the language your content is written in), add your other languages, and click **Save**.
5. Add a language switcher: keep the floating switcher (*Language Switcher* tab), or add the items under **Appearance → Menus → Language Switcher (MultiLingual)**, or use the `[multilingual]` shortcode.
6. Open **MultiLingual Editor** in the admin bar and start translating. Optionally, add a Google or DeepL key under *Automatic Translation*.
7. If the site uses a page cache (WP Rocket, LiteSpeed Cache, W3 Total Cache, a host cache …), clear it once so cached pages pick up the new language URLs.

**Updating:** download the new release zip and upload it the same way. WordPress asks whether to replace the installed version; choose **Replace current with uploaded**. Translations and settings are kept.

**Uninstalling:** translations are kept when you delete the plugin, unless *Settings → Advanced → Delete data on uninstall* is on.

**Moving to another site:** translations are stored in the database, not in the plugin. To copy them, export a CSV per language from *MultiLingual → Translations* and import it on the other site.

## Screenshots

*Illustrations with a sample site.*

| | |
|---|---|
| ![Visual editor](docs/screenshots/visual-editor.png) **Visual editor.** Hover any text and click the pencil. | ![Translation blocks](docs/screenshots/translation-block.png) **Translation blocks.** Translate a paragraph with links as one string. |
| ![Translation memory](docs/screenshots/translation-memory.png) **Translation memory.** Translations of similar strings are suggested. | ![Front end](docs/screenshots/front-end.png) **Front end.** Right-to-left layout and the floating switcher. |
| ![Settings](docs/screenshots/settings.png) **Settings.** Languages, slugs and RTL. | ![Menus](docs/screenshots/menus.png) **Menus.** Language items for any menu. |

## How it works

| Part | What it does |
|---|---|
| **Language URLs** | Every extra language gets a prefix: `/ar/`, `/fr/about-us/`. The default language keeps clean URLs. The language is read from the URL before WordPress parses the request, and `home_url()` is filtered so permalinks, menus and canonical URLs stay in the current language. `/en/...` (the default language's slug) redirects to the clean URL. |
| **Page translation** | The final HTML of each front-end page is captured and split into tags and text. Only text, a few attributes (`alt`, `title`, `placeholder`, `aria-label`, button values) and SEO meta (`description`, `og:*`, `twitter:*`) are replaced. All other markup is left byte for byte as it was. Hard-coded internal links in content get the language prefix. |
| **String collection** | When a translated page is viewed, any new text is added to the translation list. Each page's texts are looked up in one query. For visitors this only happens on plain page addresses: never on search or 404 pages, URLs with a query string, or POST requests, so visitor input (a search term, a held comment) never reaches the list. Administrators and the visual editor always collect. |
| **Editor** | *MultiLingual → Translations* lets you filter by language, status, search text or page, edit translations inline, delete strings, machine-translate the selected ones, and import or export CSV. The **Translate Page** item in the admin bar opens the editor filtered to the page you are viewing. |
| **SEO** | `hreflang` alternates plus `x-default`, the `<html lang>` attribute, and `og:locale`. |
| **RTL** | Each language has a right-to-left flag. It sets `dir="rtl"`, makes `is_rtl()` true (so the theme loads its RTL styles), and adds the body classes `mlg-rtl` and `mlg-lang-xx`. |
| **Locale** | The WordPress locale switches to the language, so any installed `.mo` files for the theme and plugins are used. |
| **Switchers** | A floating switcher, a menu item in any theme menu location, the shortcodes `[multilingual]` / `[multilingual style="list"]`, and `mlg_language_switcher()`. |
| **Menu items** | *Appearance → Menus* has a **Language Switcher (MultiLingual)** box with *Opposite Language*, *Current Language* and one item per language. Put the languages under *Current Language* for a dropdown; the current language is not repeated in it. |
| **Text added by JavaScript** | Text that scripts add after the page loads (sliders, popups, AJAX content, placeholders, titles, alt text) is translated in the browser. Visitors only read translations; new texts are added to the list only while an administrator browses the site. |
| **Machine translation** | Optional, through Google Cloud Translation v2 or DeepL (free and pro keys). It can be run on demand from the editor, or automatically on page view (at most 60 strings per request, only for strings already in the list, under the same rules as string collection). The daily character limit is reserved before each request, so parallel page views cannot go over it. Machine translations are flagged and never overwrite your own edits. |

## Visual translation editor

Open it from **MultiLingual Editor** in the admin bar, from *MultiLingual → Settings → Translate Site*, or with *Open visual editor* on the Translations screen.

* The left sidebar has a **Translation Editor** tab and a **String Translation** tab. On the right, the live page loads in an iframe.
* Hover any text, image alt, placeholder or button and click the **pencil** to select it. You can also pick it from the *Strings on this page* dropdown, which is grouped into texts, attributes and SEO/page title and can be filtered.
* **From original string** shows the source text. There is one **To {language}** box per language, each with a status (translated, machine or not translated) and **Discard changes**. If an engine is configured, a **Machine translate** suggestion is available.
* **Save** (or Ctrl+S) stores the translation. The page in the iframe updates live while you type.
* **Translation blocks.** When a paragraph mixes text with links or bold words, a second button appears next to the pencil: **Translate entire block element**. The whole element becomes one string, with the inline tags shown as markers: `Read {1}our terms{/1} first.` Move the markers to where the words go in the translation, but keep all of them. Links keep their URLs and attributes. **Split block** goes back to one string per text piece.
* **Translation memory.** Under each language box, translations of similar strings (70% alike or more) are offered. Click one to use it.
* **Page progress.** The sidebar shows how much of the page is translated into the language you are viewing, or into every language when you view the default one.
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
| Advanced | Translate text added by JavaScript; exclude classes; do-not-translate paths (with `*` wildcard); collect strings; translate numbers; x-default language; HTML lang format; hreflang format; date format per language; force trailing slash on home; delete data on uninstall |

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

* `{prefix}mlg_strings` stores the original texts (unique by md5). `is_block` marks merged translation blocks.
* `{prefix}mlg_translations` stores one row per string and language, with status 1 for machine and 2 for human.
* Settings live in the `mlg_settings` option. Tables are only dropped on uninstall if *Settings → Uninstall* is checked.

## Known limits

* Text is translated node by node unless you merge the element into a block in the visual editor. Blocks work for elements that contain only text and inline tags (links, bold, italics, line breaks).
* URL slugs are not translated: `/ar/about-us/` keeps the English slug.
* There are no flag icons. The switcher shows language names or codes.
* The default language cannot have its own subdirectory (`/en/`).
* Translation memory only suggests; it never fills in translations by itself.
* Content loaded by AJAX is translated in the browser after it appears, so it may show in the original language for a moment.
* Don't run it alongside another translation plugin such as TranslatePress. An admin notice warns you if one is active.

## Development

Clone into `wp-content/plugins/multilingual`, or link it there:

```powershell
New-Item -ItemType Junction -Path <site>\wp-content\plugins\multilingual -Target <this repo>
```

**Never use Delete on the Plugins screen while the plugin is linked.** WordPress follows the junction and deletes the files of this repository, `.git` included. To remove a linked copy, deactivate the plugin, then delete only the link:

```powershell
cmd /c rmdir <site>\wp-content\plugins\multilingual
```

To test uninstalling, install a release zip or a copy of the folder instead of the junction.

To build a release zip (the `docs` folder and git files are left out, see `.gitattributes`):

```powershell
git archive --format=zip --prefix=multilingual/ -o multilingual-1.5.0.zip v1.5.0
```
