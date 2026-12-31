<?php
/**
 * Integration tests for descriptions generated without anyone looking: the queue, the bulk action and auto on publish
 *
 * These write to charts that are live, so what matters most here is what they leave alone:
 * an excerpt someone wrote, a chart behind a password, and every character of the title
 * m_chart_ai_pre_description stands in for the model
 */

declare( strict_types=1 );

final class AiQueueTest extends M_Chart_Integration_Test_Case {

	// The post IDs the stand in for the model was asked about, in order
	private array $asked = [];

	// What it answers with: a string, a WP_Error, or a callable given the post ID
	private $answer = 'A generated description.';

	public function set_up(): void {
		parent::set_up();

		$this->asked  = [];
		$this->answer = 'A generated description.';

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		add_filter( 'm_chart_ai_available', '__return_true' );
		m_chart()->ai()->reset_availability();

		add_filter( 'm_chart_ai_pre_description', function ( $description, $facts ) {
			$this->asked[] = $facts['post_id'];

			return is_callable( $this->answer ) ? ( $this->answer )( $facts['post_id'] ) : $this->answer;
		}, 10, 2 );

		delete_option( M_Chart_AI::LOCK_OPTION );
		wp_clear_scheduled_hook( M_Chart_AI::QUEUE_HOOK );
	}

	public function tear_down(): void {
		m_chart()->ai()->reset_availability();
		wp_clear_scheduled_hook( M_Chart_AI::QUEUE_HOOK );

		parent::tear_down();
	}

	/**
	 * A chart without an excerpt, the test factory writes one into every post it makes unless told otherwise
	 */
	private function chart( array $post_args = [], array $meta = [] ): int {
		return $this->create_chart( array_merge( [ 'post_excerpt' => '' ], $post_args ), $meta );
	}

	private function excerpt( int $post_id ): string {
		return (string) get_post_field( 'post_excerpt', $post_id, 'raw' );
	}

	private function is_queued( int $post_id ): bool {
		return metadata_exists( 'post', $post_id, M_Chart_AI::QUEUE_META );
	}

	public function test_which_charts_can_be_described_unattended(): void {
		$ai = m_chart()->ai();

		$this->assertSame( '', $ai->get_skip_reason( get_post( $this->chart() ) ) );
		$this->assertSame( '', $ai->get_skip_reason( get_post( $this->chart( [ 'post_status' => 'draft' ] ) ) ) );
		$this->assertSame( 'has_excerpt', $ai->get_skip_reason( get_post( $this->chart( [ 'post_excerpt' => 'Mine' ] ) ) ) );
		$this->assertSame( 'protected', $ai->get_skip_reason( get_post( $this->chart( [ 'post_password' => 'secret' ] ) ) ) );
		$this->assertSame( 'invalid', $ai->get_skip_reason( get_post( $this->chart( [ 'post_status' => 'trash' ] ) ) ) );
		$this->assertSame( 'invalid', $ai->get_skip_reason( get_post( self::factory()->post->create() ) ) );

		// A chart some plugin shows as a table never prints its excerpt
		$post_id = $this->chart();

		add_filter( 'm_chart_render_uses_chartjs', '__return_false' );

		$this->assertSame( 'not_shown', $ai->get_skip_reason( get_post( $post_id ) ) );
	}

	public function test_a_chart_is_only_queued_once(): void {
		$post_id = $this->chart();

		$this->assertTrue( m_chart()->ai()->enqueue( $post_id, 'bulk' ) );
		$this->assertFalse( m_chart()->ai()->enqueue( $post_id, 'auto' ) );

		$state = m_chart()->ai()->get_state( $post_id );

		$this->assertSame( 'queued', $state['status'] );
		$this->assertSame( 'bulk', $state['context'] );
		$this->assertSame( 0, $state['attempts'] );
	}

	public function test_the_queue_meta_cannot_be_edited_as_a_custom_field(): void {
		$this->assertTrue( is_protected_meta( M_Chart_AI::QUEUE_META, 'post' ) );
		$this->assertTrue( is_protected_meta( M_Chart_AI::STATE_META, 'post' ) );
		$this->assertTrue( apply_filters( 'wxr_export_skip_postmeta', false, M_Chart_AI::QUEUE_META, (object) [] ) );
		$this->assertTrue( apply_filters( 'wxr_export_skip_postmeta', false, M_Chart_AI::STATE_META, (object) [] ) );
		$this->assertFalse( apply_filters( 'wxr_export_skip_postmeta', false, m_chart()->slug, (object) [] ) );
	}

	public function test_the_worker_writes_the_description_and_clears_the_queue(): void {
		$first  = $this->chart();
		$second = $this->chart();
		$saved  = [];

		add_action( 'm_chart_ai_description_saved', static function ( $post_id, $description, $context ) use ( &$saved ) {
			$saved[] = [ $post_id, $description, $context ];
		}, 10, 3 );

		m_chart()->ai()->enqueue( $first, 'bulk' );
		m_chart()->ai()->enqueue( $second, 'auto' );
		m_chart()->ai()->process_queue();

		$this->assertSame( 'A generated description.', $this->excerpt( $first ) );
		$this->assertSame( 'A generated description.', $this->excerpt( $second ) );
		$this->assertEqualsCanonicalizing( [ $first, $second ], $this->asked );
		$this->assertFalse( $this->is_queued( $first ) );
		$this->assertSame( '', m_chart()->ai()->get_state( $first )['status'] );
		$this->assertFalse( metadata_exists( 'post', $first, M_Chart_AI::STATE_META ) );
		$this->assertContains( [ $second, 'A generated description.', 'auto' ], $saved );
		$this->assertFalse( wp_next_scheduled( M_Chart_AI::QUEUE_HOOK ), 'nothing is left to come back for' );
		$this->assertFalse( get_option( M_Chart_AI::LOCK_OPTION ), 'the lock is let go' );
	}

	public function test_saving_the_description_leaves_the_rest_of_the_chart_exactly_as_it_was(): void {
		global $wpdb;

		$post_id = $this->chart();
		$title   = 'R&D <sub>2</sub> "spend" x < y > z &amp; more';

		// Put there directly, the way an administrator's save stores it
		$wpdb->update( $wpdb->posts, [ 'post_title' => $title ], [ 'ID' => $post_id ] );
		clean_post_cache( $post_id );

		$before = get_post( $post_id );
		$meta   = get_post_meta( $post_id, m_chart()->slug, true );

		// A cron run has no user, which is when a save through wp_update_post() would filter the title
		wp_set_current_user( 0 );

		m_chart()->ai()->enqueue( $post_id );
		m_chart()->ai()->process_queue();

		$after = get_post( $post_id );

		$this->assertSame( 'A generated description.', $after->post_excerpt );
		$this->assertSame( $title, $after->post_title );
		$this->assertSame( $before->post_modified, $after->post_modified );
		$this->assertSame( $before->post_status, $after->post_status );
		$this->assertSame( $meta, get_post_meta( $post_id, m_chart()->slug, true ) );
	}

	public function test_an_excerpt_written_during_the_model_call_is_not_overwritten(): void {
		$post_id = $this->chart();

		$this->answer = static function ( $id ) {
			wp_update_post( [ 'ID' => $id, 'post_excerpt' => 'Written by a person meanwhile' ] );

			return 'A generated description.';
		};

		m_chart()->ai()->enqueue( $post_id );
		m_chart()->ai()->process_queue();

		$this->assertSame( 'Written by a person meanwhile', $this->excerpt( $post_id ) );
		$this->assertFalse( $this->is_queued( $post_id ) );
		$this->assertFalse( m_chart()->ai()->save_description( $post_id, 'Another try' ) );
		$this->assertSame( 'Written by a person meanwhile', $this->excerpt( $post_id ) );
	}

	public function test_only_charts_are_ever_written_to(): void {
		$page = self::factory()->post->create( [ 'post_type' => 'page', 'post_excerpt' => '' ] );

		$this->assertFalse( m_chart()->ai()->save_description( $page, 'Not for pages' ) );
		$this->assertSame( '', $this->excerpt( $page ) );
	}

	public function test_a_chart_that_no_longer_qualifies_is_dropped_without_asking_the_model(): void {
		$gained_excerpt = $this->chart();
		$trashed        = $this->chart();

		m_chart()->ai()->enqueue( $gained_excerpt );
		m_chart()->ai()->enqueue( $trashed );

		wp_update_post( [ 'ID' => $gained_excerpt, 'post_excerpt' => 'Mine' ] );
		wp_trash_post( $trashed );

		m_chart()->ai()->process_queue();

		$this->assertSame( [], $this->asked );
		$this->assertFalse( $this->is_queued( $gained_excerpt ) );
		$this->assertFalse( $this->is_queued( $trashed ) );
		$this->assertSame( 'Mine', $this->excerpt( $gained_excerpt ) );
	}

	public function test_a_failure_that_may_pass_is_tried_again_later_and_stops_the_run(): void {
		$first  = $this->chart();
		$second = $this->chart();

		m_chart()->ai()->enqueue( $first );
		// Queued a moment later so the order is certain
		m_chart()->ai()->enqueue( $second );
		update_post_meta( $first, M_Chart_AI::QUEUE_META, time() - 10 );

		$this->answer = new WP_Error( 'prompt_client_error', 'Slow down', [ 'status' => 429 ] );

		$started = time();

		m_chart()->ai()->process_queue();

		$this->assertSame( [ $first ], $this->asked, 'the next chart is not sent into the same wall' );
		$this->assertTrue( $this->is_queued( $first ) );
		$this->assertTrue( $this->is_queued( $second ) );
		$this->assertGreaterThanOrEqual( $started + 120, (int) get_post_meta( $first, M_Chart_AI::QUEUE_META, true ), 'it waits before the next try' );

		$state = m_chart()->ai()->get_state( $first );

		$this->assertSame( 'queued', $state['status'] );
		$this->assertSame( 1, $state['attempts'] );

		// The worker comes back for what is left
		$this->assertNotFalse( wp_next_scheduled( M_Chart_AI::QUEUE_HOOK ) );
	}

	public function test_a_failure_that_keeps_happening_is_given_up_on(): void {
		$post_id = $this->chart();

		m_chart()->ai()->enqueue( $post_id );

		$this->answer = new WP_Error( 'prompt_network_error', 'cURL error 28' );

		for ( $try = 1; $try <= M_Chart_AI::MAX_ATTEMPTS; $try++ ) {
			// Make it due again
			if ( $this->is_queued( $post_id ) ) {
				update_post_meta( $post_id, M_Chart_AI::QUEUE_META, time() - 1 );
			}

			m_chart()->ai()->process_queue();
		}

		$state = m_chart()->ai()->get_state( $post_id );

		$this->assertCount( M_Chart_AI::MAX_ATTEMPTS, $this->asked );
		$this->assertFalse( $this->is_queued( $post_id ) );
		$this->assertSame( 'failed', $state['status'] );
		$this->assertStringContainsString( 'could not be reached', $state['error'] );
		$this->assertSame( '', $this->excerpt( $post_id ) );
	}

	public function test_a_failure_that_will_not_pass_is_final_and_the_run_carries_on(): void {
		$first  = $this->chart();
		$second = $this->chart();

		m_chart()->ai()->enqueue( $first );
		m_chart()->ai()->enqueue( $second );
		update_post_meta( $first, M_Chart_AI::QUEUE_META, time() - 10 );

		$this->answer = static fn( $id ) => $id === $first
			? new WP_Error( 'prompt_token_limit_reached', 'Too long' )
			: 'A generated description.';

		m_chart()->ai()->process_queue();

		$this->assertSame( [ $first, $second ], $this->asked );
		$this->assertSame( 'failed', m_chart()->ai()->get_state( $first )['status'] );
		$this->assertStringContainsString( 'more data than', m_chart()->ai()->get_state( $first )['error'] );
		$this->assertFalse( $this->is_queued( $first ) );
		$this->assertSame( 'A generated description.', $this->excerpt( $second ) );

		// It can be queued again, with a clean slate
		$this->assertTrue( m_chart()->ai()->enqueue( $first ) );
		$this->assertSame( 'queued', m_chart()->ai()->get_state( $first )['status'] );
		$this->assertSame( '', m_chart()->ai()->get_state( $first )['error'] );
	}

	public function test_a_run_that_died_mid_request_does_not_loop_for_ever(): void {
		$post_id = $this->chart();

		m_chart()->ai()->enqueue( $post_id );

		// As left behind by runs that were killed after counting the attempt
		update_post_meta( $post_id, M_Chart_AI::STATE_META, [ 'status' => 'queued', 'attempts' => M_Chart_AI::MAX_ATTEMPTS, 'context' => 'bulk', 'error' => '' ] );

		m_chart()->ai()->process_queue();

		$this->assertSame( [], $this->asked );
		$this->assertSame( 'failed', m_chart()->ai()->get_state( $post_id )['status'] );
		$this->assertFalse( $this->is_queued( $post_id ) );
	}

	public function test_a_run_that_is_cut_short_mid_request_has_another_booked_to_take_over(): void {
		$post_id = $this->chart();

		m_chart()->ai()->enqueue( $post_id );

		// WordPress takes a run off its schedule before it starts it
		wp_clear_scheduled_hook( M_Chart_AI::QUEUE_HOOK );

		// Nothing that follows the model's answer gets to run, which is as close as a test comes to a host killing the request
		$this->answer = static function () {
			throw new DomainException( 'Killed' );
		};

		$started   = time();
		$cut_short = false;

		try {
			m_chart()->ai()->process_queue();
		} catch ( DomainException $e ) {
			$cut_short = true;
		}

		$booked = wp_next_scheduled( M_Chart_AI::QUEUE_HOOK );

		$this->assertTrue( $cut_short );
		$this->assertTrue( $this->is_queued( $post_id ) );
		$this->assertNotFalse( $booked, 'a run is left on the schedule to take over' );
		$this->assertGreaterThanOrEqual( $started + M_Chart_AI::LOCK_SECONDS, $booked, 'for when the dead run\'s claim on the queue has lapsed' );

		// A killed run doesn't let go of the queue either, the run that takes over finds its claim there and lapsed
		update_option( M_Chart_AI::LOCK_OPTION, time() - M_Chart_AI::LOCK_SECONDS );
		wp_clear_scheduled_hook( M_Chart_AI::QUEUE_HOOK );

		$this->answer = 'A generated description.';

		m_chart()->ai()->process_queue();

		$this->assertSame( 'A generated description.', $this->excerpt( $post_id ) );
		$this->assertSame( 2, count( $this->asked ) );
		$this->assertFalse( wp_next_scheduled( M_Chart_AI::QUEUE_HOOK ), 'nothing is left to come back for' );
	}

	public function test_a_run_that_is_turned_away_books_one_for_when_the_claim_has_lapsed(): void {
		$post_id = $this->chart();

		m_chart()->ai()->enqueue( $post_id );

		// Another run holds the queue, and the only run on the schedule is this one
		add_option( M_Chart_AI::LOCK_OPTION, time(), '', false );
		wp_clear_scheduled_hook( M_Chart_AI::QUEUE_HOOK );

		$started = time();

		m_chart()->ai()->process_queue();

		$this->assertSame( [], $this->asked );
		$this->assertGreaterThanOrEqual( $started + M_Chart_AI::LOCK_SECONDS, wp_next_scheduled( M_Chart_AI::QUEUE_HOOK ) );
	}

	public function test_a_run_with_nothing_to_do_books_nothing(): void {
		m_chart()->ai()->process_queue();

		$this->assertFalse( wp_next_scheduled( M_Chart_AI::QUEUE_HOOK ) );
		$this->assertFalse( get_option( M_Chart_AI::LOCK_OPTION ) );
	}

	public function test_only_one_run_works_the_queue_at_a_time(): void {
		$post_id = $this->chart();

		m_chart()->ai()->enqueue( $post_id );

		add_option( M_Chart_AI::LOCK_OPTION, time(), '', false );

		m_chart()->ai()->process_queue();

		$this->assertSame( [], $this->asked, 'a run that holds the lock is left to it' );

		// A lock nobody let go of is taken over
		update_option( M_Chart_AI::LOCK_OPTION, time() - HOUR_IN_SECONDS );

		m_chart()->ai()->process_queue();

		$this->assertSame( [ $post_id ], $this->asked );
	}

	/**
	 * What the lock holds in the options table, read past WordPress' option cache
	 */
	private function lock_in_the_table(): ?string {
		global $wpdb;

		return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", M_Chart_AI::LOCK_OPTION ) );
	}

	public function test_a_run_holds_the_queue_while_it_works_and_lets_go_after(): void {
		$post_id = $this->chart();
		$held    = null;

		$this->answer = function () use ( &$held ) {
			$held = $this->lock_in_the_table();

			return 'A generated description.';
		};

		m_chart()->ai()->enqueue( $post_id );

		$started = time();

		m_chart()->ai()->process_queue();

		$this->assertGreaterThanOrEqual( $started, (int) $held, 'The claim says when it was made' );
		$this->assertNull( $this->lock_in_the_table(), 'And is gone once the run is over' );
	}

	public function test_a_claim_made_by_a_run_this_one_has_not_heard_of_still_holds(): void {
		global $wpdb;

		$post_id = $this->chart();

		m_chart()->ai()->enqueue( $post_id );

		// This request has looked for the lock and found none, which WordPress remembers
		$this->assertFalse( get_option( M_Chart_AI::LOCK_OPTION ) );

		// Then another run claims the queue, in its own request, which this one's memory knows nothing about
		// Looking first and writing after would write over that claim here and have two runs working the queue
		$theirs = (string) ( time() - 10 );

		$wpdb->insert( $wpdb->options, [ 'option_name' => M_Chart_AI::LOCK_OPTION, 'option_value' => $theirs, 'autoload' => 'off' ] );

		m_chart()->ai()->process_queue();

		$this->assertSame( [], $this->asked, 'The run is turned away' );
		$this->assertSame( $theirs, $this->lock_in_the_table(), 'And the other run\'s claim is as it was' );
	}

	public function test_of_two_runs_that_find_a_lapsed_claim_only_one_takes_it_over(): void {
		global $wpdb;

		$post_id = $this->chart();

		m_chart()->ai()->enqueue( $post_id );

		$wpdb->insert( $wpdb->options, [ 'option_name' => M_Chart_AI::LOCK_OPTION, 'option_value' => (string) ( time() - HOUR_IN_SECONDS ), 'autoload' => 'off' ] );

		// Another run takes the lapsed claim over in the moment between this run reading it and this run taking it
		$theirs   = (string) ( time() - 5 );
		$stepped  = false;
		$overtake = static function ( $query ) use ( &$overtake, &$stepped, $theirs, $wpdb ) {
			if ( 0 === strpos( $query, 'UPDATE' ) && false !== strpos( $query, M_Chart_AI::LOCK_OPTION ) ) {
				remove_filter( 'query', $overtake );

				$stepped = true;

				$wpdb->update( $wpdb->options, [ 'option_value' => $theirs ], [ 'option_name' => M_Chart_AI::LOCK_OPTION ] );
			}

			return $query;
		};

		add_filter( 'query', $overtake );

		m_chart()->ai()->process_queue();

		remove_filter( 'query', $overtake );

		$this->assertTrue( $stepped, 'The other run got in first' );
		$this->assertSame( [], $this->asked, 'This run is turned away' );
		$this->assertSame( $theirs, $this->lock_in_the_table(), 'And the claim is the other run\'s' );
	}

	public function test_scheduling_never_pushes_a_run_later(): void {
		$soon  = time() + 60;
		$later = time() + 3600;

		m_chart()->ai()->schedule_worker( $later );

		$this->assertSame( $later, wp_next_scheduled( M_Chart_AI::QUEUE_HOOK ) );

		m_chart()->ai()->schedule_worker( $soon );

		$this->assertSame( $soon, wp_next_scheduled( M_Chart_AI::QUEUE_HOOK ) );

		m_chart()->ai()->schedule_worker( $later );

		$this->assertSame( $soon, wp_next_scheduled( M_Chart_AI::QUEUE_HOOK ) );
	}

	public function test_publishing_a_chart_queues_it_when_the_setting_is_on(): void {
		m_chart()->update_setting( 'ai_auto_generate', 'enabled' );

		$draft = $this->chart( [ 'post_status' => 'draft' ] );

		$this->assertFalse( $this->is_queued( $draft ), 'a draft is left alone' );

		wp_update_post( [ 'ID' => $draft, 'post_status' => 'publish' ] );

		$this->assertTrue( $this->is_queued( $draft ) );
		$this->assertSame( 'auto', m_chart()->ai()->get_state( $draft )['context'] );
		$this->assertNotFalse( wp_next_scheduled( M_Chart_AI::QUEUE_HOOK ) );
		$this->assertSame( [], $this->asked, 'the save itself never waits on the model' );
	}

	public function test_a_later_save_of_a_published_chart_does_not_queue_it(): void {
		$post_id = $this->chart( [ 'post_status' => 'draft' ] );

		wp_update_post( [ 'ID' => $post_id, 'post_status' => 'publish' ] );

		m_chart()->update_setting( 'ai_auto_generate', 'enabled' );

		// Someone who emptied the excerpt on purpose keeps it empty
		wp_update_post( [ 'ID' => $post_id, 'post_title' => 'Edited' ] );

		$this->assertFalse( $this->is_queued( $post_id ) );
	}

	public function test_publishing_does_not_queue_what_should_be_left_alone(): void {
		$off = $this->chart( [ 'post_status' => 'draft' ] );

		wp_update_post( [ 'ID' => $off, 'post_status' => 'publish' ] );

		$this->assertFalse( $this->is_queued( $off ), 'the setting is off by default' );

		m_chart()->update_setting( 'ai_auto_generate', 'enabled' );

		$with_excerpt = $this->chart( [ 'post_status' => 'draft', 'post_excerpt' => 'Mine' ] );
		$protected    = $this->chart( [ 'post_status' => 'draft', 'post_password' => 'secret' ] );
		$post         = self::factory()->post->create( [ 'post_status' => 'draft' ] );

		foreach ( [ $with_excerpt, $protected, $post ] as $post_id ) {
			wp_update_post( [ 'ID' => $post_id, 'post_status' => 'publish' ] );

			$this->assertFalse( $this->is_queued( $post_id ) );
		}

		// And nothing is queued while no provider is set up
		remove_filter( 'm_chart_ai_available', '__return_true' );
		add_filter( 'm_chart_ai_available', '__return_false' );
		m_chart()->ai()->reset_availability();

		$unavailable = $this->chart( [ 'post_status' => 'draft' ] );

		wp_update_post( [ 'ID' => $unavailable, 'post_status' => 'publish' ] );

		$this->assertFalse( $this->is_queued( $unavailable ) );
	}

	public function test_the_bulk_action_is_only_offered_when_descriptions_can_be_generated(): void {
		$this->assertArrayHasKey( M_Chart_AI::BULK_ACTION, apply_filters( 'bulk_actions-edit-' . m_chart()->slug, [] ) );

		remove_filter( 'm_chart_ai_available', '__return_true' );
		add_filter( 'm_chart_ai_available', '__return_false' );
		m_chart()->ai()->reset_availability();

		$this->assertSame( [], apply_filters( 'bulk_actions-edit-' . m_chart()->slug, [] ) );
	}

	public function test_the_bulk_action_queues_what_it_can_and_says_what_it_left(): void {
		$one          = $this->chart();
		$two          = $this->chart( [ 'post_status' => 'draft' ] );
		$with_excerpt = $this->chart( [ 'post_excerpt' => 'Mine' ] );
		$protected    = $this->chart( [ 'post_password' => 'secret' ] );

		$redirect = apply_filters(
			'handle_bulk_actions-edit-' . m_chart()->slug,
			'http://example.org/wp-admin/edit.php?post_type=m-chart',
			M_Chart_AI::BULK_ACTION,
			[ $one, $two, $with_excerpt, $protected, 999999 ]
		);

		parse_str( (string) wp_parse_url( $redirect, PHP_URL_QUERY ), $query );

		$this->assertSame( '2', $query['m-chart-ai-queued'] );
		$this->assertSame( '1', $query['m-chart-ai-has-excerpt'] );
		$this->assertSame( '2', $query['m-chart-ai-skipped'] );

		$this->assertTrue( $this->is_queued( $one ) );
		$this->assertTrue( $this->is_queued( $two ) );
		$this->assertFalse( $this->is_queued( $with_excerpt ) );
		$this->assertFalse( $this->is_queued( $protected ) );
		$this->assertNotFalse( wp_next_scheduled( M_Chart_AI::QUEUE_HOOK ) );
		$this->assertSame( [], $this->asked, 'the list table request does not wait on the model' );

		// The numbers are shown once and then dropped from the address
		$_GET = $query;

		$notice = $this->render( static function () {
			m_chart()->ai()->bulk_notice();
		} );

		$this->assertStringContainsString( '2 charts queued for descriptions', $notice );
		$this->assertStringContainsString( '1 chart was left alone because it already has an excerpt', $notice );
		$this->assertStringContainsString( '2 charts were skipped', $notice );
		$this->assertContains( 'm-chart-ai-queued', apply_filters( 'removable_query_args', [] ) );
	}

	public function test_the_bulk_action_skips_charts_the_user_cannot_edit(): void {
		$post_id = $this->chart();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'contributor' ] ) );

		$redirect = apply_filters( 'handle_bulk_actions-edit-' . m_chart()->slug, 'http://example.org/', M_Chart_AI::BULK_ACTION, [ $post_id ] );

		$this->assertStringContainsString( 'm-chart-ai-queued=0', $redirect );
		$this->assertStringContainsString( 'm-chart-ai-skipped=1', $redirect );
		$this->assertFalse( $this->is_queued( $post_id ) );
	}

	public function test_another_bulk_action_is_left_alone(): void {
		$post_id = $this->chart();

		$this->assertSame( 'http://example.org/', apply_filters( 'handle_bulk_actions-edit-' . m_chart()->slug, 'http://example.org/', 'trash', [ $post_id ] ) );
		$this->assertFalse( $this->is_queued( $post_id ) );
	}

	public function test_the_chart_list_shows_what_is_waiting_and_what_failed(): void {
		$queued = $this->chart();
		$failed = $this->chart();
		$plain  = $this->chart();

		m_chart()->ai()->enqueue( $queued );
		update_post_meta( $failed, M_Chart_AI::STATE_META, [ 'status' => 'failed', 'attempts' => 1, 'context' => 'bulk', 'error' => 'Nope' ] );

		$this->assertSame( [ 'm-chart-ai-queued' => 'Description queued' ], apply_filters( 'display_post_states', [], get_post( $queued ) ) );
		$this->assertSame( [ 'm-chart-ai-failed' => 'Description failed' ], apply_filters( 'display_post_states', [], get_post( $failed ) ) );
		$this->assertSame( [], apply_filters( 'display_post_states', [], get_post( $plain ) ) );

		// Once someone has written the excerpt the failure is forgotten
		wp_update_post( [ 'ID' => $failed, 'post_excerpt' => 'Mine' ] );

		$this->assertSame( [], apply_filters( 'display_post_states', [], get_post( $failed ) ) );
		$this->assertFalse( metadata_exists( 'post', $failed, M_Chart_AI::STATE_META ) );
	}

	/**
	 * Save a chart the way the edit screen does, with the excerpt field it was showing
	 */
	private function save_from_the_edit_screen( int $post_id, string $excerpt, bool $was_empty ): void {
		$_POST = wp_slash( [
			'post_ID'         => (string) $post_id,
			'excerpt'         => $excerpt,
			m_chart()->slug   => $was_empty ? [ 'excerpt_was_empty' => '1' ] : [],
		] );

		wp_update_post( wp_slash( [ 'ID' => $post_id, 'post_excerpt' => $excerpt, 'post_title' => 'Saved again' ] ) );
	}

	public function test_an_edit_screen_opened_before_the_description_arrived_does_not_wipe_it(): void {
		$post_id = $this->chart();

		// The screen was loaded with an empty excerpt, then the queue ran
		m_chart()->ai()->save_description( $post_id, 'Generated "after" the screen loaded & kept.' );

		$this->save_from_the_edit_screen( $post_id, '', true );

		$this->assertSame( 'Generated "after" the screen loaded & kept.', $this->excerpt( $post_id ) );
		$this->assertSame( 'Saved again', get_post( $post_id )->post_title, 'the rest of the save went through' );
	}

	public function test_what_the_author_typed_always_wins(): void {
		$post_id = $this->chart();

		m_chart()->ai()->save_description( $post_id, 'Generated.' );

		$this->save_from_the_edit_screen( $post_id, 'Typed by the author', true );

		$this->assertSame( 'Typed by the author', $this->excerpt( $post_id ) );
	}

	public function test_an_excerpt_the_author_emptied_stays_empty(): void {
		$post_id = $this->chart( [ 'post_excerpt' => 'Was here when the screen loaded' ] );

		$this->save_from_the_edit_screen( $post_id, '', false );

		$this->assertSame( '', $this->excerpt( $post_id ) );
	}

	public function test_the_guard_only_answers_to_the_chart_being_saved(): void {
		$post_id = $this->chart( [ 'post_excerpt' => 'Stays unless this chart is the one saved' ] );
		$other   = $this->chart();

		// The form on screen is another chart's
		$_POST = [ 'post_ID' => (string) $other, m_chart()->slug => [ 'excerpt_was_empty' => '1' ] ];

		wp_update_post( [ 'ID' => $post_id, 'post_excerpt' => '' ] );

		$this->assertSame( '', $this->excerpt( $post_id ) );
	}

	public function test_a_plugin_can_say_a_chart_it_draws_has_a_reader_for_its_description(): void {
		$post_id = $this->chart();

		// The chart is drawn by something other than Chart.js
		add_filter( 'm_chart_render_uses_chartjs', '__return_false' );

		$this->assertSame( 'not_shown', m_chart()->ai()->get_skip_reason( get_post( $post_id ) ) );

		$seen = [];

		add_filter( 'm_chart_ai_describable', static function ( $describable, $post, $post_meta ) use ( &$seen ) {
			$seen = [ $describable, $post->ID, $post_meta['library'] ];

			return true;
		}, 10, 3 );

		$this->assertSame( '', m_chart()->ai()->get_skip_reason( get_post( $post_id ) ) );
		$this->assertSame( [ false, $post_id, 'chartjs' ], $seen );
	}

	public function test_a_plugin_can_keep_a_chart_from_being_described_unattended(): void {
		$post_id = $this->chart();

		add_filter( 'm_chart_ai_describable', '__return_false' );

		$this->assertSame( 'not_shown', m_chart()->ai()->get_skip_reason( get_post( $post_id ) ) );
	}

	public function test_a_chart_queued_to_have_its_description_replaced_gets_the_new_one(): void {
		$post_id = $this->chart( [ 'post_excerpt' => 'What it said before' ] );

		$this->assertSame( 'has_excerpt', m_chart()->ai()->get_skip_reason( get_post( $post_id ) ) );
		$this->assertSame( '', m_chart()->ai()->get_skip_reason( get_post( $post_id ), true ) );

		$this->assertTrue( m_chart()->ai()->enqueue( $post_id, 'sync', true ) );
		$this->assertTrue( m_chart()->ai()->get_state( $post_id )['replace'] );
		$this->assertSame( 'sync', m_chart()->ai()->get_state( $post_id )['context'] );

		$saved = [];

		add_action( 'm_chart_ai_description_saved', static function ( $id, $description, $context ) use ( &$saved ) {
			$saved = [ $id, $description, $context ];
		}, 10, 3 );

		m_chart()->ai()->process_queue();

		$this->assertSame( [ $post_id ], $this->asked );
		$this->assertSame( 'A generated description.', $this->excerpt( $post_id ) );
		$this->assertSame( [ $post_id, 'A generated description.', 'sync' ], $saved );
		$this->assertFalse( $this->is_queued( $post_id ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, M_Chart_AI::STATE_META ) );
	}

	public function test_a_chart_queued_the_usual_way_keeps_the_description_it_has(): void {
		$post_id = $this->chart();

		m_chart()->ai()->enqueue( $post_id );

		$this->assertFalse( m_chart()->ai()->get_state( $post_id )['replace'] );

		wp_update_post( [ 'ID' => $post_id, 'post_excerpt' => 'Mine' ] );

		m_chart()->ai()->process_queue();

		$this->assertSame( [], $this->asked );
		$this->assertSame( 'Mine', $this->excerpt( $post_id ) );
	}

	public function test_a_description_changed_during_the_model_call_is_not_replaced(): void {
		$post_id = $this->chart( [ 'post_excerpt' => 'What it said before' ] );

		$this->answer = static function ( $id ) {
			wp_update_post( [ 'ID' => $id, 'post_excerpt' => 'Rewritten by a person meanwhile' ] );

			return 'A generated description.';
		};

		m_chart()->ai()->enqueue( $post_id, 'sync', true );
		m_chart()->ai()->process_queue();

		$this->assertSame( 'Rewritten by a person meanwhile', $this->excerpt( $post_id ) );
		$this->assertFalse( $this->is_queued( $post_id ) );
	}

	public function test_only_the_description_it_was_asked_to_replace_is_replaced(): void {
		$post_id = $this->chart( [ 'post_excerpt' => 'What It Said Before' ] );

		// A change of nothing but upper and lower case is still a change
		$this->assertFalse( m_chart()->ai()->save_description( $post_id, 'New', 'sync', 'what it said before' ) );
		$this->assertSame( 'What It Said Before', $this->excerpt( $post_id ) );

		$this->assertTrue( m_chart()->ai()->save_description( $post_id, 'New', 'sync', 'What It Said Before' ) );
		$this->assertSame( 'New', $this->excerpt( $post_id ) );

		// And a chart with nothing to replace is simply given the description
		$empty = $this->chart();

		$this->assertTrue( m_chart()->ai()->save_description( $empty, 'First', 'sync', '' ) );
		$this->assertSame( 'First', $this->excerpt( $empty ) );
	}

	public function test_a_replacement_that_failed_is_shown_on_the_chart_that_still_has_its_old_description(): void {
		$post_id = $this->chart( [ 'post_excerpt' => 'What it said before' ] );

		$this->answer = new WP_Error( 'prompt_prevented', 'Not allowed' );

		m_chart()->ai()->enqueue( $post_id, 'sync', true );
		m_chart()->ai()->process_queue();

		$state = m_chart()->ai()->get_state( $post_id );

		$this->assertSame( 'failed', $state['status'] );
		$this->assertTrue( $state['replace'] );
		$this->assertSame( 'What it said before', $this->excerpt( $post_id ) );
		$this->assertArrayHasKey( 'm-chart-ai-failed', apply_filters( 'display_post_states', [], get_post( $post_id ) ) );
	}

	public function test_an_edit_screen_opened_before_the_description_was_replaced_does_not_put_the_old_one_back(): void {
		$post_id = $this->chart( [ 'post_excerpt' => "What it said\nwhen the screen loaded" ] );
		$loaded  = M_Chart_AI::excerpt_hash( $this->excerpt( $post_id ) );

		// The queue replaced it while the screen was open
		m_chart()->ai()->save_description( $post_id, 'Written since.', 'sync', $this->excerpt( $post_id ) );

		// The browser posts the field back with its own line breaks
		$_POST = wp_slash( [
			'post_ID'       => (string) $post_id,
			m_chart()->slug => [ 'excerpt_loaded' => $loaded ],
		] );

		wp_update_post( wp_slash( [ 'ID' => $post_id, 'post_excerpt' => "What it said\r\nwhen the screen loaded", 'post_title' => 'Saved again' ] ) );

		$this->assertSame( 'Written since.', $this->excerpt( $post_id ) );
		$this->assertSame( 'Saved again', get_post( $post_id )->post_title, 'the rest of the save went through' );
	}

	public function test_an_excerpt_the_author_changed_on_that_screen_still_wins(): void {
		$post_id = $this->chart( [ 'post_excerpt' => 'What it said when the screen loaded' ] );
		$loaded  = M_Chart_AI::excerpt_hash( $this->excerpt( $post_id ) );

		m_chart()->ai()->save_description( $post_id, 'Written since.', 'sync', $this->excerpt( $post_id ) );

		$_POST = wp_slash( [
			'post_ID'       => (string) $post_id,
			m_chart()->slug => [ 'excerpt_loaded' => $loaded ],
		] );

		wp_update_post( wp_slash( [ 'ID' => $post_id, 'post_excerpt' => 'Typed by the author' ] ) );

		$this->assertSame( 'Typed by the author', $this->excerpt( $post_id ) );

		// Emptying it counts as a change too
		$_POST = wp_slash( [
			'post_ID'       => (string) $post_id,
			m_chart()->slug => [ 'excerpt_loaded' => M_Chart_AI::excerpt_hash( 'Typed by the author' ) ],
		] );

		wp_update_post( wp_slash( [ 'ID' => $post_id, 'post_excerpt' => '' ] ) );

		$this->assertSame( '', $this->excerpt( $post_id ) );
	}

	public function test_the_edit_screen_carries_what_its_excerpt_field_was_loaded_with(): void {
		$post_id = $this->chart( [ 'post_excerpt' => 'Sales "rose" & fell' ] );

		ob_start();
		m_chart()->admin()->excerpt_meta_box( get_post( $post_id, OBJECT, 'edit' ) );
		$html = ob_get_clean();

		$this->assertStringContainsString(
			'name="m-chart[excerpt_loaded]" value="' . M_Chart_AI::excerpt_hash( 'Sales "rose" & fell' ) . '"',
			$html
		);
	}
}
