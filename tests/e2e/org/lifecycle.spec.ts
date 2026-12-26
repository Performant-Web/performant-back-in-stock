import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog, testsCli, wpCli } from '../utils/debug-log';
import { mainFlow, setPluginStatus } from '../utils/main-flow';
import { deleteProduct, deleteRows, groupedProduct, signupRows as signupRowsOf } from '../utils/lab';

// Org pain suite, lifecycle (QUALITY §3 and §3.1, SPEC §14): activate → the main flow → deactivate →
// uninstall, with nothing of ours in debug.log and, after uninstall, nothing with our prefix left
// (tests/e2e/fixtures/leftovers.php). Uninstall runs uninstall.php through WP-CLI with --skip-delete:
// the plugin's folder is this checkout, which deleting would remove. When the plugin can keep its
// data on uninstall, the PR that adds the choice adds a second run with it ticked.
function leftovers(): string[] {
	return JSON.parse( testsCli( 'wp eval-file wp-content/plugins/performant-back-in-stock/tests/e2e/fixtures/leftovers.php' ) );
}

test.describe( 'Org pain suite: lifecycle', () => {
	test.describe.configure( { timeout: 300_000 } );

	let group = { id: 0, link: '', children: [] as number[] };

	test.afterAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.deleteAllPages();
		for ( const child of group.children ) {
			deleteRows( child );
			deleteProduct( child );
		}
		if ( group.id ) {
			deleteProduct( group.id );
		}
	} );

	test( 'activate, use, deactivate and uninstall leaves nothing behind', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();
		await mainFlow( { browser, page, admin, editor, requestUtils } );

		// v0.2 data (SPEC §12 v0.2): fair sending on and a signup under a grouped child, so uninstall has them to remove.
		testsCli( `wp eval '\\Performant\\BackInStock\\Settings::save( array( "fair_sending" => true ) );'` );
		group = groupedProduct( 'Lifecycle grouped spec', [ 'outofstock' ] );
		testsCli(
			`wp eval '\\Performant\\BackInStock\\Signups::add( ${ group.children[ 0 ] }, ${ group.children[ 0 ] }, "lifecycle-group@example.com", 1 );'`
		);
		expect( signupRowsOf( group.children[ 0 ] ) ).toHaveLength( 1 );

		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( 'plugin uninstall performant-back-in-stock --skip-delete' ) ).toContain( 'Success' );

		expect( ourLogLines( readDebugLog() ), 'debug.log lines from our files' ).toEqual( [] );
		expect( leftovers(), 'nothing with our prefix after uninstall (QUALITY §3.1)' ).toEqual( [] );
	} );
} );
