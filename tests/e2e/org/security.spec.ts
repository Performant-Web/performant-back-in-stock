import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { randomBytes } from 'node:crypto';
import type { APIRequestContext } from '@playwright/test';
import { securityProbe, testsCli, wpCli } from '../utils/debug-log';
import { deleteProduct, deleteRows, sending, signupRows, soldOutProduct } from '../utils/lab';
import { submitLoginForm } from '../utils/login';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
const REST: string[] = [];
const AJAX: string[] = [];
// perfbis_signup takes no nonce on purpose (a cached page would hold a stale one; SPEC §9): its refusal is a
// missing or forged perfbis_sig. The other three need the capability and a nonce.
const ADMIN_POST: string[] = [
	'admin_post_nopriv_perfbis_signup',
	'admin_post_perfbis_remove',
	'admin_post_perfbis_save_settings',
	'admin_post_perfbis_send_now',
	'admin_post_perfbis_signup',
];

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

const SUBSCRIBER = 'perfbis_e2e_subscriber';

type Action = { action: string; nonce: ( productId: number ) => string; fields: ( productId: number ) => Record< string, string > };
const ACTIONS: Action[] = [
	{ action: 'perfbis_save_settings', nonce: () => 'perfbis_save_settings', fields: () => ( { sending: '1', consent_line: 'Changed by a refused post.', button_label: 'Changed' } ) },
	{ action: 'perfbis_send_now', nonce: ( id ) => `perfbis_send_now_${ id }`, fields: ( id ) => ( { product_id: String( id ) } ) },
	{ action: 'perfbis_remove', nonce: ( id ) => `perfbis_remove_${ id }`, fields: ( id ) => ( { product_id: String( id ) } ) },
];

/** What a refused post must leave alone: our settings, the product's rows and the scheduled sender. */
function state( productId: number ): string {
	const settings = wpCli( 'option get perfbis_settings --format=json' ).trim();
	const sends = wpCli( 'action-scheduler action list --hook=perfbis_send --status=pending --format=count' ).trim();
	return JSON.stringify( { settings, rows: signupRows( productId ), sends } );
}

test.describe( 'Org pain suite: our entry points', () => {
	let product = { id: 0, link: '' };
	let subscriber: APIRequestContext;
	let subscriberContextClose: () => Promise< void >;

	test.beforeAll( async ( { requestUtils, browser } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
		sending( true );
		product = soldOutProduct( 'Security spec product' );
		const password = randomBytes( 12 ).toString( 'hex' );
		testsCli( `wp user delete ${ SUBSCRIBER } --yes 2>/dev/null || true` );
		testsCli( `wp user create ${ SUBSCRIBER } ${ SUBSCRIBER }@example.com --role=subscriber --user_pass=${ password }` );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		await submitLoginForm( await context.newPage(), SUBSCRIBER, password );
		subscriber = context.request;
		subscriberContextClose = () => context.close();
	} );

	test.beforeEach( () => {
		// One waiting row, made through the plugin, so a wrongly accepted remove or send is visible.
		deleteRows( product.id );
		testsCli(
			`wp eval '\\Performant\\BackInStock\\Signups::add( ${ product.id }, ${ product.id }, "security-spec@example.com", 1 );'`
		);
	} );

	test.afterAll( async () => {
		await subscriberContextClose?.();
		testsCli( `wp user delete ${ SUBSCRIBER } --yes 2>/dev/null || true` );
		deleteRows( product.id );
		deleteProduct( product.id );
		sending( false );
		securityProbe( 'off' );
	} );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	async function nonceFor( request: APIRequestContext, name: string ): Promise< string > {
		const response = await request.get( `/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=${ encodeURIComponent( name ) }` );
		return ( ( await response.json() ) as Probe ).nonce;
	}

	async function post( request: APIRequestContext, action: string, fields: Record< string, string > ) {
		return request.post( '/wp-admin/admin-post.php', { form: { action, ...fields }, maxRedirects: 0 } );
	}

	for ( const { action, nonce, fields } of ACTIONS ) {
		test.describe( action, () => {
			test( 'anonymous: refused, nothing changes', async ( { playwright, baseURL } ) => {
				const before = state( product.id );
				const anonymous = await playwright.request.newContext( { baseURL } );
				const response = await post( anonymous, action, fields( product.id ) );
				expect( response.status(), 'anonymous is not answered with success' ).toBeGreaterThanOrEqual( 300 );
				expect( state( product.id ) ).toBe( before );
				await anonymous.dispose();
			} );

			test( 'a subscriber with their own nonce: 403, nothing changes', async () => {
				const before = state( product.id );
				const own = await nonceFor( subscriber, nonce( product.id ) );
				expect( own, 'the subscriber has a nonce' ).not.toBe( '' );
				const response = await post( subscriber, action, { ...fields( product.id ), _wpnonce: own } );
				expect( response.status() ).toBe( 403 );
				expect( state( product.id ) ).toBe( before );
			} );

			test( 'the administrator without a nonce: 403, nothing changes', async ( { page } ) => {
				const before = state( product.id );
				const response = await post( page.request, action, fields( product.id ) );
				expect( response.status() ).toBe( 403 );
				expect( state( product.id ) ).toBe( before );
			} );

			test( 'the administrator with a wrong nonce: 403, nothing changes', async ( { page } ) => {
				const before = state( product.id );
				const response = await post( page.request, action, { ...fields( product.id ), _wpnonce: '0123456789' } );
				expect( response.status() ).toBe( 403 );
				expect( state( product.id ) ).toBe( before );
			} );
		} );
	}

	test.describe( 'perfbis_signup (no nonce by design: the signature is the check)', () => {
		const email = 'refused-signup@example.com';

		for ( const [ name, extra ] of [ [ 'without perfbis_sig', {} ], [ 'with a forged perfbis_sig', { perfbis_sig: 'forged' } ] ] as const ) {
			test( `${ name }: no row is stored`, async ( { playwright, baseURL } ) => {
				const before = state( product.id );
				const anonymous = await playwright.request.newContext( { baseURL } );
				const response = await post( anonymous, 'perfbis_signup', { perfbis_product: String( product.id ), perfbis_email: email, ...extra } );
				expect( response.status(), 'it answers with the redirect back' ).toBe( 303 );
				expect( response.headers().location ).toContain( 'perfbis=retry' );
				expect( state( product.id ) ).toBe( before );
				await anonymous.dispose();
			} );
		}
	} );
} );
