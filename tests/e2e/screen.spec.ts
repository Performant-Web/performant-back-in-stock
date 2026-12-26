import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { deleteProduct, restoreTheme, sending, soldOutProduct, useLabTheme } from './utils/lab';
import { testsCli } from './utils/debug-log';

// SPEC F6, F9: the screen's main flow.
test.describe( 'Back in Stock screen', () => {
	let previousTheme = '';
	let product = { id: 0, link: '' };

	test.beforeAll( () => {
		previousTheme = useLabTheme();
		sending( false );
		testsCli( `wp eval '\\Performant\\BackInStock\\Settings::save( array( "button_label" => "Notify me" ) );'` );
		product = soldOutProduct( 'Screen spec mug' );
	} );

	test.afterAll( () => {
		deleteProduct( product.id );
		sending( false );
		testsCli( `wp eval '\\Performant\\BackInStock\\Settings::save( array( "button_label" => "Notify me" ) );'` );
		restoreTheme( previousTheme );
	} );

	test( 'turn sending on, change the label, and the form uses it', async ( { admin, page, browser } ) => {
		await admin.visitAdminPage( 'admin.php', 'page=perfbis' );
		await expect( page.getByRole( 'heading', { name: 'Back in Stock' } ) ).toBeVisible();
		const switchBox = page.getByLabel( 'Send back-in-stock messages' );
		await expect( switchBox ).not.toBeChecked();
		await switchBox.check();
		await page.getByLabel( 'Button label' ).fill( 'Email me' );
		await page.getByRole( 'button', { name: 'Save settings' } ).click();
		// The status header (#46) is also a .notice-success, so name the save notice only.
		await expect( page.locator( '.notice-success:not([data-perfbis-status])' ) ).toContainText( 'Settings saved.' );

		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const shopper = await context.newPage();
		await shopper.goto( product.link );
		await expect( shopper.locator( '.perfbis-form' ).getByRole( 'button', { name: 'Email me' } ) ).toBeVisible();
		await context.close();
	} );
} );
