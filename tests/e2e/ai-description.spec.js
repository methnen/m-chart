/**
 * AI written chart descriptions, from the Generate button to what a visitor's screen reader is given
 *
 * No AI provider is called: tests/e2e/plugins/m-chart-e2e-helpers answers in its place, with a text built from
 * what it was asked so a test can tell which chart was sent
 * A chart whose title holds [ai-fails] gets a rate limit error back
 */

const { test, expect, step, wpCli, trackChartRender, expectChartRendered, watchPage, expectNoPageErrors } = require( './fixtures' );

const PIE = {
	type: 'pie',
	data: { sets: [ [ [ 'Dill', 3 ], [ 'Kimchi', 1 ] ] ] },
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

test.describe( 'AI chart descriptions', () => {
	test( 'a description is generated from the chart on screen, saved, and read out with the chart', async ( {
		page,
		chartEditPage,
		postFactory,
	} ) => {
		const seen = watchPage( page );

		await chartEditPage.open( { title: 'Pickles by kind', meta: PIE } );

		const excerpt   = page.locator( '#excerpt' );
		const generator = page.locator( '#m-chart-description' );

		await step( 'The generator sits under an empty excerpt field, with the instructions out of sight', async () => {
			await expect( excerpt, 'the excerpt field' ).toHaveValue( '' );
			await expect( generator.getByRole( 'button' ), 'the buttons before the instructions are opened' ).toHaveText( [ 'Edit AI Model Instructions', 'Generate Description' ] );

			// Edit at the left end of the band, Generate at the right
			const band     = await generator.boundingBox();
			const edit     = await generator.getByRole( 'button', { name: 'Edit AI Model Instructions' } ).boundingBox();
			const generate = await generator.getByRole( 'button', { name: 'Generate Description' } ).boundingBox();

			expect( Math.round( edit.x - band.x ), 'the gap left of the Edit button' ).toBe( 12 );
			expect( Math.round( band.x + band.width - generate.x - generate.width ), 'the gap right of the Generate button' ).toBe( 12 );
			await expect( generator.getByLabel( 'AI Model Instructions' ), 'the instructions field before it is asked for' ).toHaveCount( 0 );
		} );

		await step( 'Retitle the chart without saving, add an instruction and generate', async () => {
			await page.locator( '#title' ).fill( 'Pickles & "kinds" > 2024' );
			await generator.getByRole( 'button', { name: 'Edit AI Model Instructions' } ).click();
			await expect( generator.getByLabel( 'AI Model Instructions' ), 'the instructions field once asked for' ).toBeFocused();
			await generator.getByLabel( 'AI Model Instructions' ).fill( 'name Dill first' );
			await generator.getByRole( 'button', { name: 'Generate Description' } ).click();

			// The title typed a moment ago and the two values on the sheet: the chart as it stands, not as it was saved
			await expect( excerpt, 'the excerpt field after generating' ).toHaveValue(
				'Canned description of the pie chart "Pickles & "kinds" > 2024" with 2 values. Asked to: name Dill first'
			);

			await expect( generator.getByRole( 'button', { name: 'Regenerate Description' } ), 'the button now offers to regenerate' ).toBeVisible();
		} );

		await step( 'Generating again, without the instruction, replaces the description', async () => {
			await generator.getByLabel( 'AI Model Instructions' ).fill( '' );
			await generator.getByRole( 'button', { name: 'Regenerate Description' } ).click();
			await expect( excerpt, 'the excerpt field after generating again' ).toHaveValue( /^Canned description of the pie chart .* with 2 values\.$/ );
		} );

		await step( 'The author changes a word and saves', async () => {
			await excerpt.fill( 'Three quarters of the pickles are Dill & the rest are Kimchi.' );
			await saveChart( page );

			await expect( page.locator( '#excerpt' ), 'the excerpt field after the save' ).toHaveValue( 'Three quarters of the pickles are Dill & the rest are Kimchi.' );
		} );

		const post = await postFactory( {
			title:   'Described chart',
			content: `[chart id="${ chartEditPage.postId }"]\n\n[chart id="${ chartEditPage.postId }" show="image"]`,
		} );

		await step( 'On the public page the description is what a screen reader is given for the chart', async () => {
			await trackChartRender( page );
			await page.goto( `/?p=${ post.id }` );
			await expectChartRendered( page );

			const canvas  = page.locator( 'canvas.m-chart' );
			const summary = page.locator( `#${ await canvas.getAttribute( 'aria-describedby' ) }` );

			await expect( summary, 'the paragraph the canvas is described by' ).toHaveText( 'Three quarters of the pickles are Dill & the rest are Kimchi.' );
		} );

		await step( 'And the image of the chart carries it in its alt text', async () => {
			// WordPress prints a title's quotes as curly ones, the description after it is exactly as saved
			await expect( page.locator( 'img.m-chart' ), 'the chart image' ).toHaveAttribute(
				'alt',
				/^Pickles & .kinds. > 2024\. Three quarters of the pickles are Dill & the rest are Kimchi\.$/
			);
		} );

		expectNoPageErrors( seen );
	} );

	test( 'instructions changed on a chart are saved with it and used when it is described in the background', async ( { page, admin, chartEditPage } ) => {
		const typed = 'Say "R&D" & keep <5% as written';

		await chartEditPage.open( { title: 'Described its own way', meta: PIE } );

		const postId    = chartEditPage.postId;
		const generator = page.locator( '#m-chart-description' );

		await step( 'Open the instructions, where the Generate button moves into the field\'s top right corner', async () => {
			await generator.getByRole( 'button', { name: 'Edit AI Model Instructions' } ).click();

			const field  = generator.getByLabel( 'AI Model Instructions' );
			const button = generator.getByRole( 'button', { name: 'Generate Description' } );

			await expect( generator.getByRole( 'button', { name: 'Edit AI Model Instructions' } ), 'the Edit button once the field is open' ).toHaveCount( 0 );
			await expect( field, 'the instructions field of a chart without any, on a site without any' ).toHaveValue( '' );

			// Once it has stopped moving
			await expect( async () => {
				const fieldBox  = await field.boundingBox();
				const buttonBox = await button.boundingBox();

				expect( Math.round( fieldBox.x + fieldBox.width - buttonBox.x - buttonBox.width ), 'the gap right of the Generate button' ).toBe( 4 );
				expect( Math.round( buttonBox.y - fieldBox.y ), 'the gap above the Generate button' ).toBe( 4 );
			}, 'the Generate button to settle inside the instructions field' ).toPass( { timeout: 5000 } );
		} );

		await step( 'Type instructions and save the chart', async () => {
			await generator.getByLabel( 'AI Model Instructions' ).fill( typed );
			await saveChart( page );

			expect( wpCli( [ 'post', 'meta', 'get', String( postId ), 'm-chart-ai-instructions' ] ), 'the instructions saved with the chart' ).toBe( typed );
		} );

		await step( 'The saved instructions are what the field holds from then on', async () => {
			await expect( generator.getByLabel( 'AI Model Instructions' ), 'the instructions field after the save, before it is asked for' ).toHaveCount( 0 );

			await generator.getByRole( 'button', { name: 'Edit AI Model Instructions' } ).click();
			await expect( generator.getByLabel( 'AI Model Instructions' ), 'the instructions field after the save' ).toHaveValue( typed );
		} );

		await step( 'A save that leaves them alone keeps them', async () => {
			await saveChart( page );

			expect( wpCli( [ 'post', 'meta', 'get', String( postId ), 'm-chart-ai-instructions' ] ), 'the instructions after a second save' ).toBe( typed );
		} );

		await step( 'The bulk action describes the chart with them', async () => {
			await admin.visitAdminPage( 'edit.php', 'post_type=m-chart&s=Described+its+own+way' );
			await page.locator( `#cb-select-${ postId }` ).check();
			await page.locator( '#bulk-action-selector-top' ).selectOption( 'm_chart_generate_descriptions' );
			await page.locator( '#doaction' ).click();
			await expect( page.locator( '.notice-success' ).filter( { hasText: 'queued' } ), 'the notice after the bulk action' ).toBeVisible();

			// wp-env's site can't reach itself to run cron, so the run a visit would have started is started by hand
			await expect( async () => {
				try {
					wpCli( [ 'cron', 'event', 'run', 'm_chart_ai_process_queue' ] );
				} catch {
					// The event is gone once the queue is empty
				}

				// The stand in's answer is cleaned the way a model's is, which takes "<5% as written" for a tag
				expect( wpCli( [ 'post', 'get', String( postId ), '--field=post_excerpt' ] ) )
					.toBe( 'Canned description of the pie chart "Described its own way" with 2 values. Asked to: Say "R&D" & keep' );
			}, 'the chart to be described with its own instructions' ).toPass( { timeout: 30000 } );
		} );
	} );

	test( 'the fields are as tall as what they hold, and the button says when a description is on its way', async ( { page, chartEditPage } ) => {
		await chartEditPage.open( { title: 'Pickles by kind', meta: PIE } );

		const excerpt   = page.locator( '#excerpt' );
		const generator = page.locator( '#m-chart-description' );
		const lines     = 'One\nTwo\nThree\nFour\nFive\nSix\nSeven\nEight';

		const height     = async ( field ) => ( await field.boundingBox() ).height;
		// Text that runs past the bottom of its field, 0 when all of it shows
		const overflowOf = ( field ) => field.evaluate( ( el ) => el.scrollHeight - el.clientHeight );

		/**
		 * Fill a field past its three rows, then empty it again
		 *
		 * @param {Object} field the textarea
		 * @param {string} name  what to call it in a failure
		 */
		async function growAndShrink( field, name ) {
			const rows = await height( field );

			await expect( field, `${ name }'s rows` ).toHaveAttribute( 'rows', '3' );

			await field.fill( lines );

			await expect.poll( () => height( field ), `${ name } holding eight lines` ).toBeGreaterThan( rows * 2 );
			expect( await overflowOf( field ), `text out of sight in ${ name }` ).toBe( 0 );

			await field.fill( 'One' );

			await expect.poll( () => height( field ), `${ name } back to a single line` ).toBe( rows );
		}

		await step( 'The excerpt field grows past its three rows and shrinks back to them', async () => {
			await growAndShrink( excerpt, 'the excerpt field' );
			await excerpt.fill( '' );
		} );

		await step( 'So does the instructions field', async () => {
			await generator.getByRole( 'button', { name: 'Edit AI Model Instructions' } ).click();
			await growAndShrink( generator.getByLabel( 'AI Model Instructions' ), 'the instructions field' );
		} );

		await step( 'While a description is being written the button says so', async () => {
			// The stand in answers at once, a real model takes a few seconds
			let answer;

			const asked = new Promise( ( resolve ) => {
				answer = resolve;
			} );

			await page.route( /admin-ajax\.php\?action=m_chart_generate_description/, async ( route ) => {
				await asked;
				await route.continue();
			} );

			await generator.getByLabel( 'AI Model Instructions' ).fill( `write a long one ${ 'and on '.repeat( 60 ) }` );

			const button = generator.locator( '.generate' );

			await expect( button.locator( 'svg .sparkle' ), 'the stars on the Generate button' ).toHaveCount( 3 );

			// Where it is across the page, down the page it moves with the scrolling a click can cause
			const across = async () => {
				const { x, width } = await button.boundingBox();

				return { x, width };
			};

			// The button may still be on its way into the field from when the instructions were opened
			await expect.poll( () => button.evaluate( ( el ) => el.getAnimations().length ), 'the Generate button to have stopped moving' ).toBe( 0 );

			const before = await across();

			await button.click();

			await expect( button, 'the button while the description is being written' ).toHaveText( 'Generating…' );
			// It says less and stays where it was, as wide as it was
			expect( await across(), 'the button while the description is being written' ).toEqual( before );
			await expect( button, 'the button while the description is being written' ).toHaveAttribute( 'aria-disabled', 'true' );
			expect(
				await button.locator( '.sparkle-2' ).evaluate( ( star ) => getComputedStyle( star ).animationName ),
				'what moves the stars meanwhile'
			).toBe( 'm-chart-description-twinkle' );

			answer();

			await expect( button, 'the button once the description is there' ).toHaveText( 'Regenerate Description' );
			await expect( excerpt, 'the excerpt field after generating' ).toHaveValue( /^Canned description .* and on$/ );

			// The description is longer than three rows, the field made room for all of it
			expect( await overflowOf( excerpt ), 'text out of sight in the excerpt field' ).toBe( 0 );
			expect(
				await button.locator( '.sparkle-2' ).evaluate( ( star ) => getComputedStyle( star ).animationName ),
				'what moves the stars once it is done'
			).toBe( 'none' );
		} );
	} );

	test( 'a failure is explained and leaves the excerpt as it was', async ( { page, chartEditPage } ) => {
		await chartEditPage.open( { title: 'Rate limited [ai-fails]', meta: PIE, excerpt: 'Written by hand' } );

		const generator = page.locator( '#m-chart-description' );

		await generator.getByRole( 'button', { name: 'Regenerate Description' } ).click();

		await expect( generator.getByRole( 'alert' ), 'the error shown under the button' ).toHaveText( /limiting requests right now/ );
		await expect( page.locator( '#excerpt' ), 'the excerpt field after the failure' ).toHaveValue( 'Written by hand' );
	} );

	test( 'the bulk action describes charts without an excerpt and leaves the others alone', async ( { page, admin, chartFactory } ) => {
		// A word no other test's chart has, so the list can be narrowed to these three
		const tag = `bulkdescribe${ Date.now() }`;

		const first  = await chartFactory( { title: `${ tag } one`, meta: PIE } );
		const second = await chartFactory( { title: `${ tag } two`, meta: PIE, status: 'draft' } );
		const kept   = await chartFactory( { title: `${ tag } three`, meta: PIE, excerpt: 'Written by hand' } );

		await step( 'Select the three charts and run Generate Descriptions', async () => {
			await admin.visitAdminPage( 'edit.php', `post_type=m-chart&s=${ tag }` );

			for ( const chart of [ first, second, kept ] ) {
				await page.locator( `#cb-select-${ chart.id }` ).check();
			}

			await page.locator( '#bulk-action-selector-top' ).selectOption( 'm_chart_generate_descriptions' );
			await page.locator( '#doaction' ).click();

			// The numbers ride in the address only until the list has loaded, WordPress takes them out again, so the notice is what's waited for
			await expect( page.locator( '.notice-success' ).filter( { hasText: 'queued' } ), 'the notice after the bulk action' ).toBeVisible();
		} );

		await step( 'The list says what was queued and what was left', async () => {
			const notice = page.locator( '.notice-success' ).filter( { hasText: 'queued' } );

			await expect( notice, 'the notice after the bulk action' ).toContainText( '2 charts queued for descriptions' );
			await expect( notice, 'the notice after the bulk action' ).toContainText( '1 chart was left alone because it already has an excerpt' );

			// Whether a chart still shows as queued depends on how soon the site's cron gets to it, so that label is left to the PHP tests
			await expect( page.locator( `#post-${ kept.id } .post-state` ), 'a chart that was left alone shows no state' ).toHaveCount( 0 );
		} );

		await step( 'The queue runs in the background', async () => {
			// wp-env's site can't reach itself to run cron, so the run a visit would have started is started by hand
			await expect( async () => {
				try {
					wpCli( [ 'cron', 'event', 'run', 'm_chart_ai_process_queue' ] );
				} catch {
					// The event is gone once the queue is empty
				}

				expect( wpCli( [ 'post', 'get', String( second.id ), '--field=post_excerpt' ] ) ).not.toBe( '' );
			}, 'the queued charts to be described' ).toPass( { timeout: 30000 } );

			expect( wpCli( [ 'post', 'get', String( first.id ), '--field=post_excerpt' ] ), 'the published chart' )
				.toBe( `Canned description of the pie chart "${ tag } one" with 2 values.` );
			expect( wpCli( [ 'post', 'get', String( second.id ), '--field=post_excerpt' ] ), 'the draft chart' )
				.toBe( `Canned description of the pie chart "${ tag } two" with 2 values.` );
			expect( wpCli( [ 'post', 'get', String( kept.id ), '--field=post_excerpt' ] ), 'the chart that already had an excerpt' )
				.toBe( 'Written by hand' );
		} );

		await step( 'Nothing is shown as waiting any more', async () => {
			await admin.visitAdminPage( 'edit.php', `post_type=m-chart&s=${ tag }` );
			await expect( page.locator( '.post-state' ).filter( { hasText: 'Description' } ), 'charts still marked as queued or failed' ).toHaveCount( 0 );
		} );
	} );

	test( 'a description written while the editor is open is not wiped by saving from that editor', async ( { page, chartEditPage } ) => {
		await chartEditPage.open( { title: 'Open while described', meta: PIE } );

		const postId = chartEditPage.postId;

		await expect( page.locator( '#excerpt' ), 'the excerpt field when the editor opened' ).toHaveValue( '' );

		await step( 'The queue describes the chart behind the open editor\'s back', async () => {
			await expect( async () => {
				// Another test's run may hold the queue for a moment, so this is asked for until it has happened
				wpCli( [ 'eval', `m_chart()->ai()->enqueue( ${ postId } ); m_chart()->ai()->process_queue();` ] );

				expect( wpCli( [ 'post', 'get', String( postId ), '--field=post_excerpt' ] ) ).toBe( 'Canned description of the pie chart "Open while described" with 2 values.' );
			}, 'the chart to be described' ).toPass( { timeout: 30000 } );
		} );

		await step( 'Update from the editor, whose excerpt field is still empty', async () => {
			await expect( page.locator( '#excerpt' ), 'the excerpt field on the screen loaded before the queue ran' ).toHaveValue( '' );

			await saveChart( page );

			await expect( page.locator( '#excerpt' ), 'the excerpt field after the update' ).toHaveValue( 'Canned description of the pie chart "Open while described" with 2 values.' );
		} );
	} );
} );
