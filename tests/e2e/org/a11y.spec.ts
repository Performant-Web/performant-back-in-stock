import type { Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';
import { deleteProduct, deleteRows, groupedProduct, restoreTheme, sending, signupRows, soldOutProduct, useLabTheme } from '../utils/lab';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, accessibility (QUALITY §3, SPEC F1, F6): axe-core on each of our screens, failing on any
// violation of impact serious or critical. Moderate and minor ones are attached to the test's report, not
// failed on.
//
// axe-core is injected from node_modules (the dev image's copy, which CI's dev-check uses too), not through
// @axe-core/playwright: the image doesn't have that wrapper, and calling axe.run() ourselves is all it would do.
//
// Only our part of the page is checked: the admin screen's #wpbody-content, without WordPress core's chrome
// around it; the shopper's page is checked through .perfbis-form only, because the theme around it is not ours.
const SCREEN = 'admin.php?page=perfbis';
const AXE = require.resolve( 'axe-core/axe.min.js' );
const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];
const FAIL_ON = [ 'serious', 'critical' ];
const ADMIN_REGION = [ '#wpbody-content' ];
const FORM_REGION = [ '.perfbis-form' ];

type Violation = { id: string; impact: string | null; help: string; nodes: string[] };

async function axeViolations( page: Page, include: string[] ): Promise< Violation[] > {
	await page.addScriptTag( { path: AXE } );
	return page.evaluate( async ( { tags, selectors } ) => {
		// @ts-expect-error axe is the global the injected script defines.
		const results = await window.axe.run( { include: selectors.map( ( s: string ) => [ s ] ) }, { runOnly: { type: 'tag', values: tags } } );
		return results.violations.map( ( v: { id: string; impact: string | null; help: string; nodes: { target: string[] }[] } ) => ( {
			id: v.id,
			impact: v.impact,
			help: v.help,
			nodes: v.nodes.map( ( node ) => node.target.join( ' ' ) ),
		} ) );
	}, { tags: TAGS, selectors: include } );
}

async function expectAccessible( page: Page, name: string, include: string[] ): Promise< void > {
	const violations = await axeViolations( page, include );
	await test.info().attach( `axe-${ name }`, { body: JSON.stringify( violations, null, '\t' ), contentType: 'application/json' } );
	const blocking = violations.filter( ( v ) => FAIL_ON.includes( v.impact ?? '' ) );
	expect( blocking, `serious or critical axe violations on ${ name }` ).toEqual( [] );
}

/** Set a product's stock status through WooCommerce; the ID is a number we made, never test input. */
function setStock( id: number, status: 'instock' | 'outofstock' ): void {
	testsCli( `wp eval '$p = wc_get_product( ${ Number( id ) } ); $p->set_stock_status( "${ status }" ); $p->save();'` );
}

test.describe( 'Org pain suite: accessibility', () => {
	let previousTheme = '';
	let product = { id: 0, link: '' };
	let group = { id: 0, link: '', children: [] as number[] };

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		previousTheme = useLabTheme();
		product = soldOutProduct( 'Accessibility spec mug' );
		group = groupedProduct( 'Accessibility spec group', [ 'outofstock', 'outofstock' ] );
	} );

	test.beforeEach( () => {
		sending( false );
		testsCli( `wp eval '\\Performant\\BackInStock\\Settings::save( array( "button_label" => "Notify me" ) );'` );
		deleteRows( product.id );
		setStock( product.id, 'outofstock' );
	} );

	test.afterAll( () => {
		deleteRows( product.id );
		deleteProduct( product.id );
		for ( const child of group.children ) {
			deleteRows( child );
			deleteProduct( child );
		}
		deleteProduct( group.id );
		sending( false );
		testsCli( `wp eval '\\Performant\\BackInStock\\Settings::save( array( "button_label" => "Notify me" ) );'` );
		restoreTheme( previousTheme );
	} );

	test( 'the screen, with defaults and an empty table', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php', 'page=perfbis' );
		await expect( page.getByRole( 'heading', { name: 'Back in Stock' } ) ).toBeVisible();
		await expectAccessible( page, 'screen-empty', ADMIN_REGION );
	} );

	test( 'the screen, with one product waiting', async ( { admin, page } ) => {
		testsCli(
			`wp eval '\\Performant\\BackInStock\\Signups::add( ${ product.id }, ${ product.id }, "a11y-spec@example.com", 1 );'`
		);
		expect( signupRows( product.id ) ).toHaveLength( 1 );
		setStock( product.id, 'instock' ); // "Send now" is drawn only for a product in stock (SPEC F6)
		await admin.visitAdminPage( 'admin.php', 'page=perfbis' );
		await expect( page.getByRole( 'button', { name: 'Send now' } ) ).toBeVisible();
		await expect( page.getByRole( 'button', { name: 'Remove all waiting' } ) ).toBeVisible();
		await expectAccessible( page, 'screen-waiting', ADMIN_REGION );
	} );

	test( 'the shopper form on a sold-out product', async ( { browser } ) => {
		sending( true );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const shopper = await context.newPage();
		await shopper.goto( product.link );
		await expect( shopper.locator( '.perfbis-form' ).getByRole( 'button', { name: 'Notify me' } ) ).toBeVisible();
		await expectAccessible( shopper, 'shopper-form', FORM_REGION );
		await context.close();
	} );

	test( 'a grouped product with two sold-out children', async ( { browser } ) => {
		sending( true );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const shopper = await context.newPage();
		await shopper.goto( group.link );
		await expect( shopper.locator( '.perfbis-grouped' ).locator( '.perfbis-form' ) ).toHaveCount( 2 );
		// axe does not flag a fieldset without a legend, so name each child's form here: the legend is what tells a
		// screen-reader user which child a form belongs to.
		for ( const fieldset of await shopper.locator( '.perfbis-grouped .perfbis-form fieldset' ).all() ) {
			await expect( fieldset.locator( 'legend' ) ).toHaveText( /\S/ );
		}
		await expectAccessible( shopper, 'grouped-product', [ '.perfbis-grouped' ] );
		await context.close();
	} );

	test( 'the screen with the fair sending row and the views line', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php', 'page=perfbis' );
		await expect( page.getByText( 'Fair sending' ).first() ).toBeVisible();
		await expectAccessible( page, 'screen-fair-sending-and-views', ADMIN_REGION );
	} );
} );
