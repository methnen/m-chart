// Draws the markup of WordPress' own badge (components-badge) rather than loading @wordpress/components for it
// This page is otherwise plain WordPress form fields, and the Badge export isn't in every WordPress version M Chart supports
// The styles are in _settings.scss, this page doesn't load the stylesheet WordPress keeps its own in

const ICONS = {
	info: 'M5.5 12a6.5 6.5 0 1 0 13 0 6.5 6.5 0 0 0-13 0ZM12 4a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm.75 4v1.5h-1.5V8h1.5Zm0 8v-5h-1.5v5h1.5Z',
	warning: 'M5.5 12a6.5 6.5 0 1 0 13 0 6.5 6.5 0 0 0-13 0ZM12 4a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm-.75 12v-1.5h1.5V16h-1.5Zm0-8v5h1.5V8h-1.5Z',
};

/**
 * A short note set apart from the text around it
 *
 * Anything else passed is put on the badge, e.g. an id
 *
 * @param {Object} props
 * @param {string} [props.intent]    what kind of note it is, 'info' gets an icon and a blue tint, 'warning' an icon and a yellow one
 * @param {string} [props.className]
 * @param {*}      props.children    the words
 */
export default function Badge( { intent = 'default', className, children, ...rest } ) {
	const icon = ICONS[ intent ];
	const classes = [ 'components-badge', `is-${ intent }`, icon ? 'has-icon' : '', className ].filter( Boolean ).join( ' ' );

	return (
		<span className={ classes } { ...rest }>
			<span className="components-badge__flex-wrapper">
				{ icon && (
					<svg
						xmlns="http://www.w3.org/2000/svg"
						viewBox="0 0 24 24"
						width="16"
						height="16"
						fill="currentColor"
						className="components-badge__icon"
						aria-hidden="true"
						focusable="false"
					>
						<path fillRule="evenodd" clipRule="evenodd" d={ icon } />
					</svg>
				) }
				<span className="components-badge__content">{ children }</span>
			</span>
		</span>
	);
}
