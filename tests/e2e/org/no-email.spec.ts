import type { Browser } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';
import {
	deleteProduct,
	deleteRows,
	mailRecorder,
	recordedMails,
	restoreTheme,
	runSendQueue,
	sending,
	sendQueueIdle,
	setStock,
	signupRows,
	soldOutProduct,
	useLabTheme,
} from '../utils/lab';
import { PLUGIN } from '../utils/main-flow';

// Org pain suite, no-email (QUALITY §3, SPEC §6 rules 1 and 12): the one mail SPEC names is the
// back-in-stock message (F5), to a signup's address, once. Anything else from us, and anything to the
// owner, fails. tests/e2e/fixtures/mail-recorder.php records each wp_mail() call (recipient and subject)
// through pre_wp_mail and sends nothing. Every command is built from constants or numbers.
const A = 'nomail-a@example.com';
const B = 'nomail-b@example.com';
const C = 'nomail-c@example.com';

test.describe( 'Org pain suite: no email but the one message', () => {
	test.describe.configure( { timeout: 300_000 } );

	let previousTheme = '';
	let admin = '';
	const products: number[] = [];

	test.beforeAll( () => {
		previousTheme = useLabTheme();
		admin = testsCli( 'wp option get admin_email' ).trim();
		sending( false );
		mailRecorder( 'on' );
	} );

	test.afterAll( () => {
		mailRecorder( 'off' );
		sending( false );
		for ( const id of products ) {
			deleteRows( id );
			deleteProduct( id );
		}
		restoreTheme( previousTheme );
	} );

	/** A guest's signup through the product page's form. */
	async function signUp( browser: Browser, link: string, address: string ): Promise< void > {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const guest = await context.newPage();
		await guest.goto( link );
		const form = guest.locator( 'form#perfbis-form' );
		await form.getByLabel( 'Email address' ).fill( address );
		await form.locator( 'button[type="submit"]' ).click();
		await expect( guest.locator( '.perfbis-message[role="status"]' ) ).toHaveText( 'Thank you. We will email you once when it is back.' );
		await context.close();
	}

	test( '(1) default settings: activate, our screen, save, a signup: no mail', async ( { admin: wpAdmin, page, browser } ) => {
		testsCli( `wp plugin deactivate ${ PLUGIN.split( '/' )[ 0 ] } && wp plugin activate ${ PLUGIN.split( '/' )[ 0 ] }` );
		await wpAdmin.visitAdminPage( 'admin.php', 'page=perfbis' );
		await expect( page.getByLabel( 'Send back-in-stock messages' ) ).not.toBeChecked();
		await page.getByRole( 'button', { name: 'Save settings' } ).click();
		await expect( page.locator( '.notice-success' ) ).toContainText( 'Settings saved.' );

		// Sending is off, so the page shows no form (F1); the endpoint is posted to directly, as a guest.
		const product = soldOutProduct( 'No email default mug' );
		products.push( product.id );
		const sig = testsCli( `wp eval 'echo \\Performant\\BackInStock\\Form\\Guard::signature( ${ Number( product.id ) } );'` ).trim();
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const response = await context.request.post( '/wp-admin/admin-post.php', {
			form: { action: 'perfbis_signup', perfbis_product: String( product.id ), perfbis_sig: sig, perfbis_email: C },
			maxRedirects: 0,
		} );
		expect( response.status(), 'the signup endpoint answered' ).toBe( 303 );
		await context.close();
		runSendQueue();

		expect( recordedMails(), 'wp_mail() calls with default settings' ).toEqual( [] );
	} );

	test( '(2) sending on: one message per signup, none to the owner, never twice', async ( { browser } ) => {
		sending( true );
		const product = soldOutProduct( 'No email restock mug' );
		products.push( product.id );
		await signUp( browser, product.link, A );
		await signUp( browser, product.link, B );
		expect( signupRows( product.id ) ).toHaveLength( 2 );
		expect( recordedMails(), 'wp_mail() calls from signing up' ).toHaveLength( 0 );

		setStock( product.id, 'instock' );
		await expect
			.poll( () => {
				runSendQueue();
				return sendQueueIdle();
			}, { message: 'the sender finished', timeout: 120_000, intervals: [ 1_000 ] } )
			.toBe( true );

		const mails = recordedMails();
		expect( mails.map( ( mail ) => mail.to ).sort() ).toEqual( [ A, B ] );
		expect( mails.filter( ( mail ) => mail.to.includes( admin ) ), 'mails to admin_email' ).toHaveLength( 0 );
		expect( signupRows( product.id ) ).toHaveLength( 0 );

		runSendQueue();
		expect( recordedMails(), 'wp_mail() calls after a second queue run' ).toHaveLength( 2 );
	} );

	test( '(3) Send now and Remove all waiting from the screen: no mail', async ( { admin: wpAdmin, page, browser } ) => {
		sending( true );
		const product = soldOutProduct( 'No email screen mug' );
		products.push( product.id );
		await signUp( browser, product.link, C );
		// Sending off before the restock, so the sender stays idle: any mail from here on comes from the
		// screen's actions, not the one message.
		sending( false );
		setStock( product.id, 'instock' );
		const before = recordedMails().length;

		await wpAdmin.visitAdminPage( 'admin.php', 'page=perfbis' );
		const row = page.locator( `tr[data-perfbis-product="${ Number( product.id ) }"]` );
		await row.getByRole( 'button', { name: 'Send now' } ).click();
		await expect( page.locator( '.notice-success' ) ).toBeVisible();
		runSendQueue();

		page.once( 'dialog', ( dialog ) => void dialog.accept() );
		await row.getByRole( 'button', { name: 'Remove all waiting' } ).click();
		await expect( page.locator( '.notice-success' ) ).toContainText( 'Removed 1 request.' );
		runSendQueue();

		expect( recordedMails().length - before, 'wp_mail() calls from Send now and Remove all waiting' ).toBe( 0 );
	} );
} );
