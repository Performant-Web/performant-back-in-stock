import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { deleteProduct, deleteRows, restoreTheme, sending, signupRows, soldOutProduct, useLabTheme } from './utils/lab';

// SPEC F1, §12 signup.spec (P2): a guest without JavaScript signs up on a sold-out simple product in a
// classic template, sees the consent line, comes back with the thank-you message, and one row stores the
// consent time.
test.describe( 'Signup form, classic template', () => {
	let previousTheme = '';
	let product = { id: 0, link: '' };

	test.beforeAll( () => {
		previousTheme = useLabTheme();
		sending( true );
		product = soldOutProduct( 'Signup spec product' );
	} );

	test.afterAll( () => {
		deleteRows( product.id );
		deleteProduct( product.id );
		sending( false );
		restoreTheme( previousTheme );
	} );

	test( 'a guest without JavaScript signs up once', async ( { browser } ) => {
		const context = await browser.newContext( { javaScriptEnabled: false, storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( product.link );

		const form = page.locator( 'form#perfbis-form' );
		await expect( form ).toHaveCount( 1 );
		await expect( form ).toContainText( 'Use my email once, to tell me when this is back in stock. It is deleted after that.' );
		await expect( page.locator( 'script[src*="performant-back-in-stock"]' ) ).toHaveCount( 0 );

		await form.getByLabel( 'Email address' ).fill( `signup-${ Date.now() }@example.com` );
		await form.getByRole( 'button', { name: 'Notify me' } ).click();

		await expect( page ).toHaveURL( new RegExp( `perfbis=thanks` ) );
		expect( new URL( page.url() ).pathname ).toBe( new URL( product.link ).pathname );
		await expect( page.locator( '.perfbis-message[role="status"]' ) ).toHaveText( 'Thank you. We will email you once when it is back.' );

		const rows = signupRows( product.id );
		expect( rows ).toHaveLength( 1 );
		expect( rows[ 0 ][ 1 ] ?? '' ).toMatch( /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/ );
		await context.close();
	} );
} );
