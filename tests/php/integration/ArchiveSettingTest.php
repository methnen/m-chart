<?php
/**
 * Integration tests for the Archive setting: the page listing every published chart at /charts/
 *
 * The archive is part of how the chart post type is registered, so the setting is read when the plugin starts up
 * A site that switches it off loses only that page: a chart's own page, the embed endpoint and charts in posts stay
 * Sites that never touch the setting keep the archive
 */

declare( strict_types=1 );

final class ArchiveSettingTest extends M_Chart_Integration_Test_Case {

	private int $chart_id;

	public function set_up(): void {
		parent::set_up();

		$this->start_up_with_permalinks( '/%postname%/' );

		$this->chart_id = $this->create_chart( [ 'post_title' => 'Listed chart', 'post_name' => 'listed-chart' ] );
	}

	public function tear_down(): void {
		// The options are rolled back with the test's transaction, the post type and the rewrite object are not
		delete_option( m_chart()->slug );

		$this->start_up_with_permalinks( '' );

		parent::tear_down();
	}

	/**
	 * Start the plugin up the way the next page load does: the chart post type is registered from the settings as saved
	 *
	 * A post type only gets pretty permalinks when the structure is already set as it is registered
	 */
	private function start_up_with_permalinks( string $structure ): void {
		$this->set_permalink_structure( $structure );
		$this->start_up();
	}

	private function start_up(): void {
		m_chart()->reset_settings();

		unregister_post_type( m_chart()->slug );
		m_chart()->init();

		flush_rewrite_rules();
	}

	/**
	 * The rewrite rules as WordPress has them saved, the patterns only
	 */
	private function rules(): array {
		return array_keys( (array) get_option( 'rewrite_rules' ) );
	}

	public function test_the_archive_is_on_unless_a_site_switches_it_off(): void {
		$this->assertSame( 'enabled', m_chart()->settings['archive'] );
		$this->assertSame( 'enabled', m_chart()->get_settings( 'archive' ) );
		$this->assertSame( 'charts', get_post_type_object( m_chart()->slug )->has_archive );
		$this->assertSame( home_url( '/charts/' ), get_post_type_archive_link( m_chart()->slug ) );
		$this->assertContains( 'charts/?$', $this->rules() );
	}

	public function test_settings_saved_before_the_setting_existed_keep_the_archive(): void {
		$saved = m_chart()->settings;

		unset( $saved['archive'] );

		update_option( m_chart()->slug, $saved );

		$this->start_up();

		$this->assertSame( 'enabled', m_chart()->get_settings( 'archive' ) );
		$this->assertSame( 'charts', get_post_type_object( m_chart()->slug )->has_archive );
	}

	public function test_the_archive_lists_the_published_charts(): void {
		$this->go_to( home_url( '/charts/' ) );

		$this->assertTrue( is_post_type_archive( m_chart()->slug ) );
		$this->assertFalse( is_404() );
		$this->assertSame( [ $this->chart_id ], wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	public function test_switching_it_off_takes_the_archive_away(): void {
		m_chart()->update_setting( 'archive', '' );

		$this->start_up();

		$this->assertFalse( get_post_type_object( m_chart()->slug )->has_archive );
		$this->assertFalse( get_post_type_archive_link( m_chart()->slug ) );
		$this->assertSame( [], preg_grep( '#^charts/#', $this->rules() ), 'Neither the archive nor its feeds and pages are routed' );

		$this->go_to( home_url( '/charts/' ) );

		$this->assertTrue( is_404() );
		$this->assertFalse( is_post_type_archive() );

		$this->go_to( home_url( '/charts/feed/' ) );

		// WordPress takes the address for the comments feed of a post called charts, there being no archive to have a feed
		// It leaves a feed with nothing in it to the feed template, what matters is that no chart is in it
		$this->assertFalse( is_post_type_archive() );
		$this->assertSame( [], $GLOBALS['wp_query']->posts );
	}

	public function test_a_chart_keeps_its_own_page_and_its_embed_with_the_archive_off(): void {
		m_chart()->update_setting( 'archive', '' );

		$this->start_up();

		$this->assertSame( home_url( '/chart/listed-chart/' ), get_permalink( $this->chart_id ) );

		$this->go_to( get_permalink( $this->chart_id ) );

		$this->assertTrue( is_singular( m_chart()->slug ) );
		$this->assertSame( $this->chart_id, get_queried_object_id() );

		$this->go_to( get_permalink( $this->chart_id ) . 'embed/' );

		$this->assertFalse( is_404() );
		$this->assertSame( $this->chart_id, get_queried_object_id() );
		$this->assertNotNull( get_query_var( 'embed', null ), 'The embed endpoint is still part of the chart\'s address' );
	}

	public function test_a_chart_in_a_post_is_printed_with_the_archive_off(): void {
		m_chart()->update_setting( 'archive', '' );

		$this->start_up();

		$html = $this->render( fn() => print do_shortcode( '[chart id="' . $this->chart_id . '"]' ) );

		$this->assertStringContainsString( 'id="m-chart-container-' . $this->chart_id . '-1"', $html );
		$this->assertStringContainsString( '<canvas', $html );
	}

	public function test_switching_it_back_on_brings_the_archive_back(): void {
		m_chart()->update_setting( 'archive', '' );

		$this->start_up();

		m_chart()->update_setting( 'archive', 'enabled' );

		$this->start_up();

		$this->assertSame( 'charts', get_post_type_object( m_chart()->slug )->has_archive );

		$this->go_to( home_url( '/charts/' ) );

		$this->assertTrue( is_post_type_archive( m_chart()->slug ) );
	}

	public function test_changing_the_setting_has_the_rewrite_rules_built_again_on_the_next_page_load(): void {
		$this->assertNotEmpty( get_option( 'rewrite_rules' ) );

		m_chart()->update_setting( 'archive', '' );

		// Not rebuilt on the spot: the post type is still registered with the archive, the rules would come out as they were
		$this->assertEmpty( get_option( 'rewrite_rules' ) );

		// The next page load registers the post type from the new setting and WordPress builds the rules as it parses the request
		m_chart()->reset_settings();

		unregister_post_type( m_chart()->slug );
		m_chart()->init();

		$this->go_to( home_url( '/charts/' ) );

		$this->assertTrue( is_404() );
		$this->assertNotEmpty( get_option( 'rewrite_rules' ) );
		$this->assertNotContains( 'charts/?$', $this->rules() );
	}

	public function test_the_rules_are_not_left_as_they_were_when_embeds_change_in_the_same_save(): void {
		$previous  = m_chart()->get_settings();
		$validated = array_merge( $previous, [ 'archive' => '', 'embeds' => 'enabled' ] );

		m_chart()->store_settings( $validated, $validated, $previous );

		// A flush for the embeds alone would have left rules built from the post type as it is registered now, archive included
		$this->assertEmpty( get_option( 'rewrite_rules' ) );
	}

	public function test_saving_without_changing_the_setting_leaves_the_rewrite_rules_alone(): void {
		$before = get_option( 'rewrite_rules' );

		m_chart()->update_setting( 'archive', 'enabled' );
		m_chart()->update_setting( 'image_width', '1200' );

		$this->assertSame( $before, get_option( 'rewrite_rules' ) );
	}

	public static function values_that_are_not_on_or_off(): array {
		return [
			'another word'  => [ 'yes' ],
			'wrong case'    => [ 'Enabled' ],
			'with a quote'  => [ 'enabled"' ],
			'a list'        => [ [ '' ] ],
			'a number'      => [ 1 ],
		];
	}

	/**
	 * @dataProvider values_that_are_not_on_or_off
	 */
	public function test_anything_but_on_or_off_leaves_the_archive_on( $value ): void {
		m_chart()->update_setting( 'archive', $value );

		$this->assertSame( 'enabled', m_chart()->get_settings( 'archive' ) );
	}
}
