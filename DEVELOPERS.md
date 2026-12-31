# Developer Instructions #

## Documentation ##

Full user and developer documentation is available at **https://docs.mch.art/**. The developer section covers PHP hooks, JavaScript events, and the admin UI hooks API.

## Build Environment Install ##

```
npm install
```

> **Note:** `package.json` includes a `postinstall` script that runs `npm run build` automatically, so a full build on first install is expected.

## Build Commands ##

Build everything:

```
npm run build
```

Build CSS only:

```
npm run build:css
```

Build JS (minifies `components/js/m-chart-chartjs-helper.js`):

```
npm run build:js
```

Build block only:

```
npm run build:block
```

Build admin React app only:

```
npm run build:admin-ui
```

Build settings page React app only:

```
npm run build:settings-ui
```

Convert readme.txt to README.md:

```
npm run build:readme
```

## Watch Commands ##

Watch everything (CSS, JS, block, admin app, and readme):

```
npm run watch
```

Individual watch targets are also available:

| Command | Watches |
|---------|---------|
| `npm run watch:admin-ui` | React admin app |
| `npm run watch:settings-ui` | React settings page app |
| `npm run watch:block` | Gutenberg block |
| `npm run watch:css` | SCSS → CSS |
| `npm run watch:js` | `m-chart-chartjs-helper.js` |
| `npm run watch:readme` | `readme.txt` → `README.md` |

## Admin UI Architecture ##

The chart post-edit screen uses a React app (`components/admin-ui-src/`) compiled to `components/admin-ui/` by `@wordpress/scripts`. As of v2.0 the React admin UI is used for all charting libraries — the previous jQuery + Handlebars stack has been removed.

### Source layout

```
components/admin-ui-src/
  index.js                    Entry point — mounts portals into each meta box div
  context/
    ChartAdminContext.js       Single shared reducer (all components read/write here)
  hooks/
    useChartRefresh.js         Debounced AJAX fetch for updated chart args
    useFormSubmissionGuard.js  Gates Save/Publish buttons on state.formEnabled; blocks
                               form submission while a chart refresh is in flight
    useImageGeneration.js      Captures Chart.js canvas → base64 PNG → hidden textarea
    useLongPress.js            500ms pointer-event long-press (tab rename on mobile)
  utils/
    autosizeTextarea.js        Keeps a textarea as tall as what it holds
                               (the excerpt and AI instructions fields)
    buildChartRequestBody.js   The chart as it stands in the editor, as a request body
                               (shared by the preview and the description generator)
    measureTextWidth.js        Canvas-based text measurement utility
  components/
    ChartMetaBox.js            Root for the Chart meta box (preview + settings)
    ChartPreview.js            Imperative Chart.js instance managed via refs
    ChartSettings.js           Settings form container
    TypeAndThemeRow.js         Type / Theme / Height inputs
    ParseAndFlagsRow.js        Parse direction, Labels, Legend, Shared tooltip
    AxisRows.js                Vertical/horizontal axis title + units, Y-min
    ShortcodeAndImageRow.js    Shortcode display, image URL, library hidden input
    SpreadsheetMetaBox.js      Root for the Data meta box
    SheetTabs.js               Tab bar (conditionally shown for multi-sheet types)
    SheetTab.js                Individual tab — click/dblclick/long-press rename, delete
    JspreadsheetWrapper.js     Thin imperative wrapper around a Jspreadsheet worksheet
    CsvControls.js             CSV import (fetch + FormData) and export (temp form POST)
    SubtitleField.js           Controlled subtitle input (replaces subtitle-field.php)
    DescriptionGenerator.js    Generate Description button under the excerpt field
                               (renders nothing unless the site can generate descriptions)
    ShowDescriptionField.js    Show description under chart checkbox under the excerpt field
```

### Data flow

1. PHP localises initial state into `window.m_chart_admin` via `wp_localize_script` (see `current_screen()` in `class-m-chart-admin.php`). The object contains: plugin metadata (`slug`, `version`), settings (`performance`, `image_support`, `image_multiplier`, etc.), the active `library`, chart post meta, spreadsheet data, available chart types and themes, a nonce, the AJAX URL, and initial chart args.
2. `ChartAdminContext` seeds a `useReducer` from that object — all components share one context.
3. User changes (settings, spreadsheet, title, subtitle) update context state.
4. `useChartRefresh` debounces 300 ms then POSTs to `admin-ajax.php?action=m_chart_get_chart_args`.
5. The response updates `chartArgs` in context; `ChartPreview` patches its Chart.js instance.
6. On form submit, `SpreadsheetMetaBox` serialises all sheet data to the hidden `textarea[name="m-chart[data]"]`.

### Mount points (PHP)

| PHP method | Mount div | Component |
|---|---|---|
| `edit_form_before_permalink()` | `#m-chart-subtitle-root` | `<SubtitleField />` |
| `spreadsheet_meta_box()` | `#m-chart-spreadsheet-root` | `<SpreadsheetMetaBox />` |
| `chart_meta_box()` | `#m-chart-chart-root` | `<ChartMetaBox />` |
| `excerpt_meta_box()` | `#m-chart-show-description-root` | `<ShowDescriptionField />` |
| `excerpt_meta_box()` | `#m-chart-description-root` | `<DescriptionGenerator />` |

`excerpt_meta_box()` is M Chart's callback for WordPress' own excerpt box, which `meta_boxes()` retitles Chart Description (the box id stays `postexcerpt`). It prints the same `textarea#excerpt` WordPress does, so the excerpt saves with the post as usual, and the generator writes into that field as a DOM element.

All four share a single `ChartAdminProvider` rendered into a hidden container appended to `<form id="post">`, with portals projecting into each mount div.

### Showing the description

A chart prints its description under itself when its `show_description` meta field is on (the Show description under chart checkbox, `ShowDescriptionField.js`). The field is one of `$chart_meta_fields`, with one difference from the other checkboxes: a chart stored without it follows the Show Descriptions setting (`show_description`), in `get_post_meta()` and in `validate_post_meta()` alike. The checkbox therefore posts `0` from a hidden field when it isn't ticked, a save that leaves the field out falls back on the setting. Its state is kept out of `ChartAdminContext`, a change to `postMeta` there redraws the preview and the chart image.

- **Where it is printed.** `M_Chart::get_chart()` prints `render_description_html()` right after the chart template, so it works for any library and for templates swapped in through `m_chart_chart_template`. It can't go inside the Chart.js `<figure>`: with `maintainAspectRatio` off Chart.js makes the canvas as tall as its parent, and a parent that also holds the description grows on every resize.
- **One description for a screen reader.** `chartjs-chart.php` asks `shows_description()` and, when the description is printed, points the canvas's `aria-describedby` at it and leaves out the hidden summary paragraph.
- **Images.** The description follows the image figure and the alt text drops back to the title.
- **Embeds.** The embed document never prints it, the iframe is as tall as the chart. `get_chart()` asks `get_chart_iframe()` to print it under the iframe on the page holding it. Inside the embed a Chart.js chart is still described by the hidden summary, so the copy under the iframe carries `aria-hidden="true"` and a screen reader hears the description once, tied to the chart. A render that `render_uses_chartjs()` says Chart.js doesn't draw (M Chart Pro's Display as Table) has no summary in its embed, and its copy under the iframe is left readable. The embed code in the share box is the iframe alone.

### AI descriptions

A chart's description is its excerpt. `M_Chart_AI` (`components/class-m-chart-ai.php`, reached as `m_chart()->ai()`) has an AI model write it through the AI client WordPress 7.0 added, with whichever provider the site set up under Settings > Connectors. There is no provider code and no API key in the plugin, and on a WordPress without `wp_ai_client_prompt()` the feature is absent.

- **What the model is sent.** `M_Chart_AI_Facts` (`components/class-m-chart-ai-facts.php`) reads the chart args from `get_chart_args_for_meta()`, the same data the chart is drawn from, and works out the figures a model is bad at (extremes, change, shares, quartiles) in PHP. `M_Chart_AI_Facts::render()` turns that into the text of the prompt. It is pure PHP with no WordPress calls, so it is covered by the unit suite.
- **The button.** `DescriptionGenerator.js` posts the unsaved chart to `admin-ajax.php?action=m_chart_generate_description`. `M_Chart_Admin::get_chart_request()` checks and parses that request for both this handler and the chart preview. Nothing is saved, the text lands in the excerpt field for the author to read. While a request runs the button reads Generating… at the width it had and the stars of its icon (`sparkles` in `icons.js`, drawn for M Chart) twinkle. Both textareas in the box are sized to what they hold by `utils/autosizeTextarea.js`, with their three rows as the least. The instructions for the model sit behind an Edit AI Model Instructions button. The field starts out holding the chart's own instructions (post meta `m-chart-ai-instructions`) or, without any, the Extra Instructions setting, and every request carries what it holds, which is used in place of the setting. Once changed, the field has a name and `M_Chart_Admin::save_post()` stores it with the chart; unchanged it posts nothing. `M_Chart_AI::generate_description()` reads the saved instructions for the bulk action and generate on publish. The request body goes through the `m_chart.description_request_body` JavaScript filter before it is sent, for a plugin whose part of the editor isn't in the chart's meta (M Chart Pro sends its unsaved annotations and reads them in a `m_chart_ai_chart_facts` filter).
- **The queue.** The bulk action and generate on publish only ever queue (post meta `m-chart-ai-queue`), a single cron hook `m_chart_ai_process_queue` does the work, and state for the chart list and the editor is kept in post meta `m-chart-ai`. The excerpt is written with a conditional `UPDATE` rather than `wp_update_post()`: from cron there is no user, and a normal save would run the chart's title through kses. The condition also keeps an excerpt someone wrote in the meantime.
- **Which charts the queue describes.** `M_Chart_AI::get_skip_reason()` leaves out a chart that already has an excerpt, is password protected, or has no reader for a description (`not_shown`). A chart drawn by Chart.js always has one, the hidden summary. For anything else a plugin answers through the `m_chart_ai_describable` filter (M Chart Pro: a chart shown as a table whose description is shown under it).
- **Replacing a description.** `enqueue( $post_id, $context, true )` queues a chart to get a new description in place of the one it has (M Chart Pro does this after a sync that changed the chart's data). `replace` is kept in the chart's `m-chart-ai` state, `get_skip_reason()` then doesn't count having an excerpt, and `save_description()` is handed the excerpt the chart had when the model was asked: its `UPDATE` only goes through while the excerpt is still that text.
- **The open editor.** A screen loaded before the queue ran still shows an empty excerpt and would post it back. The excerpt box carries a hidden `m-chart[excerpt_was_empty]` flag, and `M_Chart_AI::wp_insert_post_data()` keeps the stored excerpt when an empty one comes back from a form that started empty. For a description that was replaced meanwhile the box also carries `m-chart[excerpt_loaded]`, what the excerpt came to when the form loaded (`M_Chart_AI::excerpt_hash()`): an excerpt that comes back exactly as it was loaded doesn't overwrite a newer stored one either.
- **Tests never call a provider.** The `m_chart_ai_available` and `m_chart_ai_pre_description` filters stand in for one. The e2e suite gets them from `tests/e2e/plugins/m-chart-e2e-helpers`, which `.wp-env.json` maps and activates on the tests site only. The same helper plugin adds a `Helper Tab` and a `Helper Section` to the settings page there, one registered as a tab and one printed the old way, for `site-settings.spec.js`.

The filters are documented in the [Hooks reference](https://docs.mch.art/developer/hooks.html#ai-descriptions).

### Settings page

Charts > Settings is a second, separate React app (`components/settings-ui-src/` compiled to `components/settings-ui/`, script handle `m-chart-settings-ui`). The chart editor bundle is not loaded there.

```
components/settings-ui-src/
  index.js                    Entry point, builds the tab list and mounts once the page has loaded
  context/SettingsContext.js  The settings as they stand on the page, useSettings()
  components/
    SettingsApp.js            Tab bar, a panel per tab and the Save Changes button
    SettingRows.js            The rows of a settings table: SelectRow, TextRow, TextareaRow, CheckboxRow, RadioRow
    ServerPanel.js            Shows a tab that PHP printed
  tabs/                       GeneralTab.js, ChartjsTab.js, AiTab.js
  utils/                      buildTabs.js, groupLegacySections.js, fieldName.js
```

- **It is still a form.** `templates/m-chart-settings.php` prints the `<form>`, the nonce and an empty `#m-chart-settings-root` the app renders into. Save Changes submits that form and the page reloads, so `M_Chart_Admin::save_settings()`, `validate_setting()` and every settings hook work exactly as they did before the page had tabs.
- **It looks like any WordPress settings screen.** The tabs are WordPress' own `nav-tab` tabs, each tab's settings are rows of a `form-table`, and the fields are native inputs. `@wordpress/components` is not used on this page.
- **Fields are posted under their own names.** Each field has `name="m-chart[key]"` and the id PHP would give it (`m-chart-key`), the same way the chart editor's fields do. The rows in `SettingRows.js` take care of both.
- **Every tab is on the page the whole time.** A tab that is not open is only hidden, never removed. `save_settings()` puts any setting that is not posted back to its default, so a field must not leave the form because its tab is closed. For the same reason a checkbox is printed with a hidden field in front of it that posts the "off" value, and the AI Descriptions tab posts its settings from hidden fields while no AI provider is set up.
- **A field the browser refuses** (a height outside its range, say) may sit on a tab that is not open, where the browser cannot point at it. `SettingsApp.js` listens for the form's `invalid` event and opens that tab first.
- **The open tab is in the address** as `&tab=slug`. The form posts back to that address, which is how the page comes back on the same tab, and it works as a link to a tab.
- **Data comes from PHP.** `M_Chart_Admin::get_settings_page_data()` builds `window.m_chart_settings`: the settings, the tabs, and the choices each select offers.
- **Tabs from other plugins** come in three ways:
  - A PHP tab: the `m_chart_settings_tabs` filter adds `'slug' => [ 'title', 'order', 'callback' ]`. The callback's output is printed inside the form in a hidden holder (`#m-chart-settings-server-panels`) and `ServerPanel.js` moves that element into its tab's panel. It is moved, never copied, so inline scripts and listeners keep working.
  - A React tab: the `m_chart.settings_tabs` JavaScript filter adds `{ name, title, order, Component }`. The component reads and changes values with `window.m_chart.useSettings()` and names its fields with `window.m_chart.settingsFieldName()` so they are posted.
  - The old way: output of the `m_chart_settings_admin` action is split at each top level `<h2>` and each piece becomes a tab named after its heading (`groupLegacySections.js`).
- `m_chart_settings_tabs` is always applied before `m_chart_settings_admin` fires. A plugin that has a tab uses `did_filter( 'm_chart_settings_tabs' )` to know not to print through the old action as well, which is how M Chart Pro supports M Chart from before 2.5.
- The script loads in the footer and is not deferred, and the app mounts on `DOMContentLoaded`, so a plugin's script that adds a tab is in time wherever it is on the page. `m_chart_settings_scripts` fires after the app is enqueued.

### Library plugins

Library plugins (e.g. M Chart Highcharts Library) integrate with the React admin UI via the `wp.hooks` API:

- **`m_chart_admin_scripts` action** — enqueue library-specific scripts after M Chart's scripts are loaded
- **`m_chart.render_chart` filter** — handle chart rendering in the admin preview, returning your chart instance (anything other than `false`) to prevent the default Chart.js renderer from running; returning `false` on a later render hands the canvas back to Chart.js, and M Chart destroys your instance first
- **`m_chart.settings_component` filter** — replace the default Chart.js settings UI with a library-specific React component

See the [Admin UI Hooks reference](https://docs.mch.art/developer/admin-ui-hooks.html) for the full list of available hooks.

### Extensibility (wp.hooks)

See the [Admin UI Hooks reference](https://docs.mch.art/developer/admin-ui-hooks.html) for the full list of JavaScript hooks available to library plugin authors, and the [Migrating to v2 guide](https://docs.mch.art/developer/migrating-v2.html) for what changed when migrating from v1.x.

### Native form elements

The following elements are intentionally kept as native HTML and are **not** candidates for `@wordpress/components` swaps:

- **`CsvControls.js` — file input.** Triggered programmatically via `fileInputRef.current.click()`. Visually-hidden via `screen-reader-text` class so it remains accessible to screen readers. `FormFileUpload` has different semantics.
- **`ShortcodeAndImageRow.js` — `<input type="hidden">` for the library name.** Not a UI element; hidden inputs have no component counterpart.

## Accessibility

This plugin targets WCAG 2.1 Level AA. A few things to know when extending or maintaining it:

### Data entry for screen-reader users

Screen-reader users should use **CSV Import** as the primary data-entry path. The Jspreadsheet CE library used in the spreadsheet UI provides partial keyboard accessibility but is not fully WCAG-compliant in forms mode. CSV import handles the same data shapes and is fully accessible.

### `m_chart_screen_reader_text` action

Fires inside the visually-hidden context container after the auto-emitted data table for every chart render (canvas, image, AMP). Use it to inject additional context — methodology notes, trend descriptions, alt-text-style summaries — that helps screen-reader users understand the chart beyond the raw data values.

```php
add_action( 'm_chart_screen_reader_text', function ( $post_id, $args ) {
    $note = get_post_meta( $post_id, 'chart_a11y_note', true );

    if ( $note ) {
        echo '<p>' . esc_html( $note ) . '</p>';
    }
}, 10, 2 );
```

### Heading hierarchy

The React admin UI sits inside meta-box `<h2>` elements provided by WordPress core. When inserting headings inside React components, level them appropriately (typically `<h3>` or `<h4>`) so the document outline stays sensible.

### Sheet tabs

The sheet tab bar looks like a row of tabs with a delete button inside each and an Add Sheet button at the start, and its markup is deliberately not that. A tab list may contain only tabs, and a tab may not contain another control, so:

- The tab list is an empty element (`.m-chart-sheet-tablist`) that claims the tabs with `aria-owns`. It does not wrap them, which keeps the Add Sheet and delete buttons out of the list
- What looks like a tab is a box (`.m-chart-sheet-tab`) holding three siblings: the tab itself (the sheet's name, `role="tab"`), that sheet's delete button, and the rename field
- The stylesheet stretches the tab over the whole box so a click anywhere on it still lands on the tab, shows the delete button first although the tab comes first in the markup (so the Tab key reaches the tab first), and draws the focus rings on the box

Don't "simplify" this back to buttons inside tabs inside a tab list. `tests/js/components/SheetTabs.test.js` and `tests/e2e/a11y/editor.spec.js` both run axe against the bar and will fail.

### Status announcements

The admin UI uses `wp.a11y.speak()` from `@wordpress/a11y` for transient status announcements (chart refreshed, sheet renamed, CSV imported, shortcode copied, etc.). Library plugin authors hooking into the React data-flow should consider doing the same.

## Translations (i18n) ##

To regenerate the .pot file with any new strings, run:

```
wp i18n make-pot . components/languages/m-chart.pot --exclude=components/admin-ui,components/block,components/settings-ui
```

The `--exclude` skips the compiled bundle directories. Without it, `make-pot` would also reference the compiled `components/admin-ui/index.js`, `components/settings-ui/index.js` and `components/block/index.js` (which contain the same strings as their `-src` sources). `wp i18n make-json` would then emit a stray hash-named JSON file for each of those bundle paths, and because the `build:i18n` merge step only consumes `-src`-sourced files, those `m-chart-{locale}-{md5}.json` strays would never get cleaned up.

PHP translations use `.po` / `.mo` files managed in Poedit. JavaScript translations require additional steps because `wp-scripts` bundles multiple source files into a single compiled file, and WordPress needs handle-named JSON files to load them.

All locale files (`.po`, `.mo`, `.l10n.php`) live in `components/languages/`.

### Workflow

1. Open the `.po` file for the locale you are updating (e.g. `components/languages/m-chart-zh_CN.po`) in Poedit.
2. Go to Translation -> Update from POT file...
  - Do not choose "Update from Source Code"; it fails to retrieve everything and your translation will be missing strings.
3. Translate any new or updated strings.
4. Save in Poedit (this generates the `.mo` and `.l10n.php` files automatically).
5. Generate per-source-file JSON translation files:

```
wp i18n make-json components/languages/m-chart-zh_CN.po --no-purge
wp i18n make-json components/languages/m-chart-nl_NL.po --no-purge
wp i18n make-json components/languages/m-chart-ja_JP.po --no-purge
```

6. Merge the hash-based JSON files into handle-named files that WordPress can find:

```
npm run build:i18n
```

Repeat steps 1–6 for each locale.

### Why the merge step is needed

`wp i18n make-json` generates one JSON file per source file, named with the md5 hash of the source path (e.g. `components/admin-ui-src/components/AxisRows.js`). However, WordPress looks up translations using the md5 hash of the *compiled* file path (e.g. `components/admin-ui/index.js`). Since these hashes don't match, WordPress falls back to looking for `{domain}-{locale}-{handle}.json`. The `build:i18n` script merges the per-source-file JSONs into these handle-named files:

- `m-chart-{locale}-m-chart-admin-ui.json` — admin UI translations
- `m-chart-{locale}-m-chart-settings-ui.json` — settings page translations
- `m-chart-{locale}-m-chart-editor.json` — block editor translations

### Poedit configuration

Each `.po` file includes Poedit search path headers so that source scanning works correctly. These should exclude:

- `*.min.js` — minified files (duplicates of source)
- `node_modules` — third-party dependencies
- `components/external` — vendored libraries

If creating a new locale, copy these headers from an existing `.po` file (e.g. `m-chart-en_US.po`).

## Running Tests ##

This plugin has automated tests at four layers: PHP unit, PHP integration, JS unit, and Playwright E2E. All test materials live under `/tests/` at the repo root.

### One-time setup

```bash
composer install        # PHP dev dependencies (PHPUnit, Brain Monkey, etc.)
npm ci                  # JS dev dependencies (Jest, Playwright, wp-env)
npx playwright install  # Playwright browser binaries (only needed once per machine)
```

Integration and E2E tests run WordPress in Docker via wp-env, so Docker must be running first (`colima start` or Docker Desktop). The `test:e2e` / `test:a11y` scripts run a preflight check and fail with a friendly message if it isn't.

`wp-env start` handles plugin activation and pretty permalinks automatically via the `lifecycleScripts.afterStart` entry in `.wp-env.json` — the same setup runs locally and in CI.

### PHP unit tests (Brain Monkey, no WP)

Fast, no Docker, runs against the source directly:

```bash
composer test:unit
```

Covers `M_Chart_Parse`, `M_Chart_Parsed_Data_Point`, `clean_labels()` (Wordfence M-Chart-194 CVE regression), `neutralize_csv_cell()` and the chart image check. Two tests here guard the repository rather than the code: `VersionConsistencyTest` (the version is the same in every place it is written) and `VendoredLibrariesTest` (see [Vendored libraries](#vendored-libraries)).

### PHP integration tests (full WP via wp-env)

Requires Docker. Spins up a real WP install with the plugin active and runs against a real MariaDB:

```bash
npx wp-env start
npx wp-env run tests-cli --env-cwd=wp-content/plugins/m-chart \
    vendor/bin/phpunit --testsuite integration
```

Covers the save_post pipeline, CSV import/export AJAX, the block's REST routes, the settings save, shortcodes, the embed and its Content-Security-Policy, the Highcharts migration handlers, the upgrade routines, password protected charts, and a Contributor-role end-to-end XSS regression test.

New integration tests should extend `M_Chart_Integration_Test_Case` (`tests/php/integration/class-m-chart-integration-test-case.php`, loaded by the bootstrap for this tier only) rather than `WP_UnitTestCase`. `WP_UnitTestCase` restores the hook table and rolls the database back after every test but the plugin object lives on, so the base class re-registers the lazily created Chart.js hooks and resets what the plugin memoises (settings, `is_iframe`, the CSP nonce, the instance counter, the request superglobals, the current screen). It also has the shared helpers: `create_chart()`, `validated_meta()`, `render()`, `add_admin_hook()`, `start_rest_server()` and `catch_redirect()` for handlers that end in `wp_safe_redirect(); exit;`. Tests that need `WP_Ajax_UnitTestCase` can't extend it and do their own resets.

### JS unit tests (Jest)

```bash
npm run test:js              # one-shot
npm run test:js:watch        # interactive
npm run test:js:coverage     # with coverage report
```

Covers the `ChartAdminContext` reducer (every action type), the hooks, the editor components (sheet tabs, CSV controls, type and theme, the submit gate), the block's edit component, and the front-end helper through the Chart.js plugin hooks it exposes. `jest.config.js` sets a coverage floor a few points under what the suite measures.

### E2E tests (Playwright)

```bash
npm run test:e2e             # every spec in every installed browser, then the site settings tests (reuses a running wp-env, starts one if needed)
npm run test:e2e -- --project=chromium   # the fast loop: Chromium only, without the site settings tests
npm run test:e2e:ui          # interactive Playwright UI
npm run test:a11y            # axe-core accessibility suite only (tests/e2e/a11y)
npm run test:e2e:full        # one-shot: build assets + start wp-env + run everything
npm run test:e2e:site-settings  # only the settings page and embed tests, on their own
npm run test:package         # build the release zip and check what is in it
```

`test:e2e` does NOT rebuild assets. After changing plugin source, run `npm run build` first, or use `test:e2e:full`. wp-env is left running between test runs so iteration stays fast; stop it with `npm run wp-env stop` when you're done.

What the specs in `tests/e2e/` cover:

| Spec | Covers |
|---|---|
| `chart-create.spec.js` | A chart built from Charts → Add New: typing cells, changing type, publishing, reopening, the public page, and `show="image"` |
| `chart-edit-flow.spec.js` | A seeded chart on the front end, `show="table"`, and the edit screen mounting |
| `csv.spec.js` | Importing a file through the editor and the bytes the Export button downloads |
| `sheets.spec.js` | Adding, renaming and deleting sheet tabs |
| `block.spec.js` | The chart block: search, pick, the Show setting, publish |
| `chart-types.spec.js` | Every chart type draws in a real browser, using the example charts in `tests/fixtures/charts/pickle-*.json` (it fails if a type is added without an example) |
| `security-regression-xss.spec.js` | Stored payloads never execute, including a real Contributor typing them into the editor |
| `submit-gate-regression.spec.js` | The save waits for an in-progress cell edit and a fresh chart image |
| `chart-description.spec.js` | The Show description under chart checkbox: saved with the chart, the description under the chart and its image, the chart keeping its height |
| `site-settings.spec.js` | The settings page (tabs, saving, tabs other plugins add, an axe scan of each tab), the Show Descriptions default and the iframe embed, see below |
| `a11y/` | axe-core scans, see below |

Things worth knowing when writing one:

- `tests/e2e/fixtures.js` has the helpers. `chartFactory` seeds a chart with one WP-CLI call and `postFactory` makes a post to carry a shortcode; both delete what they made. `chartFactory` writes the meta row directly, it does not go through the plugin's save, so give text fields (subtitle, axis titles, source) in their stored, HTML-encoded form. To exercise the save, build the chart through the editor with `awaitChartEditor()` and `typeIntoCell()` and register it with the `cleanup` fixture.
- WP-CLI calls are the slow part and are queued across workers, so use `createCharts()` when a test needs many charts.
- Tests start signed in as the admin. The `contributorPage` and `editorPage` fixtures give a page signed in as that role, in its own browser context. The users are made once in `tests/e2e/global-setup.js`.
- `site-settings.spec.js` changes settings for the whole site (switching embeds on turns every chart on every page into an iframe), so it cannot run beside the other specs. It has its own Playwright project, `site-settings`, which depends on the others: a plain `npx playwright test` runs it last, `--project=chromium` leaves it out, and `npx playwright test --project=site-settings --no-deps` runs it alone. It puts the settings back when it finishes. Anything else that changes site-wide state belongs in that file.
- Running the PHP integration suite resets the same tests database: the plugin and theme end up inactive and permalinks unset. Before the next E2E run, re-run the `tests-cli` commands from `lifecycleScripts.afterStart` in `.wp-env.json`, or `npx wp-env start` again.
- Write a test so that its failure explains itself:
  - Wrap each part of a longer test in `step( 'Publish the chart', async () => { … } )` from `fixtures.js`, named for what a person would be doing. The name is what a failure says the test was doing.
  - Give an assertion a short message whenever its values alone would not say what was compared: `expect( meta.type, 'the saved chart type' ).toBe( 'column' )`. The message names the thing looked at, the report adds what was expected and what was found.
  - To check a page ran no script it shouldn't have and threw no errors, use `watchPage( page )` at the start and `await expectNoPageErrors( seen )` / `await expectNoDialogs( seen )` at the end. They say which error, on which page and during which step, and keep a picture of the page at the moment of the first error.

### Reading an E2E failure

Every try of a test is recorded (trace and video) and the recordings of tries that failed are kept, so a test that failed once and passed on its retry still has the failed try to look at. When something fails, or passes only on a retry, `tests/e2e/reporters/failure-report.js` writes it up twice:

1. **On the run's summary page in GitHub Actions**: which test, which try, the step it was in and why, in a line or two. It also says when a run is red only because a test needed a retry, which the nightly run counts as a failure and the test counts do not show.
2. **In one HTML file**, `e2e-failures-<browser>-wp-<version>.html`: the same account with the screenshots and videos of the failed tries inside it. In CI it is an artifact of its own, uploaded as the file itself and linked from the summary under "See it". Locally it is written to the plugin folder and its path is printed at the end of the run.

For more than that, the `playwright-report-*` artifact is Playwright's full report and `playwright-test-results-*` has the traces: unzip, then `npx playwright show-trace path/to/trace.zip` steps through the failed try action by action, with the page as it was at each one.

Recording makes a full local run about a fifth longer. `tests/js/e2e/failure-report.test.js` feeds the reporter made-up results, so it cannot stop working unnoticed between real failures.

### Accessibility tests (axe-core)

`tests/e2e/a11y/` scans the plugin's own markup against the WCAG 2.1 A/AA axe rule set:

- `frontend.spec.js` — the rendered chart region (canvas ARIA wiring, screen-reader summary/table/source link) and the `show="table"` output
- `editor.spec.js` — the chart edit screen's React mounts (the Jspreadsheet grid internals are excluded; the CSV Import flow is the accessible data-entry path)

These run as part of the regular chromium E2E pass in CI. Tag: `@a11y`.

### CVE regression suite

The Wordfence M-Chart-194 stored-XSS CVE has dedicated regression tests at three layers:
- `tests/php/unit/CleanLabelsTest.php` — pure-function payload neutralization
- `tests/php/integration/XssRegressionTest.php` — Contributor-role end-to-end render
- `tests/e2e/security-regression-xss.spec.js` — real browser execution check, ending with a Contributor typing the payloads into the editor and an administrator opening the result

If `M_Chart_Parse::clean_labels()` ever regresses to a state that lets `<script>` tags through, all three fail loudly. Tag: `@security`.

### Special characters test chart

For checking by eye how awkward text renders, there is a chart with every kind of it (ampersands, angle brackets, quotes, typed entities, typed tags, accents, non-Latin script, backslashes, dashes) in the title, subtitle, both axis titles, the source, the sheet name, the series names and the labels, and a page that shows the chart and its table together.

```bash
# A wp-env site ("cli" is the development site, "tests-cli" the tests site)
npx wp-env run cli wp eval-file wp-content/plugins/m-chart/tests/bin/special-characters-chart.php

# Any other local site, such as a MAMP one WP-CLI can't reach (use a PHP that can reach its database)
php tests/bin/special-characters-chart.php /path/to/wordpress [host name]
```

It prints the chart's address, its edit screen and the page. Running it again refreshes the same chart and page, so use it after a database reset or after changing the text.

The text lives in `tests/fixtures/charts/special-characters.json`, written as a person would type it, and the script saves it through the plugin's own save. The strings are the same set `TextAsTypedTest` runs through every field, and `SpecialCharactersFixtureTest` checks the chart built from the fixture shows each one exactly as typed.

The chart's title shows curly quotes where straight ones were typed. That is WordPress's own typography for post titles, not the plugin.

### Linting

The project uses `@wordpress/scripts` ESLint config with Prettier formatting rules disabled (`.eslintrc.json`). Lint scope is restricted to source directories — `components/admin-ui-src/`, `components/block-src/`, `components/js/m-chart-chartjs-helper.js`, `tests/js/`, `tests/e2e/` — to avoid choking on vendored libraries in `components/external/` and compiled webpack output in `components/admin-ui/` / `components/block/`.

```sh
npm run lint:js              # one-shot lint
npm run lint:js:fix          # auto-fix what's safe to auto-fix
npm run lint:js:watch        # re-lint on file save
```

### CI

Five GitHub Actions workflows under `.github/workflows/`:
- `test-php.yml` — PHP unit matrix (PHP 8.1–8.5, which also parses every PHP file on each version) + integration matrix
- `test-js.yml` — Jest + ESLint
- `test-e2e.yml` — Playwright including the a11y suite
- `package.yml` — builds the release zip with `npm run build:zip`, checks its contents with `tests/bin/check-package.js`, keeps the zip as an artifact, and runs WordPress's Plugin Check on it (report only)
- `deploy.yml` — manual WordPress.org deploy, gated on all four of the above

The test workflows run on pushes to `main`, on every pull request, by hand from the Actions tab (`workflow_dispatch`, against any branch), and when the deploy calls them. A new push to a pull request cancels the run before it.

The integration matrix is a list of pairings chosen for a reason, not a full cross product:

| PHP | WordPress | Why |
|---|---|---|
| 8.1 | 6.6 | The oldest of each that `readme.txt` says is supported, change both together |
| 8.2 | 6.8 | Older pairings sites are still on |
| 8.3 | 7.0 | |
| 8.4 | latest release | Collects clover coverage inside the wp-env container and uploads it to Codecov |
| 8.5 | latest release | The newest PHP |
| 8.4 | trunk | Early warning. Reports without failing the run, a trunk break is rarely ours |

"Latest release" is looked up from api.wordpress.org when the workflow runs (`tests/bin/wp-core-ref.js`), so nothing needs editing when WordPress ships a version.

End-to-end tests run Chromium against the latest WordPress release on pushes and pull requests. The nightly run adds Firefox and WebKit, one Chromium run against trunk, and `--fail-on-flaky-tests`, so a test that only passes on a retry turns the nightly red instead of going unnoticed. `.wp-env.json` itself still points at trunk for local work; CI overrides it with `WP_ENV_CORE`.

Every job installs with `npm ci --ignore-scripts`, which skips the `postinstall` build, and the jobs that need built assets run `npm run build` themselves. Third-party actions are pinned to a commit with the version in a comment; Dependabot updates them.

Codecov uploads need a `CODECOV_TOKEN` repository secret.

---

## Styling overrides ##

m-chart exposes its color palette as CSS custom properties on `:root`, so themes and library plugins can re-skin the admin UI without recompiling SASS. The full token list lives at the top of `components/sass/_global-mixins-and-variables.scss`. Override any of them at any matching selector:

```css
/* Example: change the accent color and the destructive-action red */
.m-chart-container {
    --m-chart-accent:      #ff6b35;
    --m-chart-alert-error: #b00020;
}
```

The accent token chains through to WordPress's `--wp-admin-theme-color`, so the chart-edit screen's accent (sheet-tab underline, focus rings, hover states) automatically follows the user's Admin Color Scheme (Users → Profile). Other tokens hold direct hex defaults because WP's component library does not reliably emit gray/foreground/notice colors as runtime custom properties. If a future version does, those tokens can be migrated to chain through with one-line changes.

Available tokens:
`--m-chart-accent`, `--m-chart-accent-bg-hover`, `--m-chart-text`, `--m-chart-text-muted`, `--m-chart-text-inactive`, `--m-chart-border`, `--m-chart-border-strong`, `--m-chart-bg-sectioned`, `--m-chart-icon`, `--m-chart-icon-inactive`, `--m-chart-disabled`, `--m-chart-alert-error`, `--m-chart-alert-success`, `--m-chart-alert-warning`.

---

## Example charts ##

The repo ships 19 pickle-themed example charts (one per chart type), useful for documentation, screenshots, and test data fixtures.

- **Canonical data:** [`tests/fixtures/charts/pickle-*.json`](tests/fixtures/charts/) — one JSON file per chart type with the full meta + `data.sets` payload
- **Human-readable doc:** [`docs/example-charts.md`](docs/example-charts.md) — concept blurb, data table, and source citations per chart
- **WP-importable file:** [`example-charts/pickle-charts.wxr.xml`](example-charts/) — WordPress eXtended RSS (WXR) export creating all 19 posts as drafts

Each example exercises a different real-world dataset (FAOSTAT cucumber production, KITA kimchi exports, USDA FoodData Central sodium figures, Chinese pao cai / zha cai industry data, Korean kimchi fermentation studies, Google Trends, etc.) and includes a `subtitle` field that surfaces any data caveats (rounding, interpolation, normalization) directly on the rendered chart.

### Regenerating the WXR

The JSON fixtures are the source of truth. After editing a fixture, regenerate the WXR with:

```sh
npm run build:example-charts
```

Implementation lives at [`scripts/generate-example-charts-wxr.js`](scripts/generate-example-charts-wxr.js) — a hand-rolled Node script that PHP-serializes each fixture's contents and wraps them in a valid WXR 1.2 envelope. No dependencies beyond Node's stdlib.

### Importing into WordPress

```sh
npx wp-env run cli wp import example-charts/pickle-charts.wxr.xml --authors=skip
```

…or through the WP admin: **Tools → Import → WordPress** (install the WP Importer plugin if prompted), then upload `example-charts/pickle-charts.wxr.xml`. The 19 example charts will appear as drafts under **M Chart → All Chart Posts**.

### Adding a new example chart

1. Create a new fixture under `tests/fixtures/charts/pickle-<slug>.json` matching the existing shape (every fixture has `library`, `type`, `parse_in`, `set_names`, `subtitle`, `source`, `source_url`, and `data`).
2. Add a `<slug> =>` entry to the `TITLES` map at the top of `scripts/generate-example-charts-wxr.js`.
3. Add a section to `docs/example-charts.md`.
4. Run `npm run build:example-charts` and commit the regenerated WXR.

### WXR contents notes

- Each chart imports with `wp:status = draft` — review before publishing.
- The PHP-serialized blob in `<wp:meta_value>` is what WP's importer unpacks via `maybe_unserialize()` and then re-serializes via `update_post_meta()`. The end result in `wp_postmeta` is identical to what the m-chart admin UI would produce when saving the same chart manually.
- Post IDs in the WXR start at 1000 to avoid collisions with low-numbered posts on the destination site. The importer will reassign IDs if they conflict.

---

## Dependencies and Dependabot ##

Three kinds of dependency, treated differently because they carry different risk:

| Kind | Where | Reaches a site? | Dependabot |
|---|---|---|---|
| Build and test tools | `devDependencies` in `package.json`, `require-dev` in `composer.json` | No | One grouped pull request a month, and one rolling grouped pull request for their security fixes |
| Bundled packages | `dependencies` in `package.json` | Yes, compiled into `components/admin-ui/` and `components/block/` | Individual pull requests |
| Vendored libraries | `components/external/`, listed in `tests/external-libraries/` | Yes | Checked weekly, individual pull requests titled "Vendored library" |

Keep `dependencies` meaning exactly "ends up in shipped JavaScript". `@wordpress/*` packages are provided by WordPress at run time, not bundled, so they belong in `devDependencies`.

A vulnerability in a build tool can't reach a visitor, which is why those alerts are batched and can wait. What a build tool can do is run during the deploy and alter what gets shipped, and a newer version doesn't protect against that, a known one does. So:

- The deploy installs from `package-lock.json` with `npm ci --ignore-scripts`
- Dependabot waits seven days before proposing any new release (`cooldown`), security fixes excepted
- Major versions of build tools are never proposed, do those deliberately

The configuration and the reasoning for each entry are in `.github/dependabot.yml`.

---

## Vendored libraries ##

Everything in `components/external/` is manually copied from upstream dist builds — nothing there is managed by npm or composer, and no build step touches it. When updating one, copy the new dist build over the existing file(s) and make sure a version banner survives at the top of each JS file (some upstream builds strip theirs; add a one-line `/*! name vX.Y.Z */` comment if needed so the vendored version stays identifiable).

`tests/external-libraries/` lists every one of these at its vendored version (`package.json` and `composer.json`, each with a lockfile). Nothing is ever installed from it. It is there because GitHub can only watch dependencies it can see in a manifest, and these are the dependencies that actually ship. See [Dependencies and Dependabot](#dependencies-and-dependabot).

`tests/php/unit/VendoredLibrariesTest.php` fails when that list and the files disagree, so updating a library is always the same three steps:

1. Copy the new files in and check the version banner
2. Change the version in `tests/external-libraries/package.json` (or `composer.json`) and refresh its lockfile: `npm install --package-lock-only --ignore-scripts`, or `composer update --no-install`, run in that folder
3. Update the table below

When Dependabot opens a "Vendored library" pull request it has done step 2 for you. The pull request stays red until step 1 is pushed to it.

| Library | Version | Upstream |
|---|---|---|
| Chart.js | 4.6.1 | [chart.js on npm](https://www.npmjs.com/package/chart.js) (`dist/chart.umd.js`) |
| chartjs-plugin-datalabels | 2.2.0 | [npm](https://www.npmjs.com/package/chartjs-plugin-datalabels) |
| chartjs-chart-treemap | 4.2.2 | [npm](https://www.npmjs.com/package/chartjs-chart-treemap) (`dist/chartjs-chart-treemap.min.js`) |
| chartjs-chart-boxplot | 4.4.5 | [@sgratzl/chartjs-chart-boxplot on npm](https://www.npmjs.com/package/@sgratzl/chartjs-chart-boxplot) (`build/index.umd.min.js`) |
| chartjs-chart-venn | 4.3.7 | [npm](https://www.npmjs.com/package/chartjs-chart-venn) (`build/index.umd.min.js`) |
| Jspreadsheet CE | 5.0.4 | [jspreadsheet-ce on npm](https://www.npmjs.com/package/jspreadsheet-ce) — pairs with jsuites 5.x (`^5.12.0`) |
| jsuites | 5.13.5 | [npm](https://www.npmjs.com/package/jsuites) — do not move to 6.x while Jspreadsheet CE 5 is bundled |
| Freemius SDK | 2.13.5 | [GitHub releases](https://github.com/Freemius/wordpress-sdk/releases) — replace the directory wholesale but preserve `assets/img/m-chart.png` (our plugin icon, not part of the SDK) |
| parseCSV | 1.3.2 | [GitHub](https://github.com/parsecsv/parsecsv-for-php) — upstream dormant since 2021. Carries one local change: every PHP file has a `defined( 'ABSPATH' ) || exit;` guard after its namespace line, re-add it if the library is ever replaced |

---

## Deployment ##

Deploy to WordPress.org via GitHub Actions:

Actions tab → "Deploy to WordPress.org" → "Run workflow"

The workflow first runs every test workflow and the package check against the branch being deployed, and only deploys if all of them pass. Tick "Dry run" to go through the whole thing, including preparing the WordPress.org commit, without committing anything.

Before triggering the workflow:
- Bump the version number in `m-chart.php`, `class-m-chart.php`, and `readme.txt` (`tests/php/unit/VersionConsistencyTest.php` fails if they differ, or if the changelog has no entry for the new version)
- Run `npm run build` and commit all compiled assets
- Run `npm run build:readme` and commit the updated `README.md`
- Target the `main` branch when running the workflow
