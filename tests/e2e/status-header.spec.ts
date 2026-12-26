import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { deleteProduct, sending, soldOutProduct } from './utils/lab';
import { testsCli } from './utils/debug-log';

// SPEC §12 P1/F8: when mail fails three times in a row the screen's header is red and says why.
test.describe( 'Status header', () => {
	let product = { id: 0, link: '' };

	test.beforeAll( () => {
		sending( true );
		product = soldOutProduct( 'Status spec mug' );
		testsCli( 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-back-in-stock/tests/e2e/fixtures/mail-fails.php wp-content/mu-plugins/perfbis-mail-fails.php' );
		testsCli( 'wp option delete perfbis_state' );
	} );

	test.afterAll( () => {
		testsCli( 'rm -f wp-content/mu-plugins/perfbis-mail-fails.php' );
		testsCli( 'wp option delete perfbis_state' );
		testsCli( 'wp option delete perfbis_log' );
		deleteProduct( product.id );
		sending( false );
	} );

	test( 'three failed sends turn the header red with the mail error', async ( { admin, page } ) => {
		testsCli( `wp eval '$p = wc_get_product( ${ Number( product.id ) } ); $p->set_stock_status( "instock" ); $p->save();'` );
		for ( let i = 0; i < 3; i++ ) {
			testsCli(
				`wp eval '\\Performant\\BackInStock\\Signups::add( ${ Number( product.id ) }, ${ Number( product.id ) }, "status${ i }@example.com", 1 );'`
			);
		}
		testsCli( `wp eval '\\Performant\\BackInStock\\Signups::make_due( ${ Number( product.id ) } );'` );
		for ( let i = 0; i < 3; i++ ) {
			testsCli( `wp eval '\\Performant\\BackInStock\\Jobs\\SendJob::run();'` );
		}

		await admin.visitAdminPage( 'admin.php', 'page=perfbis' );
		const header = page.locator( '[data-perfbis-status]' );
		await expect( header ).toHaveClass( /notice-error/ );
		await expect( header ).toContainText( 'Messages are failing' );
		await expect( header ).toContainText( 'mail not sent' );
	} );
} );
