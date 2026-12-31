/**
 * Showing a chart's description under the chart, from the checkbox on the edit screen to what a visitor gets
 *
 * Only the chart's own choice is tested here
 * The Show Descriptions setting changes every chart that has no choice of its own, so its test is in site-settings.spec.js
 */

const { test, expect, step, trackChartRender, expectChartRendered, watchPage, expectNoPageErrors, getSavedPostMeta } = require( './fixtures' );
const { AxeBuilder } = require( '@axe-core/playwright' );

const DESCRIPTION = 'Dill made up three quarters of all pickles sold & Kimchi the rest.';

const CHART = {
	title:   'Pickles by kind',
	excerpt: DESCRIPTION,
	meta:    { type: 'column', height: 400, data: { sets: [ [ [ '', 'Sold' ], [ 'Dill', 3 ], [ 'Kimchi', 1 ] ] ] } },
};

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

test.describe( 'Chart description under the chart', () => {
	test( 'a chart shows its description under it once its checkbox is ticked, and stops when it is unticked', async ( {
		page,
		admin,
		chartEditPage,
		postFactory,
	} ) => {
		const seen = watchPage( page );

		await chartEditPage.open( CHART );

		const postId   = chartEditPage.postId;
		const checkbox = page.getByRole( 'checkbox', { name: 'Show description under chart' } );

		const post = await postFactory( {
			title:   'Chart with a description',
			content: `<p>Before the chart.</p>[chart id="${ postId }"]<p>After the chart.</p>[chart id="${ postId }" show="image"]`,
		} );

		const openPost = async () => {
			await trackChartRender( page );
			await page.goto( `/?p=${ post.id }` );
			await expectChartRendered( page );
		};

		const openEditor = async () => {
			await admin.visitAdminPage( 'post.php', `post=${ postId }&action=edit` );
			await chartEditPage.awaitMounts();
		};

		await step( 'The checkbox sits under the description field and is not ticked', async () => {
			await expect( checkbox, 'the checkbox of a chart on a site that does not show descriptions' ).not.toBeChecked();

			const field = await page.locator( '#excerpt' ).boundingBox();
			const box   = await checkbox.boundingBox();

			expect( box.y, 'the checkbox is under the description field' ).toBeGreaterThan( field.y + field.height );
			expect( await page.locator( '#postexcerpt #m-chart-show-description-root' ).count(), 'the checkbox is in the Chart Description box' ).toBe( 1 );
		} );

		await step( 'Until then the description is only read out with the chart', async () => {
			await openPost();

			await expect( page.locator( '.m-chart-description' ), 'a description under the chart nobody asked for' ).toHaveCount( 0 );
			await expect( page.locator( '.m-chart-summary' ), 'the summary a screen reader is given' ).toHaveText( DESCRIPTION );
		} );

		await step( 'Tick the checkbox and save', async () => {
			await openEditor();
			await checkbox.check();

			// Ticking it is not a change to the chart, the preview is left as it is and the form stays ready to save
			await expect( page.locator( '#publish' ), 'the Update button right after ticking' ).toBeEnabled();

			await saveChart( page );

			await expect( checkbox, 'the checkbox after the save' ).toBeChecked();
			expect( ( await getSavedPostMeta( postId ) ).show_description, 'what the chart was saved with' ).toBe( true );
		} );

		await step( 'The description is now under the chart, which is described by it', async () => {
			await openPost();

			const canvas      = page.locator( 'canvas.m-chart' );
			const description = page.locator( `#${ await canvas.getAttribute( 'aria-describedby' ) }` );

			await expect( description, 'what the canvas is described by' ).toHaveClass( 'm-chart-description' );
			await expect( description, 'the description under the chart' ).toHaveText( DESCRIPTION );
			await expect( description, 'the description under the chart' ).toBeVisible();

			// Said once: the copy kept out of sight for screen readers is gone
			await expect( page.locator( '.m-chart-summary' ), 'the hidden copy of the description' ).toHaveCount( 0 );

			const chartBox       = await page.locator( '.m-chart-container' ).boundingBox();
			const descriptionBox = await description.boundingBox();
			const afterBox       = await page.getByText( 'After the chart.' ).boundingBox();

			expect( descriptionBox.y, 'the description starts under the chart' ).toBeGreaterThanOrEqual( chartBox.y + chartBox.height );
			expect( afterBox.y, 'the text after the chart comes after the description' ).toBeGreaterThanOrEqual( descriptionBox.y + descriptionBox.height );
		} );

		await step( 'The chart keeps its height when the window changes size', async () => {
			// Chart.js makes a canvas as tall as the element holding it, which must not come to include the description
			for ( const width of [ 700, 1000, 1280 ] ) {
				await page.setViewportSize( { width, height: 900 } );
				await expect.poll(
					() => page.locator( 'canvas.m-chart' ).evaluate( ( canvas ) => Math.round( canvas.getBoundingClientRect().height ) ),
					`the height of the chart in a window ${ width } wide`
				).toBe( 400 );
			}
		} );

		await step( 'The image of the chart has the description under it too, and no longer in its alt text', async () => {
			const descriptions = page.locator( '.m-chart-description' );

			await expect( descriptions, 'the descriptions on the page, one per chart' ).toHaveCount( 2 );
			await expect( descriptions.nth( 1 ), 'the description under the image' ).toHaveText( DESCRIPTION );
			await expect( page.locator( 'img.m-chart' ), 'the chart image' ).toHaveAttribute( 'alt', 'Pickles by kind' );
		} );

		await step( 'The chart and its description have no WCAG 2.1 A/AA violations', async () => {
			const results = await new AxeBuilder( { page } )
				.withTags( [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa' ] )
				.include( '.m-chart-container' )
				.include( '.m-chart-description' )
				.analyze();

			const broken = results.violations.flatMap( ( violation ) =>
				violation.nodes.map( ( node ) => `${ violation.id } (${ violation.help }) at ${ node.target.join( ' ' ) }` )
			);

			expect( broken, 'accessibility rules broken by the chart or its description' ).toEqual( [] );
		} );

		await step( 'Untick the checkbox and save, the description is out of sight again', async () => {
			await openEditor();
			await expect( checkbox, 'the checkbox when the screen is opened again' ).toBeChecked();
			await checkbox.uncheck();
			await saveChart( page );

			await expect( checkbox, 'the checkbox after the second save' ).not.toBeChecked();
			expect( ( await getSavedPostMeta( postId ) ).show_description, 'what the chart was saved with the second time' ).toBe( false );

			await openPost();

			await expect( page.locator( '.m-chart-description' ), 'the description under the chart after unticking' ).toHaveCount( 0 );
			await expect( page.locator( '.m-chart-summary' ), 'the summary a screen reader is given' ).toHaveText( DESCRIPTION );
		} );

		await expectNoPageErrors( seen );
	} );
} );
