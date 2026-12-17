<?php
/**
 * Integration tests for the instructions a chart has of its own, and for naming the model they are written for
 *
 * A chart follows the Extra Instructions setting until its instructions are changed on the edit screen
 * From then on they are saved with the chart and used by everything that describes it: the button, the bulk action, a publish
 * m_chart_ai_pre_description stands in for the model
 */

declare( strict_types=1 );

final class AiInstructionsTest extends M_Chart_Integration_Test_Case {

	// The args the stand in for the model was last handed
	private array $args = [];

	public function set_up(): void {
		parent::set_up();

		$this->args = [];

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		add_filter( 'm_chart_ai_available', '__return_true' );
		m_chart()->ai()->reset_availability();

		add_filter( 'm_chart_ai_pre_description', function ( $description, $facts, $args ) {
			$this->args = $args;

			return 'A generated description.';
		}, 10, 3 );

		m_chart()->update_setting( 'ai_instructions', 'Use British spelling' );

		delete_option( M_Chart_AI::LOCK_OPTION );
		wp_clear_scheduled_hook( M_Chart_AI::QUEUE_HOOK );
	}

	public function tear_down(): void {
		m_chart()->ai()->reset_availability();
		wp_clear_scheduled_hook( M_Chart_AI::QUEUE_HOOK );

		parent::tear_down();
	}

	/**
	 * Save a chart the way the edit screen does
	 *
	 * @param int   $post_id the chart
	 * @param array $fields  the m-chart fields the form posts besides its nonce
	 */
	private function save_from_the_edit_screen( int $post_id, array $fields ): void {
		$_POST = wp_slash( [
			'post_ID'       => (string) $post_id,
			m_chart()->slug => array_merge( [ 'nonce' => wp_create_nonce( m_chart()->slug . '-save-post' ) ], $fields ),
		] );

		m_chart()->admin()->save_post( $post_id );
	}

	/**
	 * The instructions a description of the chart would be written with
	 */
	private function prompt_for( int $post_id ): string {
		$this->assertSame( 'A generated description.', m_chart()->ai()->generate_description( $post_id ) );

		return m_chart()->ai()->get_prompt( m_chart()->ai()->get_chart_facts( $post_id ), $this->args )['system'];
	}

	public function test_a_chart_follows_the_setting_until_it_is_given_instructions_of_its_own(): void {
		$post_id = $this->create_chart();

		$this->assertNull( m_chart()->ai()->get_chart_instructions( $post_id ) );
		$this->assertSame( 'Use British spelling', m_chart()->ai()->get_instructions( $post_id ) );
		$this->assertStringContainsString( 'Additional guidance from the site owner: Use British spelling', $this->prompt_for( $post_id ) );

		// The setting changes, the chart goes along
		m_chart()->update_setting( 'ai_instructions', 'Use American spelling' );

		$this->assertSame( 'Use American spelling', m_chart()->ai()->get_instructions( $post_id ) );
	}

	public function test_changed_instructions_are_saved_with_the_chart_as_typed(): void {
		$post_id = $this->create_chart();
		$typed   = "Say \"R&D\", not R and D.\nKeep <5% and back\\slashes as written.";

		$this->save_from_the_edit_screen( $post_id, [ 'ai_instructions' => $typed ] );

		$this->assertSame( $typed, get_post_meta( $post_id, M_Chart_AI::INSTRUCTIONS_META, true ) );
		$this->assertSame( $typed, m_chart()->ai()->get_chart_instructions( $post_id ) );
		$this->assertSame( $typed, m_chart()->ai()->get_instructions( $post_id ) );

		// They stand in for the setting, they are not added to it
		$prompt = $this->prompt_for( $post_id );

		$this->assertStringContainsString( 'Additional guidance from the site owner: Say "R&D", not R and D. Keep <5% and back\\slashes as written.', $prompt );
		$this->assertStringNotContainsString( 'British spelling', $prompt );

		// And stay put when the setting changes
		m_chart()->update_setting( 'ai_instructions', 'Use American spelling' );

		$this->assertSame( $typed, m_chart()->ai()->get_instructions( $post_id ) );
	}

	public function test_a_save_that_does_not_send_the_field_leaves_the_instructions_alone(): void {
		$post_id = $this->create_chart();

		m_chart()->ai()->set_chart_instructions( $post_id, 'Focus on the 2020 dip' );

		// The field was never opened, or was opened and left as it was
		$this->save_from_the_edit_screen( $post_id, [] );

		$this->assertSame( 'Focus on the 2020 dip', m_chart()->ai()->get_chart_instructions( $post_id ) );

		// Not text: not the form's doing
		$this->save_from_the_edit_screen( $post_id, [ 'ai_instructions' => [ 'x' ] ] );

		$this->assertSame( 'Focus on the 2020 dip', m_chart()->ai()->get_chart_instructions( $post_id ) );
	}

	public function test_emptied_instructions_mean_none_at_all_for_that_chart(): void {
		$post_id = $this->create_chart();

		$this->save_from_the_edit_screen( $post_id, [ 'ai_instructions' => '  ' ] );

		$this->assertTrue( metadata_exists( 'post', $post_id, M_Chart_AI::INSTRUCTIONS_META ) );
		$this->assertSame( '', m_chart()->ai()->get_chart_instructions( $post_id ) );
		$this->assertSame( '', m_chart()->ai()->get_instructions( $post_id ) );
		$this->assertStringNotContainsString( 'Additional guidance', $this->prompt_for( $post_id ) );
	}

	public function test_instructions_put_back_to_what_the_setting_says_are_not_kept(): void {
		$post_id = $this->create_chart();

		m_chart()->ai()->set_chart_instructions( $post_id, 'Focus on the 2020 dip' );

		$this->save_from_the_edit_screen( $post_id, [ 'ai_instructions' => " Use British spelling\n" ] );

		$this->assertFalse( metadata_exists( 'post', $post_id, M_Chart_AI::INSTRUCTIONS_META ) );
		$this->assertNull( m_chart()->ai()->get_chart_instructions( $post_id ) );

		// The chart follows the setting again
		m_chart()->update_setting( 'ai_instructions', 'Use American spelling' );

		$this->assertSame( 'Use American spelling', m_chart()->ai()->get_instructions( $post_id ) );
	}

	public function test_instructions_are_kept_short(): void {
		$post_id = $this->create_chart();

		$this->save_from_the_edit_screen( $post_id, [ 'ai_instructions' => str_repeat( 'x', 600 ) ] );

		$this->assertSame( M_Chart_AI::MAX_INSTRUCTIONS, strlen( m_chart()->ai()->get_chart_instructions( $post_id ) ) );
	}

	public function test_a_save_without_the_nonce_or_the_right_to_edit_saves_no_instructions(): void {
		$post_id = $this->create_chart();

		$_POST = wp_slash( [ m_chart()->slug => [ 'nonce' => 'wrong', 'ai_instructions' => 'Sneaked in' ] ] );

		m_chart()->admin()->save_post( $post_id );

		$this->assertNull( m_chart()->ai()->get_chart_instructions( $post_id ) );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

		$this->save_from_the_edit_screen( $post_id, [ 'ai_instructions' => 'Sneaked in' ] );

		$this->assertNull( m_chart()->ai()->get_chart_instructions( $post_id ) );
	}

	public function test_instructions_handed_over_come_before_the_ones_the_chart_has(): void {
		$post_id = $this->create_chart();

		m_chart()->ai()->set_chart_instructions( $post_id, 'Focus on the 2020 dip' );

		// The edit screen sends what its field holds, saved or not
		m_chart()->ai()->generate_description( $post_id, [ 'instructions' => 'Typed a moment ago' ] );

		$this->assertSame( 'Typed a moment ago', $this->args['instructions'] );

		m_chart()->ai()->generate_description( $post_id, [ 'instructions' => '' ] );

		$this->assertSame( '', $this->args['instructions'] );
	}

	public function test_the_queue_describes_a_chart_with_its_own_instructions(): void {
		$own     = $this->create_chart( [ 'post_excerpt' => '' ] );
		$follows = $this->create_chart( [ 'post_excerpt' => '' ] );

		m_chart()->ai()->set_chart_instructions( $own, 'Focus on the 2020 dip' );

		m_chart()->ai()->enqueue( $own );
		$this->assertTrue( m_chart()->ai()->process_queued( $own ) );
		$this->assertSame( 'Focus on the 2020 dip', $this->args['instructions'] );

		// A chart without any is left to the setting, which get_prompt() reads
		m_chart()->ai()->enqueue( $follows );
		$this->assertTrue( m_chart()->ai()->process_queued( $follows ) );
		$this->assertArrayNotHasKey( 'instructions', $this->args );
	}

	public function test_the_instructions_travel_with_the_chart_in_an_export(): void {
		$this->assertFalse( apply_filters( 'wxr_export_skip_postmeta', false, M_Chart_AI::INSTRUCTIONS_META, null ) );
	}

	public function test_the_model_named_is_the_one_chosen_or_the_first_on_offer(): void {
		add_filter( 'm_chart_ai_models', static function () {
			return [
				[ 'provider' => 'one', 'label' => 'Provider One', 'models' => [ 'model-a' => 'Model A', '123' => 'Numbered' ] ],
				[ 'provider' => 'two', 'label' => 'Provider Two', 'models' => [ 'vendor/model:b' => 'Model B <fast>' ] ],
			];
		} );

		// WordPress chooses, which is the first model on offer
		$this->assertSame( 'Model A', m_chart()->ai()->get_model_name() );

		m_chart()->update_setting( 'ai_model', 'vendor/model:b' );
		$this->assertSame( 'Model B <fast>', m_chart()->ai()->get_model_name() );

		m_chart()->update_setting( 'ai_model', '123' );
		$this->assertSame( 'Numbered', m_chart()->ai()->get_model_name() );

		// One that is no longer offered: WordPress falls back to the first
		m_chart()->update_setting( 'ai_model', 'retired-model' );
		$this->assertSame( 'Model A', m_chart()->ai()->get_model_name() );
	}

	public function test_no_model_is_named_when_none_is_known(): void {
		add_filter( 'm_chart_ai_models', '__return_empty_array' );

		$this->assertSame( '', m_chart()->ai()->get_model_name() );
	}
}
