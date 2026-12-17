/**
 * Tests for the checkbox under the excerpt field that has the chart's description printed under the chart
 *
 * It is a plain form field: the choice is posted with the chart and saved by PHP
 */
import { axe, toHaveNoViolations } from 'jest-axe';

expect.extend( toHaveNoViolations );

// The checkbox only reads the editor's state, so the state is handed to it directly
let mockState;
const mockDispatch = jest.fn();

jest.mock( '../../../components/admin-ui-src/context/ChartAdminContext', () => ( {
	useChartAdmin: () => ( { state: mockState, dispatch: mockDispatch } ),
} ) );

import { createElement } from '@wordpress/element';
import { render, screen, fireEvent } from '@testing-library/react';
import ShowDescriptionField from '../../../components/admin-ui-src/components/ShowDescriptionField';

/**
 * Render the checkbox inside a form, the way it sits in the edit screen's post form
 *
 * @param {Object} postMeta The chart meta the editor was handed
 * @return {Object} The render result, the checkbox and the form
 */
function renderField( postMeta ) {
	document.body.innerHTML = '<form id="post"><div id="root"></div></form>';

	mockState = { postMeta };

	const utils = render( createElement( ShowDescriptionField ), { container: document.getElementById( 'root' ) } );

	return {
		...utils,
		checkbox: screen.getByRole( 'checkbox', { name: 'Show description under chart' } ),
		form:     document.getElementById( 'post' ),
	};
}

// What PHP is sent for the field, a name posted twice arrives as its last value
function posted( form ) {
	return new FormData( form ).getAll( 'm-chart[show_description]' ).pop();
}

describe( 'ShowDescriptionField', () => {
	beforeEach( () => {
		mockDispatch.mockClear();
	} );

	test( 'starts out as the chart has it', () => {
		expect( renderField( { show_description: true } ).checkbox ).toBeChecked();
		expect( renderField( { show_description: false } ).checkbox ).not.toBeChecked();
	} );

	test( 'is not ticked for a chart that says nothing about it', () => {
		expect( renderField( {} ).checkbox ).not.toBeChecked();
		expect( renderField( undefined ).checkbox ).not.toBeChecked();
	} );

	test( 'posts the choice either way, a checkbox alone would post nothing when it is not ticked', () => {
		const { checkbox, form } = renderField( { show_description: false } );

		expect( posted( form ) ).toBe( '0' );

		fireEvent.click( checkbox );

		expect( checkbox ).toBeChecked();
		expect( posted( form ) ).toBe( '1' );

		fireEvent.click( checkbox );

		expect( checkbox ).not.toBeChecked();
		expect( posted( form ) ).toBe( '0' );
	} );

	test( 'leaves the chart in the editor alone, a change there would redraw the preview and the image', () => {
		const { checkbox } = renderField( { show_description: false } );

		fireEvent.click( checkbox );

		expect( mockDispatch ).not.toHaveBeenCalled();
	} );

	test( 'has no accessibility violations', async () => {
		const { container } = renderField( { show_description: true } );

		expect( await axe( container ) ).toHaveNoViolations();
	} );
} );
