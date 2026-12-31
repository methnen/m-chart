/**
 * Make a textarea as tall as what it holds
 *
 * Its rows attribute is the least it gets: left to itself a textarea is as tall as its rows, and what it holds can only add to that
 *
 * @param {HTMLTextAreaElement|null} textarea the field
 */
export function fitTextarea( textarea ) {
	if ( ! textarea ) {
		return;
	}

	const parent    = textarea.parentElement;
	const minHeight = parent?.style.minHeight;

	// The field is let go to its rows to find out how tall its text is
	// What it sits in keeps its height meanwhile, a page that got shorter for a moment would scroll
	if ( parent ) {
		parent.style.minHeight = `${ parent.offsetHeight }px`;
	}

	textarea.style.height = 'auto';

	const height = textarea.scrollHeight;

	// A field that isn't laid out has no height to read, in a closed meta box for one
	// It stays with its rows until it is shown
	if ( height > 0 ) {
		// scrollHeight leaves the borders out, the height being set counts them
		textarea.style.height = `${ height + textarea.offsetHeight - textarea.clientHeight }px`;
	}

	if ( parent ) {
		parent.style.minHeight = minHeight;
	}
}

/**
 * Keep a textarea as tall as what it holds, as it is typed in and as its width changes
 *
 * A value set from code fires no event, fitTextarea() is called after one
 *
 * @param {HTMLTextAreaElement|null} textarea the field
 * @return {Function|undefined} puts the field back the way it was, nothing when there is no field
 */
export function autosizeTextarea( textarea ) {
	if ( ! textarea ) {
		return undefined;
	}

	const fit = () => fitTextarea( textarea );

	const { overflowY, resize } = textarea.style;

	// The field does the sizing now: no scrollbar for a moment while a line is added, and no handle to drag it to a height it won't keep
	textarea.style.overflowY = 'hidden';
	textarea.style.resize    = 'none';

	fit();

	textarea.addEventListener( 'input', fit );

	let observer;
	let width = textarea.offsetWidth;

	// A wider or narrower field wraps its text differently
	// This is also what sizes a field that was in a closed meta box once the box is opened
	if ( 'undefined' !== typeof ResizeObserver ) {
		observer = new ResizeObserver( () => {
			// The height changing is this function's own doing
			if ( textarea.offsetWidth === width ) {
				return;
			}

			width = textarea.offsetWidth;

			fit();
		} );

		observer.observe( textarea );
	}

	return () => {
		textarea.removeEventListener( 'input', fit );
		observer?.disconnect();

		textarea.style.height    = '';
		textarea.style.overflowY = overflowY;
		textarea.style.resize    = resize;
	};
}
