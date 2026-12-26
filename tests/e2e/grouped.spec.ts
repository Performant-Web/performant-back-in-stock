import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { deleteProduct, deleteRows, groupedProduct, restoreTheme, sending, signupRows, useLabTheme } from './utils/lab';

// SPEC F10, §12 grouped.spec: one form for each sold-out child, under the group's table.
test.describe( 'Form on a grouped product', () => {
	let previousTheme = '';
	let mixed = { id: 0, link: '', children: [] as number[] };
	let allIn = { id: 0, link: '', children: [] as number[] };

	test.beforeAll( () => {
		previousTheme = useLabTheme();
		sending( true );
		mixed = groupedProduct( 'Grouped spec mixed', [ 'outofstock', 'outofstock', 'instock' ] );
		allIn = groupedProduct( 'Grouped spec all in', [ 'instock', 'instock' ] );
	} );

	test.afterAll( () => {
		for ( const g of [ mixed, allIn ] ) {
			for ( const c of g.children ) {
				deleteRows( c );
				deleteProduct( c );
			}
			deleteProduct( g.id );
		}
		sending( false );
		restoreTheme( previousTheme );
	} );

	test( 'a child form signs up that child and returns to the group', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( mixed.link );
		const forms = page.locator( '.perfbis-form' );
		await expect( forms ).toHaveCount( 2 );

		await forms.nth( 1 ).getByLabel( 'Email address' ).fill( 'group@example.com' );
		await forms.nth( 1 ).getByRole( 'button', { name: 'Notify me' } ).click();

		await expect( page ).toHaveURL( new RegExp( `perfbis=thanks.*#perfbis-form` ) );
		await expect( page ).toHaveURL( /grouped-spec-mixed/ );
		await expect( page.locator( '.perfbis-message[role="status"]' ) ).toHaveText( 'Thank you. We will email you once when it is back.' );
		expect( signupRows( mixed.children[ 1 ] ?? 0 ) ).toHaveLength( 1 );
		expect( signupRows( mixed.children[ 0 ] ?? 0 ) ).toHaveLength( 0 );
		await context.close();
	} );

	test( 'a group whose children are all in stock shows no form', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( allIn.link );
		await expect( page.locator( '.perfbis-form' ) ).toHaveCount( 0 );
		await context.close();
	} );
} );
