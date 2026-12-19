<?php
/**
 * Integration tests for the edit screen's Generate Description request
 *
 * It reads the chart as it stands in the editor, saved or not, behind the same checks as the chart preview
 * m_chart_ai_pre_description stands in for the model
 */

declare( strict_types=1 );

final class AiDescriptionAjaxTest extends WP_Ajax_UnitTestCase {

	// What the stand in for the model was last asked
	private array $seen = [];

	public function set_up(): void {
		parent::set_up();

		// The Chart.js library class is created lazily and hooks itself, WP_UnitTestCase restores the hook table after every test
		m_chart()->library( 'chartjs' )->register_hooks();
		m_chart()->ai()->reset_availability();

		$this->seen = [];
	}

	public function tear_down(): void {
		$_POST = [];

		m_chart()->set_preview_request( false );
		m_chart()->ai()->reset_availability();

		parent::tear_down();
	}

	private function answer_with( $answer ): void {
		add_filter( 'm_chart_ai_pre_description', function ( $description, $facts, $args ) use ( $answer ) {
			$this->seen = [ 'facts' => $facts, 'args' => $args ];

			return $answer;
		}, 10, 3 );
	}

	/**
	 * Send the request the way the admin app does, with $_POST slashed like wp_magic_quotes() does
	 *
	 * @return array the decoded JSON response
	 */
	private function request( array $fields = [], string $role = 'editor' ): array {
		$user_id = self::factory()->user->create( [ 'role' => $role ] );

		wp_set_current_user( $user_id );

		$post_id = self::factory()->post->create( [
			'post_type'   => m_chart()->slug,
			'post_author' => self::factory()->user->create( [ 'role' => 'editor' ] ),
			'post_title'  => 'Saved title',
		] );

		$_POST = wp_slash( array_merge( [
			'post_id'      => (string) $post_id,
			'nonce'        => wp_create_nonce( m_chart()->slug . '-save-post' ),
			'library'      => 'chartjs',
			'title'        => 'Typed "title" & more',
			'instructions' => '',
			'post_meta'    => [
				'library'  => 'chartjs',
				'type'     => 'pie',
				'parse_in' => 'rows',
				'theme'    => '_default',
				'subtitle' => 'R&D <share>',
				'data'     => wp_json_encode( [ [ [ 'Dill', 3 ], [ 'Kimchi', 1 ] ] ] ),
			],
		], $fields ) );

		// A field given as null is one the request leaves out
		$_POST = array_filter( $_POST, static fn( $value ) => null !== $value );

		try {
			$this->_handleAjax( 'm_chart_generate_description' );
		} catch ( WPAjaxDieContinueException $e ) {
			// wp_send_json_*() dies, which the ajax test case turns into this exception
		}

		$response = json_decode( $this->_last_response, true );

		$this->assertIsArray( $response, 'the handler answered with JSON: ' . var_export( $this->_last_response, true ) );

		return $response;
	}

	public function test_it_describes_the_chart_as_it_stands_in_the_editor(): void {
		$this->answer_with( 'Dill makes up three quarters of the total & Kimchi <the rest>.' );

		$response = $this->request( [ 'instructions' => "Mention \"Dill\" first\nplease" ] );

		$this->assertTrue( $response['success'] );
		// wp_strip_all_tags takes what looks like a tag, everything else comes back as written
		$this->assertSame( 'Dill makes up three quarters of the total & Kimchi .', $response['data']['description'] );

		// The unsaved title, type, text and data, not what is stored
		$this->assertSame( 'Typed "title" & more', $this->seen['facts']['title'] );
		$this->assertSame( 'whole', $this->seen['facts']['shape'] );
		$this->assertSame( 'R&D <share>', $this->seen['facts']['subtitle'] );
		$this->assertSame( [ 'Dill', 'Kimchi' ], $this->seen['facts']['categories'] );
		$this->assertSame( 'button', $this->seen['args']['context'] );
		$this->assertSame( "Mention \"Dill\" first\nplease", $this->seen['args']['instructions'] );
		$this->assertTrue( m_chart()->is_preview_request(), 'plugins can tell this from a save' );
	}

	public function test_nothing_is_saved(): void {
		$this->answer_with( 'A description.' );

		$response = $this->request();
		$post     = get_post( (int) $_POST['post_id'] );

		$this->assertTrue( $response['success'] );
		$this->assertNotSame( 'A description.', $post->post_excerpt );
		$this->assertSame( 'Saved title', $post->post_title );
		$this->assertSame( '', get_post_meta( $post->ID, m_chart()->slug, true ) );
	}

	public function test_a_chart_that_has_never_been_saved_can_be_described(): void {
		$this->answer_with( 'A description.' );

		$response = $this->request( [ 'post_id' => '0' ] );

		$this->assertTrue( $response['success'] );
		$this->assertSame( 0, $this->seen['facts']['post_id'] );
	}

	public function test_a_bad_nonce_is_refused(): void {
		$this->answer_with( 'A description.' );

		$response = $this->request( [ 'nonce' => 'nope' ] );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'Invalid nonce', $response['data'] );
		$this->assertSame( [], $this->seen );
	}

	public function test_someone_who_cannot_edit_the_chart_is_refused(): void {
		$this->answer_with( 'A description.' );

		$response = $this->request( [], 'subscriber' );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'Permission error', $response['data'] );
		$this->assertSame( [], $this->seen );
	}

	public function test_an_unknown_library_is_refused(): void {
		$this->answer_with( 'A description.' );

		$response = $this->request( [ 'library' => 'nonesuch' ] );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'Invalid library', $response['data'] );
	}

	public function test_without_a_provider_it_says_so(): void {
		$response = $this->request();

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'No AI model is set up on this site', $response['data'] );
	}

	public function test_a_provider_error_comes_back_as_a_message(): void {
		$this->answer_with( new WP_Error( 'prompt_client_error', 'Rate limit', [ 'status' => 429 ] ) );

		$response = $this->request();

		$this->assertFalse( $response['success'] );
		$this->assertStringContainsString( 'limiting requests', $response['data'] );
	}

	public function test_a_chart_with_no_data_says_so(): void {
		$this->answer_with( 'A description.' );

		$response = $this->request( [
			'post_meta' => [ 'library' => 'chartjs', 'type' => 'line', 'parse_in' => 'rows', 'theme' => '_default', 'data' => wp_json_encode( [ [ [ '' ] ] ] ) ],
		] );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'This chart has no data to describe yet', $response['data'] );
	}

	public function test_instructions_are_kept_short(): void {
		$this->answer_with( 'A description.' );

		$this->request( [ 'instructions' => str_repeat( 'x', 600 ) ] );

		$this->assertSame( M_Chart_AI::MAX_INSTRUCTIONS, strlen( $this->seen['args']['instructions'] ) );
	}

	public function test_the_instructions_sent_stand_in_for_the_extra_instructions_setting(): void {
		m_chart()->update_setting( 'ai_instructions', 'Use British spelling' );

		$this->answer_with( 'A description.' );
		$this->request( [ 'instructions' => 'Compare <2020> & "2024"' ] );

		// Kept as typed, the way the setting is
		$this->assertSame( 'Compare <2020> & "2024"', $this->seen['args']['instructions'] );

		$prompt = m_chart()->ai()->get_prompt( $this->seen['facts'], $this->seen['args'] )['system'];

		$this->assertStringContainsString( 'Additional guidance from the site owner: Compare <2020> & "2024"', $prompt );
		$this->assertStringNotContainsString( 'British spelling', $prompt );
	}

	public function test_instructions_sent_empty_mean_no_extra_instructions(): void {
		m_chart()->update_setting( 'ai_instructions', 'Use British spelling' );

		$this->answer_with( 'A description.' );
		$this->request( [ 'instructions' => '  ' ] );

		$this->assertSame( '', $this->seen['args']['instructions'] );
		$this->assertStringNotContainsString( 'Additional guidance', m_chart()->ai()->get_prompt( $this->seen['facts'], $this->seen['args'] )['system'] );
	}

	public function test_a_request_without_instructions_leaves_the_setting_in_charge(): void {
		m_chart()->update_setting( 'ai_instructions', 'Use British spelling' );

		$this->answer_with( 'A description.' );
		$this->request( [ 'instructions' => null ] );

		$this->assertArrayNotHasKey( 'instructions', $this->seen['args'] );
		$this->assertStringContainsString( 'Additional guidance from the site owner: Use British spelling', m_chart()->ai()->get_prompt( $this->seen['facts'], $this->seen['args'] )['system'] );
	}

	public function test_what_the_field_holds_comes_before_the_instructions_saved_with_the_chart(): void {
		$this->answer_with( 'A description.' );

		add_action( 'm_chart_ai_pre_description', static function ( $description, $facts ) {
			// The chart being described has instructions saved with it
			m_chart()->ai()->set_chart_instructions( $facts['post_id'], 'Saved with the chart' );

			return $description;
		}, 5, 2 );

		$this->request( [ 'instructions' => 'Typed a moment ago' ] );

		$this->assertSame( 'Typed a moment ago', $this->seen['args']['instructions'] );
	}
}
