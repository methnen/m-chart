/**
 * Tests for the request body the chart preview and the description generator both send
 *
 * PHP reads it with validate_post_meta(), which is particular about how each kind of value arrives
 */
import { buildChartRequestBody } from '../../../components/admin-ui-src/utils/buildChartRequestBody';

const chart = {
	postId:          12,
	nonce:           'a-nonce',
	library:         'chartjs',
	title:           'Sales & "returns"',
	postMeta:        { type: 'line', labels: true, legend: false, subtitle: null, height: 400, set_names: [ 'ignored' ], extra: { a: 1 } },
	spreadsheetData: [ [ [ '', 'A' ], [ 'Row', 1 ] ] ],
	setNames:        [ 'First', 'Second' ],
};

describe( 'buildChartRequestBody', () => {
	it( 'sends the request fields PHP checks before anything else', () => {
		const body = buildChartRequestBody( chart );

		expect( body ).toBeInstanceOf( URLSearchParams );
		expect( body.get( 'post_id' ) ).toBe( '12' );
		expect( body.get( 'nonce' ) ).toBe( 'a-nonce' );
		expect( body.get( 'library' ) ).toBe( 'chartjs' );
		expect( body.get( 'title' ) ).toBe( 'Sales & "returns"' );
	} );

	it( 'sends booleans as 1 and 0 so PHP reads an unticked box as false', () => {
		const body = buildChartRequestBody( chart );

		expect( body.get( 'post_meta[labels]' ) ).toBe( '1' );
		expect( body.get( 'post_meta[legend]' ) ).toBe( '0' );
	} );

	it( 'sends the sheets as JSON and other objects the same way', () => {
		const body = buildChartRequestBody( chart );

		expect( JSON.parse( body.get( 'post_meta[data]' ) ) ).toEqual( chart.spreadsheetData );
		expect( body.get( 'post_meta[extra]' ) ).toBe( '{"a":1}' );
		expect( body.get( 'post_meta[height]' ) ).toBe( '400' );
		expect( body.get( 'post_meta[subtitle]' ) ).toBe( '' );
	} );

	it( 'sends the sheet names as a PHP array, from the editor state and not the meta', () => {
		const body = buildChartRequestBody( chart );

		expect( body.get( 'post_meta[set_names]' ) ).toBeNull();
		expect( body.get( 'post_meta[set_names][0]' ) ).toBe( 'First' );
		expect( body.get( 'post_meta[set_names][1]' ) ).toBe( 'Second' );
	} );

	it( 'copes with a chart that has no title or sheet names yet', () => {
		const body = buildChartRequestBody( { ...chart, title: undefined, setNames: undefined } );

		expect( body.get( 'title' ) ).toBe( '' );
		expect( [ ...body.keys() ].some( ( key ) => key.startsWith( 'post_meta[set_names]' ) ) ).toBe( false );
	} );

	it( 'leaves the meta it was given untouched', () => {
		buildChartRequestBody( chart );

		expect( chart.postMeta.set_names ).toEqual( [ 'ignored' ] );
		expect( chart.postMeta ).not.toHaveProperty( 'data' );
	} );
} );
