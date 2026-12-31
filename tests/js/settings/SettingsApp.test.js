/**
 * Tests for the settings page as a person uses it
 *
 * The page is rendered into the form PHP prints, and what matters at the end is what that form would post:
 * PHP resets any setting that isn't posted, so every setting has to be there whichever tab is open
 */
import { axe, toHaveNoViolations } from 'jest-axe';
import { createElement } from '@wordpress/element';
import { act, fireEvent, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import SettingsApp from '../../../components/settings-ui-src/components/SettingsApp';
import { useSettings } from '../../../components/settings-ui-src/context/SettingsContext';
import { CORE_TABS } from '../../../components/settings-ui-src/tabs';
import { buildTabs } from '../../../components/settings-ui-src/utils/buildTabs';
import { settingsFieldName } from '../../../components/settings-ui-src/utils/fieldName';
import { pageData, printForm, posted } from './fixtures';

expect.extend( toHaveNoViolations );

/**
 * Print the form and render the settings page into it, the way the page's own script does
 *
 * @param {Object} options
 * @param {Object} options.data       the page data from PHP
 * @param {Object} options.serverTabs what a plugin's tab callback printed, by tab name
 * @param {string} options.legacy     what plugins printed through the m_chart_settings_admin action
 * @return {Object} the render result, the form and a user to act with
 */
function renderPage( { data = pageData(), serverTabs = {}, legacy = '' } = {} ) {
	const { form, root, holder } = printForm( { serverTabs, legacy } );
	const tabs = buildTabs( data, holder, CORE_TABS );
	const utils = render( createElement( SettingsApp, { data, tabs } ), { container: root } );

	return { ...utils, form, holder, user: userEvent.setup() };
}

function openTab( user, name ) {
	return user.click( screen.getByRole( 'tab', { name } ) );
}

function selectedTab() {
	return screen.getByRole( 'tab', { selected: true } );
}

beforeEach( () => {
	window.history.replaceState( null, '', '/wp-admin/edit.php?post_type=m-chart&page=m-chart-settings' );
} );

describe( 'the tabs', () => {
	it( 'shows a tab for each group of settings and opens the first', () => {
		renderPage();

		expect( screen.getAllByRole( 'tab' ).map( ( tab ) => tab.textContent ) ).toEqual( [ 'General', 'Chart.js', 'AI Descriptions' ] );
		expect( selectedTab() ).toHaveTextContent( 'General' );
		expect( screen.getByLabelText( 'Default Library' ) ).toBeVisible();
		expect( screen.getByLabelText( 'Default Chart.js Theme' ) ).not.toBeVisible();
	} );

	it( 'draws them as the tabs WordPress has on its own screens', () => {
		renderPage();

		expect( screen.getByRole( 'tablist' ) ).toHaveClass( 'nav-tab-wrapper' );
		expect( screen.getByRole( 'tab', { name: 'General' } ) ).toHaveClass( 'nav-tab', 'nav-tab-active' );
		expect( screen.getByRole( 'tab', { name: 'Chart.js' } ) ).toHaveClass( 'nav-tab' );
		expect( screen.getByRole( 'tab', { name: 'Chart.js' } ) ).not.toHaveClass( 'nav-tab-active' );
	} );

	it( 'shows another tab\'s settings when it is picked', async () => {
		const { user } = renderPage();

		await openTab( user, 'Chart.js' );

		expect( selectedTab() ).toHaveTextContent( 'Chart.js' );
		expect( screen.getByLabelText( 'Default Chart.js Theme' ) ).toBeVisible();
		expect( screen.getByLabelText( 'Default Chart.js Theme' ) ).toHaveValue( '_default' );
		expect( screen.getByLabelText( 'Number Format Locale' ) ).toHaveValue( 'en-US' );
		expect( screen.getByLabelText( 'Default Library' ) ).not.toBeVisible();
	} );

	it( 'opens the tab named in the address', () => {
		window.history.replaceState( null, '', '/wp-admin/edit.php?post_type=m-chart&page=m-chart-settings&tab=ai' );

		renderPage();

		expect( selectedTab() ).toHaveTextContent( 'AI Descriptions' );
		expect( screen.getByLabelText( 'Audience' ) ).toBeVisible();
	} );

	it( 'opens the first tab when the address names one that does not exist', () => {
		window.history.replaceState( null, '', '/wp-admin/edit.php?post_type=m-chart&page=m-chart-settings&tab=nope' );

		renderPage();

		expect( selectedTab() ).toHaveTextContent( 'General' );
	} );

	it( 'keeps the open tab in the address, which is where the form posts back to', async () => {
		const { user } = renderPage();

		await openTab( user, 'Chart.js' );

		const address = new URL( window.location.href );

		expect( address.searchParams.get( 'tab' ) ).toBe( 'chartjs' );
		expect( address.searchParams.get( 'page' ) ).toBe( 'm-chart-settings' );
		expect( address.searchParams.get( 'post_type' ) ).toBe( 'm-chart' );
	} );

	it( 'makes each tab a link to the page opened on it', () => {
		renderPage();

		const link = new URL( screen.getByRole( 'tab', { name: 'AI Descriptions' } ).href );

		expect( link.searchParams.get( 'tab' ) ).toBe( 'ai' );
		expect( link.searchParams.get( 'page' ) ).toBe( 'm-chart-settings' );
	} );

	it( 'leaves a tab clicked with a modifier key to the browser, which opens the link somewhere else', () => {
		renderPage();

		let prevented = null;

		// jsdom can't follow a link, so the click is stopped here, after the page has had its say
		const afterwards = ( event ) => {
			prevented = event.defaultPrevented;
			event.preventDefault();
		};

		document.body.addEventListener( 'click', afterwards );
		fireEvent.click( screen.getByRole( 'tab', { name: 'Chart.js' } ), { metaKey: true } );
		document.body.removeEventListener( 'click', afterwards );

		expect( prevented ).toBe( false );
		expect( selectedTab() ).toHaveTextContent( 'General' );
	} );

	it( 'has a save button that submits the form', () => {
		renderPage();

		const save = screen.getByRole( 'button', { name: 'Save Changes' } );

		expect( save ).toHaveAttribute( 'type', 'submit' );
		expect( save ).toHaveAttribute( 'id', 'submit' );
		expect( save ).toHaveClass( 'button', 'button-primary' );
		expect( save.closest( 'form' ) ).toHaveAttribute( 'id', 'm-chart-settings-form' );
	} );
} );

describe( 'what the form posts', () => {
	it( 'posts every setting with the value it was loaded with, whichever tab is open', async () => {
		const data = pageData();
		const { form, user } = renderPage( { data } );
		const expected = { 'm-chart[nonce]': 'a-nonce' };

		Object.keys( data.settings ).forEach( ( key ) => {
			expected[ `m-chart[${ key }]` ] = String( data.settings[ key ] );
		} );

		expect( posted( form ) ).toEqual( expected );

		await openTab( user, 'AI Descriptions' );

		expect( posted( form ) ).toEqual( expected );
	} );

	it( 'gives each field the name and id PHP would have printed it with', () => {
		renderPage();

		expect( screen.getByLabelText( 'Default Library' ) ).toHaveAttribute( 'name', 'm-chart[library]' );
		expect( screen.getByLabelText( 'Default Library' ) ).toHaveAttribute( 'id', 'm-chart-library' );
		expect( screen.getByLabelText( 'Extra Instructions' ) ).toHaveAttribute( 'name', 'm-chart[ai_instructions]' );
		expect( screen.getByRole( 'radio', { name: '2x', hidden: true } ) ).toHaveAttribute( 'name', 'm-chart[image_multiplier]' );
	} );

	it( 'stops the free text fields for the AI model where PHP says a save would cut them off', () => {
		renderPage();

		expect( screen.getByLabelText( 'Extra Instructions' ) ).toHaveAttribute( 'maxlength', '500' );
		// Out of sight until the audience is Expert, and in the form all the same
		expect( document.querySelector( '[name="m-chart[ai_field]"]' ) ).toHaveAttribute( 'maxlength', '100' );
	} );

	it( 'lays the settings out as the rows of a WordPress settings table', () => {
		renderPage();

		const field = screen.getByLabelText( 'Default Library' );

		expect( field.closest( 'table' ) ).toHaveClass( 'form-table' );
		expect( field.closest( 'tr' ).querySelector( 'th' ) ).toHaveTextContent( 'Default Library' );
		expect( field.closest( 'td' ).querySelector( 'p.description' ) ).toHaveTextContent( 'Chart.js is the GPL compatible default library:' );
	} );

	it( 'posts a change made on one tab after moving to another', async () => {
		const { form, user } = renderPage();

		await user.selectOptions( screen.getByLabelText( 'Default CSV Delimiter' ), ';' );
		await openTab( user, 'Chart.js' );
		await user.selectOptions( screen.getByLabelText( 'Number Format Locale' ), 'de-DE' );
		await openTab( user, 'AI Descriptions' );

		expect( posted( form ) ).toMatchObject( {
			'm-chart[csv_delimiter]': ';',
			'm-chart[locale]':        'de-DE',
		} );
	} );

	it( 'shows a change again when its tab is reopened', async () => {
		const { user } = renderPage();

		await user.selectOptions( screen.getByLabelText( 'Default CSV Delimiter' ), ';' );
		await openTab( user, 'Chart.js' );
		await openTab( user, 'General' );

		expect( screen.getByLabelText( 'Default CSV Delimiter' ) ).toHaveValue( ';' );
	} );

	it( 'posts each General setting as PHP expects it', async () => {
		const { form, user } = renderPage();

		await user.selectOptions( screen.getByLabelText( 'Default Library' ), 'highcharts' );
		await user.click( screen.getByLabelText( 'Show Library in Edit Posts Screen' ) );
		await user.click( screen.getByRole( 'radio', { name: 'No Images' } ) );
		await user.click( screen.getByRole( 'radio', { name: '4x' } ) );
		await user.clear( screen.getByLabelText( 'Image Width' ) );
		await user.type( screen.getByLabelText( 'Image Width' ), '1200' );
		await user.clear( screen.getByLabelText( 'Default Chart Height' ) );
		await user.type( screen.getByLabelText( 'Default Chart Height' ), '750' );
		await user.click( screen.getByLabelText( 'Show the description under the chart' ) );
		await user.click( screen.getByLabelText( 'Enable iframe embeds' ) );
		await user.click( screen.getByLabelText( 'Enable the public chart archive' ) );
		await user.click( screen.getByLabelText( 'Defer chart rendering until scrolled into view' ) );
		await user.selectOptions( screen.getByLabelText( 'Default CSV Delimiter' ), '\t' );

		expect( posted( form ) ).toMatchObject( {
			'm-chart[library]':          'highcharts',
			'm-chart[show_library]':     'yes',
			'm-chart[performance]':      'no-images',
			'm-chart[image_multiplier]': '4',
			'm-chart[image_width]':      '1200',
			'm-chart[default_height]':   '750',
			'm-chart[show_description]': 'enabled',
			'm-chart[embeds]':           'enabled',
			'm-chart[archive]':          '',
			'm-chart[defer_rendering]':  '',
			'm-chart[csv_delimiter]':    '\t',
		} );
	} );

	it( 'posts a checkbox that was unticked again as off, where the browser alone would post nothing', async () => {
		const data = pageData();

		data.settings.show_library     = 'yes';
		data.settings.embeds           = 'enabled';
		data.settings.show_description = 'enabled';

		const { form, user } = renderPage( { data } );

		expect( screen.getByLabelText( 'Show Library in Edit Posts Screen' ) ).toBeChecked();
		expect( screen.getByLabelText( 'Enable iframe embeds' ) ).toBeChecked();

		expect( screen.getByLabelText( 'Show the description under the chart' ) ).toBeChecked();

		await user.click( screen.getByLabelText( 'Show Library in Edit Posts Screen' ) );
		await user.click( screen.getByLabelText( 'Enable iframe embeds' ) );
		await user.click( screen.getByLabelText( 'Show the description under the chart' ) );

		expect( posted( form ) ).toMatchObject( { 'm-chart[show_library]': 'no', 'm-chart[embeds]': '', 'm-chart[show_description]': '' } );
	} );

	it( 'has the chart archive on until it is unticked, and on again when it is ticked again', async () => {
		const { form, user } = renderPage();
		const archive = screen.getByLabelText( 'Enable the public chart archive' );

		expect( archive ).toBeChecked();
		expect( archive ).toHaveAccessibleDescription( 'A page listing all of your published charts at /charts/, charts in posts and embeds work either way' );
		expect( posted( form ) ).toMatchObject( { 'm-chart[archive]': 'enabled' } );

		await user.click( archive );

		expect( posted( form ) ).toMatchObject( { 'm-chart[archive]': '' } );

		await user.click( archive );

		expect( posted( form ) ).toMatchObject( { 'm-chart[archive]': 'enabled' } );
	} );

	it( 'shows the chart archive as off on a site that switched it off', () => {
		const data = pageData();

		data.settings.archive = '';

		const { form } = renderPage( { data } );

		expect( screen.getByLabelText( 'Enable the public chart archive' ) ).not.toBeChecked();
		expect( posted( form ) ).toMatchObject( { 'm-chart[archive]': '' } );
	} );

	it( 'limits the default height field to the range a chart can have', () => {
		renderPage();

		const height = screen.getByLabelText( 'Default Chart Height' );

		expect( height ).toHaveAttribute( 'type', 'number' );
		expect( height ).toHaveAttribute( 'min', '300' );
		expect( height ).toHaveAttribute( 'max', '1500' );
		expect( height ).toHaveAccessibleDescription( 'The default starting height for new charts (300–1500)' );
	} );

	it( 'posts the Chart.js settings', async () => {
		const { form, user } = renderPage();

		await openTab( user, 'Chart.js' );
		await user.selectOptions( screen.getByLabelText( 'Default Chart.js Theme' ), 'color-blind-safe' );

		expect( posted( form ) ).toMatchObject( { 'm-chart[default_theme]': 'color-blind-safe' } );
	} );

	it( 'posts the AI settings as typed, special characters and line breaks included', async () => {
		const { form, user } = renderPage();

		await openTab( user, 'AI Descriptions' );
		await user.selectOptions( screen.getByLabelText( 'Audience' ), 'expert' );
		await user.type( screen.getByLabelText( 'Readers\' Field' ), 'public health & "policy"' );
		await user.selectOptions( screen.getByLabelText( 'Length' ), 'brief' );
		await user.type( screen.getByLabelText( 'Extra Instructions' ), 'Say "R&D".{Enter}Keep <5% as written.' );
		await user.click( screen.getByLabelText( 'Automatically generate a description when a chart is published' ) );
		await user.selectOptions( screen.getByLabelText( 'Preferred Model' ), 'claude-haiku-5-5' );

		// A browser posts a line break as CRLF, FormData does the same
		expect( posted( form ) ).toMatchObject( {
			'm-chart[ai_audience]':      'expert',
			'm-chart[ai_field]':         'public health & "policy"',
			'm-chart[ai_length]':        'brief',
			'm-chart[ai_instructions]':  expect.stringMatching( /^Say "R&D"\.\r?\nKeep <5% as written\.$/ ),
			'm-chart[ai_auto_generate]': 'enabled',
			'm-chart[ai_model]':         'claude-haiku-5-5',
		} );
	} );

	it( 'does not post a setting that belongs to another plugin', () => {
		const data = pageData();

		data.settings.external_data_cache_period_default = 24;
		data.settings.lang_settings = { decimalPoint: '.' };

		const { form } = renderPage( { data } );

		expect( Object.keys( posted( form ) ).filter( ( name ) => /external_data|lang_settings/.test( name ) ) ).toEqual( [] );
	} );
} );

describe( 'a field the browser will not accept', () => {
	// What the browser does when Save Changes is pressed, short of posting the form
	function validate( form ) {
		let valid;

		act( () => {
			valid = form.reportValidity();
		} );

		return valid;
	}

	it( 'has its tab opened, the browser can only point at a field that is on show', async () => {
		const { form, user } = renderPage();

		await user.clear( screen.getByLabelText( 'Default Chart Height' ) );
		await user.type( screen.getByLabelText( 'Default Chart Height' ), '100' );
		await openTab( user, 'Chart.js' );

		expect( screen.getByLabelText( 'Default Chart Height' ) ).not.toBeVisible();
		expect( validate( form ) ).toBe( false );

		expect( selectedTab() ).toHaveTextContent( 'General' );
		expect( screen.getByLabelText( 'Default Chart Height' ) ).toBeVisible();
		expect( new URL( window.location.href ).searchParams.get( 'tab' ) ).toBe( 'general' );
	} );

	it( 'does not move the page off the open tab when the first such field is on it', async () => {
		const data = pageData();

		data.tabs.push( { name: 'pro', title: 'Pro', order: 40, server: true } );

		const { form, user } = renderPage( {
			data,
			serverTabs: { pro: '<label for="pro-key">API key</label><input id="pro-key" name="m-chart[key]" required />' },
		} );

		await user.clear( screen.getByLabelText( 'Default Chart Height' ) );
		await user.type( screen.getByLabelText( 'Default Chart Height' ), '100' );

		expect( validate( form ) ).toBe( false );
		expect( selectedTab() ).toHaveTextContent( 'General' );
	} );

	it( 'on a tab PHP printed has that tab opened as well', () => {
		const data = pageData();

		data.tabs.push( { name: 'pro', title: 'Pro', order: 40, server: true } );

		const { form } = renderPage( {
			data,
			serverTabs: { pro: '<label for="pro-key">API key</label><input id="pro-key" name="m-chart[key]" required />' },
		} );

		expect( validate( form ) ).toBe( false );
		expect( selectedTab() ).toHaveTextContent( 'Pro' );
		expect( screen.getByLabelText( 'API key' ) ).toBeVisible();
	} );

	it( 'leaves the page alone when every field is fine', async () => {
		const { form, user } = renderPage();

		await openTab( user, 'Chart.js' );

		expect( validate( form ) ).toBe( true );
		expect( selectedTab() ).toHaveTextContent( 'Chart.js' );
	} );
} );

describe( 'the introduction of the AI Descriptions tab', () => {
	const INTRO = 'Descriptions of your charts and data automatically written by the AI provider of your choice set up in Connectors so every chart is accessible: https://docs.mch.art/guide/ai-descriptions';

	it( 'links Connectors to the screen the AI provider is set up on, and ends with the documentation', async () => {
		const { user } = renderPage();

		await openTab( user, 'AI Descriptions' );

		const panel = screen.getByRole( 'tabpanel' );

		expect( panel.querySelector( 'p' ) ).toHaveTextContent( INTRO, { normalizeWhitespace: true } );
		expect( within( panel ).getByRole( 'link', { name: 'Connectors' } ) ).toHaveAttribute( 'href', 'http://localhost/wp-admin/options-connectors.php' );
		expect( within( panel ).getByRole( 'link', { name: 'https://docs.mch.art/guide/ai-descriptions' } ) ).toHaveAttribute( 'href', 'https://docs.mch.art/guide/ai-descriptions' );
	} );

	it( 'says Connectors without a link on a WordPress that has no such screen', async () => {
		const data = pageData();

		data.ai.connectors_url = '';

		const { user } = renderPage( { data } );

		await openTab( user, 'AI Descriptions' );

		const panel = screen.getByRole( 'tabpanel' );

		expect( panel.querySelector( 'p' ) ).toHaveTextContent( INTRO, { normalizeWhitespace: true } );
		expect( within( panel ).queryByRole( 'link', { name: 'Connectors' } ) ).not.toBeInTheDocument();
	} );
} );

describe( 'the audience the descriptions are written for', () => {
	const GENERAL = 'Plain language at about an 8th grade reading level, with short sentences and specialist terms explained';
	const EXPERT  = 'The chart\'s own terms and exact figures, with no basic concepts explained';

	// The badge under a setting, by the setting's label
	function note( label = 'Audience' ) {
		return screen.getByLabelText( label ).closest( 'td' ).querySelector( '.m-chart-setting-note' );
	}

	it( 'says what the chosen audience gives in an info badge, tied to the field', async () => {
		const { user } = renderPage();

		await openTab( user, 'AI Descriptions' );

		expect( note() ).toHaveTextContent( GENERAL );
		expect( note().querySelector( '.components-badge' ) ).toHaveClass( 'is-info', 'has-icon' );
		expect( screen.getByLabelText( 'Audience' ) ).toHaveAccessibleDescription( GENERAL );
	} );

	it( 'changes what the badge says when another audience is chosen, and has a screen reader say it', async () => {
		const { user } = renderPage();

		await openTab( user, 'AI Descriptions' );
		await user.selectOptions( screen.getByLabelText( 'Audience' ), 'expert' );

		expect( note() ).toHaveTextContent( EXPERT );
		expect( note() ).not.toHaveTextContent( GENERAL );
		expect( note() ).toHaveAttribute( 'aria-live', 'polite' );
		expect( screen.getByLabelText( 'Audience' ) ).toHaveAccessibleDescription( EXPERT );
	} );

	it( 'says what the chosen length comes to the same way, with the choices themselves kept to a word', async () => {
		const { user } = renderPage();

		await openTab( user, 'AI Descriptions' );

		const length = screen.getByLabelText( 'Length' );

		expect( Array.from( length.options ).map( ( option ) => option.textContent ) ).toEqual( [ 'Brief', 'Standard', 'Detailed' ] );
		expect( note( 'Length' ) ).toHaveTextContent( 'Two or three sentences, about 50 to 70 words in all' );

		await user.selectOptions( length, 'detailed' );

		expect( note( 'Length' ) ).toHaveTextContent( 'A short paragraph of four to six sentences, up to 150 words' );
		expect( note( 'Length' ).querySelector( '.components-badge' ) ).toHaveClass( 'is-info', 'has-icon' );

		// The badge first, then the line that is there whatever is chosen
		expect( length ).toHaveAccessibleDescription( 'A short paragraph of four to six sentences, up to 150 words A screen reader reads the description in one go, shorter is easier to follow. The full data table is always available after it.' );
		expect( note() ).toHaveTextContent( GENERAL );
	} );

	it( 'shows no badge for an audience a plugin added without saying what it gives', async () => {
		const data = pageData();

		data.ai.audiences.push( { value: 'kids', label: 'Children' } );

		const { user } = renderPage( { data } );

		await openTab( user, 'AI Descriptions' );
		await user.selectOptions( screen.getByLabelText( 'Audience' ), 'kids' );

		expect( note() ).not.toBeInTheDocument();
		expect( screen.getByLabelText( 'Audience' ) ).not.toHaveAttribute( 'aria-describedby' );
	} );

	it( 'only asks for the readers\' field when the audience is Expert', async () => {
		const { user } = renderPage();

		await openTab( user, 'AI Descriptions' );

		const field = screen.getByLabelText( 'Readers\' Field' );

		expect( field ).not.toBeVisible();

		await user.selectOptions( screen.getByLabelText( 'Audience' ), 'expert' );

		expect( field ).toBeVisible();
		expect( field ).toHaveAccessibleDescription( /^The field your readers work in/ );

		await user.selectOptions( screen.getByLabelText( 'Audience' ), 'simple' );

		expect( field ).not.toBeVisible();
	} );

	it( 'shows the readers\' field straight away when the saved audience is Expert', async () => {
		const data = pageData();

		data.settings.ai_audience = 'expert';
		data.settings.ai_field    = 'public health';

		const { user } = renderPage( { data } );

		await openTab( user, 'AI Descriptions' );

		expect( screen.getByLabelText( 'Readers\' Field' ) ).toBeVisible();
		expect( screen.getByLabelText( 'Readers\' Field' ) ).toHaveValue( 'public health' );
	} );

	it( 'still posts the readers\' field while it is out of sight, so it is there when Expert is chosen again', async () => {
		const { form, user } = renderPage();

		await openTab( user, 'AI Descriptions' );
		await user.selectOptions( screen.getByLabelText( 'Audience' ), 'expert' );
		await user.type( screen.getByLabelText( 'Readers\' Field' ), 'public health' );
		await user.selectOptions( screen.getByLabelText( 'Audience' ), 'general' );

		expect( posted( form ) ).toMatchObject( {
			'm-chart[ai_audience]': 'general',
			'm-chart[ai_field]':    'public health',
		} );
		expect( form.querySelectorAll( '[name="m-chart[ai_field]"]' ) ).toHaveLength( 1 );

		await user.selectOptions( screen.getByLabelText( 'Audience' ), 'expert' );

		expect( screen.getByLabelText( 'Readers\' Field' ) ).toHaveValue( 'public health' );
	} );
} );

describe( 'the model that writes the descriptions', () => {
	function modelChoices() {
		return Array.from( screen.getByLabelText( 'Preferred Model' ).options ).map( ( option ) => `${ option.value }=${ option.textContent }` );
	}

	it( 'is picked from the models the site\'s AI provider offers, or left to WordPress', () => {
		renderPage();

		const field = screen.getByLabelText( 'Preferred Model' );

		expect( field.tagName ).toBe( 'SELECT' );
		expect( field ).toHaveValue( '' );
		expect( modelChoices() ).toEqual( [ '=Let WordPress choose', 'claude-sonnet-5-5=Claude Sonnet 5.5', 'claude-haiku-5-5=Claude Haiku 5.5' ] );

		// One provider, so nothing to tell apart
		expect( field.querySelector( 'optgroup' ) ).toBeNull();
	} );

	it( 'shows the saved model as the one chosen', () => {
		const data = pageData();

		data.settings.ai_model = 'claude-haiku-5-5';

		const { form } = renderPage( { data } );

		expect( screen.getByLabelText( 'Preferred Model' ) ).toHaveValue( 'claude-haiku-5-5' );
		expect( posted( form ) ).toMatchObject( { 'm-chart[ai_model]': 'claude-haiku-5-5' } );
	} );

	it( 'puts the models under their provider when there is more than one provider', () => {
		const data = pageData();

		data.ai.models.push( { label: 'OpenRouter', options: [ { value: 'deepseek/deepseek-chat', label: 'DeepSeek V3' } ] } );

		renderPage( { data } );

		const groups = Array.from( screen.getByLabelText( 'Preferred Model' ).querySelectorAll( 'optgroup' ) );

		expect( groups.map( ( group ) => group.label ) ).toEqual( [ 'Anthropic', 'OpenRouter' ] );
		expect( Array.from( groups[ 1 ].querySelectorAll( 'option' ) ).map( ( option ) => option.value ) ).toEqual( [ 'deepseek/deepseek-chat' ] );
		expect( modelChoices()[ 0 ] ).toBe( '=Let WordPress choose' );
	} );

	it( 'keeps a saved model that is no longer offered, so a save does not drop it', async () => {
		const data = pageData();

		data.settings.ai_model = 'retired/model:1';

		const { form, user } = renderPage( { data } );

		expect( screen.getByLabelText( 'Preferred Model' ) ).toHaveValue( 'retired/model:1' );
		expect( modelChoices().pop() ).toBe( 'retired/model:1=retired/model:1 (not offered at the moment)' );
		expect( posted( form ) ).toMatchObject( { 'm-chart[ai_model]': 'retired/model:1' } );

		// It is still there to go back to after picking something else
		await user.selectOptions( screen.getByLabelText( 'Preferred Model' ), 'claude-sonnet-5-5' );

		expect( modelChoices().pop() ).toBe( 'retired/model:1=retired/model:1 (not offered at the moment)' );
		expect( posted( form ) ).toMatchObject( { 'm-chart[ai_model]': 'claude-sonnet-5-5' } );
	} );

	it( 'still leaves the choice to WordPress when no list of models could be had', () => {
		const data = pageData();

		data.ai.models = [];

		const { form } = renderPage( { data } );

		expect( modelChoices() ).toEqual( [ '=Let WordPress choose' ] );
		expect( posted( form ) ).toMatchObject( { 'm-chart[ai_model]': '' } );
	} );
} );

describe( 'the AI Descriptions tab without an AI provider', () => {
	function unavailable( connectorsUrl = 'http://localhost/wp-admin/options-connectors.php' ) {
		const data = pageData();

		data.ai.available      = false;
		data.ai.connectors_url = connectorsUrl;
		data.settings.ai_audience     = 'expert';
		data.settings.ai_instructions = 'Use British spelling';

		return data;
	}

	// The same introduction the tab has with an AI provider
	const INTRO = 'Descriptions of your charts and data automatically written by the AI provider of your choice set up in Connectors so every chart is accessible: https://docs.mch.art/guide/ai-descriptions';

	it( 'shows the same introduction as with an AI provider, linked to where one is set up, and no fields', async () => {
		const { user } = renderPage( { data: unavailable() } );

		await openTab( user, 'AI Descriptions' );

		const panel = screen.getByRole( 'tabpanel' );

		expect( panel.querySelector( 'p' ) ).toHaveTextContent( INTRO, { normalizeWhitespace: true } );
		expect( within( panel ).getByRole( 'link', { name: 'Connectors' } ) ).toHaveAttribute( 'href', 'http://localhost/wp-admin/options-connectors.php' );
		expect( within( panel ).getByRole( 'link', { name: 'https://docs.mch.art/guide/ai-descriptions' } ) ).toHaveAttribute( 'href', 'https://docs.mch.art/guide/ai-descriptions' );
		expect( screen.queryByLabelText( 'Audience' ) ).not.toBeInTheDocument();
	} );

	it( 'has a button that opens the Connectors screen in a new tab, and no note about the WordPress version', async () => {
		const { user } = renderPage( { data: unavailable() } );

		await openTab( user, 'AI Descriptions' );

		const panel  = screen.getByRole( 'tabpanel' );
		const button = within( panel ).getByRole( 'link', { name: 'Set up a Connector (opens in a new tab)' } );

		expect( button ).toHaveAttribute( 'href', 'http://localhost/wp-admin/options-connectors.php' );
		expect( button ).toHaveAttribute( 'target', '_blank' );
		expect( button ).toHaveClass( 'button', 'button-secondary' );
		expect( within( panel ).queryByText( 'This feature requires WordPress 7.0 or later' ) ).not.toBeInTheDocument();
	} );

	it( 'says the feature needs WordPress 7.0 in place of the button on a WordPress that has no Connectors screen', async () => {
		const { user } = renderPage( { data: unavailable( '' ) } );

		await openTab( user, 'AI Descriptions' );

		const panel = screen.getByRole( 'tabpanel' );

		expect( within( panel ).getByText( 'This feature requires WordPress 7.0 or later' ).closest( '.components-badge' ) ).toHaveClass( 'is-warning', 'has-icon' );
		expect( within( panel ).queryByRole( 'link', { name: /Set up a Connector/ } ) ).not.toBeInTheDocument();
	} );

	it( 'has no button with an AI provider set up', async () => {
		const { user } = renderPage();

		await openTab( user, 'AI Descriptions' );

		expect( screen.queryByRole( 'link', { name: /Set up a Connector/ } ) ).not.toBeInTheDocument();
	} );

	it( 'says Connectors without a link on a WordPress that has no Connectors screen', async () => {
		const { user } = renderPage( { data: unavailable( '' ) } );

		await openTab( user, 'AI Descriptions' );

		const panel = screen.getByRole( 'tabpanel' );

		expect( panel.querySelector( 'p' ) ).toHaveTextContent( INTRO, { normalizeWhitespace: true } );
		expect( within( panel ).queryByRole( 'link', { name: 'Connectors' } ) ).not.toBeInTheDocument();
	} );

	it( 'still posts every AI setting, so a save does not reset them', () => {
		const data = unavailable();
		const { form } = renderPage( { data } );

		expect( posted( form ) ).toMatchObject( {
			'm-chart[ai_audience]':      'expert',
			'm-chart[ai_field]':         '',
			'm-chart[ai_length]':        'standard',
			'm-chart[ai_instructions]':  'Use British spelling',
			'm-chart[ai_auto_generate]': '',
			'm-chart[ai_model]':         '',
		} );
	} );
} );

describe( 'a tab PHP printed', () => {
	function withPro() {
		const data = pageData();

		data.tabs.push( { name: 'pro', title: 'Pro', order: 40, server: true } );

		return {
			data,
			serverTabs: { pro: '<h2>External Data</h2><label for="pro-key">API key</label><input id="pro-key" name="m-chart[google_fonts_api_key]" value="" />' },
		};
	}

	it( 'is a tab like any other', () => {
		renderPage( withPro() );

		expect( screen.getAllByRole( 'tab' ).map( ( tab ) => tab.textContent ) ).toEqual( [ 'General', 'Chart.js', 'AI Descriptions', 'Pro' ] );
	} );

	it( 'is out of sight until its tab is opened', async () => {
		const { user } = renderPage( withPro() );
		const field = document.getElementById( 'pro-key' );

		expect( field ).not.toBeVisible();

		await openTab( user, 'Pro' );

		expect( field ).toBeVisible();
		expect( screen.getByRole( 'tabpanel' ) ).toContainElement( field );
		expect( screen.getByRole( 'heading', { name: 'External Data' } ) ).toBeVisible();
	} );

	it( 'shows the very element PHP printed, so a plugin\'s scripts keep hold of it', async () => {
		const { user } = renderPage( withPro() );
		const field = document.getElementById( 'pro-key' );
		const onInput = jest.fn();

		field.addEventListener( 'input', onInput );

		await openTab( user, 'Pro' );
		await user.type( screen.getByLabelText( 'API key' ), 'abc' );

		expect( screen.getByLabelText( 'API key' ) ).toBe( field );
		expect( onInput ).toHaveBeenCalledTimes( 3 );
	} );

	it( 'posts its fields whether its tab is open or not, and keeps what was typed when the tab is left', async () => {
		const { form, user } = renderPage( withPro() );

		expect( posted( form ) ).toHaveProperty( [ 'm-chart[google_fonts_api_key]' ], '' );

		await openTab( user, 'Pro' );
		await user.type( screen.getByLabelText( 'API key' ), 'abc' );

		expect( posted( form ) ).toHaveProperty( [ 'm-chart[google_fonts_api_key]' ], 'abc' );

		await openTab( user, 'General' );

		expect( form ).toContainElement( document.getElementById( 'pro-key' ) );
		expect( document.getElementById( 'pro-key' ) ).not.toBeVisible();
		expect( posted( form ) ).toHaveProperty( [ 'm-chart[google_fonts_api_key]' ], 'abc' );
	} );

	it( 'opens from a link to it', () => {
		window.history.replaceState( null, '', '/wp-admin/edit.php?post_type=m-chart&page=m-chart-settings&tab=pro' );

		renderPage( withPro() );

		expect( selectedTab() ).toHaveTextContent( 'Pro' );
		expect( document.getElementById( 'pro-key' ) ).toBeVisible();
	} );

	it( 'is put back where PHP printed it if the page is taken down', () => {
		const { holder, unmount } = renderPage( withPro() );

		unmount();

		expect( holder ).toContainElement( document.getElementById( 'pro-key' ) );
	} );
} );

describe( 'settings a plugin prints the old way', () => {
	const legacy = '<h2>Highcharts Settings</h2><table class="form-table"><tbody><tr><th><label for="hc-theme">Theme</label></th>'
		+ '<td><input id="hc-theme" name="m-chart[default_highcharts_theme]" value="_default" /></td></tr></tbody></table>'
		+ '<h2>External Data</h2><table class="form-table"><tbody><tr><th><label for="cache">Cache</label></th>'
		+ '<td><input id="cache" name="m-chart[external_data_cache_period_default]" value="24" /></td></tr></tbody></table>';

	it( 'get a tab per heading, after core\'s', () => {
		renderPage( { legacy } );

		expect( screen.getAllByRole( 'tab' ).map( ( tab ) => tab.textContent ) )
			.toEqual( [ 'General', 'Chart.js', 'AI Descriptions', 'Highcharts Settings', 'External Data' ] );
	} );

	it( 'are shown under their tab and posted with everything else', async () => {
		const { form, user } = renderPage( { legacy } );

		await openTab( user, 'External Data' );

		expect( screen.getByLabelText( 'Cache' ) ).toBeVisible();
		expect( document.getElementById( 'hc-theme' ) ).not.toBeVisible();

		await user.clear( screen.getByLabelText( 'Cache' ) );
		await user.type( screen.getByLabelText( 'Cache' ), '48' );
		await openTab( user, 'General' );

		expect( posted( form ) ).toMatchObject( {
			'm-chart[default_highcharts_theme]':           '_default',
			'm-chart[external_data_cache_period_default]': '48',
			'm-chart[library]':                            'chartjs',
		} );
	} );
} );

describe( 'a tab a plugin draws itself', () => {
	function MineTab() {
		const { settings, setSetting, data } = useSettings();

		return (
			<>
				<label htmlFor="mine">Mine field</label>
				<input
					id="mine"
					name={ settingsFieldName( 'mine_key' ) }
					value={ settings.mine_key }
					onChange={ ( event ) => setSetting( 'mine_key', event.target.value ) }
				/>
				<p>{ `Prefix: ${ data.field_prefix }` }</p>
			</>
		);
	}

	function withMine() {
		const data = pageData();

		data.settings.mine_key = 'start';

		window.wp.hooks.addFilter( 'm_chart.settings_tabs', 'test', ( tabs ) => [
			...tabs,
			{ name: 'mine', title: 'Mine', order: 25, Component: MineTab },
		] );

		return data;
	}

	it( 'sits where its order puts it', () => {
		renderPage( { data: withMine() } );

		expect( screen.getAllByRole( 'tab' ).map( ( tab ) => tab.textContent ) ).toEqual( [ 'General', 'Chart.js', 'Mine', 'AI Descriptions' ] );
	} );

	it( 'reads and changes settings through useSettings, and the fields it names are posted whichever tab is open', async () => {
		const { form, user } = renderPage( { data: withMine() } );

		expect( screen.getByLabelText( 'Mine field' ) ).not.toBeVisible();
		expect( posted( form ) ).toMatchObject( { 'm-chart[mine_key]': 'start' } );

		await openTab( user, 'Mine' );

		expect( screen.getByText( 'Prefix: m-chart' ) ).toBeVisible();

		await user.type( screen.getByLabelText( 'Mine field' ), '!' );
		await openTab( user, 'General' );

		expect( posted( form ) ).toMatchObject( { 'm-chart[mine_key]': 'start!' } );
	} );
} );

describe( 'accessibility', () => {
	it.each( [ 'General', 'Chart.js', 'AI Descriptions' ] )( 'the %s tab has no violations axe can detect', async ( name ) => {
		const { container, user } = renderPage();

		await openTab( user, name );

		expect( await axe( container ) ).toHaveNoViolations();
	} );

	it( 'the AI Descriptions tab has none with the Expert audience chosen, when the readers\' field is on show', async () => {
		const { container, user } = renderPage();

		await openTab( user, 'AI Descriptions' );
		await user.selectOptions( screen.getByLabelText( 'Audience' ), 'expert' );

		expect( await axe( container ) ).toHaveNoViolations();
	} );

	it( 'the AI Descriptions tab has none without an AI provider either', async () => {
		const data = pageData();

		data.ai.available = false;

		const { container, user } = renderPage( { data } );

		await openTab( user, 'AI Descriptions' );

		expect( await axe( container ) ).toHaveNoViolations();
	} );

	it( 'names the tab panel after its tab', async () => {
		const { user } = renderPage();

		await openTab( user, 'Chart.js' );

		expect( screen.getByRole( 'tabpanel', { name: 'Chart.js' } ) ).toBeInTheDocument();
	} );

	it( 'keeps one tab in the tab order, the open one', async () => {
		const { user } = renderPage();

		expect( screen.getByRole( 'tab', { name: 'General' } ) ).toHaveAttribute( 'tabindex', '0' );
		expect( screen.getByRole( 'tab', { name: 'Chart.js' } ) ).toHaveAttribute( 'tabindex', '-1' );

		await openTab( user, 'Chart.js' );

		expect( screen.getByRole( 'tab', { name: 'General' } ) ).toHaveAttribute( 'tabindex', '-1' );
		expect( screen.getByRole( 'tab', { name: 'Chart.js' } ) ).toHaveAttribute( 'tabindex', '0' );
	} );

	it( 'moves between tabs with the arrow keys, round the ends, and with Home and End', async () => {
		const { user } = renderPage();

		await openTab( user, 'General' );
		await user.keyboard( '{ArrowRight}' );

		expect( selectedTab() ).toHaveTextContent( 'Chart.js' );
		expect( selectedTab() ).toHaveFocus();
		expect( screen.getByLabelText( 'Default Chart.js Theme' ) ).toBeVisible();

		await user.keyboard( '{End}' );

		expect( selectedTab() ).toHaveTextContent( 'AI Descriptions' );
		expect( selectedTab() ).toHaveFocus();

		await user.keyboard( '{ArrowRight}' );

		expect( selectedTab() ).toHaveTextContent( 'General' );

		await user.keyboard( '{ArrowLeft}' );

		expect( selectedTab() ).toHaveTextContent( 'AI Descriptions' );

		await user.keyboard( '{Home}' );

		expect( selectedTab() ).toHaveTextContent( 'General' );
		expect( selectedTab() ).toHaveFocus();
	} );

	it( 'ties each description to its field', () => {
		renderPage();

		expect( screen.getByLabelText( 'Enable iframe embeds' ) ).toHaveAccessibleDescription( 'Allow charts to be remotely embedded via iframes' );
		expect( screen.getByRole( 'radio', { name: 'No Images' } ) ).toHaveAccessibleDescription( 'No generation of chart images' );
		expect( screen.getByRole( 'group', { name: 'Image Multiplier' } ) ).toHaveAccessibleDescription( 'The higher the multiplier the better the images will look on high DPI screens' );
	} );
} );
