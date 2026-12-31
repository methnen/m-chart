import { __, sprintf } from '@wordpress/i18n';
import { CheckboxRow, RadioRow, SelectRow, TextRow } from '../components/SettingRows';
import { useSettings } from '../context/SettingsContext';

/**
 * The General tab: library, images, default size, descriptions, embeds, the archive, rendering and CSV
 */
export default function GeneralTab() {
	const { data } = useSettings();

	return (
		<table className="form-table" role="presentation">
			<tbody>
				<SelectRow
					setting="library"
					label={ __( 'Default Library', 'm-chart' ) }
					options={ data.libraries || [] }
					description={
						<>
							{ __( 'Chart.js is the GPL compatible default library:', 'm-chart' ) }{ ' ' }
							<a href="https://docs.mch.art/guide/libraries">https://docs.mch.art/guide/libraries</a>
						</>
					}
				/>
				<CheckboxRow
					setting="show_library"
					label={ __( 'Show Library in Edit Posts Screen', 'm-chart' ) }
					description={ __( 'Displays an icon indicating the library used for a chart in Edit Posts Screen of the WP Admin', 'm-chart' ) }
					on="yes"
					off="no"
				/>
				<RadioRow
					setting="performance"
					label={ __( 'Performance', 'm-chart' ) }
					options={ [
						{
							value: 'default',
							label: __( 'Default', 'm-chart' ),
							description: __( 'Provides all functionality', 'm-chart' ),
						},
						{
							value: 'no-images',
							label: __( 'No Images', 'm-chart' ),
							description: __( 'No generation of chart images', 'm-chart' ),
						},
					] }
				/>
				<RadioRow
					setting="image_multiplier"
					label={ __( 'Image Multiplier', 'm-chart' ) }
					description={ __( 'The higher the multiplier the better the images will look on high DPI screens', 'm-chart' ) }
					options={ [
						{ value: '1', label: __( '1x', 'm-chart' ) },
						{ value: '2', label: __( '2x', 'm-chart' ) },
						{ value: '3', label: __( '3x', 'm-chart' ) },
						{ value: '4', label: __( '4x', 'm-chart' ) },
					] }
				/>
				<TextRow
					setting="image_width"
					type="number"
					label={ __( 'Image Width', 'm-chart' ) }
					description={ __( 'The width of the image generated from your chart', 'm-chart' ) }
				/>
				<TextRow
					setting="default_height"
					type="number"
					min={ data.height_min }
					max={ data.height_max }
					step={ 1 }
					label={ __( 'Default Chart Height', 'm-chart' ) }
					description={ sprintf(
						// translators: 1: minimum chart height in pixels, 2: maximum chart height in pixels
						__( 'The default starting height for new charts (%1$d–%2$d)', 'm-chart' ),
						data.height_min,
						data.height_max
					) }
				/>
				<CheckboxRow
					setting="show_description"
					heading={ __( 'Show Descriptions', 'm-chart' ) }
					label={ __( 'Show the description under the chart', 'm-chart' ) }
					description={ __( 'The default for new charts and for charts last saved before M Chart 2.5, each chart has its own option under its description', 'm-chart' ) }
				/>
				<CheckboxRow
					setting="embeds"
					heading={ __( 'Embeds', 'm-chart' ) }
					label={ __( 'Enable iframe embeds', 'm-chart' ) }
					description={ __( 'Allow charts to be remotely embedded via iframes', 'm-chart' ) }
				/>
				<CheckboxRow
					setting="archive"
					heading={ __( 'Archive', 'm-chart' ) }
					label={ __( 'Enable the public chart archive', 'm-chart' ) }
					description={ __( 'A page listing all of your published charts at /charts/, charts in posts and embeds work either way', 'm-chart' ) }
				/>
				<CheckboxRow
					setting="defer_rendering"
					heading={ __( 'Defer Rendering', 'm-chart' ) }
					label={ __( 'Defer chart rendering until scrolled into view', 'm-chart' ) }
					description={ __( 'Charts below the fold will not initialize (or animate) until they enter the viewport', 'm-chart' ) }
				/>
				<SelectRow
					setting="csv_delimiter"
					label={ __( 'Default CSV Delimiter', 'm-chart' ) }
					options={ data.csv_delimiters || [] }
					description={ __( 'Default used when importing/exporting CSV files', 'm-chart' ) }
				/>
			</tbody>
		</table>
	);
}
