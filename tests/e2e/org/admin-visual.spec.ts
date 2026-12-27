import type { Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';
import { deleteProduct, deleteRows, sending, variableProduct } from '../utils/lab';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, visual (QUALITY §3, STANDARDS §7.5): screenshots of our admin screen, left-to-right and
// right-to-left, compared with the baselines made in the dev image (visual-baselines.yml).
//
// The screen is one waiting product with two rows, out of stock, with the default settings (sending off, fair sending off).
// It has the stock views line above the products table (#93) and the fair sending checkbox (#90).
// Three things change from run to run and are masked: the oldest-request date, the status header's
// "last run" line, and the diagnostics block (closed, its summary carries no version).
//
// The right-to-left shot switches the locale's direction through tests/e2e/fixtures/rtl.php, copied into
// mu-plugins only for this spec and only while its option is 1.
const SCREEN = 'admin.php';
const SCREEN_QUERY = 'page=perfbis';
const REGION = '#wpbody-content > .wrap';
const SHOT = { maxDiffPixelRatio: 0.01, threshold: 0.05, animations: 'disabled' } as const;
const RTL_FIXTURE = 'wp-content/plugins/performant-back-in-stock/tests/e2e/fixtures/rtl.php';
const RTL_MU_PLUGIN = 'wp-content/mu-plugins/perfbis-e2e-rtl.php';
const RTL_OPTION = 'perfbis_e2e_rtl';
const NAME = 'Visual test product';

/** Hide other plugins' notices inside our region, so the shot shows our screen and nothing else. */
const HIDE_FOREIGN_NOTICES = '.wrap > .notice:not([data-perfbis-status]), .wrap > .updated, .wrap > .error { display: none !important; }';

test.describe( 'Org pain suite: visual', () => {
	let product: { id: number; link: string; variations: number[] } = { id: 0, link: '', variations: [] };

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		product = variableProduct( NAME, { small: 'outofstock', large: 'outofstock' } );
		testsCli(
			`wp eval '\\Performant\\BackInStock\\Signups::add( ${ Number( product.variations[ 0 ] ) }, ${ Number( product.id ) }, "visual-spec-a@example.com", 1 ); ` +
				`\\Performant\\BackInStock\\Signups::add( ${ Number( product.variations[ 1 ] ) }, ${ Number( product.id ) }, "visual-spec-b@example.com", 1 );'`
		);
		testsCli( `cp ${ RTL_FIXTURE } ${ RTL_MU_PLUGIN }` );
	} );

	test.beforeEach( () => {
		sending( false );
		testsCli( `wp eval '\\Performant\\BackInStock\\Settings::save( array( "button_label" => "Notify me", "consent_line" => "" ) );'` );
	} );

	test.afterAll( () => {
		testsCli( `rm -f ${ RTL_MU_PLUGIN }` );
		testsCli( `wp option delete ${ RTL_OPTION } || true` );
		for ( const variation of product.variations ) {
			deleteRows( variation );
			deleteProduct( variation );
		}
		deleteRows( product.id );
		deleteProduct( product.id );
		sending( false );
	} );

	/** Masks for what changes between runs: the oldest-request date and the status header's last-run line. */
	function dynamic( page: Page ) {
		return [
			page.locator( '[data-perfbis-product] td:nth-child(4)' ),
			page.locator( '[data-perfbis-status] p' ).filter( { hasText: /last run/ } ),
		];
	}

	test( 'the screen, left-to-right', async ( { admin, page } ) => {
		await admin.visitAdminPage( SCREEN, SCREEN_QUERY );
		await expect( page.getByRole( 'heading', { name: 'Back in Stock' } ) ).toBeVisible();
		await expect( page.locator( '[data-perfbis-product]' ) ).toHaveCount( 2 );
		await page.addStyleTag( { content: HIDE_FOREIGN_NOTICES } );
		await expect( page.locator( REGION ) ).toHaveScreenshot( 'screen-ltr.png', { ...SHOT, mask: dynamic( page ) } );
	} );

	test( 'the screen, right-to-left', async ( { admin, page } ) => {
		testsCli( `wp option update ${ RTL_OPTION } 1` );
		try {
			await admin.visitAdminPage( SCREEN, SCREEN_QUERY );
			await expect( page.locator( 'html' ) ).toHaveAttribute( 'dir', 'rtl' );
			await expect( page.locator( '[data-perfbis-product]' ) ).toHaveCount( 2 );
			await page.addStyleTag( { content: HIDE_FOREIGN_NOTICES } );
			await expect( page.locator( REGION ) ).toHaveScreenshot( 'screen-rtl.png', { ...SHOT, mask: dynamic( page ) } );
		} finally {
			testsCli( `wp option delete ${ RTL_OPTION } || true` );
		}
	} );
} );
