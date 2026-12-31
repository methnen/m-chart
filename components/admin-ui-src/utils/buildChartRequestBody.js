/**
 * Build the body of an edit screen request that sends the chart as it stands in the editor, saved or not
 *
 * The chart preview and the description generator both send this, PHP reads it in M_Chart_Admin::get_chart_request()
 *
 * @param {Object} chart                 The chart as the editor holds it
 * @param {number} chart.postId          The chart's post ID, 0 for a chart that hasn't been saved
 * @param {string} chart.nonce           The edit screen's nonce
 * @param {string} chart.library         The chart's library slug
 * @param {string} chart.title           The chart title as typed
 * @param {Object} chart.postMeta        The chart meta fields
 * @param {Array}  chart.spreadsheetData The sheets, one 2D array each
 * @param {Array}  chart.setNames        The sheet names
 * @return {URLSearchParams} The request body
 */
export function buildChartRequestBody( { postId, nonce, library, title, postMeta, spreadsheetData, setNames } ) {
	const body = new URLSearchParams();

	body.append( 'post_id', postId );
	body.append( 'nonce', nonce );
	body.append( 'library', library );
	body.append( 'title', title || '' );

	// Build post_meta matching the format validate_post_meta() expects
	// Exclude set_names since it is sent separately as indexed PHP array values
	const meta = { ...postMeta };
	delete meta.set_names;
	meta.data = JSON.stringify( spreadsheetData );

	Object.entries( meta ).forEach( ( [ key, val ] ) => {
		let serialized;

		if ( typeof val === 'boolean' ) {
			// PHP's (boolean) cast treats any non-empty string as true, including "false"
			// Use 1/0 so unchecked checkboxes are correctly read as false
			serialized = val ? '1' : '0';
		} else if ( typeof val === 'object' && val !== null ) {
			serialized = JSON.stringify( val );
		} else {
			serialized = val ?? '';
		}

		body.append( `post_meta[${ key }]`, serialized );
	} );

	// set_names must arrive in PHP as an array, not a JSON string
	// Sending post_meta[set_names][0], [1], … lets PHP parse it as an array
	( setNames || [] ).forEach( ( name, i ) => {
		body.append( `post_meta[set_names][${ i }]`, name );
	} );

	return body;
}
