import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { deleteProduct, deleteRows, restoreTheme, sending, signupRows, useLabTheme, variableProduct } from './utils/lab';

// SPEC F2, §12 form.spec: on a variable product the form shows for the chosen sold-out variation only.
test.describe( 'Form on variations, classic template', () => {
	let previousTheme = '';
	let mixed = { id: 0, link: '', variations: [] as number[] };
	let allOut = { id: 0, link: '', variations: [] as number[] };

	test.beforeAll( () => {
		previousTheme = useLabTheme();
		sending( true );
		mixed = variableProduct( 'Form spec mixed', { small: 'outofstock', large: 'instock' } );
		allOut = variableProduct( 'Form spec all out', { small: 'outofstock', large: 'outofstock' } );
	} );

	test.afterAll( () => {
		for ( const p of [ mixed, allOut ] ) {
			deleteRows( p.variations[ 0 ] ?? 0 );
			for ( const v of p.variations ) {
				deleteProduct( v );
			}
			deleteProduct( p.id );
		}
		sending( false );
		restoreTheme( previousTheme );
	} );

	test( 'the form follows the chosen variation', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( mixed.link );
		const form = page.locator( '.perfbis-form' );
		await expect( form ).toHaveCount( 0 );

		await page.locator( 'select#size' ).selectOption( 'small' );
		await expect( form ).toBeVisible();
		await page.locator( 'select#size' ).selectOption( 'large' );
		await expect( form ).toHaveCount( 0 );
		await context.close();
	} );

	test( 'with every variation sold out the form needs a choice, and submits', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( allOut.link, { waitUntil: 'networkidle' } );
		const form = page.locator( '.perfbis-form' );
		await expect( form ).toHaveCount( 0 );

		await page.locator( 'select#size' ).selectOption( 'small' );
		await expect( form ).toBeVisible();
		const email = form.getByLabel( 'Email address' );
		await email.fill( `variation-${ Date.now() }@example.com` );
		await expect( email ).not.toHaveValue( '' );
		await form.getByRole( 'button', { name: 'Notify me' } ).click();

		await expect( page ).toHaveURL( /perfbis=thanks/ );
		await expect( page.locator( '.perfbis-message[role="status"]' ) ).toHaveText( 'Thank you. We will email you once when it is back.' );
		expect( signupRows( allOut.variations[ 0 ] ?? 0 ) ).toHaveLength( 1 );
		await context.close();
	} );
} );
