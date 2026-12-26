import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { deleteProduct, deleteRows, setStock, soldOutProduct } from './utils/lab';
import { testsCli } from './utils/debug-log';

// SPEC §12 F6: the waiting-products table's main flow. Every command is built from numbers, never from test input.
test.describe( 'Back in Stock screen: products people wait for', () => {
	let product = { id: 0, link: '' };

	test.beforeAll( () => {
		const table = testsCli( `wp eval 'echo \\Performant\\BackInStock\\Signups::table();'` ).trim();
		testsCli( `wp db query "DELETE FROM ${ table }"` ); // The empty state needs an empty table; specs run one at a time.
		product = soldOutProduct( 'Screen products mug' );
		const id = Number( product.id );
		testsCli( `wp eval '\\Performant\\BackInStock\\Signups::add( ${ id }, ${ id }, "one@example.com", 1 ); \\Performant\\BackInStock\\Signups::add( ${ id }, ${ id }, "two@example.com", 1 );'` );
	} );

	test.afterAll( () => {
		deleteRows( product.id );
		deleteProduct( product.id );
	} );

	test( 'counts, Send now once restocked, and Remove all waiting', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php', 'page=perfbis' );
		const row = page.locator( `tr[data-perfbis-product="${ Number( product.id ) }"]` );
		await expect( row ).toContainText( 'Screen products mug' );
		await expect( row.locator( 'td' ).nth( 2 ) ).toHaveText( '2' );
		await expect( row.getByRole( 'button', { name: 'Sold out' } ) ).toBeDisabled();
		await expect( page.locator( '[data-perfbis-products]' ) ).not.toContainText( '@' );

		testsCli( `wp eval '$p = wc_get_product( ${ Number( product.id ) } ); $p->set_stock_status( "instock" ); $p->save();'` );
		await page.reload();
		await expect( row.getByRole( 'button', { name: 'Send now' } ) ).toBeEnabled();

		page.once( 'dialog', ( dialog ) => {
			expect( dialog.message() ).toContain( 'Remove all 2 waiting requests for this product?' );
			void dialog.accept();
		} );
		await row.getByRole( 'button', { name: 'Remove all waiting' } ).click();
		await expect( page.locator( '.notice-success' ) ).toContainText( 'Removed 2 requests.' );
		await expect( page.locator( '[data-perfbis-products]' ) ).toContainText( 'No one is waiting for a product.' );
	} );

	test( 'the views line lists each view and falls back to All', async ( { admin, page } ) => {
		const live = soldOutProduct( 'Screen views kettle' );
		const liveId = Number( live.id );
		const soldId = Number( product.id );
		setStock( liveId, 'instock' );
		setStock( soldId, 'outofstock' ); // The first test restocked it.
		testsCli( `wp eval '\\Performant\\BackInStock\\Signups::add( ${ liveId }, ${ liveId }, "three@example.com", 1 ); \\Performant\\BackInStock\\Signups::add( ${ soldId }, ${ soldId }, "four@example.com", 1 );'` );
		try {
			const table = page.locator( '[data-perfbis-products]' );
			await admin.visitAdminPage( 'admin.php', 'page=perfbis&perfbis_view=soldout' );
			await expect( table.locator( `tr[data-perfbis-product="${ soldId }"]` ) ).toBeVisible();
			await expect( table.locator( `tr[data-perfbis-product="${ liveId }"]` ) ).toHaveCount( 0 );
			await expect( table ).not.toContainText( '@' );

			await admin.visitAdminPage( 'admin.php', 'page=perfbis&perfbis_view=instock' );
			await expect( table.locator( `tr[data-perfbis-product="${ liveId }"]` ) ).toBeVisible();
			await expect( table.locator( `tr[data-perfbis-product="${ soldId }"]` ) ).toHaveCount( 0 );
			await expect( table ).not.toContainText( '@' );

			await admin.visitAdminPage( 'admin.php', 'page=perfbis&perfbis_view=short' );
			await expect( table ).toContainText( 'No products in this view.' );

			await admin.visitAdminPage( 'admin.php', 'page=perfbis&perfbis_view=bad' );
			await expect( table.locator( 'a.current' ) ).toContainText( 'All' );
			await expect( table ).not.toContainText( '@' );
		} finally {
			deleteRows( liveId );
			deleteProduct( liveId );
		}
	} );
} );
