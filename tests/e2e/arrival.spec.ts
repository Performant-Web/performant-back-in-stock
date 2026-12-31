import { test, expect, type Admin } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, Page } from '@playwright/test';
import { deleteProduct, manageStock, restoreTheme, sending, setStock, soldOutProduct, useBlockTheme, useLabTheme, variableProduct } from './utils/lab';

// SPEC F14, §12 arrival.spec: the "Expected back" line, written by a shop manager and shown to a shopper
// only while the product or variation is sold out. Edge cases (escaping, length, capability, query count)
// are in PHPUnit (#130, #131).
//
// The steps share products and run in order, so the file runs serially.
test.describe.configure( { mode: 'serial' } );

const LINE = 'Back mid-March';
const VARIATION_LINE = 'Early April';

/** A shopper with no session, in a fresh context. */
async function shopper( browser: Browser ) {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	return { context, page: await context.newPage() };
}

/** The product editor's Inventory tab for a simple product. */
async function openInventory( page: Page, admin: Admin, id: number ): Promise< void > {
	await admin.visitAdminPage( 'post.php', `post=${ id }&action=edit` );
	await page.locator( '.inventory_options a' ).click();
}

/** Update the product in the editor and wait for WordPress to confirm it. */
async function updateProduct( page: Page ): Promise< void > {
	await page.locator( '#publish' ).click();
	// WooCommerce adds its own #message notice, so the WordPress one is named by its class.
	await expect( page.locator( '#message.updated' ) ).toContainText( 'Product updated' );
}

test.describe( 'Expected back line', () => {
	let previousTheme = '';
	let simple = { id: 0, link: '' };
	let variable = { id: 0, link: '', variations: [] as number[] };

	test.beforeAll( () => {
		previousTheme = useLabTheme();
		sending( true );
		simple = soldOutProduct( 'Arrival spec simple' );
		variable = variableProduct( 'Arrival spec variable', { small: 'outofstock', large: 'instock' } );
	} );

	test.afterAll( () => {
		for ( const id of [ simple.id, ...variable.variations, variable.id ] ) {
			deleteProduct( id );
		}
		sending( false );
		restoreTheme( previousTheme );
	} );

	test( 'the manager writes the line on a sold-out product, and the shopper sees it above the form', async ( { page, admin, browser } ) => {
		await openInventory( page, admin, simple.id );
		await page.locator( '#perfbis_arrival' ).fill( LINE );
		await updateProduct( page );

		const { context, page: shop } = await shopper( browser );
		await shop.goto( simple.link );
		const text = shop.getByText( LINE );
		await expect( text ).toHaveCount( 1 );
		const email = shop.locator( '.perfbis-form' ).getByLabel( 'Email address' );
		await expect( email ).toBeVisible();
		const above = await text.boundingBox();
		const below = await email.boundingBox();
		expect( above && below && above.y + above.height <= below.y ).toBe( true );

		setStock( simple.id, 'instock' );
		await shop.reload();
		// In stock there is no form, so the page's heading proves it has rendered before the absence check.
		await expect( shop.getByRole( 'heading', { level: 1 } ) ).toBeVisible();
		await expect( shop.getByText( LINE ) ).toHaveCount( 0 );
		await context.close();
	} );

	test( 'the manager writes the line on a sold-out variation, and only that variation shows it', async ( { page, admin, browser } ) => {
		const [ small ] = variable.variations;
		await admin.visitAdminPage( 'post.php', `post=${ variable.id }&action=edit` );
		await page.locator( '.variations_options a' ).click();

		const panel = page.locator( '.woocommerce_variation' ).filter( {
			has: page.locator( `input[name^="variable_post_id"][value="${ small }"]` ),
		} );
		await panel.locator( 'h3' ).first().click();
		// Sold out by stock status alone, with "Manage stock?" left unticked: the field must still be editable.
		await panel.locator( 'input[name^="perfbis_arrival"]' ).fill( VARIATION_LINE );
		const saved = page.waitForResponse( ( r ) => r.url().includes( 'admin-ajax.php' ) && ( r.request().postData() ?? '' ).includes( 'save_variations' ) );
		await page.locator( 'button.save-variation-changes' ).click();
		await saved;

		const { context, page: shop } = await shopper( browser );
		await shop.goto( variable.link );
		await shop.locator( 'select#size' ).selectOption( 'small' );
		await expect( shop.getByText( VARIATION_LINE ) ).toHaveCount( 1 );

		await shop.locator( 'select#size' ).selectOption( 'large' );
		// Positive state first: the script has accepted the in-stock variation (its add-to-cart button shows), so the hidden check is not vacuous.
		await expect( shop.locator( '.single_add_to_cart_button' ) ).toBeVisible();
		await expect( shop.getByText( VARIATION_LINE ) ).toBeHidden();
		await context.close();
	} );

	test( 'the single-product block template shows the line once on a sold-out product', async ( { browser } ) => {
		useBlockTheme();
		try {
			setStock( simple.id, 'outofstock' );
			const { context, page: shop } = await shopper( browser );
			await shop.goto( simple.link );
			await expect( shop.getByText( LINE ) ).toHaveCount( 1 );
			await context.close();
		} finally {
			useLabTheme();
		}
	} );

	test( 'an empty field removes the line from the page', async ( { page, admin, browser } ) => {
		await openInventory( page, admin, simple.id );
		await page.locator( '#perfbis_arrival' ).fill( '' );
		await updateProduct( page );

		const { context, page: shop } = await shopper( browser );
		await shop.goto( simple.link );
		// Still sold out, so our form shows; its presence proves the page rendered before the absence check.
		await expect( shop.locator( '.perfbis-form' ).getByLabel( 'Email address' ) ).toBeVisible();
		await expect( shop.getByText( LINE ) ).toHaveCount( 0 );
		await context.close();
	} );

	test( 'a simple product that manages stock at 0 gets the field and shows the line', async ( { page, admin, browser } ) => {
		manageStock( simple.id, 0 );
		await openInventory( page, admin, simple.id );
		// Stock management on hides the stock-status row, but not the Expected back line.
		await expect( page.locator( '#perfbis_arrival' ) ).toBeVisible();
		await page.locator( '#perfbis_arrival' ).fill( LINE );
		await updateProduct( page );

		const { context, page: shop } = await shopper( browser );
		await shop.goto( simple.link );
		await expect( shop.getByText( LINE ) ).toHaveCount( 1 );
		await context.close();
	} );
} );
