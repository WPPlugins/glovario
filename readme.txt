=== Glovario – Global Variables & Shortcodes ===
Contributors:      bottegawp
Donate link:       https://ko-fi.com/bottegawp
Tags:              global variables, shortcode, reusable content, scheduled content, text replacement
Requires at least: 6.4
Tested up to:      7.2
Requires PHP:      7.4
Stable tag:        1.0.2
License:           GPLv2 or later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

Turn repeated text into global variables. Update phone numbers, opening hours, and links across your site. Schedule changes and add a second language.

== Description ==

Change a phone number once and update every page that uses it. Glovario lets you manage phone numbers, opening hours, addresses, prices, links, email addresses, and images as global variables. Display a value with a shortcode or the Site Variable block, then edit it in one place whenever it changes.

= See a phone number update across several pages =

https://youtu.be/-w1jju6I7gQ

= Turn existing text into a global variable =

Select text and click **Make variable** in the WordPress block editor (Gutenberg), Classic Editor, Elementor, or Beaver Builder. Glovario replaces your selection with a reference to the new variable. Use **Insert variable** to add an existing value elsewhere, or paste a shortcode such as `[glvr key="company_phone"]`.

In Elementor, the tools are available in the Text Editor widget and in Elementor 4's Paragraph, Heading, and Button widgets. In Beaver Builder, use the Text Editor module.

= Find and replace repeated text with a preview =

Use **Replace everywhere now** to find exact matches in standard WordPress post and page content. Review each match in context and choose which ones to replace. For text stored inside page builder layouts, use the builder's editing tools.

= Migrate existing global variables and shortcodes =

Already using another plugin for variables or reusable snippets? Open **Glovario → Migration Assistant** (also linked from **Import / Export**). Choose compatible variables and preview which ones will be added, skipped, or overwritten, as well as which shortcode references can be converted. Migrate the variables and references together, or import the variables first and convert references later without reimporting.

The assistant supports static text and simple inline HTML such as links, bold text, and emphasis. It flags incompatible items for manual review and does not run code or deactivate the original plugin.

Open **View last result** in the assistant to review what undo would do. If an import overwrote a variable, compare the value applied by the migration with the value Glovario would restore. Undo is available for the latest operation for seven days, subject to checks that protect later edits.

= Schedule holiday hours, promotions, and images =

Give a variable a temporary value with a start and end date. Show holiday opening hours, a seasonal logo, or a time-limited offer, then return to the regular value when the schedule ends.

https://youtu.be/TvXr11KHy5s

= Show a different value in a second language =

Set a default value and a second-language value, such as an Italian address or an English booking link. Use the built-in language switcher or let Glovario follow the visitor's language in Polylang, TranslatePress, or Weglot. Glovario switches the values you provide for those two languages.

https://youtu.be/53uuPLARLFs

= Find where a variable is used before deleting it =

Open **Usage Inspector** to review the places Glovario detects. When deleting a variable, preview what happens if you keep the references, replace them with the current value, or remove them. Some references stored by themes or page builders may need manual review.

= Organize and reuse your values =

Create as many variables as you need and group them into searchable categories. Use text, multiline text, URLs, email addresses, numbers, and images from your Media Library. Move variables between installations with JSON import and export, or give editors permission to update values. Built-in values include the current year, today's date, and the site URL.

We're considering a Pro version. If there's something you'd like Glovario to do, tell us through the Share your feedback button on the plugin's screens, which opens a short survey in your language.

Site Variables are intended for reusable public content. Do not store passwords, API secrets, access tokens, or credentials.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it through the WordPress Plugins screen.
2. Activate Glovario.
3. Start from text you already have: in the block editor, Classic Editor, Elementor, or Beaver Builder, select text you repeat across the site (a phone number, an email address, opening hours) and click **Make variable**. Give it a name, and the selection becomes a variable; **Replace everywhere now** can swap the same text in the rest of your content too.
4. To show a variable somewhere else, click **Insert variable** where the cursor is, or add the Site Variable block.
5. You can also create variables by hand under Glovario → Site Variables in the administration menu and copy their shortcode or token.

Deactivation does not remove variables. Uninstall removes data only if the administrator first enables the explicit data-removal setting.

== Frequently Asked Questions ==

= How do I display a variable? =

Use `[glvr key="company_phone"]`, place `{{glvr:company_phone}}` in supported frontend text content, insert the searchable Site Variable block, or call `glovario_get_value( 'company_phone' )` from theme code.

= What are built-in variables? =

Built-ins are read-only values retrieved directly from WordPress, including `glovario_builtin_site_name`, `glovario_builtin_site_description`, `glovario_builtin_site_url`, `glovario_builtin_admin_email`, `glovario_builtin_current_year`, and `glovario_builtin_current_date`. They work through shortcode, token, block, Usage Inspector, and PHP API, and stay current without a saved duplicate.

= Can a shortcode have a fallback? =

Yes: `[glvr key="company_phone" fallback="Contact us"]`.

= Can one variable reference another? =

Yes. Text and Multiline values can contain `[glvr key="another_key"]`, including across multiple levels. Nested references inherit the same request and language context, so scheduled and language-specific values apply at every level. Cycles and excessive reference trees stop safely, using the nested shortcode fallback when supplied.

= Can I use a Site Variable in a page or post title? =

Yes. Enable title integration under Glovario → Site Variables, then insert a variable from the editor's Site Variable in title panel or type `[glvr key="company_name"]` directly in the title. The shortcode remains visible while editing and resolves on the frontend. Themes and page builders that use WordPress's normal title filters inherit the result; integrations that read the raw database title may need an adapter.

= What happens to a page address made from a title with a variable? =

When a published title like "Call us at [glvr key=…]" gives the page its address, the address uses the value at that moment. If you change the value later, the variable's screen lists the addresses made from the earlier value and asks whether to update them. Old addresses keep working: they redirect to the new ones.

= Does Weglot translate my variable values again? =

Weglot translates the whole page. When a variable has its own value for the visitor's language, Glovario marks it so Weglot leaves it unchanged (in shortcodes, tokens, and the Site Variable block). Titles, menus, and HTML attributes cannot carry that mark: there, correct the text in your Weglot translation list or add a Weglot glossary rule that keeps it unchanged.

= Is the value copied into post content? =

No. Shortcodes, tokens, and blocks store only the variable key and resolve the latest value on every render.

= Can Glovario convert text that already exists on my site? =

Yes. Choose Find matching content after creating a variable, from its row action, or under Glovario → Content Conversion. Glovario scans only when requested, previews exact matches in standard WordPress post content, lets you select content items, and replaces supported text-node occurrences with `{{glvr:key}}` after confirmation. It preserves WordPress revisions and leaves attributes, URLs, scripts, styles, code/preformatted regions, shortcodes, unsupported blocks, metadata, widgets/options, and third-party builder storage untouched.

= What happens when I delete a used variable? =

Glovario shows a real detected usage example and lets you leave the reference, replace detected references with the variable's current value, or remove them. Replacement previews highlight the exact change. If no usage is detected, deletion proceeds immediately. Detection is not exhaustive for PHP, themes, plugins, or third-party storage.

= Can I store passwords or API keys? =

No. Variables are reusable site content and can be visible on the front end. They are not a secrets vault.

= Which import and export formats are supported? =

JSON. An export contains your variables, their categories, scheduled and language values, and image references; importing it into another site recreates missing categories and finds the same images in that site's Media Library. Every file is fully validated before anything is written, and a preview shows what would change.

= Can I import variables and snippets from another plugin? =

Yes, if its stored data is supported. Open **Glovario → Migration Assistant** to see available sources and review what can be imported. Native post and page references can be converted after a preview. Builder fields, widgets, dynamic code, and complex markup need manual review. Keep the original plugin active until you have checked the migrated pages and resolved remaining references.

= What happens if my site uses more than two languages? =

Glovario is built for bilingual sites: it handles a default language and one second language, and no more. On a site with more languages, variables cannot have a value for the others; visitors in those languages see each variable's default value, and a red notice in the admin names your multilingual plugin and lists the languages concerned. The plugin is still useful there for content that does not change with the language, such as addresses, phone numbers, and email addresses.

= Does it work with Elementor 4's new widgets? =

Yes. The Paragraph, Heading, and Button widgets have the Make variable and Insert variable buttons in their text toolbar, both in the panel and in the floating toolbar when you edit the text directly on the page. The editor canvas shows each variable's current value, and the widget keeps the shortcode, so later changes to the variable appear everywhere.

= Can Glovario switch languages without another multilingual plugin? =

Yes, for two languages (the default and one more). In Standalone mode, enable the compact site-wide flag switcher under Locale Settings, insert the Glovario Language Switcher block, or use `[glvr_locale_switcher]`. The site-wide option is off by default and, when enabled, appears with safe spacing in the top-right header area on every public page. A visitor's allowlisted choice switches the frontend WordPress request locale, installed translation files, locale-aware formatting, document language, and locale-conditioned Site Variables together.

The switcher does not create or translate separate posts, menus, slugs, media, or URLs. Those require authored translations or a full multilingual plugin. When Polylang, TranslatePress, or a configured Weglot installation is active, Glovario automatically defers to it and hides the standalone selector. An unconfigured Weglot installation does not disable Glovario's selector. With other multilingual plugins, choose the WordPress request locale mode under Locale Settings so Glovario follows the language WordPress uses for each page.

= Does the standalone language switcher work with page caching? =

Yes, with supported cache plugins. LiteSpeed Cache, WP Super Cache, and W3 Total Cache keep one cached copy per language, so visitors who chose the second language also get cached pages, and saving a variable refreshes every copy. On OpenLiteSpeed servers, restart the web server once after switching to Standalone mode so it applies the new cache rule (Locale Settings reminds you). W3 Total Cache's Disk: Enhanced mode cannot keep a second copy, so Glovario makes visitors who chose the second language skip it (they get correct, uncached pages). Cloudflare, Varnish, and similar caches do not cache visitors with cookies in their standard setup; if yours caches every page (for example a Cloudflare "Cache Everything" rule), add a rule that skips the cache when the `glovario_locale` cookie is present. On Cloudflare: Caching, Cache Rules, a rule for `(http.cookie contains "glovario_locale=")` with Bypass cache. Locale Settings warns when it recognises Cloudflare, Fastly, or Varnish in front of your site. On Varnish, in `vcl_recv`: `if (req.http.Cookie ~ "glovario_locale=") { return (pass); }`. On nginx FastCGI cache: `fastcgi_cache_bypass $cookie_glovario_locale; fastcgi_no_cache $cookie_glovario_locale;`.

Locale Settings reports every detected provider, raw and normalized locale mappings, the provider Glovario follows, WordPress and Glovario locale values, provider destinations, and missing language packs. It warns when multiple multilingual providers are active or when the multilingual plugin's current language is not one of the two configured languages.

== Screenshots ==

1. Select a phone number in the editor and turn it into a reusable variable.
2. Preview matching text on other pages and choose exactly what to replace.
3. Search existing variables and insert one at the cursor.
4. Make or insert a variable directly from Elementor's Text Editor toolbar.
5. Manage shared values by category and copy a shortcode or token from the list.
6. Set holiday hours for a date range or enter an alternative value for Italian.
7. Use the built-in language switcher to show visitors the value for their selected language.
8. Import and export Glovario variables as JSON, or use the Migration Assistant to bring in compatible variables and snippets from another plugin without an export file.
9. Review what will change, then choose whether to import just the variables or also convert supported shortcode references in posts and pages.

== Privacy and external services ==

Glovario does not implement telemetry, remote notices, or background calls to external services. The only request it causes is WordPress's own list of available languages, which WordPress fetches from WordPress.org when you open Locale Settings (the same request WordPress makes on its General Settings screen). The Share your feedback button only opens a survey hosted by Tally (https://tally.so) in a new browser tab when you click it; nothing is sent from your site, and what you choose to answer there is covered by Tally's own privacy policy.

When an administrator enables Standalone mode and a visitor chooses a language, the chosen language code is stored for one year in the first-party, HTTP-only, SameSite=Lax `glovario_locale` preference cookie. No visitor data is sent to an external service by the language switcher.

== Changelog ==

= 1.0.2 =
* Checks that Glovario database tables and indexes are ready before completing setup. Previously incomplete upgrades can recover after database permissions are restored.
* Runs schema recovery once per site at a time, even when requests arrive together.
* Keeps the Migration Assistant available on sites without a configured authentication key.
* Allows HTTP and HTTPS variable links to internal destinations and imports them without a server-side DNS lookup.
* Clears scheduled variable change events on subsites when the plugin is deactivated across a network.
* Corrects Italian current-date formatting on servers without PHP Intl.

= 1.0.1 =

* Added Migration Assistant in the Free edition to import compatible variables and static snippets, review conflicts, and optionally convert supported references.
* Added undo for recent migrations, with safeguards for later edits.
* Added value previews to the previous migration summary and a way to return from a preview to the variable selection without starting over.
* Added saved source information, so references can be converted later without importing the same variables again.
* Added a Static HTML variable type for simple inline formatting and links.

= 1.0.0 =

First public release.

* Make variable and Insert variable in the block editor, the Classic Editor, Elementor, and Beaver Builder: turn selected text into a variable, with a category, a scheduled value, and a value for a second language, and replace the same text on your other pages after reviewing the list.
* Unlimited variables of type Text, Multiline text, URL, Email, Number, and Image (from the Media Library, with a size option), with categories, search, filters, and read-only built-in values such as the site name and the current year.
* Shortcodes, `{{glvr:key}}` tokens, the Site Variable block, titles and menus, and PHP functions. Titles and descriptions in Yoast SEO and Rank Math show the values too.
* Scheduled values and values for two languages, following Polylang, TranslatePress, or Weglot, or the built-in cookie-based language switcher.
* Usage Inspector, guided conversion of existing text, safe deletion with reference replacement, and JSON import and export.
* Value-only editing for editors and clients with the `glovario_edit_variable_values` capability.
* Translation-ready: the interface follows each user's WordPress language, with translations delivered through translate.wordpress.org.
