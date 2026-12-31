import { flushSync, useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, isRTL } from '@wordpress/i18n';
import { SettingsProvider } from '../context/SettingsContext';
import ServerPanel from './ServerPanel';

/**
 * The tab named in the page address, when there is such a tab
 *
 * @param {Array<Object>} tabs
 * @return {string|undefined} the tab's name, the first tab's when the address names none
 */
function tabFromAddress( tabs ) {
	const wanted = new URLSearchParams( window.location.search ).get( 'tab' );

	return tabs.some( ( tab ) => tab.name === wanted ) ? wanted : tabs[ 0 ]?.name;
}

/**
 * The page's address with a tab named in it
 *
 * @param {string} name the tab's name
 * @return {URL} the address
 */
function tabAddress( name ) {
	const url = new URL( window.location.href );

	url.searchParams.set( 'tab', name );

	return url;
}

// A tab's name comes from a plugin and could hold anything, an id can't
function slug( name ) {
	return String( name ).replace( /[^A-Za-z0-9_-]/g, '-' );
}

const tabId = ( name ) => `m-chart-settings-tab-${ slug( name ) }`;
const panelId = ( name ) => `m-chart-settings-panel-${ slug( name ) }`;

/**
 * The M Chart settings page: a tab per group of settings and one button that saves all of them
 *
 * It sits inside the form PHP printed, saving is that form being posted the ordinary way
 * Every tab's fields are on the page the whole time, only the open tab's are on show
 * PHP puts a setting that isn't posted back to its default, so a tab's fields must not leave the form when it closes
 *
 * @param {Object}        props
 * @param {Object}        props.data the page data from PHP
 * @param {Array<Object>} props.tabs the tabs from buildTabs()
 */
export default function SettingsApp( { data, tabs } ) {
	const [ selected, setSelected ] = useState( () => tabFromAddress( tabs ) );
	const tabList = useRef( null );

	// The open tab is kept in the address, the form posts back to it and so the page comes back on the same tab
	const select = useCallback( ( name ) => {
		setSelected( name );

		const url = tabAddress( name );

		if ( url.href !== window.location.href ) {
			window.history.replaceState( window.history.state, '', url );
		}
	}, [] );

	// A field the browser won't accept can be on a tab that isn't open, where the browser has no way to point at it
	// and the save would do nothing at all
	// Open that tab first, right away: the browser looks for the field as soon as this returns
	useEffect( () => {
		const form = tabList.current?.closest( 'form' );

		if ( ! form ) {
			return undefined;
		}

		let reported = false;

		const handleInvalid = ( event ) => {
			// The browser points at the first field it turned down, the ones after it are not a reason to change tab
			if ( reported ) {
				return;
			}

			reported = true;
			setTimeout( () => {
				reported = false;
			}, 0 );

			const panel = event.target.closest?.( '.m-chart-settings-panel' );

			if ( panel?.hidden ) {
				flushSync( () => select( panel.dataset.tab ) );
			}
		};

		// The invalid event doesn't bubble
		form.addEventListener( 'invalid', handleInvalid, true );

		return () => form.removeEventListener( 'invalid', handleInvalid, true );
	}, [ select ] );

	const handleClick = ( event, name ) => {
		// Left to the browser, the link opens the page on that tab in a new tab or window
		if ( event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
			return;
		}

		event.preventDefault();
		select( name );
	};

	// The arrow keys move along the tabs and open the one they land on, Home and End go to the first and last
	const handleKeyDown = ( event ) => {
		const index = tabs.findIndex( ( tab ) => tab.name === selected );
		const forward = isRTL() ? 'ArrowLeft' : 'ArrowRight';
		const backward = isRTL() ? 'ArrowRight' : 'ArrowLeft';
		let next = null;

		if ( forward === event.key ) {
			next = ( index + 1 ) % tabs.length;
		} else if ( backward === event.key ) {
			next = ( index - 1 + tabs.length ) % tabs.length;
		} else if ( 'Home' === event.key ) {
			next = 0;
		} else if ( 'End' === event.key ) {
			next = tabs.length - 1;
		}

		if ( null === next ) {
			return;
		}

		event.preventDefault();
		select( tabs[ next ].name );
		document.getElementById( tabId( tabs[ next ].name ) )?.focus();
	};

	return (
		<SettingsProvider data={ data }>
			{ /* A nav because that is the element WordPress styles these tabs in at phone width, and a nav may be a tab list */ }
			{ /* eslint-disable-next-line jsx-a11y/no-noninteractive-element-to-interactive-role */ }
			<nav ref={ tabList } className="nav-tab-wrapper m-chart-settings-tabs" role="tablist">
				{ tabs.map( ( tab ) => (
					<a
						key={ tab.name }
						id={ tabId( tab.name ) }
						className={ tab.name === selected ? 'nav-tab nav-tab-active' : 'nav-tab' }
						href={ tabAddress( tab.name ).href }
						role="tab"
						aria-selected={ tab.name === selected }
						aria-controls={ panelId( tab.name ) }
						tabIndex={ tab.name === selected ? 0 : -1 }
						onClick={ ( event ) => handleClick( event, tab.name ) }
						onKeyDown={ handleKeyDown }
					>
						{ tab.title }
					</a>
				) ) }
			</nav>
			{ tabs.map( ( tab ) => {
				const Component = tab.Component;

				return (
					<div
						key={ tab.name }
						id={ panelId( tab.name ) }
						className="m-chart-settings-panel"
						role="tabpanel"
						aria-labelledby={ tabId( tab.name ) }
						data-tab={ tab.name }
						hidden={ tab.name !== selected }
					>
						{ Component ? <Component /> : <ServerPanel node={ tab.node } /> }
					</div>
				);
			} ) }
			<p className="submit">
				<input type="submit" name="submit" id="submit" className="button button-primary" value={ __( 'Save Changes', 'm-chart' ) } />
			</p>
		</SettingsProvider>
	);
}
