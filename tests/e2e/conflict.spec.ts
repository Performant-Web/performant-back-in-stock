import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, readDebugLog, clearDebugLog } from './utils/debug-log';
import { pluginNotices } from './utils/notices';
import {
	deleteProduct,
	deleteRows,
	mailRecorder,
	recordedRecipients,
	restoreTheme,
	sending,
	setStock,
	signupRows,
	soldOutProduct,
	useBlockTheme,
	useLabTheme,
} from './utils/lab';

// SPEC §11: runs alongside Email Log, an SMTP plugin, a page-cache plugin, Query Monitor and the leading
// competitor (SPEC §4 row 1), on a classic and a block theme. "Must not break" = no fatal, no new notice,
// and our own flow intact. Opt-in: it installs plugins from wordpress.org.
// PERFBIS_CONFLICT=1 npx playwright test tests/e2e/conflict.spec.ts

// The versions this was written against; a different version only warns.
const CONFLICT_SET: Record< string, string > = {
	'email-log': '2.5.1',
	'wp-mail-smtp': '4.3.0',
	'litespeed-cache': '7.0.1',
	'query-monitor': '3.17.2',
	'back-in-stock-notifier-for-woocommerce': '5.2.1',
};

const THEMES: Record< string, () => string > = { classic: useLabTheme, block: useBlockTheme };

// Runs without PERFBIS_CONFLICT, so bin/check --gate proves the notice filter catches a planted plugin
// notice and ignores core's, before the opt-in run relies on it.
test( 'the plugin-notice filter catches a plugin notice and ignores core', () => {
	const sample = [
		'[26-Dec-2026 11:00:00 UTC] PHP Notice:  Undefined variable $x in /var/www/html/wp-content/plugins/x/x.php on line 3',
		'[26-Dec-2026 11:00:01 UTC] PHP Deprecated:  foo() in /var/www/html/wp-includes/load.php on line 9',
		'[26-Dec-2026 11:00:02 UTC] PHP Warning:  bar in /var/www/html/wp-content/themes/t/functions.php on line 2',
	].join( '\n' );
	expect( pluginNotices( sample ) ).toEqual( [ sample.split( '\n' )[ 0 ] ] );
} );

test.describe( 'Conflict set', () => {
	test.skip( ! process.env.PERFBIS_CONFLICT, 'Opt-in: set PERFBIS_CONFLICT=1 (installs plugins from wordpress.org).' );

	const installed: string[] = [];

	test.beforeAll( () => {
		for ( const [ slug, version ] of Object.entries( CONFLICT_SET ) ) {
			const had = testsCli( `wp plugin is-installed ${ slug } && echo yes || true` ).includes( 'yes' );
			if ( ! had ) {
				testsCli( `wp plugin install ${ slug } --activate` );
				installed.push( slug );
			} else {
				testsCli( `wp plugin activate ${ slug }` );
			}
			const actual = testsCli( `wp plugin get ${ slug } --field=version || true` ).trim();
			if ( actual !== version ) {
				console.warn( `conflict set: ${ slug } is ${ actual }, written against ${ version }` );
			}
			console.log( `conflict set: ${ slug } ${ actual }` );
		}
		mailRecorder( 'on' );
		sending( true );
	} );

	test.afterAll( () => {
		mailRecorder( 'off' );
		sending( false );
		for ( const slug of Object.keys( CONFLICT_SET ) ) {
			if ( installed.includes( slug ) ) {
				testsCli( `wp plugin deactivate ${ slug } && wp plugin delete ${ slug } || true` );
			}
		}
		testsCli( 'wp option delete perfbis_state perfbis_log || true' );
	} );

	for ( const [ name, useTheme ] of Object.entries( THEMES ) ) {
		test( `our flow is intact beside all of them, ${ name } theme`, async ( { browser, admin, page } ) => {
			const previous = useTheme();
			const product = soldOutProduct( `Conflict ${ name } product` );
			const address = `conflict-${ name }-${ Date.now() }@example.com`;
			clearDebugLog();
			try {
				const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
				const guest = await context.newPage();
				await guest.goto( product.link );
				await expect( guest.locator( '#perfbis-form' ) ).toHaveCount( 1 );
				const form = guest.locator( 'form#perfbis-form' );
				await form.getByLabel( 'Email address' ).fill( address );
				await form.getByRole( 'button', { name: 'Notify me' } ).click();
				await expect( guest.locator( '.perfbis-message[role="status"]' ) ).toHaveText( 'Thank you. We will email you once when it is back.' );
				expect( signupRows( product.id ) ).toHaveLength( 1 );
				await context.close();

				setStock( product.id, 'instock' );
				testsCli( 'wp action-scheduler run --group=performant-back-in-stock' );
				expect( recordedRecipients().filter( ( to ) => to === address ) ).toHaveLength( 1 );
				expect( signupRows( product.id ) ).toHaveLength( 0 );

				const response = await admin.visitAdminPage( 'admin.php', 'page=perfbis' ).then( () => page.reload() );
				expect( response?.status(), 'our screen loads' ).toBe( 200 );

				expect( pluginNotices( readDebugLog() ), 'new debug.log lines from plugin files' ).toEqual( [] );
			} finally {
				deleteRows( product.id );
				deleteProduct( product.id );
				restoreTheme( previous );
			}
		} );
	}
} );
