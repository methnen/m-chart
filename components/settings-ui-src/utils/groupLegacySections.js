/**
 * Whether a node is something a person would see, as opposed to the whitespace and comments between sections
 *
 * @param {Node} node
 * @return {boolean} true for an element or for text that isn't only whitespace
 */
function hasContent( node ) {
	if ( Node.ELEMENT_NODE === node.nodeType ) {
		return ! [ 'SCRIPT', 'STYLE' ].includes( node.tagName );
	}

	return Node.TEXT_NODE === node.nodeType && '' !== node.textContent.trim();
}

/**
 * Split what plugins printed through the m_chart_settings_admin action into one panel per section
 *
 * Those plugins print a heading and then their fields, so each top level h2 starts a section named after it
 * The heading itself is hidden, the tab says the same thing
 * Anything printed ahead of the first heading is gathered into a section with the fallback title
 * Nodes are moved, never copied, so scripts that already ran keep hold of the elements they found
 *
 * @param {Element|null} legacy        the element holding the printed output
 * @param {string}       fallbackTitle the title for output that has no heading of its own
 * @return {Array<{title: string, node: Element}>} the sections, in the order they were printed
 */
export function groupLegacySections( legacy, fallbackTitle ) {
	if ( ! legacy ) {
		return [];
	}

	const groups = [];
	let current = null;

	Array.from( legacy.childNodes ).forEach( ( child ) => {
		const isHeading = Node.ELEMENT_NODE === child.nodeType && 'H2' === child.tagName;

		if ( isHeading || ! current ) {
			current = {
				title: isHeading ? child.textContent.trim() : '',
				nodes: [],
				filled: false,
			};

			groups.push( current );
		}

		if ( isHeading ) {
			child.hidden = true;
		} else if ( hasContent( child ) ) {
			current.filled = true;
		}

		current.nodes.push( child );
	} );

	return groups
		.filter( ( group ) => group.filled )
		.map( ( group ) => {
			const node = document.createElement( 'div' );

			node.className = 'm-chart-settings-server-panel';
			group.nodes.forEach( ( child ) => node.appendChild( child ) );
			legacy.parentNode.insertBefore( node, legacy );

			return { title: group.title || fallbackTitle, node };
		} );
}
