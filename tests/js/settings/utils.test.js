/**
 * Tests for the pieces the settings page is assembled from: field names,
 * how sections printed by other plugins are split into tabs, and how the list of tabs is worked out
 */
import { settingsFieldId, settingsFieldName } from '../../../components/settings-ui-src/utils/fieldName';
import { groupLegacySections } from '../../../components/settings-ui-src/utils/groupLegacySections';
import { buildTabs } from '../../../components/settings-ui-src/utils/buildTabs';
import { pageData, printForm } from './fixtures';

const General = () => null;
const Chartjs = () => null;
const Ai = () => null;
const CORE = { general: General, chartjs: Chartjs, ai: Ai };

describe( 'settingsFieldName', () => {
	it( 'names a field the way PHP does', () => {
		expect( settingsFieldName( 'embeds' ) ).toBe( 'm-chart[embeds]' );
		expect( settingsFieldName( 'decimalPoint', 'lang_settings' ) ).toBe( 'm-chart[lang_settings][decimalPoint]' );
	} );

	it( 'uses the prefix PHP gave the page', () => {
		window.m_chart_settings = { field_prefix: 'charts' };

		expect( settingsFieldName( 'embeds' ) ).toBe( 'charts[embeds]' );

		delete window.m_chart_settings;
	} );
} );

describe( 'settingsFieldId', () => {
	it( 'gives a field the id PHP would', () => {
		expect( settingsFieldId( 'library' ) ).toBe( 'm-chart-library' );
		expect( settingsFieldId( 'library', 'charts' ) ).toBe( 'charts-library' );
	} );
} );

describe( 'groupLegacySections', () => {
	function legacy( html ) {
		return printForm( { legacy: html } ).holder.querySelector( '[data-legacy]' );
	}

	it( 'finds nothing when no plugin printed anything', () => {
		expect( groupLegacySections( legacy( '\n\t\t' ), 'Other' ) ).toEqual( [] );
		expect( groupLegacySections( null, 'Other' ) ).toEqual( [] );
	} );

	it( 'makes a section of each heading and what follows it', () => {
		const sections = groupLegacySections(
			legacy(
				'<h2>Highcharts Settings</h2><table class="form-table"><tr><td><input name="m-chart[a]" /></td></tr></table>'
				+ '<h2> External Data </h2><table><tr><td><select name="m-chart[b]"></select></td></tr></table>'
				+ '<table><tr><td><input name="m-chart[c]" /></td></tr></table>'
			),
			'Other'
		);

		expect( sections.map( ( section ) => section.title ) ).toEqual( [ 'Highcharts Settings', 'External Data' ] );
		expect( sections[ 0 ].node.querySelectorAll( '[name]' ) ).toHaveLength( 1 );

		// A table printed without a heading of its own belongs to the heading before it
		expect( Array.from( sections[ 1 ].node.querySelectorAll( '[name]' ) ).map( ( field ) => field.name ) )
			.toEqual( [ 'm-chart[b]', 'm-chart[c]' ] );
	} );

	it( 'hides the heading, the tab already says it', () => {
		const sections = groupLegacySections( legacy( '<h2>Highcharts Settings</h2><p>Fields</p>' ), 'Other' );

		expect( sections[ 0 ].node.querySelector( 'h2' ) ).not.toBeVisible();
	} );

	it( 'gathers what was printed ahead of any heading under the fallback title', () => {
		const sections = groupLegacySections( legacy( '<p>Loose field</p><h2>Named</h2><p>Named field</p>' ), 'Other' );

		expect( sections.map( ( section ) => section.title ) ).toEqual( [ 'Other', 'Named' ] );
		expect( sections[ 0 ].node ).toHaveTextContent( 'Loose field' );
	} );

	it( 'drops a heading that has nothing under it', () => {
		const sections = groupLegacySections( legacy( '<h2>Empty</h2>\n<script>var a = 1;</script><h2>Full</h2><p>Field</p>' ), 'Other' );

		expect( sections.map( ( section ) => section.title ) ).toEqual( [ 'Full' ] );
	} );

	it( 'keeps every section inside the form, where its fields are still posted', () => {
		const { form, holder } = printForm( { legacy: '<h2>One</h2><input name="m-chart[one]" value="1" />' } );
		const sections = groupLegacySections( holder.querySelector( '[data-legacy]' ), 'Other' );

		expect( form ).toContainElement( sections[ 0 ].node );
		expect( new FormData( form ).get( 'm-chart[one]' ) ).toBe( '1' );
	} );

	it( 'moves the printed elements rather than copying them', () => {
		const { holder } = printForm( { legacy: '<h2>One</h2><input id="kept" name="m-chart[one]" />' } );
		const field = document.getElementById( 'kept' );
		const sections = groupLegacySections( holder.querySelector( '[data-legacy]' ), 'Other' );

		expect( sections[ 0 ].node.querySelector( '#kept' ) ).toBe( field );
	} );
} );

describe( 'buildTabs', () => {
	it( 'draws the tabs PHP lists with core\'s components, in PHP\'s order', () => {
		const { holder } = printForm();
		const tabs = buildTabs( pageData(), holder, CORE );

		expect( tabs.map( ( tab ) => tab.name ) ).toEqual( [ 'general', 'chartjs', 'ai' ] );
		expect( tabs.map( ( tab ) => tab.Component ) ).toEqual( [ General, Chartjs, Ai ] );
		expect( tabs.map( ( tab ) => tab.title ) ).toEqual( [ 'General', 'Chart.js', 'AI Descriptions' ] );
	} );

	it( 'gives a tab PHP printed the element it printed', () => {
		const { holder } = printForm( { serverTabs: { pro: '<p>Pro fields</p>' } } );
		const data = pageData();

		data.tabs.push( { name: 'pro', title: 'Pro', order: 40, server: true } );

		const pro = buildTabs( data, holder, CORE ).find( ( tab ) => 'pro' === tab.name );

		expect( pro.node ).toHaveTextContent( 'Pro fields' );
		expect( pro.Component ).toBeUndefined();
	} );

	it( 'puts sections printed the old way after core\'s tabs and before a tab with no order', () => {
		const { holder } = printForm( { legacy: '<h2>Highcharts Settings</h2><p>Fields</p><h2>External Data</h2><p>More</p>' } );

		window.wp.hooks.addFilter( 'm_chart.settings_tabs', 'test', ( tabs ) => [ ...tabs, { name: 'mine', title: 'Mine', Component: General } ] );

		expect( buildTabs( pageData(), holder, CORE ).map( ( tab ) => tab.title ) )
			.toEqual( [ 'General', 'Chart.js', 'AI Descriptions', 'Highcharts Settings', 'External Data', 'Mine' ] );
	} );

	it( 'lets a plugin place its tab among core\'s with an order', () => {
		const { holder } = printForm();

		window.wp.hooks.addFilter( 'm_chart.settings_tabs', 'test', ( tabs ) => [ ...tabs, { name: 'mine', title: 'Mine', order: 15, Component: General } ] );

		expect( buildTabs( pageData(), holder, CORE ).map( ( tab ) => tab.name ) ).toEqual( [ 'general', 'mine', 'chartjs', 'ai' ] );
	} );

	it( 'hands the filter the page data', () => {
		const { holder } = printForm();
		const data = pageData();
		const filter = jest.fn( ( tabs ) => tabs );

		window.wp.hooks.addFilter( 'm_chart.settings_tabs', 'test', filter );
		buildTabs( data, holder, CORE );

		expect( filter ).toHaveBeenCalledWith( expect.any( Array ), data );
	} );

	it( 'lets a plugin draw a tab that PHP listed without a callback', () => {
		const { holder } = printForm();
		const data = pageData();
		const Mine = () => null;

		data.tabs.push( { name: 'mine', title: 'Mine', order: 40, server: false } );

		// Nothing draws it yet, so it isn't a tab
		expect( buildTabs( data, holder, CORE ).map( ( tab ) => tab.name ) ).not.toContain( 'mine' );

		window.wp.hooks.addFilter( 'm_chart.settings_tabs', 'test', ( tabs ) =>
			tabs.map( ( tab ) => ( 'mine' === tab.name ? { ...tab, Component: Mine } : tab ) )
		);

		expect( buildTabs( data, holder, CORE ).find( ( tab ) => 'mine' === tab.name ).Component ).toBe( Mine );
	} );

	it( 'leaves out a tab with nothing to show, a tab without a name and a second tab of the same name', () => {
		const { holder } = printForm();

		window.wp.hooks.addFilter( 'm_chart.settings_tabs', 'test', ( tabs ) => [
			...tabs,
			{ name: 'empty', title: 'Empty' },
			{ title: 'Nameless', Component: General },
			{ name: 'general', title: 'Again', Component: Chartjs },
			null,
		] );

		const tabs = buildTabs( pageData(), holder, CORE );

		expect( tabs.map( ( tab ) => tab.name ) ).toEqual( [ 'general', 'chartjs', 'ai' ] );
		expect( tabs[ 0 ].title ).toBe( 'General' );
	} );

	it( 'keeps its own tabs when a filter returns something that is not a list', () => {
		const { holder } = printForm();

		window.wp.hooks.addFilter( 'm_chart.settings_tabs', 'test', () => undefined );

		expect( buildTabs( pageData(), holder, CORE ) ).toHaveLength( 3 );
	} );

	it( 'falls back to the name for a tab without a title', () => {
		const { holder } = printForm();

		window.wp.hooks.addFilter( 'm_chart.settings_tabs', 'test', ( tabs ) => [ ...tabs, { name: 'mine', Component: General } ] );

		expect( buildTabs( pageData(), holder, CORE ).pop().title ).toBe( 'mine' );
	} );

	it( 'works without wp.hooks on the page', () => {
		const { holder } = printForm();
		const hooks = window.wp.hooks;

		delete window.wp.hooks;

		expect( buildTabs( pageData(), holder, CORE ) ).toHaveLength( 3 );

		window.wp.hooks = hooks;
	} );
} );
