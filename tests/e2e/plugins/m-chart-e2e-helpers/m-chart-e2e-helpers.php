<?php
/**
 * Plugin Name: M Chart E2E Helpers
 * Description: Stands in for an AI provider and for a plugin that adds its own settings, on the wp-env tests site only. Not part of the plugin and never shipped.
 * Version: 1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The tests site has no connector set up, this is what makes the description UI appear
add_filter( 'm_chart_ai_available', '__return_true' );

// The models the Preferred Model setting offers, as two providers would
add_filter( 'm_chart_ai_models', static function () {
	return [
		[
			'provider' => 'helper-one',
			'label'    => 'Helper One',
			'models'   => [
				'helper-large' => 'Helper Large',
				'helper-small' => 'Helper Small',
			],
		],
		[
			'provider' => 'helper-two',
			'label'    => 'Helper Two',
			'models'   => [ 'vendor/helper-chat:1' => 'Helper Chat' ],
		],
	];
} );

/**
 * Answer in place of a model
 *
 * The answer is built from what was asked, so a test can tell that the chart on screen (and not the saved one) was sent
 * A chart whose title holds [ai-fails] gets the error of a rate limited provider
 * The site is shared by every test running in parallel, so the behaviour is keyed off the chart and never off a setting
 */
add_filter( 'm_chart_ai_pre_description', static function ( $description, $facts, $args ) {
	if ( false !== strpos( (string) $facts['title'], '[ai-fails]' ) ) {
		return new WP_Error( 'prompt_client_error', 'Rate limit exceeded', [ 'status' => 429 ] );
	}

	$answer = sprintf(
		'Canned description of the %s chart "%s" with %d values.',
		strtolower( (string) $facts['type_name'] ),
		$facts['title'],
		$facts['counts']['values']
	);

	if ( ! empty( $args['instructions'] ) ) {
		$answer .= ' Asked to: ' . $args['instructions'];
	}

	return $answer;
}, 10, 3 );

/**
 * Two settings of this plugin's own on the M Chart settings page, added the two ways another plugin can
 *
 * One through a tab registered with m_chart_settings_tabs, one printed through the older m_chart_settings_admin action,
 * which the page turns into a tab named after its heading
 */
add_filter( 'm_chart_default_settings', static function ( $settings ) {
	$settings['e2e_tab_note']     = '';
	$settings['e2e_section_note'] = '';

	return $settings;
} );

add_filter( 'm_chart_settings_tabs', static function ( $tabs ) {
	$tabs['e2e'] = [
		'title'    => 'Helper Tab',
		'order'    => 40,
		'callback' => static function () {
			$name = m_chart()->admin()->get_field_name( 'e2e_tab_note' );
			?>
			<table class="form-table">
				<tbody>
					<tr>
						<th scope="row"><label for="e2e-tab-note">Tab note</label></th>
						<td><input type="text" id="e2e-tab-note" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( m_chart()->get_settings( 'e2e_tab_note' ) ); ?>" /></td>
					</tr>
				</tbody>
			</table>
			<?php
		},
	];

	return $tabs;
} );

add_action( 'm_chart_settings_admin', static function () {
	$name = m_chart()->admin()->get_field_name( 'e2e_section_note' );
	?>
	<h2>Helper Section</h2>
	<table class="form-table">
		<tbody>
			<tr>
				<th scope="row"><label for="e2e-section-note">Section note</label></th>
				<td><input type="text" id="e2e-section-note" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( m_chart()->get_settings( 'e2e_section_note' ) ); ?>" /></td>
			</tr>
		</tbody>
	</table>
	<?php
} );
