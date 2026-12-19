<?php
/**
 * Integration tests for where the plugin's admin stylesheets are printed: after WordPress' own
 *
 * Some of the plugin's rules weigh the same as a rule of WordPress' and only win by coming later,
 * the Data box's `.inside` against `#poststuff .inside` in edit.css is one
 * The plugin queues its styles on current_screen, before WordPress has queued any of its own
 * Up to 7.1 that made no difference, WordPress combined its styles into one request that was always printed first
 * Since 7.2 every stylesheet is printed in the order it was queued, so the order has to be asked for
 *
 * The chart editor is built from WordPress' components, whose stylesheet WordPress queues later still (with its command
 * palette, while it handles admin_enqueue_scripts), so the editor's own stylesheet asks to come after that one too
 */

declare( strict_types=1 );

final class AdminStylesOrderTest extends M_Chart_Integration_Test_Case {

	private $styles_before;

	public function set_up(): void {
		parent::set_up();

		// A queue of its own: a handle that is already registered keeps what it was registered with
		$this->styles_before  = $GLOBALS['wp_styles'] ?? null;
		$GLOBALS['wp_styles'] = new WP_Styles();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	public function tear_down(): void {
		$GLOBALS['wp_styles'] = $this->styles_before;

		unset( $_GET['post_type'] );

		parent::tear_down();
	}

	/**
	 * Open one of the plugin's screens the way wp-admin does and return the handles in the order they are printed
	 *
	 * @param string $base the screen's base, 'post' for the chart editor and 'edit' for the list of charts
	 */
	private function printed_on( string $base ): array {
		$screen       = WP_Screen::get( m_chart()->slug );
		$screen->base = $base;

		if ( 'post' === $base ) {
			$screen->action = 'add';
		}

		$GLOBALS['current_screen'] = $screen;

		$_GET['post_type'] = m_chart()->slug;

		m_chart()->admin()->current_screen( $screen );

		// WordPress queues its own styles after that, as it starts the page
		wp_enqueue_style( 'colors' );

		// And the stylesheet of its command palette, which brings the components' with it
		wp_enqueue_style( 'wp-commands' );

		$styles = wp_styles();

		$styles->all_deps( $styles->queue );

		return array_values( $styles->to_do );
	}

	/**
	 * @param string[] $order  the handles in the order they are printed
	 * @param string   $handle one of the plugin's
	 */
	private function assert_printed_after_wordpress( array $order, string $handle ): void {
		$at = array_search( $handle, $order, true );

		$this->assertNotFalse( $at, $handle . ' is printed' );

		foreach ( [ 'common', 'forms', 'edit', 'buttons', 'colors' ] as $core ) {
			$core_at = array_search( $core, $order, true );

			$this->assertNotFalse( $core_at, $core . ' is printed' );
			$this->assertLessThan( $at, $core_at, $handle . ' comes after ' . $core );
		}
	}

	public function test_the_chart_editors_styles_are_printed_after_wordpress_own(): void {
		$order = $this->printed_on( 'post' );

		$this->assert_printed_after_wordpress( $order, 'jspreadsheet' );
		$this->assert_printed_after_wordpress( $order, 'jsuites' );
		$this->assert_printed_after_wordpress( $order, 'm-chart-admin' );
	}

	public function test_the_chart_editors_own_styles_are_printed_after_the_components_they_restyle(): void {
		$order = $this->printed_on( 'post' );

		$components = array_search( 'wp-components', $order, true );

		$this->assertNotFalse( $components, 'wp-components is printed' );
		$this->assertLessThan( array_search( 'm-chart-admin', $order, true ), $components );
	}

	public function test_the_list_of_charts_does_not_ask_for_the_components(): void {
		$this->printed_on( 'edit' );

		$this->assertNotContains( 'wp-components', wp_styles()->registered['m-chart-admin']->deps );
	}

	public function test_the_spreadsheets_styles_keep_their_order_among_themselves(): void {
		$order = $this->printed_on( 'post' );

		$this->assertLessThan( array_search( 'jsuites', $order, true ), array_search( 'jspreadsheet', $order, true ) );
		$this->assertLessThan( array_search( 'm-chart-admin', $order, true ), array_search( 'jsuites', $order, true ) );
	}

	public function test_the_list_of_charts_gets_the_admin_styles_after_wordpress_own_and_no_spreadsheet(): void {
		$order = $this->printed_on( 'edit' );

		$this->assert_printed_after_wordpress( $order, 'm-chart-admin' );
		$this->assertNotContains( 'jspreadsheet', $order );
		$this->assertNotContains( 'jsuites', $order );
	}
}
