/**
 * What PHP hands the settings app, and the form it prints for the app to live in
 */

/**
 * The page data M_Chart_Admin::get_settings_page_data() builds, with every setting at its default
 *
 * @param {Object} overrides top level keys to replace
 * @return {Object} the page data
 */
export function pageData( overrides = {} ) {
	return {
		field_prefix: 'm-chart',
		settings: {
			library:          'chartjs',
			show_library:     'no',
			performance:      'default',
			image_multiplier: '2',
			image_width:      '900',
			default_height:   600,
			show_description: '',
			embeds:           '',
			archive:          'enabled',
			defer_rendering:  'enabled',
			default_theme:    '_default',
			locale:           'en-US',
			csv_delimiter:    ',',
			ai_audience:      'general',
			ai_field:         '',
			ai_length:        'standard',
			ai_instructions:  '',
			ai_auto_generate: '',
			ai_model:         '',
		},
		tabs: [
			{ name: 'general', title: 'General', order: 10, server: false },
			{ name: 'chartjs', title: 'Chart.js', order: 20, server: false },
			{ name: 'ai', title: 'AI Descriptions', order: 30, server: false },
		],
		libraries: [ { value: 'chartjs', label: 'Chart.js' }, { value: 'highcharts', label: 'Highcharts' } ],
		csv_delimiters: [
			{ value: ',', label: 'Comma' },
			{ value: '\t', label: 'Tab' },
			{ value: ' ', label: 'Space' },
			{ value: ';', label: 'Semicolon' },
		],
		themes: [ { value: '_default', label: 'M Chart' }, { value: 'color-blind-safe', label: 'Color Blind Safe' } ],
		locales: [ { value: 'en-US', label: 'English (United States)' }, { value: 'de-DE', label: 'Deutsch (Deutschland)' } ],
		height_min: 300,
		height_max: 1500,
		ai: {
			available: true,
			connectors_url: 'http://localhost/wp-admin/options-connectors.php',
			limits: { field: 100, instructions: 500 },
			audiences: [
				{ value: 'general', label: 'General audience', description: 'Plain language at about an 8th grade reading level, with short sentences and specialist terms explained' },
				{ value: 'simple', label: 'Simple language', description: 'Very simple language at about a 5th grade reading level, with everyday words and round numbers' },
				{ value: 'expert', label: 'Expert', description: 'The chart\'s own terms and exact figures, with no basic concepts explained' },
			],
			lengths: [
				{ value: 'brief', label: 'Brief', description: 'One sentence of up to 30 words' },
				{ value: 'standard', label: 'Standard', description: 'Two or three sentences, about 50 to 70 words in all' },
				{ value: 'detailed', label: 'Detailed', description: 'A short paragraph of four to six sentences, up to 150 words' },
			],
			models: [
				{
					label:   'Anthropic',
					options: [
						{ value: 'claude-sonnet-5-5', label: 'Claude Sonnet 5.5' },
						{ value: 'claude-haiku-5-5', label: 'Claude Haiku 5.5' },
					],
				},
			],
		},
		...overrides,
	};
}

/**
 * Put the form the settings template prints on the page
 *
 * @param {Object} options
 * @param {Object} options.serverTabs what a plugin's tab callback printed, by tab name
 * @param {string} options.legacy     what plugins printed through the m_chart_settings_admin action
 * @return {{form: Element, root: Element, holder: Element}} the form, the element the app renders into and the element PHP printed panels wait in
 */
export function printForm( { serverTabs = {}, legacy = '' } = {} ) {
	const panels = Object.entries( serverTabs )
		.map( ( [ name, html ] ) => `<div class="m-chart-settings-server-panel" data-tab="${ name }">${ html }</div>` )
		.join( '' );

	document.body.innerHTML = '<div id="m-chart-settings-page" class="wrap"><h1>M Chart Settings</h1>'
		+ '<form method="post" action="" id="m-chart-settings-form">'
		+ '<input type="hidden" name="m-chart[nonce]" value="a-nonce" />'
		+ '<div id="m-chart-settings-root"></div>'
		+ `<div id="m-chart-settings-server-panels" hidden>${ panels }`
		+ `<div class="m-chart-settings-server-panel" data-legacy="1">${ legacy }</div></div>`
		+ '</form></div>';

	return {
		form:   document.getElementById( 'm-chart-settings-form' ),
		root:   document.getElementById( 'm-chart-settings-root' ),
		holder: document.getElementById( 'm-chart-settings-server-panels' ),
	};
}

/**
 * What the form would post, as a browser gathers it
 *
 * @param {Element} form the settings form
 * @return {Object} field values by field name
 */
export function posted( form ) {
	return Object.fromEntries( new FormData( form ).entries() );
}
