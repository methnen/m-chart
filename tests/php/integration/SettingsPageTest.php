<?php
/**
 * Integration tests for the M Chart settings page as PHP prints it
 *
 * The page is a form with an app inside it: PHP prints the form, the nonce and whatever other plugins add,
 * and hands the app the settings and the lists it offers choices from
 * The app draws the tabs and posts the form, which SettingsSaveTest covers from the other side
 */

declare( strict_types=1 );

final class SettingsPageTest extends M_Chart_Integration_Test_Case {

	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	public function tear_down(): void {
		// $wp_scripts outlives a test, and so does what the plugin remembers about AI being available
		wp_dequeue_script( 'm-chart-settings-ui' );
		wp_scripts()->remove( 'm-chart-settings-ui' );
		m_chart()->ai()->reset_availability();

		parent::tear_down();
	}

	private function page(): string {
		return $this->render( static function () {
			m_chart()->admin()->m_chart_settings();
		} );
	}

	/**
	 * What is printed inside the first element carrying the given attribute, up to that element's closing tag
	 */
	private function inside( string $page, string $attribute ): string {
		$this->assertSame( 1, preg_match( '#<div[^>]*' . preg_quote( $attribute, '#' ) . '[^>]*>(.*?)</div>#s', $page, $match ), "The page has an element with {$attribute}" );

		return trim( $match[1] );
	}

	/**
	 * Open the settings screen the way wp-admin does and return what the app was handed
	 */
	private function page_data(): array {
		m_chart()->admin()->admin_menu();

		$screen = WP_Screen::get( m_chart()->admin()->settings_hook_suffix );

		$screen->post_type = m_chart()->slug;

		$GLOBALS['current_screen'] = $screen;

		m_chart()->admin()->current_screen( $screen );

		$data = implode( "\n", array_filter( (array) wp_scripts()->get_data( 'm-chart-settings-ui', 'before' ) ) );

		$this->assertSame( 1, preg_match( '/var m_chart_settings = (.*);$/m', $data, $match ), 'The settings app got its data' );

		return json_decode( $match[1], true );
	}

	private function values( array $options ): array {
		return array_column( $options, 'value' );
	}

	public function test_the_tabs_are_general_chartjs_and_ai_descriptions(): void {
		$tabs = m_chart()->admin()->get_settings_tabs();

		$this->assertSame( [ 'general', 'chartjs', 'ai' ], array_keys( $tabs ) );
		$this->assertSame( [ 'General', 'Chart.js', 'AI Descriptions' ], array_column( $tabs, 'title' ) );
		$this->assertSame( [ null, null, null ], array_column( $tabs, 'callback' ), 'Core\'s tabs are drawn by the app' );
	}

	public function test_a_plugin_can_add_a_tab_and_say_where_it_goes(): void {
		$print = static function () {
			echo 'Fields';
		};

		add_filter( 'm_chart_settings_tabs', static function ( $tabs ) use ( $print ) {
			$tabs['last']   = [ 'title' => 'Last', 'callback' => $print ];
			$tabs['second'] = [ 'title' => 'Second', 'order' => 15, 'callback' => $print ];

			return $tabs;
		} );

		$tabs = m_chart()->admin()->get_settings_tabs();

		$this->assertSame( [ 'general', 'second', 'chartjs', 'ai', 'last' ], array_keys( $tabs ) );
		$this->assertSame( 100, $tabs['last']['order'], 'A tab without an order goes after the rest' );
		$this->assertSame( $print, $tabs['second']['callback'] );
	}

	public function test_tabs_that_share_an_order_stay_in_the_order_they_were_added(): void {
		add_filter( 'm_chart_settings_tabs', static function ( $tabs ) {
			$tabs['b'] = [ 'title' => 'B', 'order' => 40 ];
			$tabs['a'] = [ 'title' => 'A', 'order' => 40 ];

			return $tabs;
		} );

		$this->assertSame( [ 'general', 'chartjs', 'ai', 'b', 'a' ], array_keys( m_chart()->admin()->get_settings_tabs() ) );
	}

	public function test_a_plugin_can_move_or_rename_one_of_the_plugins_own_tabs(): void {
		add_filter( 'm_chart_settings_tabs', static function ( $tabs ) {
			$tabs['ai']['order']      = 5;
			$tabs['chartjs']['title'] = 'Charts';

			return $tabs;
		} );

		$tabs = m_chart()->admin()->get_settings_tabs();

		$this->assertSame( [ 'ai', 'general', 'chartjs' ], array_keys( $tabs ) );
		$this->assertSame( 'Charts', $tabs['chartjs']['title'] );
	}

	public function test_a_tab_that_is_not_usable_is_left_out(): void {
		add_filter( 'm_chart_settings_tabs', static function ( $tabs ) {
			$tabs['untitled']   = [ 'order' => 1 ];
			$tabs['blank']      = [ 'title' => '  ' ];
			$tabs['not-a-tab']  = 'Tab';
			$tabs['!!!']        = [ 'title' => 'No slug left' ];
			$tabs['Odd Slug!']  = [ 'title' => 'Odd', 'order' => 'soon', 'callback' => 'no_such_function_anywhere' ];

			return $tabs;
		} );

		$tabs = m_chart()->admin()->get_settings_tabs();

		$this->assertSame( [ 'general', 'chartjs', 'ai', 'oddslug' ], array_keys( $tabs ) );
		$this->assertSame( 100, $tabs['oddslug']['order'], 'An order that is not a number is ignored' );
		$this->assertNull( $tabs['oddslug']['callback'], 'A callback that cannot be called is ignored' );
	}

	public function test_the_page_still_has_a_form_when_a_filter_returns_no_tabs(): void {
		add_filter( 'm_chart_settings_tabs', '__return_false' );

		$this->assertSame( [], m_chart()->admin()->get_settings_tabs() );
		$this->assertStringContainsString( 'id="m-chart-settings-root"', $this->page() );
	}

	public function test_the_page_is_a_form_for_the_app_to_draw_in(): void {
		$page = $this->page();

		$this->assertStringContainsString( '<div id="m-chart-settings-page" class="wrap">', $page );
		$this->assertStringContainsString( '<h1>M Chart Settings</h1>', $page );
		$this->assertSame( 1, preg_match( '#<form method="post" action="" id="m-chart-settings-form">.*<div id="m-chart-settings-root"></div>.*</form>#s', $page ), 'The app sits inside the form' );
		$this->assertSame( 1, preg_match( '#<div id="m-chart-settings-server-panels" hidden>#', $page ), 'What PHP prints for other plugins waits out of sight' );
		$this->assertStringContainsString( '<noscript>', $page );
	}

	public function test_the_page_can_be_printed_more_than_once(): void {
		$this->assertSame( $this->page(), $this->page() );
	}

	public function test_the_page_prints_none_of_the_plugins_own_fields(): void {
		$page = $this->page();

		// The app posts them, a second field of the same name printed here would be the one PHP reads
		foreach ( array_keys( m_chart()->settings ) as $setting ) {
			$this->assertStringNotContainsString( 'name="m-chart[' . $setting . ']"', $page );
		}

		$this->assertSame( '', $this->inside( $page, 'data-legacy="1"' ), 'The plugin prints nothing through the old action' );
		$this->assertFalse( has_action( 'm_chart_settings_admin' ) );
	}

	public function test_the_nonce_the_page_prints_is_the_one_a_save_needs(): void {
		$page = $this->page();

		$this->assertSame( 1, preg_match( '#<input type="hidden" id="m-chart\[nonce\]" name="m-chart\[nonce\]" value="([^"]+)"#', $page, $match ) );

		$_POST[ m_chart()->slug ] = wp_slash( [ 'nonce' => $match[1], 'embeds' => 'enabled', 'ai_instructions' => 'Say "R&D", not <R and D>' ] );

		m_chart()->admin()->admin_init();

		$this->assertSame( 'enabled', m_chart()->get_settings( 'embeds' ) );
		$this->assertSame( 'Say "R&D", not <R and D>', m_chart()->get_settings( 'ai_instructions' ) );
	}

	public function test_a_tab_a_plugin_adds_has_its_fields_printed_inside_the_form(): void {
		$slugs = [];

		add_filter( 'm_chart_settings_tabs', static function ( $tabs ) use ( &$slugs ) {
			$tabs['pro'] = [
				'title'    => 'Pro',
				'order'    => 40,
				'callback' => static function ( $slug ) use ( &$slugs ) {
					$slugs[] = $slug;

					echo '<input name="' . esc_attr( m_chart()->admin()->get_field_name( 'pro_key' ) ) . '" value="1" />';
				},
			];

			return $tabs;
		} );

		$page = $this->page();

		$this->assertSame( '<input name="m-chart[pro_key]" value="1" />', $this->inside( $page, 'data-tab="pro"' ) );
		$this->assertSame( [ 'pro' ], $slugs, 'The callback ran once and was told which tab it is printing' );
		$this->assertSame( 1, preg_match( '#<form[^>]*>.*data-tab="pro".*</form>#s', $page ), 'The tab is inside the form' );
		$this->assertSame( 0, preg_match( '#data-tab="(general|chartjs|ai)"#', $page ), 'A tab the app draws has nothing printed for it' );
	}

	public function test_settings_a_plugin_prints_the_old_way_are_still_inside_the_form(): void {
		add_action( 'm_chart_settings_admin', static function () {
			echo '<h2>Highcharts Settings</h2><input name="m-chart[default_highcharts_theme]" value="_default" />';
		} );

		$page = $this->page();

		$this->assertSame(
			'<h2>Highcharts Settings</h2><input name="m-chart[default_highcharts_theme]" value="_default" />',
			$this->inside( $page, 'data-legacy="1"' )
		);
		$this->assertSame( 1, preg_match( '#<form[^>]*>.*data-legacy="1".*</form>#s', $page ) );
	}

	public function test_the_tabs_are_asked_for_before_the_old_action_fires(): void {
		$tabs_filtered_first = null;

		// A plugin with a tab of its own leaves the old action alone when it sees this
		add_action( 'm_chart_settings_admin', static function () use ( &$tabs_filtered_first ) {
			$tabs_filtered_first = did_filter( 'm_chart_settings_tabs' ) > 0;
		} );

		$this->page();

		$this->assertTrue( $tabs_filtered_first );
	}

	public function test_the_app_is_handed_every_setting_and_told_which_ones_are_its_own(): void {
		add_filter( 'm_chart_default_settings', static function ( $settings ) {
			$settings['external_data_cache_period_default'] = 24;

			return $settings;
		} );

		m_chart()->reset_settings();
		m_chart()->update_setting( 'default_height', '750' );
		m_chart()->update_setting( 'ai_instructions', 'Say "R&D", not <R and D>' );

		$data = $this->page_data();

		$this->assertSame( 'm-chart', $data['field_prefix'] );
		$this->assertSame( 24, $data['settings']['external_data_cache_period_default'] );
		$this->assertEquals( 750, $data['settings']['default_height'] );
		$this->assertSame( 'Say "R&D", not <R and D>', $data['settings']['ai_instructions'], 'Text is handed over as typed' );

		foreach ( array_keys( m_chart()->settings ) as $setting ) {
			$this->assertArrayHasKey( $setting, $data['settings'] );
		}
	}

	public function test_the_app_is_handed_the_tabs_and_told_which_ones_php_printed(): void {
		add_filter( 'm_chart_settings_tabs', static function ( $tabs ) {
			$tabs['pro']  = [ 'title' => 'Pro', 'order' => 40, 'callback' => '__return_empty_string' ];
			$tabs['mine'] = [ 'title' => 'Mine', 'order' => 15 ];

			return $tabs;
		} );

		$this->assertSame(
			[
				[ 'name' => 'general', 'title' => 'General', 'order' => 10, 'server' => false ],
				[ 'name' => 'mine', 'title' => 'Mine', 'order' => 15, 'server' => false ],
				[ 'name' => 'chartjs', 'title' => 'Chart.js', 'order' => 20, 'server' => false ],
				[ 'name' => 'ai', 'title' => 'AI Descriptions', 'order' => 30, 'server' => false ],
				[ 'name' => 'pro', 'title' => 'Pro', 'order' => 40, 'server' => true ],
			],
			$this->page_data()['tabs']
		);
	}

	public function test_the_app_is_handed_the_choices_each_setting_offers(): void {
		add_filter( 'm_chart_ai_audiences', static function ( $audiences ) {
			$audiences['kids'] = [ 'label' => 'Children', 'instruction' => 'Write for children.' ];

			return $audiences;
		} );

		$data = $this->page_data();

		$this->assertSame( [ [ 'value' => 'chartjs', 'label' => 'Chart.js' ] ], $data['libraries'] );
		$this->assertSame( [ ',', "\t", ' ', ';' ], $this->values( $data['csv_delimiters'] ), 'In the order they are offered, tab and space intact' );
		$this->assertSame( [ 'Comma', 'Tab', 'Space', 'Semicolon' ], array_column( $data['csv_delimiters'], 'label' ) );
		$this->assertContains( '_default', $this->values( $data['themes'] ) );
		$this->assertContains( 'color-blind-safe', $this->values( $data['themes'] ) );
		$this->assertContains( 'en-US', $this->values( $data['locales'] ) );
		$this->assertContains( 'de-DE', $this->values( $data['locales'] ) );
		$this->assertSame( [ 'general', 'simple', 'expert', 'kids' ], $this->values( $data['ai']['audiences'] ) );
		$this->assertSame( 'Children', $data['ai']['audiences'][3]['label'] );

		// What choosing an audience gives, for the badge under the setting
		// One a plugin added without saying so has none, and neither does a choice of a setting that needs no explaining
		$this->assertSame(
			[
				'value'       => 'expert',
				'label'       => 'Expert',
				'description' => 'The chart\'s own terms and exact figures, with no basic concepts explained',
			],
			$data['ai']['audiences'][2]
		);
		$this->assertStringContainsString( '8th grade', $data['ai']['audiences'][0]['description'] );
		$this->assertStringContainsString( '5th grade', $data['ai']['audiences'][1]['description'] );
		$this->assertSame( [ 'value' => 'kids', 'label' => 'Children' ], $data['ai']['audiences'][3] );
		$this->assertSame( [ 'value', 'label' ], array_keys( $data['csv_delimiters'][0] ) );
		$this->assertSame( [ 'brief', 'standard', 'detailed' ], $this->values( $data['ai']['lengths'] ) );
		$this->assertSame(
			[
				[ 'value' => 'brief', 'label' => 'Brief', 'description' => 'One sentence of up to 30 words' ],
				[ 'value' => 'standard', 'label' => 'Standard', 'description' => 'Two or three sentences, about 50 to 70 words in all' ],
				[ 'value' => 'detailed', 'label' => 'Detailed', 'description' => 'A short paragraph of four to six sentences, up to 150 words' ],
			],
			$data['ai']['lengths']
		);
		$this->assertSame( M_Chart::HEIGHT_MIN, $data['height_min'] );
		$this->assertSame( M_Chart::HEIGHT_MAX, $data['height_max'] );

		// Every stored setting is one of the choices it is shown among, or the control would show something else as chosen
		$settings = m_chart()->get_settings();

		$this->assertContains( $settings['default_theme'], $this->values( $data['themes'] ) );
		$this->assertContains( $settings['locale'], $this->values( $data['locales'] ) );
		$this->assertContains( $settings['csv_delimiter'], $this->values( $data['csv_delimiters'] ) );
		$this->assertContains( $settings['ai_audience'], $this->values( $data['ai']['audiences'] ) );
		$this->assertContains( $settings['ai_length'], $this->values( $data['ai']['lengths'] ) );

		// The delimiters the page offers are the ones the importer takes
		$this->assertSame( M_Chart_Parse::CSV_DELIMITERS, $this->values( $data['csv_delimiters'] ) );

		// The free text fields are told where a save would cut them off
		$this->assertSame( [ 'field' => M_Chart_AI::MAX_FIELD, 'instructions' => M_Chart_AI::MAX_INSTRUCTIONS ], $data['ai']['limits'] );
	}

	public function test_a_theme_another_plugin_adds_is_among_the_themes(): void {
		add_filter( 'm_chart_chartjs_themes', static function ( $themes ) {
			$themes[] = (object) [ 'slug' => 'pro-theme-7', 'name' => 'Pickles & "brine"', 'file' => '', 'options' => [] ];

			return $themes;
		} );

		$themes = array_column( $this->page_data()['themes'], 'label', 'value' );

		$this->assertSame( 'Pickles & "brine"', $themes['pro-theme-7'] ?? null );
	}

	public function test_locale_names_are_handed_over_as_text(): void {
		foreach ( $this->page_data()['locales'] as $locale ) {
			$this->assertDoesNotMatchRegularExpression( '/&(amp|#0?39|quot|lt|gt);/', $locale['label'], "{$locale['value']} is not HTML encoded" );
		}
	}

	public function test_the_app_is_told_whether_descriptions_can_be_generated(): void {
		$this->assertFalse( $this->page_data()['ai']['available'] );

		add_filter( 'm_chart_ai_available', '__return_true' );
		m_chart()->ai()->reset_availability();
		wp_scripts()->remove( 'm-chart-settings-ui' );

		$this->assertTrue( $this->page_data()['ai']['available'] );
	}

	public function test_the_connectors_link_is_only_given_where_there_is_a_connectors_screen(): void {
		$url = $this->page_data()['ai']['connectors_url'];

		if ( function_exists( 'wp_ai_client_prompt' ) ) {
			$this->assertSame( admin_url( 'options-connectors.php' ), $url );
		} else {
			$this->assertSame( '', $url );
		}
	}

	public function test_the_data_cannot_break_out_of_its_script(): void {
		update_option( m_chart()->slug, [ 'ai_instructions' => '</script><script>alert(1)</script><!--' ] + m_chart()->settings );
		m_chart()->reset_settings();

		$this->page_data();

		$data = implode( "\n", array_filter( (array) wp_scripts()->get_data( 'm-chart-settings-ui', 'before' ) ) );

		$this->assertStringNotContainsString( '<', $data );
		// Hex escaped, a browser never sees a tag inside the script
		$this->assertStringContainsString( '\u003C\/script\u003E', $data );
	}

	public function test_the_settings_screen_loads_the_app_with_its_styles_and_translations(): void {
		$fired = 0;

		add_action( 'm_chart_settings_scripts', static function () use ( &$fired ) {
			++$fired;

			// By now a plugin's script can name the app as something it needs
			PHPUnit\Framework\Assert::assertTrue( wp_script_is( 'm-chart-settings-ui', 'enqueued' ) );
		} );

		$this->page_data();

		$script = wp_scripts()->registered['m-chart-settings-ui'];

		$this->assertTrue( wp_script_is( 'm-chart-settings-ui', 'enqueued' ) );
		$this->assertStringEndsWith( '/components/settings-ui/index.js', $script->src );
		$this->assertNotContains( 'wp-components', $script->deps, 'The page is drawn with WordPress\' classic form styles' );
		$this->assertContains( 'wp-hooks', $script->deps, 'Plugins add their tabs through wp.hooks' );
		$this->assertSame( 'm-chart', $script->textdomain );
		$this->assertSame( 1, $script->extra['group'] ?? 0, 'In the footer, after the form it draws in' );
		$this->assertArrayNotHasKey( 'strategy', $script->extra, 'Not deferred, see enqueue_settings_app()' );
		$this->assertTrue( wp_style_is( 'm-chart-admin', 'enqueued' ) );
		$this->assertSame( 1, $fired );
	}

	public function test_the_app_is_not_loaded_on_the_plugins_other_screens(): void {
		m_chart()->admin()->admin_menu();

		$screen = WP_Screen::get( 'edit-' . m_chart()->slug );

		$GLOBALS['current_screen'] = $screen;

		m_chart()->admin()->current_screen( $screen );

		$this->assertFalse( wp_script_is( 'm-chart-settings-ui', 'enqueued' ) );
	}
}
