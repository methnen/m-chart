import { createRoot } from '@wordpress/element';
import SettingsApp from './components/SettingsApp';
import { useSettings } from './context/SettingsContext';
import { CORE_TABS } from './tabs';
import { buildTabs } from './utils/buildTabs';
import { settingsFieldName } from './utils/fieldName';

// What a plugin's own tab is built from: the settings and their setter, and the name a field has to carry to be posted
// Added to the same global the chart edit screen fills, for plugins that add a tab without a build step
window.m_chart = {
	...( window.m_chart || {} ),
	useSettings,
	settingsFieldName,
};

function mount() {
	const root = document.getElementById( 'm-chart-settings-root' );

	if ( ! root || ! window.m_chart_settings ) {
		return;
	}

	const data = window.m_chart_settings;

	// Worked out once and outside of React: it rearranges elements PHP printed, which mustn't happen twice
	const tabs = buildTabs( data, document.getElementById( 'm-chart-settings-server-panels' ), CORE_TABS );

	createRoot( root ).render( <SettingsApp data={ data } tabs={ tabs } /> );
}

// Not before the page has finished loading
// A plugin adds its tab with the m_chart.settings_tabs filter from a script of its own, wherever on the page that
// script is, it has run by then
if ( 'loading' === document.readyState ) {
	document.addEventListener( 'DOMContentLoaded', mount );
} else {
	mount();
}
