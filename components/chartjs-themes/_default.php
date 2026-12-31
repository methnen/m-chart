<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Theme Name: M Chart
 */

return array(
	'colors' => array(
		'#0f64ab', // Dark Blue
		'#3b93c3', // Medium Blue
		'#8ec3de', // Light Blue
		'#47494b', // Gray
		'#f6a382', // Peach
		'#d75f4c', // Coral
		'#b31529', // Red
	),
	// No points of its own: the point styles are M_Chart_Chartjs::get_points_defaults(), hover and hit targets included
);