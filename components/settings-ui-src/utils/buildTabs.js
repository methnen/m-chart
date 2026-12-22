import { __ } from '@wordpress/i18n';
import { groupLegacySections } from './groupLegacySections';

// Where the tabs made from m_chart_settings_admin output start, after core's own and ahead of a tab with no order
const LEGACY_ORDER = 50;
const DEFAULT_ORDER = 100;

/**
 * Work out the tabs of the settings page
 *
 * Three sources, in this order: the tabs PHP lists (core's, drawn by the components passed in, and the ones a
 * plugin's PHP callback printed), the sections plugins printed through the old m_chart_settings_admin action, and
 * whatever the m_chart.settings_tabs filter adds or changes
 * A tab ends up with either a Component to render or a node that PHP printed, one with neither is dropped
 *
 * @param {Object}       data       the page data from PHP
 * @param {Element|null} holder     the element the PHP printed panels wait in
 * @param {Object}       components core's tab components by tab name
 * @return {Array<Object>} tabs as { name, title, order, Component?, node? }, in display order
 */
export function buildTabs( data, holder, components ) {
	let tabs = ( data.tabs || [] ).map( ( tab ) => {
		const built = { name: tab.name, title: tab.title, order: tab.order };

		if ( tab.server ) {
			built.node = Array.from( holder?.querySelectorAll( '[data-tab]' ) || [] ).find( ( node ) => node.dataset.tab === tab.name ) || null;
		} else if ( components[ tab.name ] ) {
			built.Component = components[ tab.name ];
		}

		return built;
	} );

	const legacy = holder?.querySelector( '[data-legacy]' ) || null;

	groupLegacySections( legacy, __( 'Other', 'm-chart' ) ).forEach( ( section, index ) => {
		tabs.push( {
			name: `section-${ index + 1 }`,
			title: section.title,
			order: LEGACY_ORDER + index,
			node: section.node,
		} );
	} );

	if ( window.wp?.hooks ) {
		const filtered = window.wp.hooks.applyFilters( 'm_chart.settings_tabs', tabs, data );

		tabs = Array.isArray( filtered ) ? filtered : tabs;
	}

	const seen = new Set();

	return tabs
		.filter( ( tab ) => {
			const usable = tab
				&& 'string' === typeof tab.name
				&& '' !== tab.name
				&& ! seen.has( tab.name )
				&& ( tab.Component || tab.node );

			if ( usable ) {
				seen.add( tab.name );
			}

			return usable;
		} )
		.map( ( tab, index ) => ( {
			...tab,
			title: tab.title || tab.name,
			order: Number.isFinite( Number( tab.order ) ) ? Number( tab.order ) : DEFAULT_ORDER,
			index,
		} ) )
		// Tabs that share an order keep the order they arrived in
		.sort( ( a, b ) => ( a.order - b.order ) || ( a.index - b.index ) );
}
