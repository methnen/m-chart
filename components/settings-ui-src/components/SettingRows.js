import { Fragment } from '@wordpress/element';
import Badge from './Badge';
import { useSettings } from '../context/SettingsContext';
import { settingsFieldId, settingsFieldName } from '../utils/fieldName';

/**
 * What a row needs to draw the field of one setting
 *
 * The field carries the setting's name, so the form posts it like any field PHP printed
 *
 * @param {string} setting the setting key
 * @return {Object} the field's id and name, the ids for its description and its note, its value and a setter
 */
function useField( setting ) {
	const { settings, setSetting, data } = useSettings();
	const id = settingsFieldId( setting, data.field_prefix );

	return {
		id,
		name: settingsFieldName( setting, '', data.field_prefix ),
		descriptionId: `${ id }-description`,
		noteId: `${ id }-note`,
		value: String( settings[ setting ] ?? '' ),
		setValue: ( value ) => setSetting( setting, value ),
	};
}

/**
 * One row of a settings table: the label in the left column, the field in the right
 *
 * @param {Object}  props
 * @param {string}  [props.label]   the row's label, a row without one leaves the left column empty
 * @param {string}  [props.htmlFor] the id of the field the label is for
 * @param {boolean} [props.hidden]  true keeps the row off the page, its field is still posted with the form
 * @param {Object}  props.children  the field and its description
 */
export function Row( { label, htmlFor, hidden, children } ) {
	// Not an empty th, that would be a heading with nothing in it
	let heading = <td />;

	if ( label ) {
		heading = <th scope="row">{ htmlFor ? <label htmlFor={ htmlFor }>{ label }</label> : label }</th>;
	}

	return (
		<tr hidden={ hidden || undefined }>
			{ heading }
			<td>{ children }</td>
		</tr>
	);
}

function Description( { id, children } ) {
	if ( ! children ) {
		return null;
	}

	return <p className="description" id={ id }>{ children }</p>;
}

// What the setting comes to as it is set now, in an info badge
// Said aloud when it changes, a screen reader would otherwise only say the choice's name
function Note( { id, children } ) {
	if ( ! children ) {
		return null;
	}

	return (
		<p className="m-chart-setting-note" aria-live="polite">
			<Badge intent="info" id={ id }>{ children }</Badge>
		</p>
	);
}

/**
 * The ids of what is said about a field, for its aria-describedby
 *
 * @param {Object} field       what useField() returned
 * @param {*}      note        the field's note, if it has one
 * @param {*}      description the field's description, if it has one
 * @return {string|undefined} the ids, or nothing when there is neither
 */
function describedBy( field, note, description ) {
	const ids = [];

	if ( note ) {
		ids.push( field.noteId );
	}

	if ( description ) {
		ids.push( field.descriptionId );
	}

	return ids.length ? ids.join( ' ' ) : undefined;
}

/**
 * A setting picked from a list
 *
 * @param {Object}        props
 * @param {string}        props.setting       the setting key
 * @param {string}        props.label
 * @param {Array<Object>} props.options       the choices as { value, label }, or { label, options } for a group of them under a heading
 * @param {*}             [props.note]        what the current choice comes to, shown in an info badge under the field
 * @param {*}             [props.description] shown under the field
 */
export function SelectRow( { setting, label, options, note, description } ) {
	const field = useField( setting );

	return (
		<Row label={ label } htmlFor={ field.id }>
			<select
				id={ field.id }
				name={ field.name }
				value={ field.value }
				aria-describedby={ describedBy( field, note, description ) }
				onChange={ ( event ) => field.setValue( event.target.value ) }
			>
				{ options.map( ( option ) => {
					if ( Array.isArray( option.options ) ) {
						return (
							<optgroup key={ `group-${ option.label }` } label={ option.label }>
								{ option.options.map( ( grouped ) => (
									<option key={ grouped.value } value={ grouped.value }>{ grouped.label }</option>
								) ) }
							</optgroup>
						);
					}

					return <option key={ option.value } value={ option.value }>{ option.label }</option>;
				} ) }
			</select>
			<Note id={ field.noteId }>{ note }</Note>
			<Description id={ field.descriptionId }>{ description }</Description>
		</Row>
	);
}

/**
 * A setting that is typed in, a line of text or a number
 *
 * Anything else passed is put on the input, e.g. type, min, max, maxLength
 *
 * @param {Object}  props
 * @param {string}  props.setting       the setting key
 * @param {string}  props.label
 * @param {*}       [props.description] shown under the field
 * @param {boolean} [props.hidden]      true keeps the row off the page, what the field holds is still posted with the form
 */
export function TextRow( { setting, label, description, hidden, ...input } ) {
	const field = useField( setting );

	return (
		<Row label={ label } htmlFor={ field.id } hidden={ hidden }>
			<input
				type="text"
				{ ...input }
				id={ field.id }
				name={ field.name }
				value={ field.value }
				aria-describedby={ description ? field.descriptionId : undefined }
				onChange={ ( event ) => field.setValue( event.target.value ) }
			/>
			<Description id={ field.descriptionId }>{ description }</Description>
		</Row>
	);
}

/**
 * A setting that is typed in over several lines
 *
 * Anything else passed is put on the textarea, e.g. rows, maxLength
 *
 * @param {Object} props
 * @param {string} props.setting       the setting key
 * @param {string} props.label
 * @param {*}      [props.description] shown under the field
 */
export function TextareaRow( { setting, label, description, ...textarea } ) {
	const field = useField( setting );

	return (
		<Row label={ label } htmlFor={ field.id }>
			<textarea
				className="large-text"
				{ ...textarea }
				id={ field.id }
				name={ field.name }
				value={ field.value }
				aria-describedby={ description ? field.descriptionId : undefined }
				onChange={ ( event ) => field.setValue( event.target.value ) }
			/>
			<Description id={ field.descriptionId }>{ description }</Description>
		</Row>
	);
}

/**
 * A setting that is on or off
 *
 * @param {Object} props
 * @param {string} props.setting       the setting key
 * @param {string} [props.heading]     the row's label in the left column
 * @param {string} props.label         the text next to the checkbox
 * @param {*}      [props.description] shown under the checkbox
 * @param {string} [props.on]          the value saved when ticked
 * @param {string} [props.off]         the value saved when not
 */
export function CheckboxRow( { setting, heading, label, description, on = 'enabled', off = '' } ) {
	const field = useField( setting );

	return (
		<Row label={ heading }>
			{ /* A checkbox that isn't ticked posts nothing, and PHP puts a setting that isn't posted back to its default */ }
			<input type="hidden" name={ field.name } value={ off } />
			<label htmlFor={ field.id }>
				<input
					type="checkbox"
					id={ field.id }
					name={ field.name }
					value={ on }
					checked={ on === field.value }
					aria-describedby={ description ? field.descriptionId : undefined }
					onChange={ ( event ) => field.setValue( event.target.checked ? on : off ) }
				/>
				{ ' ' }
				{ label }
			</label>
			<Description id={ field.descriptionId }>{ description }</Description>
		</Row>
	);
}

/**
 * A setting picked from a few choices that are all on show
 *
 * @param {Object}        props
 * @param {string}        props.setting       the setting key
 * @param {string}        props.label
 * @param {Array<Object>} props.options       the choices as { value, label, description? }
 * @param {*}             [props.description] shown under the choices
 */
export function RadioRow( { setting, label, options, description } ) {
	const field = useField( setting );

	return (
		<Row label={ label }>
			<fieldset aria-describedby={ description ? field.descriptionId : undefined }>
				<legend className="screen-reader-text">
					<span>{ label }</span>
				</legend>
				{ options.map( ( option, index ) => {
					const optionId = `${ field.id }-${ option.value }`;
					const optionDescriptionId = `${ optionId }-description`;

					return (
						<Fragment key={ option.value }>
							{ index > 0 && <br /> }
							<label htmlFor={ optionId }>
								<input
									type="radio"
									id={ optionId }
									name={ field.name }
									value={ option.value }
									checked={ option.value === field.value }
									aria-describedby={ option.description ? optionDescriptionId : undefined }
									onChange={ () => field.setValue( option.value ) }
								/>
								{ ' ' }
								<span>{ option.label }</span>
							</label>
							{ option.description && (
								<>
									<br />
									<span className="description" id={ optionDescriptionId }>{ option.description }</span>
								</>
							) }
						</Fragment>
					);
				} ) }
				<Description id={ field.descriptionId }>{ description }</Description>
			</fieldset>
		</Row>
	);
}
