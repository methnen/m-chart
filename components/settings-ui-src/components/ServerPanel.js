import { useLayoutEffect, useRef } from '@wordpress/element';

/**
 * Shows settings that PHP printed as the content of a tab
 *
 * The printed element is moved in here from where it waited, and back there if the page is ever taken down
 * Both places are inside the settings form, so the fields are posted either way
 * It is moved rather than copied so the scripts and listeners a plugin attached to it keep working
 * A layout effect because the move back has to happen before React takes this element off the page
 *
 * @param {Object}  props
 * @param {Element} props.node the element PHP printed
 */
export default function ServerPanel( { node } ) {
	const ref = useRef( null );

	useLayoutEffect( () => {
		const container = ref.current;
		const home = node.parentNode;

		container.appendChild( node );

		return () => {
			if ( home ) {
				home.appendChild( node );
			}
		};
	}, [ node ] );

	return <div ref={ ref } />;
}
