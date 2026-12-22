<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Theme Name: Color Blind Safe
 *
 * Colors: Okabe & Ito color-blind safe qualitative palette
 * Source: https://jfly.uni-koeln.de/color/
 */

return array(
	'colors' => array(
		'#000000', // Black
		'#e69f00', // Orange
		'#56b4e9', // Sky Blue
		'#009e73', // Bluish Green
		'#f0e442', // Yellow
		'#0072b2', // Blue
		'#d55e00', // Vermillion
		'#cc79a7', // Reddish Purple
	),
	// No points of its own: the point styles are M_Chart_Chartjs::get_points_defaults(), hover and hit targets included
);
