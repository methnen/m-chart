<?php
/**
 * Integration tests for where a chart's description is edited and where it is shown
 *
 * The description is the chart's excerpt: the edit screen's excerpt box carries the generator,
 * and the front end reads the excerpt out with the chart and uses it as the alt text of the chart's image
 */

declare( strict_types=1 );

final class AiEditorAndFrontEndTest extends M_Chart_Integration_Test_Case {

	public function set_up(): void {
		parent::set_up();

		m_chart()->ai()->reset_availability();
	}

	public function tear_down(): void {
		m_chart()->ai()->reset_availability();

		parent::tear_down();
	}

	private function give_the_chart_an_image( int $post_id ): int {
		$image_id = self::factory()->attachment->create_object( 'chart.png', $post_id, [ 'post_mime_type' => 'image/png' ] );

		wp_update_attachment_metadata( $image_id, [ 'width' => 1800, 'height' => 1200, 'file' => 'chart.png' ] );
		update_post_meta( $post_id, '_thumbnail_id', $image_id );

		return $image_id;
	}

	private function image_alt( int $post_id ): string {
		$processor = new WP_HTML_Tag_Processor( $this->render( fn () => m_chart()->get_chart( $post_id, [ 'show' => 'image' ] ) ) );

		$this->assertTrue( $processor->next_tag( 'IMG' ), 'The image printed' );

		return (string) $processor->get_attribute( 'alt' );
	}

	public function test_the_description_is_the_excerpt_as_plain_text(): void {
		$post_id = $this->create_chart( [ 'post_excerpt' => "  Sales <em>rose</em> and then fell.\n" ] );

		$this->assertSame( 'Sales rose and then fell.', m_chart()->get_chart_description( $post_id ) );
		$this->assertSame( '', m_chart()->get_chart_description( $this->create_chart( [ 'post_excerpt' => '' ] ) ) );
	}

	public function test_the_chart_reads_its_description_out_as_its_summary(): void {
		$post_id = $this->create_chart( [ 'post_excerpt' => 'Sales rose & then fell.' ] );
		$html    = $this->render( fn () => m_chart()->get_chart( $post_id ) );

		$this->assertMatchesRegularExpression( '#<p id="[^"]+-summary"[^>]*>\s*Sales rose &amp; then fell\.\s*</p>#', $html );
	}

	public function test_the_image_of_a_chart_carries_the_description_in_its_alt_text(): void {
		$post_id = $this->create_chart( [ 'post_title' => 'Pickle sales', 'post_excerpt' => 'Sales rose "steadily" & then fell.' ] );

		$this->give_the_chart_an_image( $post_id );

		$this->assertSame( 'Pickle sales. Sales rose "steadily" & then fell.', $this->image_alt( $post_id ) );
	}

	public function test_a_title_that_ends_a_sentence_is_not_given_a_second_full_stop(): void {
		$post_id = $this->create_chart( [ 'post_title' => 'Where did the pickles go?', 'post_excerpt' => 'Mostly to Spain.' ] );

		$this->give_the_chart_an_image( $post_id );

		$this->assertSame( 'Where did the pickles go? Mostly to Spain.', $this->image_alt( $post_id ) );
	}

	public function test_without_a_description_the_alt_text_is_the_title(): void {
		$post_id = $this->create_chart( [ 'post_title' => 'Pickle sales', 'post_excerpt' => '' ] );

		$this->give_the_chart_an_image( $post_id );

		$this->assertSame( 'Pickle sales', $this->image_alt( $post_id ) );
	}

	public function test_the_excerpt_box_is_wordpress_own_field_with_room_for_the_generator(): void {
		global $wpdb;

		$empty     = get_post( $this->create_chart( [ 'post_excerpt' => '' ] ) );
		$filled_id = $this->create_chart();

		// As the queue writes it: plain text, with nothing encoded
		$wpdb->update( $wpdb->posts, [ 'post_excerpt' => 'Sales rose & </textarea> fell.' ], [ 'ID' => $filled_id ] );
		clean_post_cache( $filled_id );

		$filled = get_post( $filled_id );

		$box = $this->render( static function () use ( $empty ) {
			m_chart()->admin()->excerpt_meta_box( $empty );
		} );

		// The name and id WordPress saves the excerpt from
		$this->assertStringContainsString( '<label class="screen-reader-text" for="excerpt">Chart Description</label>', $box );
		$this->assertStringContainsString( '<textarea rows="3" cols="40" name="excerpt" id="excerpt"></textarea>', $box );
		$this->assertStringContainsString( '<div id="m-chart-description-root"></div>', $box );
		$this->assertStringContainsString( 'name="m-chart[excerpt_was_empty]" value="1"', $box );

		$box = $this->render( static function () use ( $filled ) {
			m_chart()->admin()->excerpt_meta_box( $filled );
		} );

		$this->assertStringContainsString( 'Sales rose &amp; &lt;/textarea&gt; fell.</textarea>', $box );
		$this->assertStringNotContainsString( 'excerpt_was_empty', $box );

		// The edit screen passes the post already escaped for editing, which must not be escaped a second time
		$for_editing = get_post( $filled_id, OBJECT, 'edit' );

		$box = $this->render( static function () use ( $for_editing ) {
			m_chart()->admin()->excerpt_meta_box( $for_editing );
		} );

		$this->assertStringContainsString( 'Sales rose &amp; &lt;/textarea&gt; fell.</textarea>', $box );
	}

	public function test_the_edit_screen_puts_the_generator_in_the_excerpt_box(): void {
		global $wp_meta_boxes;

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$post = get_post( $this->create_chart() );

		require_once ABSPATH . 'wp-admin/includes/meta-boxes.php';
		require_once ABSPATH . 'wp-admin/includes/template.php';

		// WordPress adds its own excerpt box first, the plugin then moves it under the chart
		add_meta_box( 'postexcerpt', 'Excerpt', 'post_excerpt_meta_box', m_chart()->slug, 'normal', 'core' );

		m_chart()->admin()->meta_boxes();

		$box = $wp_meta_boxes[ m_chart()->slug ]['normal']['high']['postexcerpt'];

		$this->assertSame( [ m_chart()->admin(), 'excerpt_meta_box' ], $box['callback'] );
		// Only the heading is ours, the box is still found, moved and hidden under WordPress' id for it
		$this->assertSame( 'Chart Description', $box['title'] );
		$this->assertSame( 'postexcerpt', $box['id'] );

		unset( $wp_meta_boxes[ m_chart()->slug ] );
	}

	/**
	 * What the edit screen hands the admin app about AI descriptions
	 */
	private function localized_ai( int $post_id ): array {
		$screen         = WP_Screen::get( m_chart()->slug );
		$screen->base   = 'post';
		$screen->action = '';

		$GLOBALS['current_screen'] = $screen;

		$_GET['post'] = (string) $post_id;

		m_chart()->admin()->current_screen( $screen );

		$data = implode( "\n", array_filter( (array) wp_scripts()->get_data( 'm-chart-admin-ui', 'before' ) ) );

		$this->assertSame( 1, preg_match( '/var m_chart_admin = (.*);$/m', $data, $match ), 'The admin app got its data' );

		return json_decode( $match[1], true )['ai'];
	}

	public function test_the_admin_app_is_told_whether_descriptions_can_be_generated(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$post_id = $this->create_chart( [ 'post_excerpt' => '' ] );

		// The limit is how many characters of instructions a save keeps, the field stops there
		$limits = [ 'instructions' => M_Chart_AI::MAX_INSTRUCTIONS ];

		$this->assertSame( [ 'available' => false, 'instructions' => '', 'limits' => $limits, 'model' => '', 'error' => '' ], $this->localized_ai( $post_id ) );

		// What the edit screen's instructions field starts out holding, and who the instructions are for
		m_chart()->update_setting( 'ai_instructions', 'Use British "spelling" & <plain> words' );

		add_filter( 'm_chart_ai_models', static function () {
			return [ [ 'provider' => 'one', 'label' => 'Provider One', 'models' => [ 'model-a' => 'Model A' ] ] ];
		} );

		add_filter( 'm_chart_ai_available', '__return_true' );
		m_chart()->ai()->reset_availability();
		wp_scripts()->remove( 'm-chart-admin-ui' );

		update_post_meta( $post_id, M_Chart_AI::STATE_META, [ 'status' => 'failed', 'attempts' => 3, 'context' => 'auto', 'error' => 'The AI provider could not be reached' ] );

		$this->assertSame(
			[ 'available' => true, 'instructions' => 'Use British "spelling" & <plain> words', 'limits' => $limits, 'model' => 'Model A', 'error' => 'The AI provider could not be reached' ],
			$this->localized_ai( $post_id )
		);

		// A chart with instructions of its own starts out with those
		m_chart()->ai()->set_chart_instructions( $post_id, 'Focus on the 2020 dip' );
		wp_scripts()->remove( 'm-chart-admin-ui' );

		$this->assertSame( 'Focus on the 2020 dip', $this->localized_ai( $post_id )['instructions'] );
	}

	public function test_a_failure_is_not_brought_up_once_the_chart_has_an_excerpt(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$post_id = $this->create_chart( [ 'post_excerpt' => 'Written since' ] );

		update_post_meta( $post_id, M_Chart_AI::STATE_META, [ 'status' => 'failed', 'attempts' => 3, 'context' => 'auto', 'error' => 'Old news' ] );

		$this->assertSame( '', $this->localized_ai( $post_id )['error'] );
	}
}
