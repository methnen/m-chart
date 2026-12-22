import { CheckboxControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useChartAdmin } from '../context/ChartAdminContext';

/**
 * Whether the chart's description is printed under the chart, for everyone to read
 *
 * Rendered under WordPress' own excerpt field
 * Starts out as the chart has it, a chart that was never saved with a choice starts out as the Show Descriptions setting has it
 *
 * Kept out of the editor's chart state: neither the preview nor the chart's image shows the description,
 * and a change to that state redraws both
 */
export default function ShowDescriptionField() {
	const { state } = useChartAdmin();
	const [ isShown, setIsShown ] = useState( () => !! state.postMeta?.show_description );

	return (
		<>
			{ /* A checkbox that isn't ticked posts nothing, and a save without this field puts the chart back on the setting */ }
			<input type="hidden" name="m-chart[show_description]" value="0" />
			<CheckboxControl
				__nextHasNoMarginBottom
				name="m-chart[show_description]"
				label={ __( 'Show description under chart', 'm-chart' ) }
				checked={ isShown }
				onChange={ setIsShown }
			/>
		</>
	);
}
