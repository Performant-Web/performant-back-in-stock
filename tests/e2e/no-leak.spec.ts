import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { deleteProduct, deleteRows, groupedProduct, restoreTheme, sending, signupRows, soldOutProduct, useLabTheme } from './utils/lab';

// SPEC §6 rule 5, §7, §12 no-leak.spec (P3): after a signup the address is in no response body or URL of
// the flow, no cookie and no localStorage, and the REST index lists no namespace of ours.
test.describe( 'No leak of the address', () => {
	let previousTheme = '';
	let product = { id: 0, link: '' };

	test.beforeAll( () => {
		previousTheme = useLabTheme();
		sending( true );
		product = soldOutProduct( 'No leak spec product' );
	} );

	test.afterAll( () => {
		deleteRows( product.id );
		deleteProduct( product.id );
		sending( false );
		restoreTheme( previousTheme );
	} );

	test( 'the address appears nowhere after a signup', async ( { browser } ) => {
		const address = `leak-${ Date.now() }@example.com`;
		const encoded = encodeURIComponent( address );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		const urls: string[] = [];
		const bodies: Promise< string >[] = [];
		page.on( 'response', ( response ) => {
			urls.push( response.url() );
			const status = response.status();
			if ( status < 300 || status >= 400 ) {
				bodies.push( response.text().catch( () => '' ) );
			}
		} );

		await page.goto( product.link );
		const form = page.locator( 'form#perfbis-form' );
		await form.getByLabel( 'Email address' ).fill( address );
		await form.getByRole( 'button', { name: 'Notify me' } ).click();
		await expect( page.locator( '.perfbis-message[role="status"]' ) ).toHaveText( 'Thank you. We will email you once when it is back.' );
		expect( signupRows( product.id ) ).toHaveLength( 1 );

		// Load the product again, as the shopper would on a later visit.
		await page.goto( product.link );

		for ( const url of urls ) {
			expect( url, 'a URL of the flow' ).not.toContain( address );
			expect( url, 'a URL of the flow' ).not.toContain( encoded );
		}
		for ( const body of await Promise.all( bodies ) ) {
			expect( body.includes( address ) || body.includes( encoded ), 'a response body of the flow' ).toBe( false );
		}
		for ( const cookie of await context.cookies() ) {
			expect( `${ cookie.name }=${ decodeURIComponent( cookie.value ) }`, 'a cookie' ).not.toContain( address );
		}
		const storage = await page.evaluate( () => JSON.stringify( Object.entries( window.localStorage ) ) );
		expect( storage, 'localStorage' ).not.toContain( address );

		const index = await ( await page.request.get( '/wp-json/' ) ).json();
		const ours = ( index.namespaces as string[] ).filter( ( ns ) => /perfbis|performant-back-in-stock/.test( ns ) );
		expect( ours ).toEqual( [] );
		await context.close();
	} );
} );

// The same check through a grouped child's form (SPEC F10, §6 rules 4 and 5): the address reaches no response,
// URL, cookie or local storage of the flow when it is typed under a group.
test.describe( 'No leak of the address, grouped child', () => {
	let previousTheme = '';
	let group = { id: 0, link: '', children: [] as number[] };

	test.beforeAll( () => {
		previousTheme = useLabTheme();
		sending( true );
		group = groupedProduct( 'No leak grouped spec', [ 'outofstock' ] );
	} );

	test.afterAll( () => {
		for ( const child of group.children ) {
			deleteRows( child );
			deleteProduct( child );
		}
		deleteProduct( group.id );
		sending( false );
		restoreTheme( previousTheme );
	} );

	test( 'the address appears nowhere after a grouped child signup', async ( { browser } ) => {
		const address = `leak-group-${ Date.now() }@example.com`;
		const encoded = encodeURIComponent( address );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		const urls: string[] = [];
		const bodies: Promise< string >[] = [];
		page.on( 'response', ( response ) => {
			urls.push( response.url() );
			const status = response.status();
			if ( status < 300 || status >= 400 ) {
				bodies.push( response.text().catch( () => '' ) );
			}
		} );

		await page.goto( group.link );
		const form = page.locator( '.perfbis-grouped .perfbis-form' ).first();
		await form.getByLabel( 'Email address' ).fill( address );
		await form.getByRole( 'button', { name: 'Notify me' } ).click();
		await expect( page.locator( '.perfbis-message[role="status"]' ) ).toHaveText( 'Thank you. We will email you once when it is back.' );
		expect( signupRows( group.children[ 0 ] ?? 0 ) ).toHaveLength( 1 );

		await page.goto( group.link );

		for ( const url of urls ) {
			expect( url, 'a URL of the flow' ).not.toContain( address );
			expect( url, 'a URL of the flow' ).not.toContain( encoded );
		}
		for ( const body of await Promise.all( bodies ) ) {
			expect( body.includes( address ) || body.includes( encoded ), 'a response body of the flow' ).toBe( false );
		}
		for ( const cookie of await context.cookies() ) {
			expect( `${ cookie.name }=${ decodeURIComponent( cookie.value ) }`, 'a cookie' ).not.toContain( address );
		}
		const storage = await page.evaluate( () => JSON.stringify( Object.entries( window.localStorage ) ) );
		expect( storage, 'localStorage' ).not.toContain( address );
		await context.close();
	} );
} );
