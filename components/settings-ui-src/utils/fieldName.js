/**
 * The name a settings field is posted under, the Javascript twin of M_Chart_Admin::get_field_name()
 *
 * @param {string} key      the setting key
 * @param {string} [parent] a setting the key is nested under
 * @param {string} [prefix] the settings field prefix, the plugin slug
 * @return {string} e.g. m-chart[key] or m-chart[parent][key]
 */
export function settingsFieldName( key, parent = '', prefix = window.m_chart_settings?.field_prefix || 'm-chart' ) {
	return '' !== parent
		? `${ prefix }[${ parent }][${ key }]`
		: `${ prefix }[${ key }]`;
}

/**
 * The id of a settings field, the Javascript twin of M_Chart_Admin::get_field_id()
 *
 * @param {string} key      the setting key
 * @param {string} [prefix] the settings field prefix, the plugin slug
 * @return {string} e.g. m-chart-key
 */
export function settingsFieldId( key, prefix = window.m_chart_settings?.field_prefix || 'm-chart' ) {
	return `${ prefix }-${ key }`;
}
