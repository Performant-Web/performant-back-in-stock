import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { deleteProduct, deleteRows, restoreTheme, sending, signupRows, soldOutProduct, useBlockTheme, useLabTheme, variableProduct } from './utils/lab';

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
		await page.goto( allOut.link );
		const form = page.locator( '.perfbis-form' );
		await expect( form ).toHaveCount( 0 );

		await expect( page.locator( 'select#size' ) ).toBeEnabled();
		await page.locator( 'select#size' ).selectOption( 'small' );
		await expect( form ).toBeVisible();
		const email = form.getByLabel( 'Email address' );
		await email.fill( 'variation@example.com' );
		await expect( email ).not.toHaveValue( '' );
		await form.getByRole( 'button', { name: 'Notify me' } ).click();

		await expect( page ).toHaveURL( /perfbis=thanks/ );
		await expect( page.locator( '.perfbis-message[role="status"]' ) ).toHaveText( 'Thank you. We will email you once when it is back.' );
		expect( signupRows( allOut.variations[ 0 ] ?? 0 ) ).toHaveLength( 1 );
		await context.close();
	} );
} );

// SPEC §15 question 2, F1, F2: the same through the single-product block template.
test.describe( 'Form in the block template', () => {
	let previousTheme = '';
	let out = { id: 0, link: '' };
	let stocked = { id: 0, link: '' };
	let variable = { id: 0, link: '', variations: [] as number[] };

	test.beforeAll( () => {
		previousTheme = useBlockTheme();
		sending( true );
		out = soldOutProduct( 'Block form sold out' );
		stocked = soldOutProduct( 'Block form in stock' );
		testsCli( `wp post meta update ${ stocked.id } _stock_status instock` );
		variable = variableProduct( 'Block form variable', { small: 'outofstock', large: 'instock' } );
	} );

	test.afterAll( () => {
		deleteRows( out.id );
		deleteRows( variable.variations[ 0 ] ?? 0 );
		for ( const id of [ out.id, stocked.id, ...variable.variations, variable.id ] ) {
			deleteProduct( id );
		}
		sending( false );
		restoreTheme( previousTheme );
	} );

	test( 'a sold-out simple product shows the form and a signup says thank you', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( out.link );
		const form = page.locator( '.perfbis-form' );
		await expect( form ).toHaveCount( 1 );
		await form.getByLabel( 'Email address' ).fill( 'block@example.com' );
		await form.getByRole( 'button', { name: 'Notify me' } ).click();
		await expect( page ).toHaveURL( /perfbis=thanks/ );
		await expect( page.locator( '.perfbis-message[role="status"]' ) ).toHaveText( 'Thank you. We will email you once when it is back.' );
		await context.close();
	} );

	test( 'an in-stock product has no form', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( stocked.link );
		await expect( page.locator( '.perfbis-form' ) ).toHaveCount( 0 );
		await context.close();
	} );

	test( 'the variable product shows the form after choosing the sold-out variation', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( variable.link );
		const form = page.locator( '.perfbis-form' );
		await expect( form ).toHaveCount( 0 );
		await expect( page.locator( 'select#size' ) ).toBeEnabled();
		await page.locator( 'select#size' ).selectOption( 'small' );
		await expect( form ).toBeVisible();
		await page.locator( 'select#size' ).selectOption( 'large' );
		await expect( form ).toHaveCount( 0 );
		await context.close();
	} );
} );
