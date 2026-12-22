/**
 * Every chart type draws in a real browser
 *
 * The unit tests check the arguments each type is given, nothing but a browser checks that Chart.js and the
 * type's plugin (treemap, venn, boxplot and so on) accept them and paint without throwing
 * Uses the same example charts that ship as the importable examples, one per type
 */

const fs   = require( 'fs' );
const path = require( 'path' );
const { test, expect, step, createCharts, trackChartRender, expectChartRendered, watchPage, expectNoPageErrors } = require( './fixtures' );

const FIXTURES = path.join( __dirname, '..', 'fixtures', 'charts' );

const EXAMPLES = fs.readdirSync( FIXTURES )
	.filter( ( file ) => /^pickle-.*\.json$/.test( file ) )
	.map( ( file ) => JSON.parse( fs.readFileSync( path.join( FIXTURES, file ), 'utf8' ) ) );

test.describe( 'Chart types', () => {
	test( 'there is an example for every type the plugin offers', async ( { page, admin } ) => {
		await admin.visitAdminPage( 'post-new.php', 'post_type=m-chart' );

		const options = page.locator( '[name="m-chart[type]"] option' );

		// The editor draws the list once it has mounted, reading it any sooner finds nothing
		await expect( options.first(), 'the first chart type in the editor\'s list' ).toBeAttached();

		const offered = await options.evaluateAll( ( all ) => all.map( ( option ) => option.value ) );

		// A type added to the plugin without an example would otherwise never be drawn by this spec
		expect( EXAMPLES.map( ( example ) => example.type ).sort(), 'the types that have an example chart (first) against the types the editor offers (second)' ).toEqual( offered.sort() );
	} );

	test( 'every type draws without an error', async ( { page, requestUtils } ) => {
		// One navigation per type, the default 60s is cut fine on a slow runner
		test.slow();

		const ids = createCharts( EXAMPLES.map( ( meta ) => ( { title: `Type ${ meta.type }`, meta } ) ) );

		try {
			for ( const [ index, example ] of EXAMPLES.entries() ) {
				await step( `Draw the ${ example.type } example`, async () => {
					const seen = watchPage( page );

					await page.addInitScript( () => {
						window.__mchartRenderDone = false;
						document.addEventListener( 'm_chart.render_done', () => { window.__mchartRenderDone = true; }, true );
					} );

					// A chart's own page shows the chart
					await page.goto( `/?post_type=m-chart&p=${ ids[ index ] }` );

					const container = page.locator( '.m-chart-container' ).first();

					await expect.soft( container, `${ example.type }: the chart container` ).toBeVisible();
					await container.scrollIntoViewIfNeeded();
					await page.waitForFunction( () => true === window.__mchartRenderDone, null, { timeout: 15000 } ).catch( () => {} );

					const drawn = await page.evaluate( () => {
						const canvas = document.querySelector( 'canvas.m-chart' );
						const chart  = canvas && window.Chart.getChart( canvas );

						if ( ! chart ) {
							return null;
						}

						// Has anything actually been painted
						const pixels = canvas.getContext( '2d' ).getImageData( 0, 0, canvas.width, canvas.height ).data;
						let painted  = false;

						for ( let i = 3; i < pixels.length; i += 4 ) {
							if ( 0 !== pixels[ i ] ) {
								painted = true;
								break;
							}
						}

						return { datasets: chart.data.datasets.length, painted, done: true === window.__mchartRenderDone };
					} );

					expect.soft( drawn, `${ example.type }: a Chart.js chart on the canvas` ).not.toBeNull();
					expect.soft( drawn?.done, `${ example.type }: finished rendering` ).toBe( true );
					expect.soft( drawn?.datasets, `${ example.type }: datasets` ).toBeGreaterThan( 0 );
					expect.soft( drawn?.painted, `${ example.type }: something painted` ).toBe( true );
					await expectNoPageErrors( seen, { soft: true, subject: example.type } );

					page.removeAllListeners( 'dialog' );
					page.removeAllListeners( 'pageerror' );
					page.removeAllListeners( 'console' );
				} );
			}
		} finally {
			for ( const id of ids ) {
				await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/m-chart/${ id }`, params: { force: true } } ).catch( () => {} );
			}
		}
	} );

	// PHP sends the cells as typed beside the points and the helper writes each label from the cells of its own point
	// Read by columns the cells used to arrive a column at a time, so a label was written from another point's cell
	test( 'scatter and bubble data labels are written from their own point, whichever way the sheet is read', async ( { page, requestUtils } ) => {
		const sheet = [
			[ '', 'Days', 'pH', 'Jars' ],
			[ 'Dill', '3', '4.7 pH', '$20' ],
			[ 'Kimchi', '5', '4.4 pH', '$80' ],
			[ 'Kraut', '7', '3.6 pH', '$5' ],
			[ 'Olives', '9', '3.9 pH', '$12' ],
		];

		// A scatter label is the point's y value, a bubble's is its size
		const expected = {
			scatter: [ '4.7 pH', '4.4 pH', '3.6 pH', '3.9 pH' ],
			bubble:  [ '$20', '$80', '$5', '$12' ],
		};

		const cases = [];

		for ( const type of [ 'scatter', 'bubble' ] ) {
			for ( const parseIn of [ 'rows', 'columns' ] ) {
				cases.push( { type, parseIn } );
			}
		}

		const ids = createCharts( cases.map( ( { type, parseIn } ) => ( {
			title: `Labels ${ type } ${ parseIn }`,
			meta:  { library: 'chartjs', type, parse_in: parseIn, theme: '_default', height: 400, labels: true, set_names: [ 'Sheet 1' ], data: { sets: [ sheet ] } },
		} ) ) );

		try {
			await trackChartRender( page );

			for ( const [ index, { type, parseIn } ] of cases.entries() ) {
				await step( `Read the labels of a ${ type } chart read by ${ parseIn }`, async () => {
					await page.goto( `/?post_type=m-chart&p=${ ids[ index ] }` );
					await expectChartRendered( page );

					const labels = await page.evaluate( () => {
						const chart   = window.Chart.getChart( document.querySelector( 'canvas.m-chart' ) );
						const dataset = chart.data.datasets[ 0 ];

						// Read from the config as given: asked for through chart.options, Chart.js calls the function itself
						const { formatter } = chart.config.options.plugins.datalabels;

						return dataset.data.map( ( point, dataIndex ) => formatter( point, { dataset, dataIndex } ) );
					} );

					expect( labels, `the data labels of a ${ type } chart read by ${ parseIn }` ).toEqual( expected[ type ] );
				} );
			}
		} finally {
			for ( const id of ids ) {
				await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/m-chart/${ id }`, params: { force: true } } ).catch( () => {} );
			}
		}
	} );
} );
