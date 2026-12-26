import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, readDebugLog, siteLanguage, testsCli } from '../utils/debug-log';
import { deleteProduct, restoreTheme, sending, soldOutProduct, useLabTheme } from '../utils/lab';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, text domain (QUALITY §3, SPEC F9): with the site in German and a test-only translation
// file for our domain, our screen and the form's default button label are translated, and nothing loads our
// text domain too early (WordPress 6.7 logs "_load_textdomain_just_in_time ... too early" to debug.log).
const FIXTURE = 'wp-content/plugins/performant-back-in-stock/tests/e2e/fixtures/performant-back-in-stock-de_DE.l10n.php';
const TARGET = 'wp-content/languages/plugins/performant-back-in-stock-de_DE.l10n.php';
const SAVE_LABEL = ( label: string ) => `wp eval '\\Performant\\BackInStock\\Settings::save( array( "button_label" => "${ label }" ) );'`;

test.describe( 'Org pain suite: text domain', () => {
	let previousTheme = '';
	let previousLanguage = '';
	let product = { id: 0, link: '' };

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		previousTheme = useLabTheme();
		product = soldOutProduct( 'Text domain spec mug' );
		testsCli( `mkdir -p wp-content/languages/plugins && cp ${ FIXTURE } ${ TARGET }` );
		sending( true );
		testsCli( SAVE_LABEL( 'Notify me' ) ); // in English, where it is the default: stored as no label, so it translates.
		previousLanguage = siteLanguage( 'de_DE' );
		clearDebugLog();
	} );

	test.afterAll( () => {
		siteLanguage( /^[a-z]{2,3}(_[A-Z]{2})?$/.test( previousLanguage ) ? previousLanguage : 'en_US' );
		testsCli( `rm -f ${ TARGET }` );
		testsCli( SAVE_LABEL( 'Notify me' ) );
		sending( false );
		deleteProduct( product.id );
		restoreTheme( previousTheme );
	} );

	test( 'German: the Dashboard, our screen and the form, with no early loading', async ( { admin, page, browser } ) => {
		await admin.visitAdminPage( 'index.php' );
		await admin.visitAdminPage( 'admin.php', 'page=perfbis' );
		await expect( page.getByRole( 'heading', { name: 'Wieder vorrätig' } ) ).toBeVisible();

		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const shopper = await context.newPage();
		await shopper.goto( product.link );
		await expect( shopper.locator( '.perfbis-form' ).getByRole( 'button', { name: 'Benachrichtigen' } ) ).toBeVisible();
		await context.close();

		const ours = readDebugLog()
			.split( '\n' )
			.filter( ( line ) => line.includes( 'performant-back-in-stock' ) && /too early|_load_textdomain_just_in_time/.test( line ) );
		expect( ours, 'early text-domain loading from our plugin' ).toEqual( [] );
	} );

	test( 'a label the owner typed is shown as typed', async ( { browser } ) => {
		testsCli( SAVE_LABEL( 'Email me' ) );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const shopper = await context.newPage();
		await shopper.goto( product.link );
		await expect( shopper.locator( '.perfbis-form' ).getByRole( 'button', { name: 'Email me' } ) ).toBeVisible();
		await context.close();
	} );
} );
