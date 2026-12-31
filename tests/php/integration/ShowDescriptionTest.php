<?php
/**
 * Integration tests for printing a chart's description under the chart
 *
 * Each chart says whether its description is shown (Show description under chart on its edit screen)
 * A chart that was never saved with that choice follows the Show Descriptions setting, which is off unless switched on
 * The description is printed after the chart whatever drew it, and stands in for the hidden summary a screen reader is read
 */

declare( strict_types=1 );

final class ShowDescriptionTest extends M_Chart_Integration_Test_Case {

	private const DESCRIPTION = 'Sales rose "steadily" & then fell < 5%.';

	// A template a library plugin might bring, written to the temp directory by a test that needs one
	private string $template = '';

	public function tear_down(): void {
		if ( '' !== $this->template && file_exists( $this->template ) ) {
			unlink( $this->template );
		}

		parent::tear_down();
	}

	/**
	 * A chart with a description
	 *
	 * @param bool|null $show  what the chart itself says about showing it, null for a chart that was never saved with a choice
	 * @param array     $post  overrides for the post
	 */
	private function chart( ?bool $show, array $post = [] ): int {
		global $wpdb;

		$post_id = $this->create_chart(
			array_merge( [ 'post_title' => 'Pickle sales' ], $post ),
			null === $show ? [] : [ 'show_description' => $show ]
		);

		// As typed, the way the queue and an administrator's save store it
		if ( ! array_key_exists( 'post_excerpt', $post ) ) {
			$wpdb->update( $wpdb->posts, [ 'post_excerpt' => self::DESCRIPTION ], [ 'ID' => $post_id ] );
			clean_post_cache( $post_id );
		}

		if ( null === $show ) {
			$meta = get_post_meta( $post_id, m_chart()->slug, true );

			unset( $meta['show_description'] );

			update_post_meta( $post_id, m_chart()->slug, wp_slash( $meta ) );
		}

		return $post_id;
	}

	private function print_chart( int $post_id, array $args = [] ): string {
		return $this->render( fn () => m_chart()->get_chart( $post_id, $args ) );
	}

	/**
	 * The attributes of the first element with a tag name, optionally one with a class
	 */
	private function element( string $html, string $tag, string $class = '' ): ?array {
		$processor = new WP_HTML_Tag_Processor( $html );
		$query     = '' === $class ? [ 'tag_name' => $tag ] : [ 'tag_name' => $tag, 'class_name' => $class ];

		if ( ! $processor->next_tag( $query ) ) {
			return null;
		}

		$attributes = [];

		foreach ( (array) $processor->get_attribute_names_with_prefix( '' ) as $name ) {
			$attributes[ $name ] = $processor->get_attribute( $name );
		}

		return $attributes;
	}

	private function give_the_chart_an_image( int $post_id ): void {
		$image_id = self::factory()->attachment->create_object( 'chart.png', $post_id, [ 'post_mime_type' => 'image/png' ] );

		wp_update_attachment_metadata( $image_id, [ 'width' => 1800, 'height' => 1200, 'file' => 'chart.png' ] );
		update_post_meta( $post_id, '_thumbnail_id', $image_id );
	}

	public function test_a_description_is_not_shown_unless_asked_for(): void {
		$this->assertSame( '', m_chart()->get_settings( 'show_description' ) );

		$post_id = $this->chart( null );
		$html    = $this->print_chart( $post_id );

		$this->assertFalse( m_chart()->get_post_meta( $post_id, 'show_description' ) );
		$this->assertFalse( m_chart()->shows_description( $post_id ) );
		$this->assertNull( $this->element( $html, 'DIV', 'm-chart-description' ) );

		// The description is still read out with the chart
		$this->assertSame( 'm-chart-' . $post_id . '-1-summary', $this->element( $html, 'CANVAS' )['aria-describedby'] );
		$this->assertMatchesRegularExpression( '#<p id="m-chart-' . $post_id . '-1-summary" class="m-chart-summary screen-reader-text">\s*Sales rose &quot;steadily&quot; &amp; then fell &lt; 5%\.\s*</p>#', $html );
	}

	public function test_a_chart_that_shows_its_description_prints_it_under_the_chart(): void {
		$post_id = $this->chart( true );
		$html    = $this->print_chart( $post_id );

		$this->assertTrue( m_chart()->shows_description( $post_id ) );

		// After the figure, not in it: Chart.js makes the canvas as tall as what holds it
		$this->assertMatchesRegularExpression(
			'#</figure>.*<div id="m-chart-' . $post_id . '-1-description" class="m-chart-description"><p>Sales rose &quot;steadily&quot; &amp; then fell &lt; 5%\.</p>\s*</div>#s',
			$html
		);
		$this->assertSame( 1, substr_count( $html, 'class="m-chart-description"' ) );
	}

	public function test_the_description_under_the_chart_is_what_describes_it(): void {
		$post_id = $this->chart( true );
		$html    = $this->print_chart( $post_id );

		$this->assertSame( 'm-chart-' . $post_id . '-1-description', $this->element( $html, 'CANVAS' )['aria-describedby'] );

		// Not a second time out of sight, a screen reader would read it twice
		$this->assertNull( $this->element( $html, 'P', 'm-chart-summary' ) );
		$this->assertSame( 1, substr_count( $html, 'Sales rose' ) );
	}

	public function test_a_blank_line_in_the_description_starts_a_paragraph(): void {
		$post_id = $this->chart( true, [ 'post_excerpt' => "Sales rose.\n\nThen they fell." ] );

		$this->assertStringContainsString( "<p>Sales rose.</p>\n<p>Then they fell.</p>", $this->print_chart( $post_id ) );
	}

	public function test_a_chart_without_a_description_has_nothing_to_show(): void {
		$post_id = $this->chart( true, [ 'post_excerpt' => '' ] );
		$html    = $this->print_chart( $post_id );

		$this->assertFalse( m_chart()->shows_description( $post_id ) );
		$this->assertNull( $this->element( $html, 'DIV', 'm-chart-description' ) );

		// The summary written from the chart itself is still there for a screen reader
		$this->assertSame( 'm-chart-' . $post_id . '-1-summary', $this->element( $html, 'CANVAS' )['aria-describedby'] );
		$this->assertNotNull( $this->element( $html, 'P', 'm-chart-summary' ) );
	}

	public function test_a_chart_without_a_choice_of_its_own_follows_the_setting(): void {
		$post_id = $this->chart( null );

		m_chart()->update_setting( 'show_description', 'enabled' );

		$this->assertTrue( m_chart()->get_post_meta( $post_id, 'show_description' ) );
		$this->assertNotNull( $this->element( $this->print_chart( $post_id ), 'DIV', 'm-chart-description' ) );

		m_chart()->update_setting( 'show_description', '' );

		$this->assertFalse( m_chart()->get_post_meta( $post_id, 'show_description' ) );
		$this->assertNull( $this->element( $this->print_chart( $post_id ), 'DIV', 'm-chart-description' ) );
	}

	public function test_a_chart_with_a_choice_of_its_own_keeps_it_whatever_the_setting_says(): void {
		$shown  = $this->chart( true );
		$hidden = $this->chart( false );

		m_chart()->update_setting( 'show_description', 'enabled' );

		$this->assertTrue( m_chart()->shows_description( $shown ) );
		$this->assertFalse( m_chart()->shows_description( $hidden ) );

		m_chart()->update_setting( 'show_description', '' );

		$this->assertTrue( m_chart()->shows_description( $shown ) );
		$this->assertFalse( m_chart()->shows_description( $hidden ) );
	}

	public static function what_a_save_sends(): array {
		return [
			'ticked'                      => [ '1', '', true ],
			'not ticked'                  => [ '0', 'enabled', false ],
			'true'                        => [ true, '', true ],
			'false'                       => [ false, 'enabled', false ],
			'a list'                      => [ [ '1' ], 'enabled', false ],
			'left out, setting off'       => [ null, '', false ],
			'left out, setting on'        => [ null, 'enabled', true ],
		];
	}

	/**
	 * @dataProvider what_a_save_sends
	 */
	public function test_a_save_stores_the_choice_and_falls_back_on_the_setting_without_one( $sent, string $setting, bool $stored ): void {
		m_chart()->update_setting( 'show_description', $setting );

		$meta = [ 'library' => 'chartjs', 'type' => 'line' ];

		if ( null !== $sent ) {
			$meta['show_description'] = $sent;
		}

		$this->assertSame( $stored, m_chart()->validate_post_meta( $meta )['show_description'] );
	}

	public function test_the_edit_screen_saves_the_choice_with_the_chart(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$post_id = $this->chart( null );

		$save = static function ( string $show ) use ( $post_id ): void {
			$_POST = wp_slash( [
				'post_ID'       => (string) $post_id,
				m_chart()->slug => [
					'nonce'            => wp_create_nonce( m_chart()->slug . '-save-post' ),
					'library'          => 'chartjs',
					'type'             => 'column',
					'show_description' => $show,
				],
			] );

			m_chart()->admin()->save_post( $post_id );
		};

		$save( '1' );

		$this->assertTrue( get_post_meta( $post_id, m_chart()->slug, true )['show_description'] );

		// Unticked again while the setting says to show descriptions: the chart's own choice wins
		m_chart()->update_setting( 'show_description', 'enabled' );
		$save( '0' );

		$this->assertFalse( get_post_meta( $post_id, m_chart()->slug, true )['show_description'] );
		$this->assertFalse( m_chart()->shows_description( $post_id ) );
	}

	public function test_the_excerpt_box_has_room_for_the_checkbox_above_the_generator(): void {
		$post = get_post( $this->chart( true ) );

		$box = $this->render( static function () use ( $post ) {
			m_chart()->admin()->excerpt_meta_box( $post );
		} );

		$this->assertStringContainsString( '<div id="m-chart-show-description-root"></div>', $box );
		$this->assertLessThan( strpos( $box, 'm-chart-description-root' ), strpos( $box, 'm-chart-show-description-root' ) );
	}

	public function test_each_print_of_a_chart_points_to_its_own_description(): void {
		$post_id = $this->chart( true );

		$first  = $this->print_chart( $post_id );
		$second = $this->print_chart( $post_id );

		$this->assertSame( 'm-chart-' . $post_id . '-1-description', $this->element( $first, 'DIV', 'm-chart-description' )['id'] );
		$this->assertSame( 'm-chart-' . $post_id . '-2-description', $this->element( $second, 'DIV', 'm-chart-description' )['id'] );
		$this->assertSame( 'm-chart-' . $post_id . '-2-description', $this->element( $second, 'CANVAS' )['aria-describedby'] );
	}

	public function test_the_description_is_printed_under_a_chart_another_template_drew(): void {
		$this->template = tempnam( get_temp_dir(), 'm-chart-template' );

		file_put_contents( $this->template, '<div class="drawn-elsewhere"></div>' );

		add_filter( 'm_chart_chart_template', fn () => $this->template );

		$post_id = $this->chart( true );
		$html    = $this->print_chart( $post_id );

		$this->assertMatchesRegularExpression( '#<div class="drawn-elsewhere"></div><div id="m-chart-' . $post_id . '-1-description" class="m-chart-description">#', $html );
	}

	public function test_the_image_of_a_chart_has_the_description_under_it_and_not_in_its_alt_text(): void {
		$post_id = $this->chart( true );

		$this->give_the_chart_an_image( $post_id );

		$html = $this->print_chart( $post_id, [ 'show' => 'image' ] );

		$this->assertMatchesRegularExpression( '#</figure>\s*<div class="m-chart-description"><p>Sales rose &quot;steadily&quot; &amp; then fell &lt; 5%\.</p>\s*</div>#', $html );
		$this->assertSame( 'Pickle sales', $this->element( $html, 'IMG' )['alt'] );

		// Without the description under it the alt text carries it, as it always has
		$hidden = $this->chart( false );

		$this->give_the_chart_an_image( $hidden );

		$html = $this->print_chart( $hidden, [ 'show' => 'image' ] );

		$this->assertNull( $this->element( $html, 'DIV', 'm-chart-description' ) );
		$this->assertSame( 'Pickle sales. ' . self::DESCRIPTION, $this->element( $html, 'IMG' )['alt'] );
	}

	public function test_an_image_without_a_title_keeps_the_description_as_its_alt_text(): void {
		$post_id = $this->chart( true, [ 'post_title' => '' ] );

		$this->give_the_chart_an_image( $post_id );

		$html = $this->print_chart( $post_id, [ 'show' => 'image' ] );

		$this->assertSame( self::DESCRIPTION, $this->element( $html, 'IMG' )['alt'] );
	}

	public function test_the_table_of_a_chart_is_printed_without_the_description(): void {
		$post_id = $this->chart( true );

		$this->assertStringNotContainsString( 'm-chart-description', $this->print_chart( $post_id, [ 'show' => 'table' ] ) );
	}

	public function test_with_embeds_on_the_description_is_under_the_iframe(): void {
		m_chart()->update_setting( 'embeds', 'enabled' );

		$post_id = $this->chart( true );
		$html    = $this->print_chart( $post_id, [ 'share' => 'show' ] );

		// Right under the chart, above the box that offers the embed code
		// For the eye only: inside the embed the chart is described by the same words, a screen reader would read them twice
		$this->assertMatchesRegularExpression( '#</iframe>\s*<div class="m-chart-description" aria-hidden="true"><p>Sales rose[^<]*</p>\s*</div>\s*.*<textarea#s', $html );

		// The code offered for other sites is the iframe alone
		$this->assertSame( 1, preg_match( '#<textarea[^>]*>(.*)</textarea>#s', $html, $match ) );
		$this->assertStringNotContainsString( 'm-chart-description', html_entity_decode( $match[1], ENT_QUOTES ) );
		$this->assertStringNotContainsString( 'Sales rose', $match[1] );

		// As is the iframe anything else asks for
		$this->assertStringNotContainsString( 'm-chart-description', m_chart()->get_chart_iframe( $post_id ) );
	}

	public function test_under_the_iframe_of_a_chart_chartjs_does_not_draw_the_description_is_left_for_screen_readers(): void {
		m_chart()->update_setting( 'embeds', 'enabled' );

		$post_id = $this->chart( true );

		// The way M Chart Pro says a chart is shown as a table, whose embed has no description in it
		add_filter( 'm_chart_render_uses_chartjs', '__return_false' );

		$html = $this->print_chart( $post_id );

		remove_filter( 'm_chart_render_uses_chartjs', '__return_false' );

		$description = $this->element( $html, 'DIV', 'm-chart-description' );

		$this->assertNotNull( $description );
		$this->assertArrayNotHasKey( 'aria-hidden', $description );
	}

	public function test_a_description_under_a_chart_that_is_not_in_an_iframe_is_never_kept_from_screen_readers(): void {
		$post_id = $this->chart( true );

		$this->assertArrayNotHasKey( 'aria-hidden', $this->element( $this->print_chart( $post_id ), 'DIV', 'm-chart-description' ) );
		$this->assertStringNotContainsString( 'aria-hidden', m_chart()->render_description_html( $post_id ) );
		$this->assertStringContainsString( ' aria-hidden="true"', m_chart()->render_description_html( $post_id, null, '', true ) );
	}

	public function test_inside_the_embed_the_description_stays_out_of_sight(): void {
		m_chart()->update_setting( 'embeds', 'enabled' );

		$post_id = $this->chart( true );

		// What template_redirect() sets before it prints the embed document
		m_chart()->is_iframe = true;

		$html = $this->print_chart( $post_id );

		// The iframe is as tall as the chart, there is no room under it
		$this->assertFalse( m_chart()->shows_description( $post_id ) );
		$this->assertNull( $this->element( $html, 'DIV', 'm-chart-description' ) );
		$this->assertSame( 'm-chart-' . $post_id . '-1-summary', $this->element( $html, 'CANVAS' )['aria-describedby'] );
		$this->assertNotNull( $this->element( $html, 'P', 'm-chart-summary' ) );
	}

	public function test_a_password_protected_chart_keeps_its_description_to_itself(): void {
		$post_id = $this->chart( true, [ 'post_password' => 'pickles' ] );

		$this->assertSame( '', $this->print_chart( $post_id ) );
		$this->assertSame( '', $this->print_chart( $post_id, [ 'show' => 'image' ] ) );
	}

	public function test_a_filter_has_the_last_word(): void {
		$shown  = $this->chart( true );
		$hidden = $this->chart( false );
		$seen   = [];

		add_filter( 'm_chart_show_description', static function ( $show, $post_id, $post_meta ) use ( &$seen, $shown ) {
			$seen[ $post_id ] = [ $show, $post_meta['show_description'] ];

			return $post_id !== $shown;
		}, 10, 3 );

		$html = $this->print_chart( $shown );

		$this->assertNull( $this->element( $html, 'DIV', 'm-chart-description' ) );
		$this->assertNotNull( $this->element( $html, 'P', 'm-chart-summary' ), 'The hidden summary is back' );
		$this->assertNotNull( $this->element( $this->print_chart( $hidden ), 'DIV', 'm-chart-description' ) );

		$this->assertSame( [ true, true ], $seen[ $shown ] );
		$this->assertSame( [ false, false ], $seen[ $hidden ] );

		// Asked to show a description that isn't there, nothing is printed
		$empty = $this->chart( false, [ 'post_excerpt' => '' ] );

		$this->assertSame( '', m_chart()->render_description_html( $empty ) );
	}
}
