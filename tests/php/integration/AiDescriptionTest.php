<?php
/**
 * Integration tests for generating a chart description: availability, the prompt, the clean up of what a model
 * returns, and the settings that steer it
 *
 * No test here calls an AI provider, m_chart_ai_pre_description stands in for the model
 */

declare( strict_types=1 );

final class AiDescriptionTest extends M_Chart_Integration_Test_Case {

	public function set_up(): void {
		parent::set_up();

		m_chart()->ai()->reset_availability();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	public function tear_down(): void {
		m_chart()->ai()->reset_availability();

		parent::tear_down();
	}

	/**
	 * Have the model answer with a given text and note what it was asked
	 *
	 * @return ArrayObject filled with 'facts' and 'args' when a description is asked for
	 */
	private function answer_with( $answer ): ArrayObject {
		$seen = new ArrayObject();

		add_filter( 'm_chart_ai_pre_description', static function ( $description, $facts, $args ) use ( $answer, $seen ) {
			$seen['facts'] = $facts;
			$seen['args']  = $args;
			$seen['calls'] = ( $seen['calls'] ?? 0 ) + 1;

			return $answer;
		}, 10, 3 );

		return $seen;
	}

	public function test_it_is_not_available_until_a_provider_is_set_up(): void {
		// The test site has WordPress' AI client (or is too old to) and no connector
		$this->assertFalse( m_chart()->ai()->is_available() );

		$result = m_chart()->ai()->generate_description( $this->create_chart() );

		$this->assertWPError( $result );
		$this->assertSame( 'm_chart_ai_unavailable', $result->get_error_code() );
	}

	public function test_availability_can_be_decided_by_a_filter(): void {
		add_filter( 'm_chart_ai_available', '__return_true' );

		$this->assertTrue( m_chart()->ai()->is_available() );

		remove_filter( 'm_chart_ai_available', '__return_true' );
		m_chart()->ai()->reset_availability();

		add_filter( 'm_chart_ai_available', '__return_false' );

		$this->assertFalse( m_chart()->ai()->is_available() );
	}

	public function test_ai_turned_off_for_the_site_makes_it_unavailable(): void {
		if ( ! function_exists( 'wp_supports_ai' ) ) {
			$this->markTestSkipped( 'This WordPress has no AI client' );
		}

		add_filter( 'wp_supports_ai', '__return_false' );

		$this->assertFalse( m_chart()->ai()->is_available() );
	}

	public function test_a_description_is_cleaned_filtered_and_returned(): void {
		$post_id = $this->create_chart( [ 'post_title' => 'Pickle sales' ] );
		$seen    = $this->answer_with( "  \"Sales rose <b>steadily</b>,\nfrom 1 to 2.\"  " );

		add_filter( 'm_chart_ai_description', static fn( $description, $facts, $args ) => $description . ' [' . $facts['title'] . '/' . $args['context'] . ']', 10, 3 );

		$description = m_chart()->ai()->generate_description( $post_id, [ 'context' => 'bulk' ] );

		$this->assertSame( 'Sales rose steadily, from 1 to 2. [Pickle sales/bulk]', $description );
		$this->assertSame( 'Pickle sales', $seen['facts']['title'] );
		$this->assertSame( 'bulk', $seen['args']['context'] );
	}

	public function test_an_error_from_the_model_is_passed_on(): void {
		$this->answer_with( new WP_Error( 'prompt_network_error', 'cURL error 28' ) );

		$result = m_chart()->ai()->generate_description( $this->create_chart() );

		$this->assertWPError( $result );
		$this->assertSame( 'prompt_network_error', $result->get_error_code() );
	}

	public function test_an_answer_with_nothing_in_it_is_an_error(): void {
		$this->answer_with( " <p> </p>\n" );

		$result = m_chart()->ai()->generate_description( $this->create_chart() );

		$this->assertWPError( $result );
		$this->assertSame( 'm_chart_ai_empty', $result->get_error_code() );
	}

	public function test_a_chart_without_data_is_never_sent_to_the_model(): void {
		$seen   = $this->answer_with( 'Should not be asked' );
		$result = m_chart()->ai()->generate_description( $this->create_chart( [], [ 'data' => [ 'sets' => [ [ [ '' ] ] ] ] ] ) );

		$this->assertWPError( $result );
		$this->assertSame( 'm_chart_ai_no_data', $result->get_error_code() );
		$this->assertArrayNotHasKey( 'calls', $seen );
	}

	public function test_answers_are_reduced_to_one_plain_paragraph(): void {
		$this->assertSame( 'One. Two.', M_Chart_AI::clean_description( "One.\n\nTwo." ) );
		$this->assertSame( 'It said "no" twice', M_Chart_AI::clean_description( 'It said "no" twice' ) );
		$this->assertSame( 'Quoted whole', M_Chart_AI::clean_description( '“Quoted whole”' ) );
		$this->assertSame( 'R&D rose, café sales and 泡菜 fell', M_Chart_AI::clean_description( 'R&D rose, café sales and 泡菜 fell' ) );
		$this->assertSame( 'Tags go', M_Chart_AI::clean_description( '<script>alert(1)</script><em>Tags</em> go' ) );
		$this->assertSame( '', M_Chart_AI::clean_description( [ 'not text' ] ) );

		$long = str_repeat( 'A sentence of some length. ', 100 );
		$cut  = M_Chart_AI::clean_description( $long );

		$this->assertLessThanOrEqual( M_Chart_AI::MAX_LENGTH, mb_strlen( $cut ) );
		$this->assertStringEndsWith( 'length.', $cut );
	}

	public function test_the_prompt_follows_the_default_settings(): void {
		$facts  = m_chart()->ai()->get_chart_facts( $this->create_chart( [ 'post_title' => 'Pickle sales' ] ) );
		$prompt = m_chart()->ai()->get_prompt( $facts );

		$this->assertStringContainsString( 'Write two or three sentences, about 50 to 70 words in total.', $prompt['system'] );
		$this->assertStringContainsString( 'at about an 8th grade reading level', $prompt['system'] );
		$this->assertStringContainsString( 'Write in the language of the locale ' . get_locale() . '.', $prompt['system'] );
		$this->assertStringContainsString( 'Use only the facts between <chart> and </chart>', $prompt['system'] );
		$this->assertStringNotContainsString( 'Additional guidance', $prompt['system'] );
		$this->assertStringNotContainsString( 'For this chart specifically', $prompt['system'] );

		$this->assertStringStartsWith( "<chart>\nChart type: Column", $prompt['user'] );
		$this->assertStringEndsWith( "\n</chart>", $prompt['user'] );
		$this->assertStringContainsString( 'Title: Pickle sales', $prompt['user'] );
	}

	public function test_the_prompt_follows_the_site_settings(): void {
		m_chart()->update_setting( 'ai_audience', 'expert' );
		m_chart()->update_setting( 'ai_field', 'public health' );
		m_chart()->update_setting( 'ai_length', 'brief' );
		m_chart()->update_setting( 'ai_instructions', 'Use British spelling' );

		$facts  = m_chart()->ai()->get_chart_facts( $this->create_chart() );
		$prompt = m_chart()->ai()->get_prompt( $facts, [ 'locale' => 'fr_FR' ] );

		$this->assertStringContainsString( 'Write one sentence of at most 30 words.', $prompt['system'] );
		$this->assertStringContainsString( 'Write for professionals in public health. Use the precise terms', $prompt['system'] );
		$this->assertStringContainsString( 'Write in the language of the locale fr_FR.', $prompt['system'] );
		$this->assertStringContainsString( 'Additional guidance from the site owner: Use British spelling', $prompt['system'] );

		// Instructions handed over stand in for the setting, the edit screen sends its instructions field this way
		$prompt = m_chart()->ai()->get_prompt( $facts, [ 'instructions' => 'Focus on the 2020 dip' ] );

		$this->assertStringContainsString( 'Additional guidance from the site owner: Focus on the 2020 dip', $prompt['system'] );
		$this->assertStringNotContainsString( 'British spelling', $prompt['system'] );
	}

	public function test_an_expert_audience_without_a_field_does_not_guess_one(): void {
		m_chart()->update_setting( 'ai_audience', 'expert' );

		$prompt = m_chart()->ai()->get_prompt( m_chart()->ai()->get_chart_facts( $this->create_chart() ) );

		$this->assertStringContainsString( 'Write for readers who already know this chart\'s subject. Use the precise terms', $prompt['system'] );
		$this->assertStringNotContainsString( 'professionals in', $prompt['system'] );
	}

	public function test_the_field_is_only_used_for_the_expert_audience(): void {
		m_chart()->update_setting( 'ai_field', 'public health' );

		$prompt = m_chart()->ai()->get_prompt( m_chart()->ai()->get_chart_facts( $this->create_chart() ) );

		$this->assertStringNotContainsString( 'public health', $prompt['system'] );
	}

	public function test_audiences_can_be_added_and_an_unknown_one_falls_back(): void {
		add_filter( 'm_chart_ai_audiences', static function ( $audiences ) {
			$audiences['kids'] = [ 'label' => 'Children', 'instruction' => 'Write for a ten year old.' ];

			return $audiences;
		} );

		$facts = m_chart()->ai()->get_chart_facts( $this->create_chart() );

		$this->assertStringContainsString( 'Write for a ten year old.', m_chart()->ai()->get_prompt( $facts, [ 'audience' => 'kids' ] )['system'] );
		$this->assertStringContainsString( '8th grade', m_chart()->ai()->get_prompt( $facts, [ 'audience' => 'nobody' ] )['system'] );

		// And the setting takes the added one
		m_chart()->update_setting( 'ai_audience', 'kids' );

		$this->assertSame( 'kids', m_chart()->get_settings( 'ai_audience' ) );
	}

	public function test_the_prompt_can_be_filtered_but_not_broken(): void {
		$facts = m_chart()->ai()->get_chart_facts( $this->create_chart() );

		add_filter( 'm_chart_ai_prompt', static function ( $prompt ) {
			$prompt['system'] .= "\nEnd with the year.";

			return $prompt;
		} );

		$this->assertStringEndsWith( 'End with the year.', m_chart()->ai()->get_prompt( $facts )['system'] );

		add_filter( 'm_chart_ai_prompt', '__return_null', 20 );

		$this->assertStringContainsString( '<chart>', m_chart()->ai()->get_prompt( $facts )['user'] );
	}

	public function test_errors_become_messages_someone_can_act_on(): void {
		$ai = m_chart()->ai();

		$this->assertStringContainsString( 'Settings > Connectors', $ai->get_error_message( new WP_Error( 'prompt_client_error', 'Unauthorized', [ 'status' => 401 ] ) ) );
		$this->assertStringContainsString( 'limiting requests', $ai->get_error_message( new WP_Error( 'prompt_client_error', 'Too many', [ 'status' => 429 ] ) ) );
		$this->assertStringContainsString( 'could not be reached', $ai->get_error_message( new WP_Error( 'prompt_network_error', 'cURL error 28' ) ) );
		$this->assertStringContainsString( 'turned off', $ai->get_error_message( new WP_Error( 'prompt_prevented', 'Prevented' ) ) );
		$this->assertStringContainsString( 'more data than', $ai->get_error_message( new WP_Error( 'prompt_token_limit_reached', 'Too long' ) ) );
		$this->assertStringContainsString( 'Model not found', $ai->get_error_message( new WP_Error( 'prompt_client_error', 'Model not found', [ 'status' => 404 ] ) ) );
		$this->assertSame( 'This chart has no data to describe yet', $ai->get_error_message( new WP_Error( 'm_chart_ai_no_data', 'This chart has no data to describe yet' ) ) );

		$this->assertTrue( $ai->is_retryable( new WP_Error( 'prompt_network_error', '' ) ) );
		$this->assertTrue( $ai->is_retryable( new WP_Error( 'prompt_upstream_server_error', '', [ 'status' => 503 ] ) ) );
		$this->assertTrue( $ai->is_retryable( new WP_Error( 'prompt_client_error', '', [ 'status' => 429 ] ) ) );
		$this->assertFalse( $ai->is_retryable( new WP_Error( 'prompt_client_error', '', [ 'status' => 401 ] ) ) );
		$this->assertFalse( $ai->is_retryable( new WP_Error( 'prompt_token_limit_reached', '' ) ) );
		$this->assertFalse( $ai->is_retryable( new WP_Error( 'm_chart_ai_no_data', '' ) ) );
	}

	/**
	 * @dataProvider ai_setting_values
	 */
	public function test_each_ai_setting_only_stores_a_value_it_accepts( string $setting, $submitted, $expected ): void {
		$_POST[ m_chart()->slug ] = wp_slash( [
			$setting => $submitted,
			'nonce'  => wp_create_nonce( m_chart()->slug . '-save-settings' ),
		] );

		m_chart()->admin()->admin_init();

		$this->assertSame( $expected, get_option( m_chart()->slug )[ $setting ] );
	}

	public static function ai_setting_values(): array {
		return [
			'audience'                      => [ 'ai_audience', 'simple', 'simple' ],
			'audience unknown'              => [ 'ai_audience', 'robots', 'general' ],
			'audience as a list'            => [ 'ai_audience', [ 'expert' ], 'general' ],
			'length'                        => [ 'ai_length', 'detailed', 'detailed' ],
			'length unknown'                => [ 'ai_length', 'epic', 'standard' ],
			'auto on'                       => [ 'ai_auto_generate', 'enabled', 'enabled' ],
			'auto off'                      => [ 'ai_auto_generate', '', '' ],
			'auto unknown'                  => [ 'ai_auto_generate', 'yes', '' ],
			'field'                         => [ 'ai_field', 'public health', 'public health' ],
			// Text is kept as typed, it is escaped where the settings page prints it
			'field as typed'                => [ 'ai_field', "R&D \"labs\" <5 staff\\n", 'R&D "labs" <5 staff\\n' ],
			'field on one line'             => [ 'ai_field', "public\n  health", 'public health' ],
			'field too long'                => [ 'ai_field', str_repeat( 'a', 150 ), str_repeat( 'a', 100 ) ],
			'field as a list'               => [ 'ai_field', [ 'x' ], '' ],
			'instructions as typed'         => [ 'ai_instructions', "Say \"R&D\", not R and D.\nKeep <5% as written.", "Say \"R&D\", not R and D.\nKeep <5% as written." ],
			'instructions too long'         => [ 'ai_instructions', str_repeat( 'é', 600 ), str_repeat( 'é', 500 ) ],
			'instructions control chars'    => [ 'ai_instructions', "Be\0 brief\x07", 'Be brief' ],
			'model'                         => [ 'ai_model', 'claude-haiku-4-5', 'claude-haiku-4-5' ],
			'model with a slash'            => [ 'ai_model', 'deepseek/deepseek-chat', 'deepseek/deepseek-chat' ],
			'model with a colon'            => [ 'ai_model', 'llama3.2:3b', 'llama3.2:3b' ],
			'model emptied'                 => [ 'ai_model', '', '' ],
			'model with a space'            => [ 'ai_model', 'gpt 4', '' ],
			'model with markup'             => [ 'ai_model', 'x"><script>', '' ],
			'model too long'                => [ 'ai_model', str_repeat( 'm', 101 ), '' ],
		];
	}
}
