import { Button, TextareaControl } from '@wordpress/components';
import { useState, useRef, useEffect, useLayoutEffect } from '@wordpress/element';
import { speak } from '@wordpress/a11y';
import { __, sprintf } from '@wordpress/i18n';
import { useChartAdmin } from '../context/ChartAdminContext';
import { sparkles } from '../icons';
import { autosizeTextarea, fitTextarea } from '../utils/autosizeTextarea';
import { buildChartRequestBody } from '../utils/buildChartRequestBody';

/**
 * Asks the site's AI model to describe the chart and puts the answer in the excerpt field
 *
 * Rendered under WordPress' own excerpt textarea, which stays a plain form field that saves with the post
 * The chart is sent as it stands in the editor, so the description matches what is on screen and not what was last saved
 * Nothing is saved here, the author reads the text, changes what they like and saves the chart as usual
 *
 * The instructions for the model are out of sight until the author asks to edit them
 * The field starts out holding the chart's own instructions, or the Extra Instructions from M Chart's settings when it has none,
 * and is sent whole with each request, so what it holds is what the description is written with
 * Once changed it carries a name and is saved with the chart, left alone it posts nothing and the chart keeps what it had
 *
 * The excerpt field and the instructions field are as tall as what they hold, and never under their three rows
 *
 * Renders nothing when the site has no AI provider set up, the excerpt field is sized to what it holds all the same
 */
export default function DescriptionGenerator() {
	const { state } = useChartAdmin();
	const { ai, postId, nonce, ajaxUrl, library, postMeta, spreadsheetData, setNames } = state;

	const [ isGenerating, setIsGenerating ] = useState( false );
	// How wide the Generate button was when it was pressed, 0 when that isn't known
	const [ heldWidth,    setHeldWidth    ] = useState( 0 );
	// The instructions the chart had when the screen loaded
	const [ savedInstructions ] = useState( () => String( ai.instructions ?? '' ) );
	const [ instructions, setInstructions ] = useState( savedInstructions );
	const [ isEditing,    setIsEditing    ] = useState( false );
	const [ hasText,      setHasText      ] = useState( false );
	// What the queue said when it failed to write a description for this chart, shown until a new one is asked for
	const [ error,        setError        ] = useState( ai.error );

	const abortRef     = useRef( null );
	const isMountedRef = useRef( true );
	const fieldRef     = useRef( null );
	const actionsRef   = useRef( null );
	const textareaRef  = useRef( null );
	const generateRef  = useRef( null );
	// Where the Generate button was when the author asked for the instructions field
	const movedFromRef = useRef( null );

	// The excerpt field belongs to WordPress, it is read and written as the DOM element it is
	const getField = () => document.getElementById( 'excerpt' );

	useEffect( () => {
		const field = getField();

		if ( ! field ) {
			return undefined;
		}

		setHasText( '' !== field.value.trim() );

		function handleInput() {
			setHasText( '' !== field.value.trim() );
		}

		field.addEventListener( 'input', handleInput );

		return () => field.removeEventListener( 'input', handleInput );
	}, [] );

	// The excerpt field grows and shrinks with the description
	useLayoutEffect( () => autosizeTextarea( getField() ), [] );

	// The Generate button sits inside the instructions field, what is typed has to stop short of it
	// How wide it is depends on what it says and on the language, so it is measured and handed to the stylesheet
	useEffect( () => {
		const actions = actionsRef.current;

		if ( ! actions || 'undefined' === typeof ResizeObserver ) {
			return undefined;
		}

		const observer = new ResizeObserver( () => {
			fieldRef.current?.style.setProperty( '--m-chart-description-actions-width', `${ actions.offsetWidth }px` );

			// With more or less room next to the buttons the instructions wrap differently
			fitTextarea( textareaRef.current );
		} );

		observer.observe( actions );

		return () => observer.disconnect();
	}, [] );

	// Opening the instructions field takes the Generate button from beside the Edit button to the field's top right corner
	// It is shown travelling there, a button that jumped would look like one that went away and another that turned up
	useLayoutEffect( () => {
		if ( ! isEditing ) {
			return;
		}

		const textarea = textareaRef.current;
		const button   = generateRef.current;
		const from     = movedFromRef.current;

		movedFromRef.current = null;

		// What is typed has to stop short of the buttons from the first frame on
		if ( actionsRef.current ) {
			fieldRef.current?.style.setProperty( '--m-chart-description-actions-width', `${ actionsRef.current.offsetWidth }px` );
		}

		// The author asked to edit, so that is where they are put, at the end of what is there
		if ( textarea ) {
			textarea.focus();
			textarea.setSelectionRange( textarea.value.length, textarea.value.length );
		}

		if ( ! from || ! button?.animate || window.matchMedia?.( '(prefers-reduced-motion: reduce)' ).matches ) {
			return;
		}

		const to = button.getBoundingClientRect();

		button.animate(
			[
				{ transform: `translate( ${ from.left - to.left }px, ${ from.top - to.top }px )` },
				{ transform: 'none' },
			],
			{ duration: 220, easing: 'ease-out' }
		);
	}, [ isEditing ] );

	// The instructions field grows and shrinks with what is typed
	// After the effect above, which is what tells the field how much room the buttons take
	useLayoutEffect( () => ( isEditing ? autosizeTextarea( textareaRef.current ) : undefined ), [ isEditing ] );

	// A request still running when the editor goes away is dropped
	useEffect( () => () => {
		isMountedRef.current = false;
		abortRef.current?.abort();
	}, [] );

	if ( ! ai.available ) {
		return null;
	}

	function fail( message ) {
		setError( message );
		speak( message, 'assertive' );
	}

	async function handleGenerate( e ) {
		e.preventDefault();

		const field = getField();

		if ( ! field || isGenerating ) {
			return;
		}

		abortRef.current = new AbortController();

		// The button says less while it works and keeps its width meanwhile
		// A button that got narrower would have the instructions next to it wrap differently for a few seconds
		// To the fraction of a pixel, a width rounded up would nudge the button
		setHeldWidth( generateRef.current?.getBoundingClientRect().width || 0 );
		setIsGenerating( true );
		setError( '' );
		speak( __( 'Generating description', 'm-chart' ) );

		let body = buildChartRequestBody( {
			postId,
			nonce,
			library,
			// The title is WordPress' own field and isn't part of the editor's state
			title: document.getElementById( 'title' )?.value || '',
			postMeta,
			spreadsheetData,
			setNames,
		} );

		// A plugin can send along what its own part of the editor holds and the chart's meta doesn't (unsaved annotations, say)
		// It adds its fields to the body it is handed, PHP reads them in a m_chart_ai_chart_facts filter
		if ( window.wp?.hooks ) {
			const filtered = window.wp.hooks.applyFilters( 'm_chart.description_request_body', body, { postId, postMeta } );

			// Anything else handed back can't be sent, the chart is described without the plugin's part
			if ( filtered instanceof URLSearchParams ) {
				body = filtered;
			}
		}

		body.append( 'instructions', instructions );

		// The answer replaces what the excerpt field holds, anything typed there meanwhile would be gone with no undo
		// Read only and not disabled, a chart saved while a description is being written still posts the field
		const wasReadOnly = field.readOnly;

		field.readOnly = true;

		try {
			const response = await fetch( `${ ajaxUrl }?action=m_chart_generate_description`, {
				method: 'POST',
				body,
				signal: abortRef.current.signal,
			} );

			const json = await response.json();

			if ( ! isMountedRef.current ) {
				return;
			}

			if ( ! json.success || 'string' !== typeof json.data?.description ) {
				fail( 'string' === typeof json.data && '' !== json.data ? json.data : __( 'The description could not be generated', 'm-chart' ) );

				return;
			}

			field.value = json.data.description;

			fitTextarea( field );
			setHasText( true );
			speak( __( 'Description generated and placed in the excerpt field', 'm-chart' ) );
		} catch ( err ) {
			if ( 'AbortError' !== err.name && isMountedRef.current ) {
				/* translators: %s: the underlying error message */
				fail( sprintf( __( 'The description could not be generated: %s', 'm-chart' ), err.message ) );
			}
		} finally {
			// The field is WordPress' and outlives the editor, it is handed back whichever way the request ended
			field.readOnly = wasReadOnly;

			if ( isMountedRef.current ) {
				setIsGenerating( false );
			}
		}
	}

	function handleEdit( e ) {
		e.preventDefault();

		movedFromRef.current = generateRef.current?.getBoundingClientRect() ?? null;

		setIsEditing( true );
	}

	let generateLabel = hasText ? __( 'Regenerate Description', 'm-chart' ) : __( 'Generate Description', 'm-chart' );

	// The button says that a description is on its way, and the stars on it twinkle meanwhile
	if ( isGenerating ) {
		generateLabel = __( 'Generating…', 'm-chart' );
	}

	return (
		<div
			id="m-chart-description"
			className={ isEditing ? 'is-editing' : undefined }
			role="group"
			aria-label={ __( 'Generate a description with AI', 'm-chart' ) }
		>
			<div className="field" ref={ fieldRef }>
				{ isEditing && (
					<TextareaControl
						__nextHasNoMarginBottom
						ref={ textareaRef }
						className="instructions"
						label={ __( 'AI Model Instructions', 'm-chart' ) }
						help={ sprintf(
							/* translators: %s: the name of an AI model, or "the AI model" when it isn't known */
							__( 'Additional instructions for %s when generating the description (e.g. focus on the last five years)', 'm-chart' ),
							ai.model || __( 'the AI model', 'm-chart' )
						) }
						value={ instructions }
						rows={ 3 }
						maxLength={ ai.limits?.instructions }
						// Saved with the chart once changed, a field with no name posts nothing and the chart keeps what it had
						name={ instructions !== savedInstructions ? 'm-chart[ai_instructions]' : undefined }
						// Not disabled, a chart saved while a description is being written would lose what the field holds
						readOnly={ isGenerating }
						onChange={ setInstructions }
					/>
				) }
				<div className="actions" ref={ actionsRef }>
					{ /* The Generate button is the same element whichever way the buttons are laid out, so it can be shown moving */ }
					{ ! isEditing && (
						<Button
							variant="tertiary"
							className="edit"
							onClick={ handleEdit }
						>
							{ __( 'Edit AI Model Instructions', 'm-chart' ) }
						</Button>
					) }
					<Button
						ref={ generateRef }
						variant="secondary"
						className={ isGenerating ? 'generate is-generating' : 'generate' }
						icon={ sparkles }
						style={ isGenerating && heldWidth > 0 ? { minWidth: `${ heldWidth }px` } : undefined }
						onClick={ handleGenerate }
						disabled={ isGenerating }
						accessibleWhenDisabled
					>
						{ generateLabel }
					</Button>
				</div>
			</div>
			{ error && ! isGenerating && (
				<p className="error" role="alert">{ error }</p>
			) }
		</div>
	);
}
