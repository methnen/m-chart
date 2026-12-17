<?php
/**
 * Integration tests for the list of AI models the Preferred Model setting offers
 *
 * No test here calls an AI provider, M_Chart_Test_AI_Provider stands in for one inside WordPress' own AI client
 */

declare( strict_types=1 );

use WordPress\AiClient\AiClient;

final class AiModelsTest extends M_Chart_Integration_Test_Case {

	public function set_up(): void {
		parent::set_up();

		m_chart()->ai()->reset_availability();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	public function tear_down(): void {
		if ( class_exists( 'M_Chart_Test_AI_Provider', false ) ) {
			M_Chart_Test_AI_Provider::reset();
		}

		m_chart()->ai()->reset_availability();

		parent::tear_down();
	}

	/**
	 * Set up the stand-in provider as the site's only AI provider
	 */
	private function with_a_provider(): void {
		if ( ! class_exists( AiClient::class ) || ! function_exists( 'wp_ai_client_prompt' ) ) {
			$this->markTestSkipped( 'This WordPress has no AI client' );
		}

		require_once __DIR__ . '/class-m-chart-test-ai-provider.php';

		$registry = AiClient::defaultRegistry();

		if ( ! $registry->hasProvider( 'm-chart-test' ) ) {
			$registry->registerProvider( M_Chart_Test_AI_Provider::class );
		}

		M_Chart_Test_AI_Provider::reset();
		M_Chart_Test_AI_Provider::$configured = true;

		m_chart()->ai()->reset_availability();
	}

	public function test_no_models_are_listed_while_no_provider_is_set_up(): void {
		$this->assertFalse( m_chart()->ai()->is_available() );
		$this->assertSame( [], m_chart()->ai()->get_models() );
	}

	public function test_the_models_a_provider_offers_that_can_write_a_description_are_listed(): void {
		$this->with_a_provider();

		$this->assertTrue( m_chart()->ai()->is_available(), 'A provider with a text model makes descriptions available' );

		$this->assertSame(
			[
				[
					'provider' => 'm-chart-test',
					'label'    => 'Test Provider',
					// In the provider's order, without the image model and the one that takes no instructions
					'models'   => [
						'test-large'   => 'Test Large',
						'test/small:1' => 'Test Small',
					],
				],
			],
			m_chart()->ai()->get_models()
		);
	}

	public function test_a_provider_that_cannot_list_its_models_leaves_the_list_empty(): void {
		$this->with_a_provider();

		M_Chart_Test_AI_Provider::$broken = true;

		$this->assertSame( [], m_chart()->ai()->get_models() );
	}

	public function test_a_listed_model_that_is_chosen_is_the_one_the_client_is_asked_for(): void {
		$this->with_a_provider();

		// Not the first in the list, which is what the client falls back to, and an ID with a slash and a colon in it
		m_chart()->update_setting( 'ai_model', 'test/small:1' );

		$result = m_chart()->ai()->generate_description( $this->create_chart() );

		$this->assertSame( [ 'test/small:1' ], M_Chart_Test_AI_Provider::$requested );
		$this->assertWPError( $result, 'The stand-in provider never answers' );
	}

	public function test_a_chosen_model_that_is_no_longer_offered_falls_back_to_one_that_is(): void {
		$this->with_a_provider();

		m_chart()->update_setting( 'ai_model', 'retired-model' );

		m_chart()->ai()->generate_description( $this->create_chart() );

		$this->assertSame( [ 'test-large' ], M_Chart_Test_AI_Provider::$requested );
	}

	public function test_with_no_model_chosen_wordpress_picks(): void {
		$this->with_a_provider();

		m_chart()->update_setting( 'ai_model', '' );

		m_chart()->ai()->generate_description( $this->create_chart() );

		$this->assertSame( [ 'test-large' ], M_Chart_Test_AI_Provider::$requested );
	}

	public function test_the_list_can_be_filtered_and_only_keeps_what_the_setting_can_hold(): void {
		add_filter( 'm_chart_ai_available', '__return_true' );

		add_filter( 'm_chart_ai_models', function ( $groups ) {
			$this->assertSame( [], $groups, 'Nothing is set up on the test site' );

			return [
				[
					'provider' => 'one',
					'label'    => 'Provider One',
					'models'   => [
						'model-a'        => 'Model A',
						'vendor/model:b' => '  ',
						'has a space'    => 'Not an ID the setting would keep',
						'x"><script>'    => 'Markup',
					],
				],
				[
					'provider' => 'two',
					'models'   => [
						// Already offered by the first provider
						'model-a' => 'Model A again',
						'model-c' => 'Model C <fast> & cheap',
					],
				],
				[ 'provider' => 'three', 'label' => 'Nothing usable', 'models' => [ 'model-a' => 'Listed already' ] ],
				[ 'provider' => 'four', 'label' => 'No models' ],
				'not a group',
			];
		} );

		$this->assertSame(
			[
				[
					'provider' => 'one',
					'label'    => 'Provider One',
					'models'   => [
						'model-a'        => 'Model A',
						// A model without a name goes by its ID
						'vendor/model:b' => 'vendor/model:b',
					],
				],
				[
					'provider' => 'two',
					// A provider without a name goes by its ID
					'label'    => 'two',
					// Names are kept as they are, they are escaped where they are printed
					'models'   => [ 'model-c' => 'Model C <fast> & cheap' ],
				],
			],
			m_chart()->ai()->get_models()
		);
	}

	public function test_a_filter_that_returns_something_else_leaves_the_list_empty(): void {
		add_filter( 'm_chart_ai_models', '__return_false' );

		$this->assertSame( [], m_chart()->ai()->get_models() );
	}

	public function test_the_settings_page_is_handed_the_models_as_groups_of_choices(): void {
		add_filter( 'm_chart_ai_available', '__return_true' );

		add_filter( 'm_chart_ai_models', static function () {
			return [
				[ 'provider' => 'one', 'label' => 'Provider One', 'models' => [ 'model-a' => 'Model A', '123' => 'Numbered' ] ],
				[ 'provider' => 'two', 'label' => 'Provider Two', 'models' => [ 'vendor/model:b' => 'Model B' ] ],
			];
		} );

		$data = m_chart()->admin()->get_settings_page_data();

		$this->assertSame(
			[
				[
					'label'   => 'Provider One',
					'options' => [
						[ 'value' => 'model-a', 'label' => 'Model A' ],
						// A numeric ID is still text to the page
						[ 'value' => '123', 'label' => 'Numbered' ],
					],
				],
				[
					'label'   => 'Provider Two',
					'options' => [ [ 'value' => 'vendor/model:b', 'label' => 'Model B' ] ],
				],
			],
			$data['ai']['models']
		);
	}

	public function test_the_settings_page_has_no_models_to_offer_while_no_provider_is_set_up(): void {
		$data = m_chart()->admin()->get_settings_page_data();

		$this->assertFalse( $data['ai']['available'] );
		$this->assertSame( [], $data['ai']['models'] );
	}
}
