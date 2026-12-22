# M Chart – Visualize data with Charts, Graphs, & Tables #
**Contributors:** [methnen](https://profiles.wordpress.org/methnen/)  
**Tags:** chartjs, graphs, charts, tables, data  
**Requires PHP:** 8.1  
**Requires at least:** 6.6  
**Tested up to:** 7.2  
**Stable tag:** 2.5  
**License:** MIT  

Manage data sets in a spreadsheet, display them as charts with the bundled Chart.js library, and embed them anywhere with a shortcode or block.

## Description ##

Manage your data in a spreadsheet or with an accessible CSV import, display it as any of 19 chart types using the bundled Chart.js library, and embed it anywhere with a shortcode or the block editor.

**Features:**

* **19 chart types** — line, spline, area, column, stacked column, bar, stacked bar, pie, doughnut, scatter, bubble, radar, radar area, polar, treemap, boxplot, violin, venn, and euler
* **Two ways to enter data** — a spreadsheet with multi-sheet support, or a fully keyboard-accessible CSV import with configurable delimiters
* **Live preview** — the chart redraws instantly as you edit your data and settings, so you can see exactly what you'll get before publishing
* **Multiple output formats** — render as a live interactive chart, a static image, or a plain HTML data table, all from the same chart
* **Automatic image generation** — every chart is automatically saved as a PNG image (no extra software or external service required)
	* Images have a configurable width and 1x–4x quality multiplier
	* Perfect for RSS feeds, emails, AMP pages, and anywhere JavaScript doesn't work
* **Flexible embedding** — shortcode, block editor block, or iframe for embedding on other sites
* **Accessibility (WCAG 2.1 AA)** — every front-end chart includes a hidden data table for screen readers
* **AI chart descriptions** — have an AI model write the description screen readers read out with a chart, using the AI provider you set up in WordPress 7.0 or later
* **Themes** — bundled Chart.js themes, switchable per install, including a Color Blind Safe palette
* **Responsive and fast** — charts size to their container, defer rendering until scrolled into view, and lazy-load in the block editor
* **Localization** — locale-aware number formatting, plus full translation support
* **Per-chart customization** — title/subtitle, axis titles and units, forced axis minimum, legend and shared-tooltip toggles, data-point labels, source attribution, and "color per data point"

**Note:** [M Chart Pro](https://mch.art/) is a premium add-on that adds some additional features. Support for it was added in version 2.2.

For a detailed explanation of why M Chart Pro exists and my plans going forward, read [Why M Chart Pro](https://mch.art/why-m-chart-pro/).

The short version: M Chart will continue to be supported and developed. I've been working on this plugin and providing it for free for over 10 years now, and that won't change.

That support and development will continue to match my original scope for the plugin: an efficient, easy-to-use UI for managing datasets and displaying them as charts, and nothing more. Because my time for M Chart is limited, I've intentionally not added some features that have been requested over the years. Not because they were bad ideas, but because I couldn't give them the time they deserve.

M Chart Pro is where I add those out-of-scope features. Its yearly subscription fee will hopefully give me the financial stability to devote my time more fully to M Chart overall.

**Note:** The [M Chart Highcharts Library](https://github.com/methnen/m-chart-highcharts-library/) is deprecated and will not receive further updates. Chart.js now matches Highcharts feature-for-feature, supports additional chart types, works with M Chart Pro, is faster, and doesn't require an expensive commercial license. If you have Highcharts charts, M Chart offers a one-click migration to Chart.js.

**Accessibility:** M Chart targets WCAG 2.1 Level AA. Charts on the front end include a hidden data table for screen-reader users, and a Color Blind Safe theme is bundled. Screen-reader users entering chart data should use the CSV Import feature: the spreadsheet has partial keyboard support, but CSV import is fully accessible.

For full documentation, see the [Documentation](https://docs.mch.art/).

To contribute, report issues, or make feature requests, use [GitHub](https://github.com/methnen/m-chart).

## External Services ##

M Chart can have an AI model write the description of a chart. This is optional. It only works on WordPress 7.0 or later once you have set up an AI provider under Settings > Connectors, and M Chart has no AI service of its own.

A description is generated when you click Generate Description on a chart, run the Generate Descriptions bulk action, or publish a chart with "Automatically generate a description when a chart is published" switched on. Each time, the chart's title, subtitle, axis titles, units, source, labels and data are sent through WordPress to the provider you set up, together with the instructions from M Chart's settings or the chart's own. Nothing is sent at any other time, and nothing is sent to anyone else.

Which service receives the data depends on the connector you chose, and that service's terms and privacy policy apply. For the providers WordPress features:

* Anthropic: [terms](https://www.anthropic.com/legal/commercial-terms), [privacy policy](https://www.anthropic.com/legal/privacy)
* Google: [terms](https://ai.google.dev/gemini-api/terms), [privacy policy](https://policies.google.com/privacy)
* OpenAI: [terms](https://openai.com/policies/terms-of-use/), [privacy policy](https://openai.com/policies/privacy-policy/)

## Screenshots ##

### 1. M Chart UI ###
![M Chart UI](https://mch.art/misc/m-chart/screenshot-1.png)

### 2. M Chart Settings ###
![M Chart Settings](https://mch.art/misc/m-chart/screenshot-2.png)

### 3. M Chart Block UI ###
![M Chart Block UI](https://mch.art/misc/m-chart/screenshot-3.png)


## Changelog ##

### 2.5 ###

* Added AI written chart descriptions for screen readers, saved as the chart's excerpt (needs WordPress 7.0 or later and an AI connector)
* Added a Generate Description button to the chart edit screen
* Added a Generate Descriptions bulk action to the chart list
* Added an option to describe charts when they are published without an excerpt
* Added AI Descriptions settings for audience, length and extra instructions
* Charts can be given their own instructions for the AI model
* Added an option to show a chart's description under the chart, with a default in the settings
* Added a setting to turn off the public chart archive
* Renamed the Excerpt box on the chart edit screen to Chart Description
* Reorganized the settings page into tabs
* Plugins can now add their own tab to the settings page
* Chart images now carry the chart's excerpt in their alt text
* Embedded charts now use the chart's excerpt as their meta description
* Added filters for the AI descriptions, see the developer docs
* Fixed an issue with embedded charts having a border and sitting to the left in block themes
* Fixed an issue with a gap above the spreadsheet in WordPress 7.2

### 2.4.2 ###

* Radar and radar area charts can now hold several series on one sheet
* Added `MChartHelper.treemapSourceEntry()` for plugins that work with treemap charts
* Fixed an issue with pie, doughnut and polar charts not drawing when a sheet held several series
* Fixed an issue with Publish doing nothing when clicked just as the chart preview finished updating

### 2.4.1 ###

* Chart and table text now shows exactly as typed, including `<`, `>` and `&`
* CSV exports now open in Excel with special characters intact
* Updated Chart.js to the latest stable version (4.6.1)
* Fixed an issue with cells starting with `=` showing as an error in the spreadsheet
* Fixed an issue with exporting a CSV of a chart's saved data
* Fixed an issue with negative numbers getting an apostrophe in CSV exports
* Fixed an issue with very large CSV files running out of memory on import
* Fixed an issue with backslashes being lost when migrating Highcharts charts
* Fixed an issue with chart images being left behind when a chart is deleted
* Fixed an issue with theme files not loading when their file name was unusual
* Fixed an issue with Publish saving a draft when clicked while the chart preview was still updating
* Fixed an issue with spaces and arrow keys not working while renaming a sheet
* Fixed an issue with the Delete Sheet dialog not answering to the keyboard
* Fixed an issue with the wrong sheet being shown after a sheet was deleted
* Fixed an issue with the sheet tabs being described incorrectly to screen readers
* Fixed an issue with a hairline gap under the active sheet tab at some browser zoom levels
* Fixed an issue with the chart block loading forever when the chart list could not be fetched
* Fixed an issue with the chart block skipping charts after a failed Load more
* Fixed an issue with the chart block showing the results of an earlier search
* Fixed an issue with embeds on sites whose permalinks do not end in a slash
* Fixed an issue with `show="image"` on a chart that has no image yet
* Fixed a security issue with password protected charts being shown without the password
* Fixed a security issue with chart data being visible to users who could not edit the chart
* Fixed a security issue with chart settings being editable as a custom field
* Fixed a security issue with chart images not being checked before they were stored
* Fixed a security issue with formulas in CSV exports
* Fixed a cross-site scripting issue on sites still using the M Chart Highcharts Library

### 2.4 ###

* Added a Chart.js plugin registry via the `m_chart_chartjs_plugins` filter
* Added the `m_chart_render_uses_chartjs` filter for plugins that render a chart's data another way
* Added chart type traits via the `m_chart_type_options` and `m_chart_type_traits` filters
* Added a number of public PHP methods for library plugins, see the developer docs
* Added the `m_chart.chart_args` filter and several new actions to the admin UI
* Added new helpers to `window.m_chart` and `window.MChartHelper`
* Added a fourth argument to `m_chart.render_done` and a `captureImage()` option for `m_chart.render_chart` renderers
* The Type column in the chart list is now translatable and filterable
* Removed the No Instant Preview performance option, sites using it are now treated as No Images
* Removed the unused `m_chart_instant_preview_support` filter
* Chart units without a group now show under Other in the Units dropdown
* The default chart units are now created on activation
* Minor changes to support WordPress 7.1.4
* Deprecated `M_Chart_Admin::fix_csv_data()` in favour of `M_Chart_Parse::fix_csv_data()`
* Fixed an issue with sheet data being stored unsanitised and with stray keys beside the sets
* Fixed an issue with stale charts on sites with a persistent object cache
* Fixed an issue with a failed chart refresh leaving the Save button disabled
* Fixed an issue with the front end `m_chart.render_done` event firing on every chart on the page
* Fixed an issue with bubble charts hiding their translucent fill
* Fixed an issue with quotes picking up backslashes in the chart preview and the CSV export
* Fixed an issue with backslashes in sheet cells being lost on save
* Fixed an issue with the default chart units never being created on sites that imported charts first

### 2.3.3 ###

* Updated the bundled Freemius SDK to the latest version (2.13.5), which is a security release

### 2.3.2 ###

* Fixed an issue where very old data could get parsed incorrectly
* Fixed an issue where WordPress could fail to detect M Chart Pro updates
* Updated the bundled Freemius SDK (2.13.4) and treemap chart plugin (4.2.0) to their latest versions

### 2.3.1 ###

* Minor changes to support WordPress 7.1

### 2.3 ###

* The M Chart Highcharts Library is now deprecated and M Chart offers one-click migration of Highcharts charts to Chart.js
	* The M Chart implementation of Chart.js now matches Highcharts feature-for-feature, supports additional chart types, works with M Chart Pro, is more performant, and isn't burdened by expensive commercial licensing requirements
	* Sites with Highcharts charts see a migration notice - dismissible while the Highcharts library plugin is active, persistent when it isn't (since those charts won't display)
	* Chart data carries over as-is - only legacy Highcharts theme slugs are remapped (to the bundled Highcharts 4.x look) and chart images refresh the next time each chart is saved
* Added support for [venn](https://docs.mch.art/guide/chart-types) and [euler](https://docs.mch.art/guide/chart-types) chart types
	* Supports up to 5 sets
	* Venn uses the classic fixed layout while euler sizes the circles proportionally to their totals
* Treemap labels now wrap to fit their rectangle so long labels stay readable instead of shrinking to fit on a single line
* Treemap group captions now wrap onto a second line when long group names need the room
* Tweaked table rendering so that it always matches the format of the data in the spreadsheet
* Fixed an issue where treemaps with 3 or more grouping levels could render gray instead of using the theme colors
* Fixed an issue where saving a chart could cause a fatal error when the chart's library plugin wasn't active

### 2.2.2 ###

* Added a new m_chart_admin_initial_chart_args filter so extensions can modify or replace the chart args used for the editor's initial preview render
* Removed some legacy slash-escaping left over from the pre-2.0 rendering stack and tightened up the JSON encoding of chart args along the way

### 2.2.1 ###

* Improved the accessibility of the source attribution
	* The source is now a real link that keyboard and screen reader users can reach, and it becomes visible when focused
* Improved the screen reader experience for charts
	* Charts now announce a short summary (chart type, subtitle, and source, or the chart's excerpt when one is set)
	* The full data table is still available and can now be navigated as a proper table
	* Data tables now include row headers in more cases when appropriate
* Added a Japanese (ja_JP) translation
* Various small code quality and efficiency improvements
* Fixed an issue in tooltips where empty data points could show a 0 or leave orphaned labels behind
* Fixed an issue where new charts could get a different default height than the one in the settings
	* The Default Chart Height setting now also indicates its allowed range (300-1500)
* Fixed an issue where titles, subtitles, and axis titles containing special characters (e.g. &) could render as HTML entities on the chart

### 2.2 ###

* Added support for M Chart Pro
	* [Why M Chart Pro?](https://mch.art/why-m-chart-pro/)
* Added title/subtitle wrapping to the helper plugin
	* This mostly prevents the squished text that you sometimes got with long titles or subtitles
* Made some efficiency and code improvements to the Chart.js helper plugin
* Some minor accessibility improvements
* Default theme is now M Chart specific and uses a new color palette
* Tweaked the Color Blind Safe palette to use the well regarded Okabe and Ito palette
	* Also added different point shapes to further differentiate data series
* Fixed an issue where data in an unexpected format could crash the Admin UI

### 2.1 ###

* Added support for Source and Source URL meta into the Chart.js implementation
	* Source can be used simply for admin purposes to track sources of Data or displayed as link/text annotation added to the chart
* Added support for a [treemap](https://docs.mch.art/guide/chart-types) chart type
	* Each row of [label, value] data becomes a rectangle sized by value
	* Defaults to a single-color value-shaded look; can be switched to one color per rectangle via the new "Color per data point" toggle
	* Treemap charts also accept hierarchical data - add 3 or more columns and the last column becomes the value while columns to the left become nested grouping levels (outermost first); leave the top-left cell empty to use row 1 as field-name headers and the names will show in tooltips and captions
* Added support for [boxplot](https://docs.mch.art/guide/chart-types) and [violin](https://docs.mch.art/guide/chart-types) chart types
	* Each row in the spreadsheet is one distribution: first cell is the category, remaining cells are the values
	* Min, Q1, Median, Q3, Max, whiskers, and outliers are computed automatically using the standard 1.5 x IQR rule
	* Tooltips show the five-number summary on separate lines plus an outlier count when applicable
	* Add additional sheets to compare distributions across groups - each sheet becomes its own dataset
* Added a "Color per data point" setting for Treemap, Column, and Bar charts
	* This is only available if using a single series data set
		* For example in a Column chart with a single series data set each column gets a different color cycled from the active theme palette instead of just one color for each column
* Added a setting to defer chart rendering until charts scroll into view
	* Inline Chart.js charts wait to instantiate (and animate) until their container enters the viewport
	* iframe-embedded charts get the native `loading="lazy"` attribute so they don't load until they near the viewport
	* Enabled by default - uncheck the new "Defer Rendering" setting to restore the old behavior
* Refactored the Admin UI a bit to better fit the new WordPress 7 admin styles and input types

### 2.0 ###

* Refactored the Admin UI to use React for all of the interface which results in some UI performance and functionality improvements
	* Added a Copy button to the Shortcode input field
	* Height and Force vertical axis minimum fields now resize to fit their contents
* Refactored PHP data parsing code to improve reliability and flexibility with differently formatted data
	* Number values are now parsed to extract prefix and suffix strings allowing data to always be displayed with formatting and localization while still preserving prefixes and suffixes
* Refactored helper code as a Chart.js plugin instead of jQuery
	* Helper code now formats and parses labels as well as tooltips
* Refactored Chart.js template to no longer be reliant on jQuery
* Refactored the Block interface to make some performance and UI improvements
	* Reduced the number of queries required for the interface to function
	* Charts are now lazy loaded into the UI and subsequent charts are loaded as user scrolls
	* Search now accepts any reasonable values you could expect in a post title
	* Show attribute can now be controlled from the block UI
	* Better handling of charts when Chart is missing an image or M Chart performance settings have disabled images
* Lots of additional code modernization and style improvements that didn't effect functionality but should make code easier to maintain going forward
* Fixed an issue where a duplicate localization call could cause localization in the Block UI to not always load
* Fixed an issue where changing a cell value and then clicking Update could result in lost data and/or an incorrect image

### 1.12 ###

* Switched from the old version (6.2.2) of [Handsontable](https://handsontable.com/blog/handsontable-drops-open-source-for-a-non-commercial-license) to [Jspreadsheet CE](https://bossanova.uk/jspreadsheet/) (5.0.0)
	* This removes reliance on a third party library that hadn't recieved updates in a long time
* Refactored spreadsheet tab handling code a bit since some changes in browser event bubbling were causing issues
* Some style changes to deal with edge case UI issues in mobile situations
* Updated the build scripts to use npm instead of Grunt
	* Deploy has moved to GitHub Actions
* Some SASS code and syntax cleanup
* Updated Chart.js to the latest stable version (4.5.1)

### 1.11.2 ###

* Fixed a few PHP warnings that were occuring in specific situations

### 1.11.1 ###

* Added alt text to the image version of a chart in the Block editor for better accessibility support
* Added chart title to the image version of a chart in the Block editor
* Added `aria-label` and `role` attributes to the Chart.js canvas object for better accessibility support
* Fixed an issue with translation text not making it into the Block interface
* Fixed an issue where Chart.js tooltips were sometimes missing a label
* Updated Chart.js to the latest stable version (4.4.3)

### 1.11 ###

* Added a Chart Block for the WordPress Block Editor
	* Send your thanks to [webconstructor](https://github.com/webconstructor) for the lion's share of the work on this
* Added a [CSV Delimiter](https://docs.mch.art/guide/csv) control and setting to allow for differences in CSV files from different regions
* Fixed an issue where data points weren't being cleaned well enough and it could confuse Chart.js
* Fixed an issue where Chart.js tooltips sometimes duplicated a label
* Fixed an issue with entities inside of labels

### 1.10.2 ###

* Fixed another PHP warning that occured when trim was passed an untyped value (@webconstructor)

### 1.10.1 ###

* Fixed a few issues where some PHP warnings could occur when a Chart had no data (@webconstructor)

### 1.10 ###

* The default Chart.js theme now uses the [default color pallette](https://www.chartjs.org/docs/latest/general/colors.html#default-color-palette) introduced in version 4.0.0
	* If you preferred the older colors they've been moved to the Chart.js v3 theme
* Number formatting is now always handled by the native locale formating functionality in Chart.js
	* Fixes an issue where large numbers sometimes didn't display properly
* Fixed an issue where some missing output sanitation could allow for some [XSS](https://en.wikipedia.org/wiki/Cross-site_scripting) injection in a chart
	* Thank you to [Ngo Thien](https://twitter.com/thienbg93) for reporting this
* Fixed an issue where the correct library wasn't set when using multiple libraries
* Fixed an issue where the object cache could result in some Chart.js plugins not loading
* Fixed an issue where the port value wasn't being handled by the `plugin_url` method (@turicasturicas)
* Fixed an issue where custom Chart.js animations could be overwritten (@fcFn)
* Updated Chart.js to the latest stable version (4.2.1)
	* If you've customized some Chart.js behaviors note that version 4.x includes [a few breaking changes](https://www.chartjs.org/docs/4.2.0/migration/v4-migration.html)
* Updated chartjs-plugin-datalabels to the latest stable version (2.2.0)

### 1.9.4 ###

* Added a setting to control the width of the image generation
* Updated Chart.js to the latest stable version (3.7.1)
* Updated canvg to the latest stable version (3.1.0)

### 1.9.3 ###

* Fixed an issue where tick labels were getting mangled in certain situations

### 1.9.2 ###

* Fixed an issue where the default theme was overwritten by the first library when multiple libraries are installed
* Fixed some issues with M Chart Settings that were introduced in M Chart 1.9
* Fixed an issue where the number formatting code is not always ready before a Chart.js chart renders

### 1.9.1 ###

* Fixed an issue where the number formating code crashed the WordPress Block Editor

### 1.9 ###

* Added support for [stacked column](https://docs.mch.art/guide/chart-types), [stacked bar](https://docs.mch.art/guide/chart-types), and [doughnut](https://docs.mch.art/guide/chart-types) charts when using Chart.js
* Added support for data point labels when using Chart.js
	* Uses the [chartjs-plugin-datalabels](https://github.com/chartjs/chartjs-plugin-datalabels) plugin
* Added better number formatting for Chart.js
	* Uses Intl.NumberFormat and a locale set in the M Chart Settings panel to properly format numbers when possible
* Made some tweaks to how tables are rendered so the results are more sensible
* Tweaked plugin behavior when multiple libraries are installed
	* You can now add a new chart in both the default and other installed libraries
	* You can now update the settings for all of the installed libraries instead of just the default
* Fixed an issue where double quotes in a label could cause Javascript errors
* Fixed a few PHP warnings that could occur when editing a chart
* Updated Chart.js to the latest stable version (3.7.0)
* Updated ParseCsv to the latest stable version (1.3.2)

### 1.8.1 ###

* Fixed an issue where not all of the arguments were being fed to functions attached to the_title filter hook
* Fixed an issue where handlebars wasn't always enqueued when needed

### 1.8 ###

* Added support for [spline](https://docs.mch.art/guide/chart-types), [area](https://docs.mch.art/guide/chart-types), [scatter](https://docs.mch.art/guide/chart-types), [bubble](https://docs.mch.art/guide/chart-types), [radar](https://docs.mch.art/guide/chart-types), [radar area](https://docs.mch.art/guide/chart-types), and [polar](https://docs.mch.art/guide/chart-types) charts when using Chart.js
* Chart.js can now use [themes](https://docs.mch.art/guide/themes)
	* Default themes:
		* Chart.js (Default)
			* Based on the Chart.js homepage colors
		* Color Blind Safe
		* Highcharts 4.x
* Many additions/tweaks to Chart.js support
	* Charts can now use the [Vertical axis minimum value field](https://docs.mch.art/guide/creating-a-chart)
	* Charts can now use the Shared tooltip setting
	* Charts use different symbols for each data set when possible
		* Circle, Diamond, Square, Triangle, etc...
	* Tooltips have been tweaked to include more information
* Added two columns to the admin panel chart posts page
	* Chart Type
	* Chart Library (optional)
* Added an Image Multiplier setting to allow for higher or lower quality images (1x, 2x, 3x, or 4x)
	* A 2x multiplier has been the existing behavior
* Some minor UI tweaks to support WordPress 5.7 changes
* Fixed an issue where chart didn't update when changes were made to a new spreadsheet
* Fixed an issue where axis units weren't displayed in Chart.js when there was no axis title
* Fixed an issue where the auto generated chart images could end up distorted
* Fixed an issue where the auto generated chart images were blurry when using Chart.js
* Removed Dark Mode plugin support
	* The scope/purpose of this plugin changed drastically
* Removed Shortcake shortcode ui
	* Shortcake hasn't been updated in over 2 years
* Updated canvg to the latest stable version (3.0.7)
	* This fixes an issue with image generation when using the Highcharts library
* Updated Chart.js to the latest stable version (3.2.0)
* Updated Handsontable to the latest stable version with an MIT license (6.2.2)
	* Since I can't get any bug fixes going forward I'll be looking into alternatives for future versions

### 1.7.11 ###

* Fixed an issue in WordPress 5.5 where jQuery sometimes wasn't available in time for embedded charts

### 1.7.10 ###

* Fixed some minor style issues in WordPress 5.5
* Fixed some issues with the admin Javascript when the plugin is used in WordPress 5.5
* Updated Chart.js to the latest stable version (2.7.3)

### 1.7.9 ###

* Changed the priority of the `template_redirect` filter hook call so that `m_chart()->is_iframe` get's set earlier

### 1.7.8 ###

* Fixed an issue that caused a few PHP warnings on the Charts page of the admin panel

### 1.7.7 ###

* Fixed an issue that caused a PHP warning about a non-numeric value in class-wp-rewrite.php

### 1.7.6 ###

* A few PHP notice fixes
* Updated Chart.js to the latest stable version (2.7.3)
* Updated Handsontable to the latest stable version (6.2.1)

### 1.7.5 ###

* Added an additional check for the post id value in the edit interface
* Added an additional check for datasets data in the Chart.js code when adding colors
* Fixed an incorrect reference to the plugin version

### 1.7.4 ###

* Improved data handling for non pie charts (when using Chart.js)
* Moved chart type tracking from the post_tag taxonomy to a specific m-chart-library taxonomy
* Updated Handsontable to the latest stable version (5.0.2)
* Fixed an issue where the `get_chart` method would still try to load the template file for an invalid or non active chart type
	* Also better handling in general when a chart requires the Highcharts library and it is either not installed or inactive
* Fixed an issue where Chart.js sometimes wasn't enqueued because of an erroneous dependency

### 1.7.3 ###

* Fixed an issue where charts couldn't be saved if the data didn't yet include labels that M Chart could find (when using Chart.js)

### 1.7.2 ###

* Added styles for the Dark Mode plugin
* Fixed an issue where new charts couldn't be saved after making changes when there was an empty data set (when using Chart.js)

### 1.7.1 ###

* Fixed an issue that could prevent new charts from being created when using Highcharts

### 1.7 ###

* Updated Handsontable to the latest stable version (5.0.0)
* Major restructuring changes to meet [WordPress Plugins directory requirements](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/#the-guidelines)
	* Switched default graphing library to [Chart.js](https://www.chartjs.org) (2.7.2)
		* Chart.js is more limited in functionality than Highcharts and the features of the core plugin are scaled back to reflect this
			* Chart types are reduced and customizability is limited
	* Removed Highcharts completely from the core plugin
		* To continue using Highcharts install the [M Chart Highcharts Library](https://github.com/methnen/m-chart-highcharts-library/) plugin
			* This plugin reinstates ALL of the previous functionality found in M Chart

### 1.6.3 ###

* Reworked the iframe embed code so differences in themes shouldn't cause issues anymore

### 1.6.2 ###

* Simplified Chinese (zh_CN) translation corrections
* Fixed an issue with PHP 7.1+ installs

### 1.6.1 ###

* Fixed an issue where the placeholder image was used when a valid image existed

### 1.6 ###

* Added support for [scatter](https://docs.mch.art/guide/chart-types) and [bubble](https://docs.mch.art/guide/chart-types) charts
* Charts can now be loaded via iframes (this enables remote embedding among other things)
* Line, spline and area charts can now use shared tool tips
* Added language settings to allow things like setting the thousands seperator and decimal symbols
* Switched to internal array_merge method in the theme code so we can recursively merge settings
* Tweaked the theme code a bit so we can support older versions of PHP
* Filtering `the_content` to now return chart code when appropriate
* Updated Highcharts to the latest stable version (5.0.7)
* Updated Handsontable to the latest stable version (0.31)

### 1.5.2 ###

* Fix for image performance options which would disable form submission in some situations

### 1.5.1 ###

* Fix for image generation due to changes in Highcharts 5.0

### 1.5 ###

* Added support for the [AMP plugin](https://wordpress.org/plugins/amp/)
* Shortcode can now output a [HTML table](https://docs.mch.art/guide/shortcode) instead of a chart
* Updated Handsontable to the latest stable version (0.29)
* Updated Highcharts to the latest stable version (5.0.2)
* Tweaked how taxonomies are assigned so we don't unintentionally inherit them from other plugins

### 1.4.1 ###

* You can now display the same chart more than once on a single page

### 1.4 ###

* Added [Vertical axis minimum value field](https://docs.mch.art/guide/creating-a-chart)
* Fixed an issue where a notice error could occur when chart caches are being refreshed

### 1.3.2 ###

* Fixed an issue where a notice error could occur when saving a chart

### 1.3.1 ###

* Upped the chart height limit to 1500px
* Fixed an issue where notice errors were causing syntax errors in the Javascript when PHP errors are sent to screen

### 1.3 ###

* Added a subtitle field which is used in the Highcharts subtitle attribute
* Noting that PHP >= 5.3.6 is required in the readme
* Also checking manage_options permission when saving settings
* Added a Simplified Chinese (zh_CN) translation
* The Color Blind Safe theme is now based on a palette by [Martin Krzywinski](http://mkweb.bcgsc.ca/biovis2012/color-blindness-palette.png)

### 1.2.1 ###

* Now using manage_options permissions for the settings panel

### 1.2 ###

* Added [themes](https://docs.mch.art/guide/themes)
	* Default themes:
		* Highcharts 4.x (Default)
		* Color Blind Safe
		* Highcharts 3.x
		* Highcharts 2.x
* Added a settings panel
	* Turn off/on image generation and/or instant chart previews
	* Set default Highcharts theme
* Added full language support
	* Now we just needs some translations
* Simplified the admin panel CSS a bit
* Fixed a display issue with the spreadsheet interface
* Fixed a bug where the Source URL wasn't making into the charts
* Updated Handsontable to the latest stable version (0.24.1)
* Updated Highcharts to the latest stable version (4.2.1)

### 1.1.5 ###

* Updated Highcharts to the latest stable version (4.2.0) this fixes an issue where bar charts could cause an Uncaught TypeError in some WP themes

### 1.1.4 ###

* Updated Handsontable to the latest stable version (0.15.1) this fixes a copy/paste issue in the spreadsheet for some browsers

### 1.1.3 ###

* Fixed an issue where the Highcharts options where sometimes being set before Highcharts was available

### 1.1.2 ###

* Fixed an issue where subsequent charts on the same page inherited the data from the previous chart

### 1.1.1 ###

* Fixed a bug where data sets with only one row/column of data that also had only one row/column of labels would fail to display in chart types other than pie

### 1.1 ###

* Added a Shortcake shortcode ui
* Added [`canvas_done`](https://docs.mch.art/developer/javascript-events) Javascript event
* Added [`m_chart_admin_footer_javascript`](https://docs.mch.art/developer/hooks) Action hook
* Fixed a PHP warning that occured when adding a new chart that had no data yet

### 1.0 ###

* Initial release
