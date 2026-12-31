/**
 * Tests for the row with the chart's shortcode and the address of its image
 *
 * Both are there to be copied out of the editor, the shortcode with a button
 */

// Screen reader announcements are part of what a user gets, so they are asserted on rather than spoken
jest.mock( '@wordpress/a11y', () => ( { speak: jest.fn() } ) );

// The row only reads the editor's state, so the state is handed to it directly
let mockState;

jest.mock( '../../../components/admin-ui-src/context/ChartAdminContext', () => ( {
	useChartAdmin: () => ( { state: mockState, dispatch: jest.fn() } ),
} ) );

import { createElement } from '@wordpress/element';
import { render, screen, fireEvent, act } from '@testing-library/react';
import { speak } from '@wordpress/a11y';
import ShortcodeAndImageRow from '../../../components/admin-ui-src/components/ShortcodeAndImageRow';

function renderRow( state = {} ) {
	mockState = {
		postId:       123,
		postMeta:     { library: 'chartjs' },
		imageUrl:     'http://localhost/wp-content/uploads/2026/12/pickles-123.png',
		performance:  'default',
		imageSupport: 'yes',
		...state,
	};

	return render( createElement( ShortcodeAndImageRow ) );
}

const clipboard = Object.getOwnPropertyDescriptor( window.navigator, 'clipboard' );

afterEach( () => {
	jest.useRealTimers();
	speak.mockClear();

	if ( clipboard ) {
		Object.defineProperty( window.navigator, 'clipboard', clipboard );
	} else {
		delete window.navigator.clipboard;
	}

	delete document.execCommand;
} );

describe( 'ShortcodeAndImageRow', () => {
	it( 'shows the shortcode for the chart being edited', () => {
		renderRow();

		expect( screen.getByLabelText( 'Shortcode' ) ).toHaveValue( '[m-chart id="123"]' );
		expect( screen.getByLabelText( 'Shortcode' ) ).toHaveAttribute( 'readonly' );

		// wp.components warns about its pre-6.7 margin styles the first time these controls render in this file
		// @wordpress/deprecated logs each message once per process, so only this first test sees it
		expect( console ).toHaveWarned();
	} );

	it( 'copies the shortcode, says so, and offers to copy again after a moment', async () => {
		jest.useFakeTimers();

		const writeText = jest.fn( () => Promise.resolve() );

		Object.defineProperty( window.navigator, 'clipboard', { configurable: true, value: { writeText } } );

		renderRow();

		const button = screen.getByRole( 'button', { name: 'Copy' } );

		// Not a submit button, the row sits inside the post form
		expect( button ).toHaveAttribute( 'type', 'button' );

		await act( async () => {
			fireEvent.click( button );
		} );

		expect( writeText ).toHaveBeenCalledWith( '[m-chart id="123"]' );
		expect( button ).toHaveTextContent( 'Copied!' );
		expect( speak ).toHaveBeenCalledWith( 'Shortcode copied to clipboard' );

		act( () => {
			jest.advanceTimersByTime( 2000 );
		} );

		expect( button ).toHaveTextContent( /^Copy$/ );
	} );

	it( 'still copies in a browser with no clipboard to write to, as on a site without https', async () => {
		Object.defineProperty( window.navigator, 'clipboard', { configurable: true, value: undefined } );

		// The older way of copying takes what is selected on the page
		let copiedText = null;

		document.execCommand = jest.fn( ( command ) => {
			// WordPress puts the text in a field of its own for the browser to copy from
			copiedText = 'copy' === command ? document.querySelector( 'body > textarea[readonly]' )?.value : null;

			return true;
		} );

		renderRow();

		await act( async () => {
			fireEvent.click( screen.getByRole( 'button', { name: 'Copy' } ) );
		} );

		expect( copiedText ).toBe( '[m-chart id="123"]' );
		expect( screen.getByRole( 'button', { name: 'Copied!' } ) ).toBeInTheDocument();
	} );

	it( 'does not say it copied when the browser refused', async () => {
		Object.defineProperty( window.navigator, 'clipboard', {
			configurable: true,
			value:        { writeText: jest.fn( () => Promise.reject( new Error( 'Not allowed' ) ) ) },
		} );

		renderRow();

		await act( async () => {
			fireEvent.click( screen.getByRole( 'button', { name: 'Copy' } ) );
		} );

		expect( screen.getByRole( 'button', { name: 'Copy' } ) ).toBeInTheDocument();
		expect( speak ).not.toHaveBeenCalled();
	} );

	it( 'links to the chart image when there is one, and says why not when images are off', () => {
		const { unmount } = renderRow();

		expect( screen.getByLabelText( 'Image' ) ).toHaveValue( 'http://localhost/wp-content/uploads/2026/12/pickles-123.png' );
		expect( screen.getByRole( 'link', { name: /View/ } ) ).toHaveAttribute( 'href', 'http://localhost/wp-content/uploads/2026/12/pickles-123.png' );

		unmount();

		renderRow( { imageUrl: '', performance: 'no-images' } );

		expect( screen.getByLabelText( 'Image' ) ).toHaveAttribute( 'placeholder', 'Image generation is disabled' );
		expect( screen.queryByRole( 'link', { name: /View/ } ) ).toBeNull();
	} );
} );
