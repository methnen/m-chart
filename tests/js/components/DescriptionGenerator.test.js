/**
 * Tests for the description generator under the excerpt field
 *
 * It sends the chart as it stands in the editor to admin-ajax and puts the description that comes back
 * into WordPress' own excerpt textarea, which it does not render itself
 */
import { axe, toHaveNoViolations } from 'jest-axe';

expect.extend( toHaveNoViolations );

// Screen reader announcements are part of what a user gets, so they are asserted on rather than spoken
jest.mock( '@wordpress/a11y', () => ( { speak: jest.fn() } ) );

const AJAX_URL = 'http://localhost/wp-admin/admin-ajax.php';

// The generator only reads the editor's state, so the state is handed to it directly
// That lets each test decide what the site told the editor about AI without reloading every module
let mockState;

jest.mock( '../../../components/admin-ui-src/context/ChartAdminContext', () => ( {
	useChartAdmin: () => ( { state: mockState, dispatch: jest.fn() } ),
} ) );

import { createElement } from '@wordpress/element';
import { render, screen, fireEvent, waitFor, act } from '@testing-library/react';
import { speak } from '@wordpress/a11y';
import DescriptionGenerator from '../../../components/admin-ui-src/components/DescriptionGenerator';

/**
 * Put WordPress' title and excerpt fields on the page and render the generator under them
 *
 * @param {Object} options         What to render with
 * @param {Object} options.ai      What the site told the editor about AI
 * @param {string} options.excerpt What the excerpt field holds when the screen loads
 * @return {Object} The render result, the excerpt field and the post form
 */
function renderGenerator( { ai = { available: true, error: '' }, excerpt = '' } = {} ) {
	document.body.innerHTML = '<form id="post">'
		+ '<input id="title" value="Pickle sales &amp; returns" />'
		+ '<label for="excerpt">Excerpt</label><textarea id="excerpt" name="excerpt"></textarea>'
		+ '<div id="root"></div></form>';

	const field = document.getElementById( 'excerpt' );

	field.value = excerpt;

	mockState = {
		ai,
		postId:          123,
		nonce:           'description-nonce',
		ajaxUrl:         AJAX_URL,
		library:         'chartjs',
		postMeta:        { type: 'pie', legend: true },
		spreadsheetData: [ [ [ 'Dill', 3 ], [ 'Kimchi', 1 ] ] ],
		setNames:        [ 'Sheet 1' ],
	};

	const utils = render( createElement( DescriptionGenerator ), { container: document.getElementById( 'root' ) } );

	return { ...utils, field, form: document.getElementById( 'post' ) };
}

/**
 * Ask for the instructions field, which is out of sight until then
 *
 * @return {HTMLElement} The field
 */
function editInstructions() {
	fireEvent.click( screen.getByRole( 'button', { name: 'Edit AI Model Instructions' } ) );

	return screen.getByLabelText( 'AI Model Instructions' );
}

function answer( payload ) {
	global.fetch = jest.fn( () => Promise.resolve( { json: () => Promise.resolve( payload ) } ) );
}

afterEach( () => {
	delete global.fetch;

	speak.mockClear();
} );

describe( 'DescriptionGenerator', () => {
	it( 'renders nothing when the site has no AI provider', () => {
		const { container } = renderGenerator( { ai: { available: false, error: '' } } );

		expect( container ).toBeEmptyDOMElement();
	} );

	it( 'offers to generate, or to regenerate when there is already an excerpt', () => {
		const empty = renderGenerator();

		expect( screen.getByRole( 'button', { name: 'Generate Description' } ) ).toBeEnabled();

		empty.unmount();

		renderGenerator( { excerpt: 'Written by hand' } );

		expect( screen.getByRole( 'button', { name: 'Regenerate Description' } ) ).toBeInTheDocument();
	} );

	it( 'follows what the author types into the excerpt field', () => {
		const { field } = renderGenerator();

		fireEvent.input( field, { target: { value: 'Typed' } } );

		expect( screen.getByRole( 'button', { name: 'Regenerate Description' } ) ).toBeInTheDocument();

		fireEvent.input( field, { target: { value: '  ' } } );

		expect( screen.getByRole( 'button', { name: 'Generate Description' } ) ).toBeInTheDocument();
	} );

	it( 'sends the chart as it stands and puts the answer in the excerpt field', async () => {
		answer( { success: true, data: { description: 'Dill makes up three quarters & "Kimchi" the rest.' } } );

		const { field } = renderGenerator();

		fireEvent.change( editInstructions(), { target: { value: 'Name Dill first' } } );
		fireEvent.click( screen.getByRole( 'button', { name: 'Generate Description' } ) );

		await waitFor( () => expect( field.value ).toBe( 'Dill makes up three quarters & "Kimchi" the rest.' ) );

		expect( global.fetch ).toHaveBeenCalledTimes( 1 );

		const [ url, request ] = global.fetch.mock.calls[ 0 ];

		expect( url ).toBe( `${ AJAX_URL }?action=m_chart_generate_description` );
		expect( request.method ).toBe( 'POST' );
		expect( request.body.get( 'post_id' ) ).toBe( '123' );
		expect( request.body.get( 'nonce' ) ).toBe( 'description-nonce' );
		expect( request.body.get( 'library' ) ).toBe( 'chartjs' );
		// The title comes from WordPress' own field
		expect( request.body.get( 'title' ) ).toBe( 'Pickle sales & returns' );
		expect( request.body.get( 'instructions' ) ).toBe( 'Name Dill first' );
		expect( request.body.get( 'post_meta[type]' ) ).toBe( 'pie' );
		expect( request.body.get( 'post_meta[legend]' ) ).toBe( '1' );
		expect( JSON.parse( request.body.get( 'post_meta[data]' ) ) ).toEqual( [ [ [ 'Dill', 3 ], [ 'Kimchi', 1 ] ] ] );
		expect( request.body.get( 'post_meta[set_names][0]' ) ).toBe( 'Sheet 1' );

		expect( speak ).toHaveBeenCalledWith( 'Generating description' );
		expect( speak ).toHaveBeenCalledWith( 'Description generated and placed in the excerpt field' );
		expect( screen.getByRole( 'button', { name: 'Regenerate Description' } ) ).toBeEnabled();
		// Nothing else turns up next to it
		expect( screen.getAllByRole( 'button' ) ).toHaveLength( 1 );
	} );

	it( 'lets a plugin send along what its own part of the editor holds', async () => {
		answer( { success: true, data: { description: 'Described.' } } );

		const seen = [];

		window.wp.hooks.addFilter( 'm_chart.description_request_body', 'test', ( body, context ) => {
			seen.push( context );

			body.append( 'my-plugin[notes]', 'A line at 50' );

			return body;
		} );

		const { field } = renderGenerator();

		fireEvent.click( screen.getByRole( 'button', { name: 'Generate Description' } ) );

		await waitFor( () => expect( field.value ).toBe( 'Described.' ) );

		const { body } = global.fetch.mock.calls[ 0 ][ 1 ];

		expect( body.get( 'my-plugin[notes]' ) ).toBe( 'A line at 50' );
		// What core sends is all still there
		expect( body.get( 'post_id' ) ).toBe( '123' );
		expect( body.get( 'instructions' ) ).toBe( '' );
		expect( seen ).toEqual( [ { postId: 123, postMeta: { type: 'pie', legend: true } } ] );
	} );

	it( 'sends the chart as it is when a plugin hands back something that cannot be sent', async () => {
		answer( { success: true, data: { description: 'Described.' } } );

		window.wp.hooks.addFilter( 'm_chart.description_request_body', 'test', () => undefined );

		const { field } = renderGenerator();

		fireEvent.click( screen.getByRole( 'button', { name: 'Generate Description' } ) );

		await waitFor( () => expect( field.value ).toBe( 'Described.' ) );

		expect( global.fetch.mock.calls[ 0 ][ 1 ].body.get( 'post_meta[type]' ) ).toBe( 'pie' );
	} );

	it( 'shows that it is working and cannot be started twice', async () => {
		let finish;

		global.fetch = jest.fn( () => new Promise( ( resolve ) => {
			finish = () => resolve( { json: () => Promise.resolve( { success: true, data: { description: 'Done.' } } ) } );
		} ) );

		const { field } = renderGenerator();
		const button = screen.getByRole( 'button', { name: 'Generate Description' } );

		expect( button ).not.toHaveClass( 'is-generating' );

		// jsdom lays nothing out, a browser would report how wide the button is
		button.getBoundingClientRect = () => ( { width: 186.5 } );

		fireEvent.click( button );

		// The button itself says so, there is no notice next to it
		await waitFor( () => expect( button ).toHaveTextContent( /^Generating…$/ ) );

		expect( button ).toHaveClass( 'is-generating' );
		expect( button ).toHaveAttribute( 'aria-disabled', 'true' );
		expect( document.getElementById( 'm-chart-description' ) ).toHaveTextContent( /^Edit AI Model InstructionsGenerating…$/ );
		// It says less, and stays as wide as it was
		expect( button.style.minWidth ).toBe( '186.5px' );

		fireEvent.click( button );

		expect( global.fetch ).toHaveBeenCalledTimes( 1 );

		await act( async () => finish() );
		await waitFor( () => expect( field.value ).toBe( 'Done.' ) );

		expect( button ).toHaveTextContent( 'Regenerate Description' );
		expect( button ).not.toHaveClass( 'is-generating' );
		expect( button.style.minWidth ).toBe( '' );
		expect( button ).toBeEnabled();
	} );

	it( 'keeps the excerpt field from being typed in while its text is about to be replaced', async () => {
		let finish;

		global.fetch = jest.fn( () => new Promise( ( resolve ) => {
			finish = () => resolve( { json: () => Promise.resolve( { success: true, data: { description: 'Done.' } } ) } );
		} ) );

		const { field } = renderGenerator( { excerpt: 'Written by hand' } );

		expect( field.readOnly ).toBe( false );

		fireEvent.click( screen.getByRole( 'button', { name: 'Regenerate Description' } ) );

		await screen.findByRole( 'button', { name: 'Generating…' } );

		// Read only and not disabled, a chart saved meanwhile still posts what the field holds
		expect( field.readOnly ).toBe( true );
		expect( field.disabled ).toBe( false );
		expect( field.value ).toBe( 'Written by hand' );

		await act( async () => finish() );
		await waitFor( () => expect( field.value ).toBe( 'Done.' ) );

		expect( field.readOnly ).toBe( false );
	} );

	it( 'hands the excerpt field back when the description could not be generated', async () => {
		answer( { success: false, data: 'Something went wrong' } );

		const { field } = renderGenerator( { excerpt: 'Written by hand' } );

		fireEvent.click( screen.getByRole( 'button', { name: 'Regenerate Description' } ) );

		await screen.findByRole( 'alert' );

		expect( field.readOnly ).toBe( false );
		expect( field.value ).toBe( 'Written by hand' );
	} );

	it( 'marks the Generate button with stars and keeps the Edit button plain', () => {
		renderGenerator();

		const generate = screen.getByRole( 'button', { name: 'Generate Description' } );
		const stars    = generate.querySelectorAll( 'svg .sparkle' );

		// Three stars, each its own shape so they can twinkle apart
		expect( stars ).toHaveLength( 3 );
		expect( [ ...stars ].map( ( star ) => star.getAttribute( 'class' ) ) ).toEqual( [ 'sparkle sparkle-1', 'sparkle sparkle-2', 'sparkle sparkle-3' ] );
		// Decoration, the button's text is its name
		expect( generate.querySelector( 'svg' ) ).toHaveAttribute( 'aria-hidden', 'true' );
		expect( generate ).toHaveClass( 'is-secondary' );

		// A text button, so the one that does the work stands out
		expect( screen.getByRole( 'button', { name: 'Edit AI Model Instructions' } ) ).toHaveClass( 'is-tertiary' );
		expect( screen.getByRole( 'button', { name: 'Edit AI Model Instructions' } ).querySelector( 'svg' ) ).toBeNull();
	} );

	it( 'says what went wrong and leaves the excerpt alone', async () => {
		answer( { success: false, data: 'The AI provider is limiting requests right now, try again in a moment' } );

		const { field } = renderGenerator( { excerpt: 'Written by hand' } );

		fireEvent.click( screen.getByRole( 'button', { name: 'Regenerate Description' } ) );

		const alert = await screen.findByRole( 'alert' );

		expect( alert ).toHaveTextContent( 'The AI provider is limiting requests right now, try again in a moment' );
		expect( speak ).toHaveBeenCalledWith( 'The AI provider is limiting requests right now, try again in a moment', 'assertive' );
		expect( field.value ).toBe( 'Written by hand' );
		expect( screen.getByRole( 'button', { name: 'Regenerate Description' } ) ).toBeEnabled();
	} );

	it( 'treats an answer without a description as a failure', async () => {
		answer( { success: true, data: {} } );

		const { field } = renderGenerator();

		fireEvent.click( screen.getByRole( 'button', { name: 'Generate Description' } ) );

		expect( await screen.findByRole( 'alert' ) ).toHaveTextContent( 'The description could not be generated' );
		expect( field.value ).toBe( '' );
	} );

	it( 'reports a request that never got an answer', async () => {
		global.fetch = jest.fn( () => Promise.reject( new Error( 'Failed to fetch' ) ) );

		renderGenerator();

		fireEvent.click( screen.getByRole( 'button', { name: 'Generate Description' } ) );

		expect( await screen.findByRole( 'alert' ) ).toHaveTextContent( 'The description could not be generated: Failed to fetch' );
	} );

	it( 'shows what the queue said when it failed to describe this chart, until a new try', async () => {
		answer( { success: true, data: { description: 'Generated.' } } );

		const { field } = renderGenerator( { ai: { available: true, error: 'The AI provider could not be reached, try again in a moment' } } );

		expect( screen.getByRole( 'alert' ) ).toHaveTextContent( 'The AI provider could not be reached' );

		fireEvent.click( screen.getByRole( 'button', { name: 'Generate Description' } ) );

		await waitFor( () => expect( field.value ).toBe( 'Generated.' ) );

		expect( screen.queryByRole( 'alert' ) ).toBeNull();
	} );

	it( 'keeps the instructions field out of sight until the author asks to edit them', () => {
		renderGenerator( { ai: { available: true, error: '', instructions: 'Use British spelling' } } );

		expect( screen.queryByLabelText( 'AI Model Instructions' ) ).toBeNull();
		// Edit first, Generate next to it
		expect( screen.getAllByRole( 'button' ).map( ( button ) => button.textContent ) ).toEqual( [ 'Edit AI Model Instructions', 'Generate Description' ] );

		const generate     = screen.getByRole( 'button', { name: 'Generate Description' } );
		const instructions = editInstructions();

		expect( instructions.tagName ).toBe( 'TEXTAREA' );
		expect( instructions ).toHaveValue( 'Use British spelling' );
		// The author asked to edit, the field is where they are put
		expect( instructions ).toHaveFocus();
		expect( screen.queryByRole( 'button', { name: 'Edit AI Model Instructions' } ) ).toBeNull();
		// The same button as before, moved, not a new one
		expect( screen.getByRole( 'button', { name: 'Generate Description' } ) ).toBe( generate );
		expect( document.getElementById( 'm-chart-description' ) ).toHaveClass( 'is-editing' );
	} );

	it( 'stops the instructions field where PHP says a save would cut it off', () => {
		renderGenerator( { ai: { available: true, error: '', limits: { instructions: 500 } } } );

		expect( editInstructions() ).toHaveAttribute( 'maxlength', '500' );
	} );

	it( 'sends the instructions the chart has, with the field never opened', async () => {
		answer( { success: true, data: { description: 'Generated.' } } );

		const { field } = renderGenerator( { ai: { available: true, error: '', instructions: 'Use British spelling & "plain" words' } } );

		fireEvent.click( screen.getByRole( 'button', { name: 'Generate Description' } ) );

		await waitFor( () => expect( field.value ).toBe( 'Generated.' ) );

		expect( global.fetch.mock.calls[ 0 ][ 1 ].body.get( 'instructions' ) ).toBe( 'Use British spelling & "plain" words' );
	} );

	it( 'sends an emptied instructions field as empty, which tells the site to use no extra instructions', async () => {
		answer( { success: true, data: { description: 'Generated.' } } );

		const { field } = renderGenerator( { ai: { available: true, error: '', instructions: 'Use British spelling' } } );

		fireEvent.change( editInstructions(), { target: { value: '' } } );
		fireEvent.click( screen.getByRole( 'button', { name: 'Generate Description' } ) );

		await waitFor( () => expect( field.value ).toBe( 'Generated.' ) );

		const body = global.fetch.mock.calls[ 0 ][ 1 ].body;

		expect( body.has( 'instructions' ) ).toBe( true );
		expect( body.get( 'instructions' ) ).toBe( '' );
	} );

	it( 'saves the instructions with the chart once they were changed, and only then', () => {
		const { form } = renderGenerator( { ai: { available: true, error: '', instructions: 'Use British spelling' } } );
		const posted   = () => new FormData( form ).get( 'm-chart[ai_instructions]' );

		// Not opened: nothing is posted and the chart keeps what it had
		expect( posted() ).toBeNull();

		const instructions = editInstructions();

		// Opened and left alone
		expect( posted() ).toBeNull();

		fireEvent.change( instructions, { target: { value: 'Compare <2020> & "2024"' } } );

		expect( posted() ).toBe( 'Compare <2020> & "2024"' );

		// Emptied is a change too, it is how a chart gets no extra instructions
		fireEvent.change( instructions, { target: { value: '' } } );

		expect( posted() ).toBe( '' );

		// Put back the way it was
		fireEvent.change( instructions, { target: { value: 'Use British spelling' } } );

		expect( posted() ).toBeNull();
	} );

	it( 'still posts the changed instructions while a description is being written', async () => {
		let finish;

		global.fetch = jest.fn( () => new Promise( ( resolve ) => {
			finish = () => resolve( { json: () => Promise.resolve( { success: true, data: { description: 'Done.' } } ) } );
		} ) );

		const { field, form } = renderGenerator();
		const instructions    = editInstructions();

		fireEvent.change( instructions, { target: { value: 'Name Dill first' } } );
		fireEvent.click( screen.getByRole( 'button', { name: 'Generate Description' } ) );

		await screen.findByRole( 'button', { name: 'Generating…' } );

		// Locked, but not disabled: a disabled field is left out of the form
		expect( instructions ).toHaveAttribute( 'readonly' );
		expect( instructions ).toBeEnabled();
		expect( new FormData( form ).get( 'm-chart[ai_instructions]' ) ).toBe( 'Name Dill first' );

		await act( async () => finish() );
		await waitFor( () => expect( field.value ).toBe( 'Done.' ) );

		expect( instructions ).not.toHaveAttribute( 'readonly' );
	} );

	it( 'says which model the instructions are for', () => {
		renderGenerator( { ai: { available: true, error: '', model: 'Claude Haiku 5.5' } } );

		expect( editInstructions() ).toHaveAccessibleDescription( 'Additional instructions for Claude Haiku 5.5 when generating the description (e.g. focus on the last five years)' );
	} );

	it( 'says "the AI model" when the site could not name one', () => {
		renderGenerator();

		expect( editInstructions() ).toHaveAccessibleDescription( 'Additional instructions for the AI model when generating the description (e.g. focus on the last five years)' );
	} );

	it( 'leaves Enter in the instructions field to start a new line', () => {
		answer( { success: true, data: { description: 'Generated.' } } );

		renderGenerator();

		const notPrevented = fireEvent.keyDown( editInstructions(), { key: 'Enter' } );

		expect( notPrevented ).toBe( true );
		expect( global.fetch ).not.toHaveBeenCalled();
	} );

	it( 'shows the Generate button travelling to its place in the field, unless the reader asked for less motion', () => {
		const animate = jest.fn();
		const rects   = [ { left: 12, top: 40 }, { left: 600, top: 70 } ];

		window.HTMLElement.prototype.animate = animate;
		window.matchMedia = jest.fn( () => ( { matches: false } ) );

		try {
			renderGenerator();

			const generate = screen.getByRole( 'button', { name: 'Generate Description' } );

			// Where the button is before and after the field opens
			generate.getBoundingClientRect = jest.fn( () => rects.shift() );

			editInstructions();

			expect( animate ).toHaveBeenCalledTimes( 1 );
			expect( animate.mock.instances[ 0 ] ).toBe( generate );
			// From where it was to where it is now
			expect( animate.mock.calls[ 0 ][ 0 ] ).toEqual( [ { transform: 'translate( -588px, -30px )' }, { transform: 'none' } ] );

			animate.mockClear();
			window.matchMedia = jest.fn( () => ( { matches: true } ) );

			renderGenerator();
			editInstructions();

			expect( animate ).not.toHaveBeenCalled();
		} finally {
			delete window.HTMLElement.prototype.animate;
			delete window.matchMedia;
		}
	} );

	it( 'keeps the excerpt field as tall as what it holds', async () => {
		answer( { success: true, data: { description: 'Generated, and a good deal longer than three rows.' } } );

		const { field } = renderGenerator();

		// jsdom lays nothing out, so the heights a browser would report are handed to it
		// 2px of border, and text that needs 130px once there is some
		Object.defineProperty( field, 'offsetHeight', { configurable: true, get: () => field.clientHeight + 2 } );
		Object.defineProperty( field, 'clientHeight', { configurable: true, get: () => 70 } );
		Object.defineProperty( field, 'scrollHeight', { configurable: true, get: () => ( '' === field.value ? 70 : 130 ) } );

		fireEvent.input( field, { target: { value: 'Typed' } } );

		expect( field.style.height ).toBe( '132px' );

		fireEvent.input( field, { target: { value: '' } } );

		expect( field.style.height ).toBe( '72px' );

		// Text put there from code fires no event
		fireEvent.click( screen.getByRole( 'button', { name: 'Generate Description' } ) );

		await waitFor( () => expect( field.value ).toBe( 'Generated, and a good deal longer than three rows.' ) );

		expect( field.style.height ).toBe( '132px' );
	} );

	it( 'sizes the excerpt field on a site without an AI provider too', () => {
		const { field } = renderGenerator( { ai: { available: false, error: '' } } );

		Object.defineProperty( field, 'offsetHeight', { configurable: true, get: () => 72 } );
		Object.defineProperty( field, 'clientHeight', { configurable: true, get: () => 70 } );
		Object.defineProperty( field, 'scrollHeight', { configurable: true, get: () => 130 } );

		fireEvent.input( field, { target: { value: 'Typed' } } );

		expect( field.style.height ).toBe( '132px' );
	} );

	it( 'keeps the instructions field as tall as what it holds', () => {
		renderGenerator();

		const instructions = editInstructions();

		Object.defineProperty( instructions, 'offsetHeight', { configurable: true, get: () => 72 } );
		Object.defineProperty( instructions, 'clientHeight', { configurable: true, get: () => 70 } );
		Object.defineProperty( instructions, 'scrollHeight', { configurable: true, get: () => 110 } );

		expect( instructions ).toHaveAttribute( 'rows', '3' );

		fireEvent.input( instructions, { target: { value: 'Line one\nLine two\nLine three\nLine four' } } );

		expect( instructions.style.height ).toBe( '112px' );
	} );

	it( 'drops a request that is still running when the editor goes away', async () => {
		let signal;

		global.fetch = jest.fn( ( url, request ) => {
			signal = request.signal;

			return new Promise( () => {} );
		} );

		const { unmount } = renderGenerator();

		fireEvent.click( screen.getByRole( 'button', { name: 'Generate Description' } ) );

		expect( signal.aborted ).toBe( false );

		unmount();

		expect( signal.aborted ).toBe( true );
	} );

	it( 'hands the excerpt field back when the editor goes away mid request', async () => {
		// A request that ends the way a browser ends one that was dropped
		global.fetch = jest.fn( ( url, request ) => new Promise( ( resolve, reject ) => {
			request.signal.addEventListener( 'abort', () => reject( Object.assign( new Error( 'Aborted' ), { name: 'AbortError' } ) ) );
		} ) );

		const { field, unmount } = renderGenerator();

		fireEvent.click( screen.getByRole( 'button', { name: 'Generate Description' } ) );

		await waitFor( () => expect( field.readOnly ).toBe( true ) );

		unmount();

		// The field is WordPress' own and is still on the page
		await waitFor( () => expect( field.readOnly ).toBe( false ) );
	} );

	it( 'has no accessibility violations, idle, with the instructions open, while generating or with an error showing', async () => {
		let finish;

		global.fetch = jest.fn( () => new Promise( ( resolve ) => {
			finish = () => resolve( { json: () => Promise.resolve( { success: false, data: 'Something went wrong' } ) } );
		} ) );

		const { container } = renderGenerator();

		expect( await axe( container ) ).toHaveNoViolations();

		editInstructions();

		expect( await axe( container ) ).toHaveNoViolations();

		fireEvent.click( screen.getByRole( 'button', { name: 'Generate Description' } ) );

		await screen.findByRole( 'button', { name: 'Generating…' } );

		expect( await axe( container ) ).toHaveNoViolations();

		await act( async () => finish() );
		await screen.findByRole( 'alert' );

		expect( await axe( container ) ).toHaveNoViolations();
	} );
} );
