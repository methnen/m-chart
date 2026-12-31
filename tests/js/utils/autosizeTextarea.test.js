/**
 * Tests for the helper that keeps a textarea as tall as what it holds
 *
 * jsdom lays nothing out, so the heights a browser would report are handed to the field
 */
import { autosizeTextarea, fitTextarea } from '../../../components/admin-ui-src/utils/autosizeTextarea';

/**
 * A textarea in a wrapper, reporting the sizes given
 *
 * @param {Object} sizes        What the field reports
 * @param {number} sizes.rows   How tall its rows make it, without its borders
 * @param {number} sizes.text   How tall its text is
 * @param {number} sizes.border The top and bottom border together
 * @return {Object} The field, its wrapper and the sizes, which a test can change as it goes
 */
function makeField( sizes = { rows: 70, text: 70, border: 2 } ) {
	document.body.innerHTML = '<div id="wrap"><textarea rows="3"></textarea></div>';

	const wrap     = document.getElementById( 'wrap' );
	const textarea = wrap.firstChild;

	// What a browser reports while the height is left to the rows
	Object.defineProperty( textarea, 'clientHeight', { configurable: true, get: () => sizes.rows } );
	Object.defineProperty( textarea, 'offsetHeight', { configurable: true, get: () => sizes.rows + sizes.border } );
	Object.defineProperty( textarea, 'scrollHeight', { configurable: true, get: () => Math.max( sizes.rows, sizes.text ) } );
	Object.defineProperty( textarea, 'offsetWidth', { configurable: true, get: () => sizes.width ?? 400 } );
	Object.defineProperty( wrap, 'offsetHeight', { configurable: true, get: () => 200 } );

	return { textarea, wrap, sizes };
}

afterEach( () => {
	delete global.ResizeObserver;
} );

describe( 'fitTextarea', () => {
	it( 'makes the field as tall as its text, borders included', () => {
		const { textarea } = makeField( { rows: 70, text: 150, border: 2 } );

		fitTextarea( textarea );

		expect( textarea.style.height ).toBe( '152px' );
	} );

	it( 'never goes under the rows the field has', () => {
		const { textarea } = makeField( { rows: 70, text: 20, border: 2 } );

		fitTextarea( textarea );

		expect( textarea.style.height ).toBe( '72px' );
	} );

	it( 'lets the field go to its rows to measure, with its wrapper held at its height meanwhile', () => {
		const { textarea, wrap, sizes } = makeField( { rows: 70, text: 150, border: 2 } );
		const seen = [];

		textarea.style.height = '300px';

		Object.defineProperty( textarea, 'scrollHeight', {
			configurable: true,
			get: () => {
				seen.push( { height: textarea.style.height, held: wrap.style.minHeight } );

				return sizes.text;
			},
		} );

		fitTextarea( textarea );

		expect( seen ).toEqual( [ { height: 'auto', held: '200px' } ] );
		expect( textarea.style.height ).toBe( '152px' );
		// And let go again
		expect( wrap.style.minHeight ).toBe( '' );
	} );

	it( 'gives back a min-height the wrapper had of its own', () => {
		const { textarea, wrap } = makeField();

		wrap.style.minHeight = '5em';

		fitTextarea( textarea );

		expect( wrap.style.minHeight ).toBe( '5em' );
	} );

	it( 'leaves a field that is not laid out to its rows', () => {
		const { textarea } = makeField( { rows: 0, text: 0, border: 0 } );

		fitTextarea( textarea );

		expect( textarea.style.height ).toBe( 'auto' );
	} );

	it( 'does nothing without a field', () => {
		expect( () => fitTextarea( null ) ).not.toThrow();
	} );
} );

describe( 'autosizeTextarea', () => {
	it( 'fits the field at once and again as it is typed in', () => {
		const { textarea, sizes } = makeField( { rows: 70, text: 150, border: 2 } );

		autosizeTextarea( textarea );

		expect( textarea.style.height ).toBe( '152px' );
		// The field does the sizing, no scrollbar and no handle to drag
		expect( textarea.style.overflowY ).toBe( 'hidden' );
		expect( textarea.style.resize ).toBe( 'none' );

		sizes.text = 230;
		textarea.dispatchEvent( new Event( 'input' ) );

		expect( textarea.style.height ).toBe( '232px' );

		sizes.text = 10;
		textarea.dispatchEvent( new Event( 'input' ) );

		expect( textarea.style.height ).toBe( '72px' );
	} );

	it( 'fits the field again when its width changes, and not when only its height did', () => {
		let resized;

		const observe    = jest.fn();
		const disconnect = jest.fn();

		global.ResizeObserver = jest.fn( ( callback ) => {
			resized = callback;

			return { observe, disconnect };
		} );

		const { textarea, sizes } = makeField( { rows: 70, text: 90, border: 2, width: 400 } );
		const stop = autosizeTextarea( textarea );

		expect( observe ).toHaveBeenCalledWith( textarea );
		expect( textarea.style.height ).toBe( '92px' );

		// Its own doing: the height it just set
		sizes.text = 500;
		resized();

		expect( textarea.style.height ).toBe( '92px' );

		// Narrower, the text wraps onto more lines
		sizes.width = 200;
		resized();

		expect( textarea.style.height ).toBe( '502px' );

		stop();

		expect( disconnect ).toHaveBeenCalled();
	} );

	it( 'puts the field back the way it was when stopped', () => {
		const { textarea, sizes } = makeField( { rows: 70, text: 150, border: 2 } );

		textarea.style.resize = 'vertical';

		const stop = autosizeTextarea( textarea );

		stop();

		expect( textarea.style.height ).toBe( '' );
		expect( textarea.style.overflowY ).toBe( '' );
		expect( textarea.style.resize ).toBe( 'vertical' );

		sizes.text = 400;
		textarea.dispatchEvent( new Event( 'input' ) );

		expect( textarea.style.height ).toBe( '' );
	} );

	it( 'does nothing without a field', () => {
		expect( autosizeTextarea( null ) ).toBeUndefined();
	} );
} );
