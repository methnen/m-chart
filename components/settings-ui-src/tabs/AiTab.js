import { createInterpolateElement } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import Badge from '../components/Badge';
import { CheckboxRow, SelectRow, TextRow, TextareaRow } from '../components/SettingRows';
import { useSettings } from '../context/SettingsContext';
import { settingsFieldName } from '../utils/fieldName';

const DOCS_URL = 'https://docs.mch.art/guide/ai-descriptions';

// The audience whose readers have a field, PHP only puts the Readers' Field setting in the prompt for this one
const EXPERT = 'expert';

// The settings this tab holds
const AI_SETTINGS = [ 'ai_audience', 'ai_field', 'ai_length', 'ai_instructions', 'ai_auto_generate', 'ai_model' ];

/**
 * The choices of the Preferred Model setting
 *
 * @param {Array<Object>} groups the models the site's AI providers offer as { label, options }, one group per provider
 * @param {string}        saved  the model the setting held when the page loaded
 * @return {Array<Object>} options for a SelectRow
 */
function modelOptions( groups, saved ) {
	const options = [ { value: '', label: __( 'Let WordPress choose', 'm-chart' ) } ];

	// A single provider needs no heading over its models
	if ( 1 === groups.length ) {
		options.push( ...groups[ 0 ].options );
	} else {
		options.push( ...groups );
	}

	// A model that was chosen and has since left the list stays a choice, a save must not quietly drop it
	// WordPress writes with another model for as long as this one isn't offered
	if ( '' !== saved && ! groups.some( ( group ) => group.options.some( ( option ) => option.value === saved ) ) ) {
		options.push( {
			value: saved,
			// translators: %s: the ID of an AI model
			label: sprintf( __( '%s (not offered at the moment)', 'm-chart' ), saved ),
		} );
	}

	return options;
}

/**
 * The AI Descriptions tab
 *
 * Without an AI provider there is nothing to tune, so the tab shows its introduction and no fields:
 * a button to the Connectors screen, or on a WordPress older than 7.0 a note that it is too old
 */
export default function AiTab() {
	const { settings, data } = useSettings();
	const ai = data.ai || {};
	const audiences = ai.audiences || [];
	const lengths = ai.lengths || [];
	const audience = String( settings.ai_audience ?? '' );
	const length = String( settings.ai_length ?? '' );

	// The same words with and without an AI provider, they say where one is set up
	const intro = (
		<p>
			{ /* Connectors is a link to that screen, on a WordPress that has no such screen it is only the word */ }
			{ createInterpolateElement(
				__( 'Descriptions of your charts and data automatically written by the AI provider of your choice set up in <a>Connectors</a> so every chart is accessible:', 'm-chart' ),
				// eslint-disable-next-line jsx-a11y/anchor-has-content -- the words between the tags become the link's content
				{ a: ai.connectors_url ? <a href={ ai.connectors_url } /> : <span /> }
			) }
			{ ' ' }
			<a href={ DOCS_URL }>{ DOCS_URL }</a>
		</p>
	);

	if ( ! ai.available ) {
		return (
			<>
				{ intro }
				{ /* Only a WordPress with the Connectors screen (7.0 on) gives its address, this page is for people who may open it */ }
				{ ai.connectors_url ? (
					<p>
						<a className="button button-secondary" href={ ai.connectors_url } target="_blank" rel="noreferrer">
							{ __( 'Set up a Connector', 'm-chart' ) }
							<span className="screen-reader-text"> { __( '(opens in a new tab)', 'm-chart' ) }</span>
						</a>
					</p>
				) : (
					<p>
						<Badge intent="warning">{ __( 'This feature requires WordPress 7.0 or later', 'm-chart' ) }</Badge>
					</p>
				) }
				{ /* The settings ride along unseen, a save while no provider is set up would otherwise put them back to their defaults */ }
				{ AI_SETTINGS.map( ( setting ) => (
					<input
						key={ setting }
						type="hidden"
						name={ settingsFieldName( setting, '', data.field_prefix ) }
						value={ String( settings[ setting ] ?? '' ) }
					/>
				) ) }
			</>
		);
	}

	return (
		<>
			{ intro }
			<table className="form-table" role="presentation">
				<tbody>
					<SelectRow
						setting="ai_audience"
						label={ __( 'Audience', 'm-chart' ) }
						options={ audiences }
						note={ audiences.find( ( option ) => option.value === audience )?.description }
					/>
					{ /* Only the Expert audience is written for a field, the row is kept so what was typed is still saved */ }
					<TextRow
						setting="ai_field"
						hidden={ EXPERT !== audience }
						className="regular-text"
						maxLength={ ai.limits?.field }
						label={ __( 'Readers\' Field', 'm-chart' ) }
						description={ __( 'The field your readers work in, for example "public health" or "commercial real estate". Leave empty when it varies from chart to chart.', 'm-chart' ) }
					/>
					<SelectRow
						setting="ai_length"
						label={ __( 'Length', 'm-chart' ) }
						options={ lengths }
						note={ lengths.find( ( option ) => option.value === length )?.description }
						description={ __( 'A screen reader reads the description in one go, shorter is easier to follow. The full data table is always available after it.', 'm-chart' ) }
					/>
					<TextareaRow
						setting="ai_instructions"
						rows={ 3 }
						maxLength={ ai.limits?.instructions }
						label={ __( 'Extra Instructions', 'm-chart' ) }
						description={ __( 'Optional guidance added to every description, for example "Use British spelling" or "Always name the most recent year"', 'm-chart' ) }
					/>
					<CheckboxRow
						setting="ai_auto_generate"
						heading={ __( 'On Publish', 'm-chart' ) }
						label={ __( 'Automatically generate a description when a chart is published', 'm-chart' ) }
						description={ __( 'Generation is done in the background and becomes available as soon as it\'s finished', 'm-chart' ) }
					/>
					<SelectRow
						setting="ai_model"
						label={ __( 'Preferred Model', 'm-chart' ) }
						options={ modelOptions( ai.models || [], String( data.settings?.ai_model ?? '' ) ) }
						description={ __( 'A small, inexpensive model is generally plenty; WordPress will choose another if the one being used becomes unavailable', 'm-chart' ) }
					/>
				</tbody>
			</table>
		</>
	);
}
