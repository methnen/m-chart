import { __ } from '@wordpress/i18n';
import { SelectRow } from '../components/SettingRows';
import { useSettings } from '../context/SettingsContext';

/**
 * The Chart.js tab: default theme and number format locale
 */
export default function ChartjsTab() {
	const { data } = useSettings();

	return (
		<table className="form-table" role="presentation">
			<tbody>
				<SelectRow
					setting="default_theme"
					label={ __( 'Default Chart.js Theme', 'm-chart' ) }
					options={ data.themes || [] }
					description={
						<>
							{ __( 'See the M Chart documentation for more info on how to use themes:', 'm-chart' ) }{ ' ' }
							<a href="https://docs.mch.art/guide/themes">https://docs.mch.art/guide/themes</a>
						</>
					}
				/>
				<SelectRow
					setting="locale"
					label={ __( 'Number Format Locale', 'm-chart' ) }
					options={ data.locales || [] }
					description={ __( 'The locale you want Intl.NumberFormat to use when parsing the numbers in the chart', 'm-chart' ) }
				/>
			</tbody>
		</table>
	);
}
