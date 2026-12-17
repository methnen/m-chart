import { createContext, useCallback, useContext, useMemo, useState } from '@wordpress/element';

const SettingsContext = createContext( null );

/**
 * Holds the settings as they stand on the page, shared by every tab
 *
 * @param {Object} props
 * @param {Object} props.data     the page data from PHP
 * @param {Object} props.children
 */
export function SettingsProvider( { data, children } ) {
	const [ settings, setSettings ] = useState( () => ( { ...( data.settings || {} ) } ) );

	const setSetting = useCallback( ( key, value ) => {
		setSettings( ( previous ) => ( { ...previous, [ key ]: value } ) );
	}, [] );

	const value = useMemo( () => ( { settings, setSetting, data } ), [ settings, setSetting, data ] );

	return (
		<SettingsContext.Provider value={ value }>
			{ children }
		</SettingsContext.Provider>
	);
}

/**
 * The settings, a setter for one of them, and the page data from PHP
 *
 * @return {{settings: Object, setSetting: Function, data: Object}} setSetting takes a key and its new value
 */
export function useSettings() {
	return useContext( SettingsContext );
}
