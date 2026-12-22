import { createContext, useContext, useEffect, useReducer, useRef } from '@wordpress/element';
import { deepClone } from '../utils/deepClone';

const ChartAdminStateContext    = createContext( null );
const ChartAdminDispatchContext = createContext( null );

const { m_chart_admin } = window;

// Set by the provider so code outside the React tree (window.m_chart.setFormEnabled) can dispatch
let dispatchHandle = null;

/**
 * Enable or disable the WordPress Save/Publish buttons from outside the React tree
 * Library plugins that gate submission on their own async work can use this instead of dispatching through a component
 *
 * @param {boolean} enabled
 */
export function setFormEnabled( enabled ) {
	if ( dispatchHandle ) {
		dispatchHandle( { type: 'SET_FORM_ENABLED', payload: !! enabled } );
	}
}

/**
 * Run the raw chart args through the m_chart.chart_args filter
 *
 * Library plugins use the filter to layer their own options onto every preview render (annotations, themes, ...)
 * Core keeps the unfiltered args in baseChartArgs so the filter can be re-run with REAPPLY_CHART_ARGS when a plugin's own state changes
 *
 * @param {Object|null} base   Unfiltered chart args
 * @param {Object}      state  Current context state, for postId and postMeta
 * @param {string}      source 'initial' (PHP seed), 'refresh' (AJAX result) or 'reapply'
 * @return {Object|null} Filtered args, or the base itself when there is no filter to run
 */
function filterChartArgs( base, state, source ) {
	if ( ! base || ! window.wp?.hooks || ! window.wp.hooks.hasFilter( 'm_chart.chart_args' ) ) {
		return base;
	}

	// Filters get a copy, so one that edits the args in place and returns them can't change the stored base
	return window.wp.hooks.applyFilters( 'm_chart.chart_args', deepClone( base ), {
		postId:   state.postId,
		postMeta: state.postMeta,
		source,
	} );
}

// Handler count for m_chart.chart_args, so the mount-time reapply only runs when a filter arrived after the lazy init
function chartArgsFilterCount() {
	return window.wp?.hooks ? Number( window.wp.hooks.hasFilter( 'm_chart.chart_args' ) ) || 0 : 0;
}

/**
 * Lazy useReducer initialiser, runs at mount rather than module load so filters registered by scripts that ran in between apply to the PHP seed
 *
 * @param {Object} seed initialState
 * @return {Object} The seed with baseChartArgs set and chartArgs filtered
 */
export function initChartAdminState( seed ) {
	return {
		...seed,
		baseChartArgs: seed.chartArgs,
		chartArgs:     filterChartArgs( seed.chartArgs, seed, 'initial' ),
	};
}

/**
 * Initial state populated from the PHP-localised window.m_chart_admin object
 *
 * post_meta contains all chart meta fields except 'data' (spreadsheetData holds that)
 * Fields mirror the PHP $chart_meta_fields defaults in class-m-chart.php
 */

// Stable sheet IDs — never change once a sheet is created, survive deletion of siblings
const initialSheetCount = ( m_chart_admin.spreadsheet_data || [ [] ] ).length;
const initialSheetIds   = Array.from( { length: initialSheetCount }, ( _, i ) => i );

const initialState = {
	slug:             m_chart_admin.slug,
	postId:           m_chart_admin.post_id,
	nonce:            m_chart_admin.nonce,
	ajaxUrl:          m_chart_admin.ajax_url,
	library:          m_chart_admin.library,
	performance:      m_chart_admin.performance,
	imageSupport:     m_chart_admin.image_support,
	imageMultiplier:  m_chart_admin.image_multiplier,
	imageWidth:       m_chart_admin.image_width,
	csvDelimiters:    m_chart_admin.csv_delimiters || { ',': 'Comma' },
	defaultDelimiter: m_chart_admin.default_delimiter || ',',

	// Chart meta fields (type, theme, height, parse_in, labels, legend, etc.)
	postMeta: m_chart_admin.post_meta,

	// Array of 2D arrays, one per sheet (matches Jspreadsheet's getData() format)
	spreadsheetData: m_chart_admin.spreadsheet_data,

	// Array of human-readable names for each sheet tab
	setNames: m_chart_admin.set_names || [],

	// Stable IDs for each sheet — used as React keys to avoid spurious remounts
	sheetIds: initialSheetIds,

	// Counter for the next sheet ID to assign
	nextSheetId: initialSheetCount,

	// ID of the most recently added sheet — SheetTab uses this to auto-enter rename mode
	newSheetId: null,

	// Index of the currently active sheet tab
	activeSheet: 0,

	// Chart.js args object as rendered — seeded from PHP on load, updated by useChartRefresh, filtered through m_chart.chart_args
	chartArgs: m_chart_admin.chart_args || null,

	// The same args before the m_chart.chart_args filter, kept so REAPPLY_CHART_ARGS can re-run it
	baseChartArgs: m_chart_admin.chart_args || null,

	// True while waiting for ajax_get_chart_args to respond
	isRefreshing: false,

	// Controls whether the WordPress Save/Publish buttons are enabled
	formEnabled: false,

	// True when the user clicked Save/Update while the chart was still refreshing
	pendingSubmit: false,

	// True when an extension (e.g. Google Sheets) has taken over the data source
	// Puts the spreadsheet UI into read-only mode and disables tab add/rename/delete
	sheetEditingDisabled: false,

	// Static config from PHP — library-specific options for the settings form
	typeOptions:     m_chart_admin.type_options       || [],
	typeOptionNames: m_chart_admin.type_option_names  || {},
	themes:          m_chart_admin.themes             || [],
	unitTerms:       m_chart_admin.unit_terms         || [],
	imageUrl:        m_chart_admin.image_url          || '',

	// Per type capabilities (see M_Chart_Chartjs::get_type_traits()), the native Chart.js type map,
	// the types that show the sheet tab bar, and the chart height range
	typeTraits:      m_chart_admin.type_traits        || {},
	chartTypes:      m_chart_admin.chart_types        || {},
	multiSheetTypes: m_chart_admin.multi_sheet_types  || [],
	heightRange:     m_chart_admin.height_range       || { min: 300, max: 1500 },

	// AI descriptions: whether the site can generate them, the instructions the chart is described with (its own, or the
	// Extra Instructions setting), the name of the model they are for, and what the queue said if it failed to write a
	// description for this chart
	ai: {
		available:    !! m_chart_admin.ai?.available,
		instructions: m_chart_admin.ai?.instructions || '',
		model:        m_chart_admin.ai?.model || '',
		error:        m_chart_admin.ai?.error || '',
	},
};

export function reducer( state, action ) {
	switch ( action.type ) {
		case 'SET_POST_META':
			return {
				...state,
				postMeta: { ...state.postMeta, ...action.payload },
			};

		case 'SET_SHEET_DATA': {
			const spreadsheetData = [ ...state.spreadsheetData ];
			spreadsheetData[ action.payload.index ] = action.payload.data;
			// Disable form immediately so a submit during the refresh window is gated
			return { ...state, spreadsheetData, formEnabled: false };
		}

		case 'ADD_SHEET': {
			const setNames        = [ ...state.setNames, action.payload.name || '' ];
			const spreadsheetData = [ ...state.spreadsheetData, [ [ '' ] ] ];
			const sheetIds        = [ ...state.sheetIds, state.nextSheetId ];
			return {
				...state,
				setNames,
				spreadsheetData,
				sheetIds,
				nextSheetId: state.nextSheetId + 1,
				activeSheet: spreadsheetData.length - 1,
				newSheetId:  state.nextSheetId,
			};
		}

		case 'CLEAR_NEW_SHEET_ID':
			return { ...state, newSheetId: null };

		// Swap every sheet in one step, e.g. when an external data source delivers a fresh set of tables
		// Fresh sheet ids make every Jspreadsheet remount exactly once, no rename mode is entered
		case 'REPLACE_SHEETS': {
			const sets      = Array.isArray( action.payload?.sets ) && action.payload.sets.length ? action.payload.sets : [ [ [ '' ] ] ];
			const names     = Array.isArray( action.payload?.setNames ) ? action.payload.setNames : [];
			const setNames  = sets.map( ( _, i ) => names[ i ] ?? '' );
			const sheetIds  = sets.map( ( _, i ) => state.nextSheetId + i );
			const requested = Number.isInteger( action.payload?.activeSheet ) ? action.payload.activeSheet : 0;

			return {
				...state,
				spreadsheetData: sets,
				setNames,
				sheetIds,
				nextSheetId: state.nextSheetId + sets.length,
				activeSheet: Math.min( Math.max( requested, 0 ), sets.length - 1 ),
				newSheetId:  null,
				// New data means a refresh is coming, gate submission until it lands
				formEnabled: false,
			};
		}

		case 'DELETE_SHEET': {
			if ( state.spreadsheetData.length <= 1 ) {
				return state;
			}
			const idx             = action.payload.index;
			const spreadsheetData = state.spreadsheetData.filter( ( _, i ) => i !== idx );
			const setNames        = state.setNames.filter( ( _, i ) => i !== idx );
			const sheetIds        = state.sheetIds.filter( ( _, i ) => i !== idx );

			// The active sheet stays the same sheet, so its index moves down when a sheet before it is deleted
			// When the active sheet itself is deleted the one before it takes over, or the next one if it was the first
			const shifted     = idx <= state.activeSheet ? state.activeSheet - 1 : state.activeSheet;
			const activeSheet = Math.min( Math.max( shifted, 0 ), spreadsheetData.length - 1 );

			return { ...state, spreadsheetData, setNames, sheetIds, activeSheet };
		}

		case 'RENAME_SHEET': {
			const setNames = [ ...state.setNames ];
			setNames[ action.payload.index ] = action.payload.name;
			return { ...state, setNames };
		}

		case 'SET_ACTIVE_SHEET':
			return { ...state, activeSheet: action.payload };

		case 'SET_CHART_ARGS': {
			const baseChartArgs = action.payload;
			const chartArgs     = filterChartArgs( baseChartArgs, state, action.source || 'refresh' );

			return { ...state, baseChartArgs, chartArgs };
		}

		case 'REAPPLY_CHART_ARGS': {
			const chartArgs = filterChartArgs( state.baseChartArgs, state, action.source || 'reapply' );

			// Nothing changed the args, so don't hand the preview a new object to re-render
			if ( chartArgs === state.chartArgs ) {
				return state;
			}

			// New args mean a render and an image capture are coming, gate Save until they land (same as SET_SHEET_DATA)
			return { ...state, chartArgs, formEnabled: false };
		}

		case 'SET_REFRESHING':
			return { ...state, isRefreshing: action.payload };

		case 'SET_FORM_ENABLED':
			return { ...state, formEnabled: action.payload };

		case 'SET_PENDING_SUBMIT':
			return { ...state, pendingSubmit: action.payload };

		case 'SET_SHEET_EDITING_DISABLED':
			return { ...state, sheetEditingDisabled: action.payload };

		case 'SET_SUBTITLE':
			return {
				...state,
				postMeta: { ...state.postMeta, subtitle: action.payload },
			};

		default:
			return state;
	}
}

export function ChartAdminProvider( { children } ) {
	const [ state, dispatch ] = useReducer( reducer, initialState, initChartAdminState );

	dispatchHandle = dispatch;

	// Filters registered between the lazy init and this effect still get a go at the PHP seeded args
	const filtersAtInit = useRef( chartArgsFilterCount() );

	useEffect( () => {
		if ( chartArgsFilterCount() !== filtersAtInit.current ) {
			dispatch( { type: 'REAPPLY_CHART_ARGS', source: 'initial' } );
		}

		return () => {
			dispatchHandle = null;
		};
	}, [] );

	// m_chart.form_enabled / m_chart.form_disabled fire once per change of formEnabled, wherever the dispatch came from
	// Skipped on mount so the initial disabled state doesn't announce itself
	const { formEnabled, postId } = state;
	const isFirstFormEffect       = useRef( true );

	useEffect( () => {
		if ( isFirstFormEffect.current ) {
			isFirstFormEffect.current = false;

			return;
		}

		if ( window.wp?.hooks ) {
			window.wp.hooks.doAction( formEnabled ? 'm_chart.form_enabled' : 'm_chart.form_disabled', postId );
		}
	}, [ formEnabled, postId ] );

	return (
		<ChartAdminDispatchContext.Provider value={ dispatch }>
			<ChartAdminStateContext.Provider value={ state }>
				{ children }
			</ChartAdminStateContext.Provider>
		</ChartAdminDispatchContext.Provider>
	);
}

/**
 * Convenience hook — returns { state, dispatch } from the nearest provider
 */
export function useChartAdmin() {
	const state    = useContext( ChartAdminStateContext );
	const dispatch = useContext( ChartAdminDispatchContext );

	if ( ! state ) {
		throw new Error( 'useChartAdmin must be used within a ChartAdminProvider' );
	}

	return { state, dispatch };
}

/**
 * Dispatch-only hook — subscribes only to the dispatch context
 * Components using this hook will not re-render on state changes
 */
export function useChartDispatch() {
	const dispatch = useContext( ChartAdminDispatchContext );

	if ( ! dispatch ) {
		throw new Error( 'useChartDispatch must be used within a ChartAdminProvider' );
	}

	return dispatch;
}
