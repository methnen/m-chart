import { SVG, Path } from '@wordpress/primitives';

export const circlePlus = (
	<SVG xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640">
		<Path d="M320 96C443.7 96 544 196.3 544 320C544 443.7 443.7 544 320 544C196.3 544 96 443.7 96 320C96 196.3 196.3 96 320 96zM320 576C461.4 576 576 461.4 576 320C576 178.6 461.4 64 320 64C178.6 64 64 178.6 64 320C64 461.4 178.6 576 320 576zM304 416C304 424.8 311.2 432 320 432C328.8 432 336 424.8 336 416L336 336L416 336C424.8 336 432 328.8 432 320C432 311.2 424.8 304 416 304L336 304L336 224C336 215.2 328.8 208 320 208C311.2 208 304 215.2 304 224L304 304L224 304C215.2 304 208 311.2 208 320C208 328.8 215.2 336 224 336L304 336L304 416z" />
	</SVG>
);

export const circleX = (
	<SVG xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640">
		<Path d="M320 96C443.7 96 544 196.3 544 320C544 443.7 443.7 544 320 544C196.3 544 96 443.7 96 320C96 196.3 196.3 96 320 96zM320 576C461.4 576 576 461.4 576 320C576 178.6 461.4 64 320 64C178.6 64 64 178.6 64 320C64 461.4 178.6 576 320 576zM268.5 230C263 223.1 252.9 222 246 227.5C239.1 233 238 243.1 243.5 250L299.5 320L243.5 390C238 396.9 239.1 407 246 412.5C252.9 418 263 416.9 268.5 410L320 345.6L371.5 410C377 416.9 387.1 418 394 412.5C400.9 407 402 396.9 396.5 390L340.5 320L396.5 250C402 243.1 400.9 233 394 227.5C387.1 222 377 223.1 371.5 230L320 294.4L268.5 230z" />
	</SVG>
);

/**
 * The outline of a four pointed star, its sides drawn in towards the middle
 *
 * @param {number} cx     the centre, across
 * @param {number} cy     the centre, down
 * @param {number} radius from the centre to a point
 * @return {string} path data
 */
function star( cx, cy, radius ) {
	// How far from the centre the sides turn, at the centre itself the star would be a cross of hairlines
	const turn = radius * 0.2;

	return `M${ cx } ${ cy - radius }`
		+ `Q${ cx + turn } ${ cy - turn } ${ cx + radius } ${ cy }`
		+ `Q${ cx + turn } ${ cy + turn } ${ cx } ${ cy + radius }`
		+ `Q${ cx - turn } ${ cy + turn } ${ cx - radius } ${ cy }`
		+ `Q${ cx - turn } ${ cy - turn } ${ cx } ${ cy - radius }Z`;
}

// Drawn for M Chart: a large star and two small ones, each a path of its own so they can be animated apart
export const sparkles = (
	<SVG xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
		<Path className="sparkle sparkle-1" d={ star( 9.5, 13.5, 7.5 ) } />
		<Path className="sparkle sparkle-2" d={ star( 18, 6, 4 ) } />
		<Path className="sparkle sparkle-3" d={ star( 18.5, 18.5, 3 ) } />
	</SVG>
);
