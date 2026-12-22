/**
 * The settings page, and the iframe embed that one of its settings switches on
 *
 * These change settings for the whole site, and a chart on any other test's page would start arriving in an iframe
 * the moment embeds are enabled, so this file is kept out of the parallel run: playwright.config.js gives it
 * a project of its own that starts only after everything else has finished, and its tests run one at a time
 */

const { test, expect, step, wpCli, trackChartRender, watchPage, expectNoPageErrors } = require( './fixtures' );
const { AxeBuilder } = require( '@axe-core/playwright' );

const SETTINGS_PAGE = [ 'edit.php', 'post_type=m-chart&page=m-chart-settings' ];

/**
 * Press Save Changes and wait for the page the form posts back to
 *
 * @param {import('@playwright/test').Page} page the settings page
 */
async function save( page ) {
	await Promise.all( [
		page.waitForEvent( 'load' ),
		page.locator( '#m-chart-settings-page #submit' ).click(),
	] );

	await expect( page.locator( '.notice-success' ).filter( { hasText: 'Settings saved' } ), 'the notice that the settings were saved' ).toBeVisible();
}

/**
 * Open one of the settings page's tabs
 *
 * @param {import('@playwright/test').Page} page the settings page
 * @param {string}                          name the tab's title
 */
async function openTab( page, name ) {
	await page.getByRole( 'tab', { name, exact: true } ).click();
	await expect( page.getByRole( 'tabpanel', { name, exact: true } ), `the ${ name } tab's settings` ).toBeVisible();
}

const GENERATE_ON_PUBLISH = 'Automatically generate a description when a chart is published';

// The settings as they were, put back when this file is done
let settingsBefore = null;

test.describe.configure( { mode: 'serial' } );

/**
 * Save the chart with the editor's own button and wait for the screen to come back
 *
 * @param {Object} page Playwright page on a chart's edit screen
 */
async function saveChart( page ) {
	// The screen a save comes back to has message= in its address, and WordPress takes that out again as soon as the page runs
	// A wait started after the click can find a quick save already come and gone, so it is in place before the click
	const saved = page.waitForEvent( 'framenavigated', ( frame ) => frame === page.mainFrame() && /[?&]message=\d+/.test( frame.url() ) );

	await page.locator( '#publish' ).click();
	await saved;
	await page.waitForLoadState( 'load' );
}

test.describe( '@site-settings Settings and embeds', () => {
	test.beforeAll( () => {
		try {
			settingsBefore = wpCli( [ 'option', 'get', 'm-chart', '--format=json' ] );
		} catch {
			// Never saved, the plugin is running on its defaults
			settingsBefore = null;
		}

		// On a fresh install the Freemius opt-in screen stands in for the plugin's menu, Settings included,
		// until the user opts in or skips
		// Skip it the way the Skip button does, which only records the choice on this site
		// The option holds PHP objects, so it is kept aside in PHP and not read out as JSON
		wpCli( [ 'eval', `
			update_option( 'm_chart_e2e_fs_accounts', get_option( 'fs_accounts' ), false );
			m_chart_fs()->skip_connection();
		` ] );
	} );

	test.afterAll( () => {
		if ( null === settingsBefore ) {
			try {
				wpCli( [ 'option', 'delete', 'm-chart' ] );
			} catch {
				// Nothing was saved
			}
		} else {
			wpCli( [ 'option', 'update', 'm-chart', settingsBefore, '--format=json' ] );
		}

		// The embed endpoint is part of the rewrite rules
		wpCli( [ 'rewrite', 'flush' ] );

		// Back to whatever the opt-in state was
		wpCli( [ 'eval', `
			$before = get_option( 'm_chart_e2e_fs_accounts', null );

			if ( null !== $before ) {
				update_option( 'fs_accounts', $before );
				delete_option( 'm_chart_e2e_fs_accounts' );
			}
		` ] );
	} );

	test( 'a saved setting is kept and used', async ( { page, admin } ) => {
		await step( 'Set the default height to 555 and save', async () => {
			await admin.visitAdminPage( ...SETTINGS_PAGE );

			await page.getByLabel( 'Default Chart Height' ).fill( '555' );
			await save( page );
		} );

		await step( 'Open the settings page again', async () => {
			await admin.visitAdminPage( ...SETTINGS_PAGE );
			await expect( page.getByLabel( 'Default Chart Height' ), 'the default height field after the save' ).toHaveValue( '555' );
		} );

		await step( 'Start a new chart', async () => {
			// A new chart starts at that height
			await admin.visitAdminPage( 'post-new.php', 'post_type=m-chart' );
			await expect( page.locator( '[name="m-chart[height]"]' ), 'the height a new chart starts with' ).toHaveValue( '555' );
		} );
	} );

	test( 'settings changed on different tabs are saved together, and the page comes back on the tab it was saved from', async ( { page, admin } ) => {
		await step( 'Change a setting on the General tab and one on the Chart.js tab, then save from there', async () => {
			await admin.visitAdminPage( ...SETTINGS_PAGE );

			await expect( page.getByRole( 'tab', { name: 'General', exact: true } ), 'the tab the page opens on' ).toHaveAttribute( 'aria-selected', 'true' );

			await page.getByLabel( 'Default CSV Delimiter' ).selectOption( ';' );
			await openTab( page, 'Chart.js' );
			await page.getByLabel( 'Number Format Locale' ).selectOption( 'de-DE' );
			await save( page );
		} );

		await step( 'The page is back on the Chart.js tab with both changes kept', async () => {
			await expect( page.getByRole( 'tab', { name: 'Chart.js', exact: true } ), 'the tab the page came back on' ).toHaveAttribute( 'aria-selected', 'true' );
			await expect( page.getByLabel( 'Number Format Locale' ), 'the locale after the save' ).toHaveValue( 'de-DE' );

			await openTab( page, 'General' );
			await expect( page.getByLabel( 'Default CSV Delimiter' ), 'the delimiter after the save' ).toHaveValue( ';' );

			// Nothing else moved: the height set by the test before this one is still there
			await expect( page.getByLabel( 'Default Chart Height' ), 'a setting this save did not touch' ).toHaveValue( '555' );
		} );

		await step( 'Put both back', async () => {
			await page.getByLabel( 'Default CSV Delimiter' ).selectOption( ',' );
			await openTab( page, 'Chart.js' );
			await page.getByLabel( 'Number Format Locale' ).selectOption( 'en-US' );
			await save( page );
		} );
	} );

	test( 'a value the browser refuses on a tab that is not open brings that tab back and nothing is saved', async ( { page, admin } ) => {
		await step( 'Type a height below the minimum, move to another tab and press Save Changes', async () => {
			await admin.visitAdminPage( ...SETTINGS_PAGE );

			await page.getByLabel( 'Default Chart Height' ).fill( '100' );
			await openTab( page, 'Chart.js' );
			await page.locator( '#m-chart-settings-page #submit' ).click();
		} );

		await step( 'The General tab is open again with the field in focus', async () => {
			await expect( page.getByRole( 'tab', { name: 'General', exact: true } ), 'the tab the refused field is on' ).toHaveAttribute( 'aria-selected', 'true' );
			await expect( page.getByLabel( 'Default Chart Height' ), 'the field the browser refused' ).toBeFocused();
			await expect( page.locator( '.notice-success' ), 'a notice that the settings were saved' ).toHaveCount( 0 );

			// The height set by the first test is still what is stored
			expect( wpCli( [ 'eval', 'echo m_chart()->get_settings( "default_height" );' ] ), 'the stored default height' ).toBe( '555' );
		} );
	} );

	test( 'a link can open the page on a given tab', async ( { page, admin } ) => {
		await admin.visitAdminPage( SETTINGS_PAGE[ 0 ], `${ SETTINGS_PAGE[ 1 ] }&tab=ai` );

		await expect( page.getByRole( 'tab', { name: 'AI Descriptions', exact: true } ), 'the tab named in the link' ).toHaveAttribute( 'aria-selected', 'true' );
		await expect( page.getByLabel( 'Audience', { exact: true } ), 'a setting on that tab' ).toBeVisible();
	} );

	test( 'settings another plugin adds get tabs of their own and are saved with the rest', async ( { page, admin } ) => {
		const seen = watchPage( page );

		await step( 'The helper plugin\'s tab and the section it prints the old way are both tabs', async () => {
			await admin.visitAdminPage( ...SETTINGS_PAGE );

			await expect( page.getByRole( 'tab' ), 'the tabs of the settings page' ).toHaveText( [ 'General', 'Chart.js', 'AI Descriptions', 'Helper Tab', 'Helper Section' ] );

			// Out of sight until their tab is opened
			await expect( page.getByLabel( 'Tab note' ), 'a field of a tab that is not open' ).toBeHidden();
			await expect( page.getByLabel( 'Section note' ), 'a field of a tab that is not open' ).toBeHidden();
		} );

		await step( 'Fill in a field on each and save once', async () => {
			await openTab( page, 'Helper Tab' );
			await page.getByLabel( 'Tab note' ).fill( 'from-the-tab' );
			await openTab( page, 'Helper Section' );

			// The tab says what the section is, its own heading would only repeat it
			await expect( page.getByRole( 'heading', { name: 'Helper Section' } ), 'the heading the plugin printed' ).toBeHidden();

			await page.getByLabel( 'Section note' ).fill( 'from-the-section' );
			await save( page );
		} );

		await step( 'Both are kept, and so are the plugin\'s own settings', async () => {
			await expect( page.getByRole( 'tab', { name: 'Helper Section', exact: true } ), 'the tab the page came back on' ).toHaveAttribute( 'aria-selected', 'true' );
			await expect( page.getByLabel( 'Section note' ), 'the old style field after the save' ).toHaveValue( 'from-the-section' );

			await openTab( page, 'Helper Tab' );
			await expect( page.getByLabel( 'Tab note' ), 'the tab\'s field after the save' ).toHaveValue( 'from-the-tab' );

			await openTab( page, 'General' );
			await expect( page.getByLabel( 'Default Chart Height' ), 'a setting of the plugin\'s own' ).toHaveValue( '555' );
			await expect( page.getByLabel( 'Defer chart rendering until scrolled into view' ), 'a checkbox that is ticked by default' ).toBeChecked();
		} );

		await expectNoPageErrors( seen );
	} );

	test( 'the settings page has no WCAG 2.1 A/AA violations on any tab', async ( { page, admin } ) => {
		await admin.visitAdminPage( ...SETTINGS_PAGE );

		for ( const name of [ 'General', 'Chart.js', 'AI Descriptions', 'Helper Tab', 'Helper Section' ] ) {
			await openTab( page, name );

			const results = await new AxeBuilder( { page } )
				.withTags( [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa' ] )
				.include( '#m-chart-settings-page' )
				.analyze();

			const broken = results.violations.flatMap( ( violation ) =>
				violation.nodes.map( ( node ) => `${ violation.id } (${ violation.help }) at ${ node.target.join( ' ' ) }` )
			);

			expect( broken, `accessibility rules broken on the ${ name } tab` ).toEqual( [] );
		}
	} );

	test( 'an Editor cannot open the settings page', async ( { editorPage } ) => {
		const response = await editorPage.goto( `/wp-admin/${ SETTINGS_PAGE[ 0 ] }?${ SETTINGS_PAGE[ 1 ] }` );

		expect( response.status(), 'the HTTP status an Editor gets for the settings page' ).toBe( 403 );
		await expect( editorPage.locator( '#m-chart-settings-page' ), 'the settings form, which an Editor must not be shown' ).toHaveCount( 0 );
	} );

	test( 'the chart archive can be switched off, the charts themselves stay', async ( { page, admin, requestUtils, chartFactory } ) => {
		const chart   = await chartFactory( { title: 'Archive chart' } );
		const link    = ( await requestUtils.rest( { path: `/wp/v2/m-chart/${ chart.id }` } ) ).link;
		const archive = new URL( '/charts/', link ).href;

		await step( 'Open the archive, which is there until a site switches it off', async () => {
			const response = await page.goto( archive );

			expect( response.status(), 'the archive with the setting as it comes' ).toBe( 200 );
			await expect( page.locator( `a[href="${ link }"]` ).first(), 'the chart in the archive\'s list' ).toBeVisible();
		} );

		await step( 'Switch the archive off in the settings', async () => {
			await admin.visitAdminPage( ...SETTINGS_PAGE );

			await expect( page.getByLabel( 'Enable the public chart archive' ), 'the archive setting as it comes' ).toBeChecked();

			await page.getByLabel( 'Enable the public chart archive' ).uncheck();
			await save( page );

			await expect( page.getByLabel( 'Enable the public chart archive' ), 'the archive setting after the save' ).not.toBeChecked();
		} );

		await step( 'Open the archive and the chart\'s own page', async () => {
			const response = await page.goto( archive );

			expect( response.status(), 'the archive once it is switched off' ).toBe( 404 );

			// The archive's feed went with it, whatever answers at that address now has no chart in it
			const feed = await page.request.get( `${ archive }feed/` );

			expect( await feed.text(), 'what the archive\'s feed address serves once the archive is off' ).not.toContain( 'Archive chart' );

			const single = await page.goto( link );

			expect( single.status(), 'the chart\'s own page with the archive off' ).toBe( 200 );
			await expect( page.locator( 'canvas.m-chart' ), 'the chart on its own page with the archive off' ).toBeVisible();
		} );

		await step( 'Switch the archive back on', async () => {
			await admin.visitAdminPage( ...SETTINGS_PAGE );
			await page.getByLabel( 'Enable the public chart archive' ).check();
			await save( page );

			const response = await page.goto( archive );

			expect( response.status(), 'the archive once it is switched on again' ).toBe( 200 );
		} );
	} );

	test( 'the embed is refused until embeds are switched on', async ( { page, requestUtils, chartFactory } ) => {
		const chart = await chartFactory( { title: 'Embed refused' } );
		const link  = ( await requestUtils.rest( { path: `/wp/v2/m-chart/${ chart.id }` } ) ).link;

		const response = await page.goto( `${ link }embed/` );

		// Either the endpoint is not there at all or it answers that embeds are off, the chart is never served
		expect( [ 403, 404 ], `the embed answered ${ response.status() } with embeds off, it should be one of these` ).toContain( response.status() );
		await expect( page.locator( 'canvas.m-chart' ), 'a chart served although embeds are off' ).toHaveCount( 0 );
	} );

	test( 'with embeds on a chart is served in a locked down iframe document', async ( { page, admin, requestUtils, chartFactory, postFactory } ) => {
		await step( 'Switch embeds on in the settings', async () => {
			await admin.visitAdminPage( ...SETTINGS_PAGE );
			await page.getByLabel( 'Enable iframe embeds' ).check();
			await save( page );
		} );

		const chart = await chartFactory( {
			title:   'Embedded chart',
			excerpt: 'North & South sold about the same.',
			meta:    { data: { sets: [ [ [ '', 'Sales' ], [ 'North', 5 ], [ 'South', 6 ] ] ] } },
		} );

		const link = ( await requestUtils.rest( { path: `/wp/v2/m-chart/${ chart.id }` } ) ).link;
		const seen = watchPage( page );

		await step( 'Open the chart\'s embed address', async () => {
			await trackChartRender( page );

			const response = await page.goto( `${ link }embed/` );

			expect( response.status(), 'the HTTP status of the embed with embeds on' ).toBe( 200 );

			// Nothing is allowed by default, scripts need the page's own nonce
			const policy = response.headers()[ 'content-security-policy' ];

			expect( policy, 'the Content-Security-Policy header of the embed' ).toContain( "default-src 'none'" );
			expect( policy, 'the Content-Security-Policy header of the embed' ).toMatch( /script-src 'self' 'nonce-[A-Za-z0-9+/=_-]+'/ );
			expect( policy, 'the Content-Security-Policy header of the embed' ).toContain( 'frame-ancestors' );

			// And the chart still draws under that policy, with nothing refused
			await page.waitForFunction( () => true === window.__mchartRenderDone );

			expect( await page.evaluate( () => window.Chart.getChart( document.querySelector( 'canvas.m-chart' ) ).data.labels.length ), 'the number of labels the embedded chart drew' ).toBeGreaterThan( 0 );
			await expectNoPageErrors( seen );

			// What is there for screen readers only is hidden by the stylesheet a chart on a page gets, printed into the document
			const caption = page.locator( '.m-chart-container figcaption.screen-reader-text' );

			await expect( page.locator( 'body' ), 'the class the embed\'s styles go by' ).toHaveClass( /(^|\s)m-chart-embed(\s|$)/ );
			await expect( caption, 'how the chart title for screen readers is placed in the embed' ).toHaveCSS( 'position', 'absolute' );
			await expect( caption, 'how the chart title for screen readers is clipped in the embed' ).toHaveCSS( 'clip-path', 'inset(50%)' );
			await expect( caption, 'how the chart title for screen readers wraps in the embed' ).toHaveCSS( 'white-space', 'nowrap' );
			await expect( caption, 'how the chart title for screen readers is laid out in the embed' ).toHaveCSS( 'display', 'block' );
			await expect( page.locator( '.m-chart-container .screen-reader-text table' ).first(), 'the data table for screen readers in the embed' ).toBeAttached();

			// The embed document describes itself with the chart's excerpt
			await expect( page.locator( 'meta[name="description"]' ), 'the embed document\'s description' ).toHaveAttribute( 'content', 'North & South sold about the same.' );
		} );

		await step( 'Open a post that carries the chart as a shortcode', async () => {
			// A shortcode now arrives as an iframe pointing at that document
			const post = await postFactory( { content: `[chart id="${ chart.id }"]`, title: 'Embed carrier' } );

			await page.goto( `/?p=${ post.id }` );

			const frame = page.locator( 'iframe.m-chart-iframe' );

			await expect( frame, 'the address of the iframe the shortcode printed' ).toHaveAttribute( 'src', /\/embed\// );
			// Without the sunken border a browser gives an iframe, and a block so the theme can place it like any other
			await expect( frame, 'the border of the iframe' ).toHaveCSS( 'border-top-width', '0px' );
			await expect( frame, 'how the iframe is laid out' ).toHaveCSS( 'display', 'block' );
			await expect( page.frameLocator( 'iframe.m-chart-iframe' ).locator( 'canvas.m-chart' ), 'the chart inside the iframe' ).toBeVisible();
		} );
	} );

	test( 'switching embeds off again refuses the embed', async ( { page, admin, requestUtils, chartFactory } ) => {
		await admin.visitAdminPage( ...SETTINGS_PAGE );
		await page.getByLabel( 'Enable iframe embeds' ).uncheck();
		await save( page );

		const chart = await chartFactory( { title: 'Embed off again' } );
		const link  = ( await requestUtils.rest( { path: `/wp/v2/m-chart/${ chart.id }` } ) ).link;

		const response = await page.goto( `${ link }embed/` );

		expect( [ 403, 404 ], `the embed answered ${ response.status() } with embeds off again, it should be one of these` ).toContain( response.status() );
	} );

	test( 'a chart without a choice of its own shows its description once the setting says so', async ( { page, admin, chartFactory, postFactory } ) => {
		const description = 'North & South sold about the same.';
		const showSetting = 'Show the description under the chart';

		// Made without going through the editor, so the chart says nothing itself about showing its description
		const chart = await chartFactory( {
			title:   'Follows the setting',
			excerpt: description,
			meta:    { data: { sets: [ [ [ '', 'Sales' ], [ 'North', 5 ], [ 'South', 6 ] ] ] } },
		} );

		const post = await postFactory( { content: `[chart id="${ chart.id }"]`, title: 'Description carrier' } );
		const seen = watchPage( page );

		await step( 'With the setting off the description is not under the chart', async () => {
			await admin.visitAdminPage( ...SETTINGS_PAGE );
			await expect( page.getByLabel( showSetting ), 'the setting before it is changed' ).not.toBeChecked();

			await page.goto( `/?p=${ post.id }` );
			await expect( page.locator( 'canvas.m-chart' ), 'the chart' ).toBeVisible();
			await expect( page.locator( '.m-chart-description' ), 'a description under the chart with the setting off' ).toHaveCount( 0 );
		} );

		await step( 'Switch the setting on', async () => {
			await admin.visitAdminPage( ...SETTINGS_PAGE );
			await page.getByLabel( showSetting ).check();
			await save( page );

			await expect( page.getByLabel( showSetting ), 'the setting after the save' ).toBeChecked();
		} );

		await step( 'The chart now has its description under it', async () => {
			await page.goto( `/?p=${ post.id }` );

			const shown = page.locator( '.m-chart-description' );

			await expect( shown, 'the description under the chart' ).toHaveText( description );
			await expect( shown, 'the description under the chart' ).toBeVisible();
			await expect( page.locator( 'canvas.m-chart' ), 'what the canvas is described by' ).toHaveAttribute( 'aria-describedby', await shown.getAttribute( 'id' ) );
		} );

		await step( 'A new chart starts out showing its description, and an existing one that never chose does too', async () => {
			await admin.visitAdminPage( 'post-new.php', 'post_type=m-chart' );
			await expect( page.getByRole( 'checkbox', { name: 'Show description under chart' } ), 'the checkbox of a new chart' ).toBeChecked();

			await admin.visitAdminPage( 'post.php', `post=${ chart.id }&action=edit` );
			await expect( page.getByRole( 'checkbox', { name: 'Show description under chart' } ), 'the checkbox of the chart that follows the setting' ).toBeChecked();
		} );

		await step( 'With embeds on the description is under the iframe, not in it', async () => {
			await admin.visitAdminPage( ...SETTINGS_PAGE );
			await page.getByLabel( 'Enable iframe embeds' ).check();
			await save( page );

			await page.goto( `/?p=${ post.id }` );

			const frame    = page.locator( 'iframe.m-chart-iframe' );
			const shown    = page.locator( '.m-chart-description' );
			const embedded = page.frameLocator( 'iframe.m-chart-iframe' );

			await expect( embedded.locator( 'canvas.m-chart' ), 'the chart inside the iframe' ).toBeVisible();
			await expect( shown, 'the description on the page that holds the iframe' ).toHaveText( description );

			const frameBox = await frame.boundingBox();
			const shownBox = await shown.boundingBox();

			expect( shownBox.y, 'the description starts under the iframe' ).toBeGreaterThanOrEqual( frameBox.y + frameBox.height );
			// The theme centers both in the post, an iframe left in the line of text would hug the left edge
			expect( Math.abs( frameBox.x - shownBox.x ), 'how far the iframe is from lining up with the description under it' ).toBeLessThanOrEqual( 1 );
			expect( Math.abs( frameBox.width - shownBox.width ), 'the difference in width between the iframe and the description' ).toBeLessThanOrEqual( 1 );

			// The iframe is as tall as the chart, in there the description is only read out
			await expect( embedded.locator( '.m-chart-description' ), 'a description inside the iframe' ).toHaveCount( 0 );
			await expect( embedded.locator( '.m-chart-summary' ), 'the summary a screen reader is given inside the iframe' ).toHaveText( description );
			// Which is where a screen reader gets it, tied to the chart: the copy under the iframe is for the eye, read out as well it would be heard twice
			await expect( shown, 'the description under the iframe' ).toHaveAttribute( 'aria-hidden', 'true' );
		} );

		await step( 'Switch both settings off again', async () => {
			await admin.visitAdminPage( ...SETTINGS_PAGE );
			await page.getByLabel( 'Enable iframe embeds' ).uncheck();
			await page.getByLabel( showSetting ).uncheck();
			await save( page );

			await expect( page.getByLabel( showSetting ), 'the setting after it is switched off' ).not.toBeChecked();

			await page.goto( `/?p=${ post.id }` );
			await expect( page.locator( 'canvas.m-chart' ), 'the chart, printed in the page again' ).toBeVisible();
			await expect( page.locator( '.m-chart-description' ), 'the description under the chart with the setting off again' ).toHaveCount( 0 );
		} );

		await expectNoPageErrors( seen );
	} );

	test( 'the AI description settings are kept as typed', async ( { page, admin, chartEditPage } ) => {
		const instructions = 'Say "R&D", not R and D.\nKeep <5% as written.';

		await step( 'Fill in the AI Descriptions tab and save', async () => {
			await admin.visitAdminPage( ...SETTINGS_PAGE );
			await openTab( page, 'AI Descriptions' );

			// The badge under Audience says what the chosen audience gives, and the readers' field is only asked for with Expert
			const note = page.locator( 'tr', { has: page.getByLabel( 'Audience', { exact: true } ) } ).locator( '.m-chart-setting-note' );

			await expect( note, 'the badge for the General audience' ).toContainText( '8th grade reading level' );
			await expect( page.getByLabel( 'Readers\' Field', { exact: true } ), 'the readers\' field before Expert is chosen' ).toBeHidden();

			await page.getByLabel( 'Audience', { exact: true } ).selectOption( 'expert' );

			await expect( note, 'the badge for the Expert audience' ).toHaveText( 'The chart\'s own terms and exact figures, with no basic concepts explained' );
			await expect( page.getByLabel( 'Readers\' Field', { exact: true } ), 'the readers\' field with Expert chosen' ).toBeVisible();

			await page.getByLabel( 'Readers\' Field', { exact: true } ).fill( 'public health & "policy"' );
			// The lengths are a word each, the badge under the field says how long that is
			const length = page.getByLabel( 'Length', { exact: true } );
			const lengthNote = page.locator( 'tr', { has: length } ).locator( '.m-chart-setting-note' );

			await expect( length.locator( 'option' ), 'the lengths on offer' ).toHaveText( [ 'Brief', 'Standard', 'Detailed' ] );
			await expect( lengthNote, 'the badge for the Standard length' ).toHaveText( 'Two or three sentences, about 50 to 70 words in all' );

			await length.selectOption( 'brief' );

			await expect( lengthNote, 'the badge for the Brief length' ).toHaveText( 'One sentence of up to 30 words' );
			await page.getByLabel( 'Extra Instructions', { exact: true } ).fill( instructions );

			// The models are the ones the site's AI providers offer, under the provider they come from
			const model = page.getByLabel( 'Preferred Model', { exact: true } );

			await expect( model.locator( 'optgroup' ), 'the providers the models are listed under' ).toHaveCount( 2 );
			await expect( model.locator( 'option' ), 'the models on offer' ).toHaveText( [ 'Let WordPress choose', 'Helper Large', 'Helper Small', 'Helper Chat' ] );
			await expect( model, 'the model before one is chosen' ).toHaveValue( '' );

			await model.selectOption( { label: 'Helper Chat' } );
			await save( page );
		} );

		await step( 'Open the settings page again', async () => {
			await admin.visitAdminPage( ...SETTINGS_PAGE );
			await openTab( page, 'AI Descriptions' );

			await expect( page.getByLabel( 'Audience', { exact: true } ), 'the audience after the save' ).toHaveValue( 'expert' );
			await expect( page.getByLabel( 'Readers\' Field', { exact: true } ), 'the readers\' field after the save' ).toHaveValue( 'public health & "policy"' );
			await expect( page.getByLabel( 'Length', { exact: true } ), 'the length after the save' ).toHaveValue( 'brief' );
			await expect( page.getByLabel( 'Extra Instructions', { exact: true } ), 'the extra instructions after the save' ).toHaveValue( instructions );
			await expect( page.getByLabel( 'Preferred Model', { exact: true } ), 'the preferred model after the save' ).toHaveValue( 'vendor/helper-chat:1' );
			await expect( page.getByLabel( GENERATE_ON_PUBLISH ), 'generate on publish, which was left off' ).not.toBeChecked();
		} );

		await step( 'A chart\'s instructions field starts out holding the Extra Instructions, and they are what a description is written with', async () => {
			await chartEditPage.open( { title: 'Described with the site\'s instructions' } );

			const generator = page.locator( '#m-chart-description' );

			await generator.getByRole( 'button', { name: 'Edit AI Model Instructions' } ).click();
			await expect( generator.getByLabel( 'AI Model Instructions' ), 'the instructions field on the chart' ).toHaveValue( instructions );
			// The model chosen in the settings a moment ago is who the instructions are for
			await expect( generator.getByLabel( 'AI Model Instructions' ), 'the instructions field on the chart' )
				.toHaveAccessibleDescription( 'Additional instructions for Helper Chat when generating the description (e.g. focus on the last five years)' );

			await generator.getByRole( 'button', { name: 'Generate Description' } ).click();

			await expect( page.locator( '#excerpt' ), 'the excerpt field after generating' ).toHaveValue( /Asked to: Say "R&D", not R and D\./ );
		} );

		await step( 'What is typed over them is used in their place', async () => {
			const generator = page.locator( '#m-chart-description' );

			await generator.getByLabel( 'AI Model Instructions' ).fill( 'Only the last year' );
			await generator.getByRole( 'button', { name: 'Regenerate Description' } ).click();

			await expect( page.locator( '#excerpt' ), 'the excerpt field after generating again' ).toHaveValue( /Asked to: Only the last year$/ );
		} );
	} );

	test( 'with generate on publish switched on, a published chart is described in the background', async ( { page, admin, chartEditPage } ) => {
		await step( 'Switch generate on publish on', async () => {
			await admin.visitAdminPage( ...SETTINGS_PAGE );
			await openTab( page, 'AI Descriptions' );
			await page.getByLabel( GENERATE_ON_PUBLISH ).check();
			await save( page );
		} );

		await chartEditPage.open( { title: 'Published without a description', status: 'draft' } );

		const postId = chartEditPage.postId;

		await step( 'Publish the draft, which has no excerpt', async () => {
			await saveChart( page );
		} );

		await step( 'The queue writes the description', async () => {
			// The site's own cron may get there first, running it by hand makes sure it happens either way
			await expect( async () => {
				try {
					wpCli( [ 'cron', 'event', 'run', 'm_chart_ai_process_queue' ] );
				} catch {
					// The event is gone once the queue is empty
				}

				expect( wpCli( [ 'post', 'get', String( postId ), '--field=post_excerpt' ] ) ).toBe( 'Canned description of the line chart "Published without a description" with 2 values.' );
			}, 'the published chart to be described' ).toPass( { timeout: 30000 } );
		} );

		await step( 'Emptying the excerpt on purpose and updating leaves it empty', async () => {
			await admin.visitAdminPage( 'post.php', `post=${ postId }&action=edit` );
			await chartEditPage.awaitMounts();

			await expect( page.locator( '#excerpt' ), 'the excerpt field once the description is in' ).toHaveValue( /^Canned description/ );

			await page.locator( '#excerpt' ).fill( '' );
			await saveChart( page );

			await expect( page.locator( '#excerpt' ), 'the excerpt field after it was emptied and saved' ).toHaveValue( '' );
			expect( wpCli( [ 'post', 'meta', 'list', String( postId ), '--keys=m-chart-ai-queue', '--format=count' ] ), 'the chart is not queued again' ).toBe( '0' );
		} );
	} );
} );
