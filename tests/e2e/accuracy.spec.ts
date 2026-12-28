import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { groupedProduct, mailRecorder, recordedMails, sending, setStock, soldOutProduct, variableProduct } from './utils/lab';

// Accuracy (#108): each number, status and date the screen, the email and the export state is compared with
// a count taken outside the plugin's code path: `wp db query` on the requests table, WordPress's post meta,
// and the lines the mail recorder wrote. Every command is built from numbers and constants, never test input.
// Order matters: the tests read one known state and the last ones change it, so the suite runs serially.
test.describe.configure( { mode: 'serial' } );

const STAMP = Date.now();
const SUBJECT_DEFAULT = '{product_name} is back in stock';

type Ids = { a: number; b: number; c: number; cVariation: number; d: number; e: number; f: number; gone: number };
const ids: Ids = { a: 0, b: 0, c: 0, cVariation: 0, d: 0, e: 0, f: 0, gone: 0 };
const made: number[] = [];
let table = '';
let rowsBefore = 0;
let sendingBefore = 'false';
let fairBefore = 'false';

const sql = ( query: string ): string[][] =>
	testsCli( `wp db query "${ query }" --skip-column-names` )
		.split( '\n' )
		.filter( ( line ) => line.trim() )
		.map( ( line ) => line.split( '\t' ) );

const count = ( where = '1=1' ): number => Number( sql( `SELECT COUNT(*) FROM ${ table } WHERE ${ where }` )[ 0 ]?.[ 0 ] );

/** Waiting rows straight into the table, as the issue asks: an address of our own for each. */
function addRows( productId: number, parentId: number, rows: number, tag: string ): void {
	for ( let i = 0; i < rows; i++ ) {
		const email = `acc-${ tag }-${ i }-${ STAMP }@example.com`;
		sql(
			`INSERT INTO ${ table } (product_id, parent_id, email, email_key, state, tries, consent_at, consent_version) VALUES (${ productId }, ${ parentId }, '${ email }', SHA2('${ email }', 256), 'waiting', 0, UTC_TIMESTAMP(), 1)`
		);
	}
}

const meta = ( id: number, key: string ): string => testsCli( `wp post meta get ${ id } ${ key } 2>/dev/null || true` ).trim();

/** What the screen should say, worked out from the table and post meta only. */
function expected() {
	const groups = sql( `SELECT product_id, COUNT(*) FROM ${ table } WHERE state='waiting' GROUP BY product_id` ).map( ( [ id, n ] ) => ( { id: Number( id ), waiting: Number( n ) } ) );
	const views = { all: 0, soldout: 0, instock: 0, short: 0 };
	for ( const g of groups ) {
		views.all++;
		const type = testsCli( `wp post get ${ g.id } --field=post_type 2>/dev/null || true` ).trim();
		if ( type !== 'product' && type !== 'product_variation' ) {
			continue; // Deleted: no stock to compare, so only "All" lists it.
		}
		const status = meta( g.id, '_stock_status' );
		const units = meta( g.id, '_manage_stock' ) === 'yes' ? Number( meta( g.id, '_stock' ) ) : null;
		views.soldout += status === 'outofstock' ? 1 : 0;
		views.instock += status === 'instock' ? 1 : 0;
		views.short += status === 'instock' && units !== null && units < g.waiting ? 1 : 0;
	}
	return { groups, views, total: groups.reduce( ( sum, g ) => sum + g.waiting, 0 ) };
}

test.describe( 'Accuracy: the screen, the email and the export against their sources', () => {
	test.beforeAll( () => {
		table = testsCli( `wp eval 'echo \\Performant\\BackInStock\\Signups::table();'` ).trim();
		rowsBefore = count();
		sendingBefore = testsCli( `wp eval 'echo \\Performant\\BackInStock\\Settings::sending_on() ? "true" : "false";'` ).trim();
		fairBefore = testsCli( `wp eval 'echo \\Performant\\BackInStock\\Settings::fair_sending() ? "true" : "false";'` ).trim();
		sending( true );
		// The results table and the header read these; keep a copy to put back, then start from none.
		testsCli( `wp eval 'update_option( "perfbis_acc_backup", array( "state" => get_option( "perfbis_state", null ), "log" => get_option( "perfbis_log", null ) ), false );'` );
		testsCli( 'wp option delete perfbis_state perfbis_log' );

		ids.a = soldOutProduct( `Accuracy A ${ STAMP }` ).id;
		ids.b = soldOutProduct( `Accuracy B ${ STAMP }` ).id;
		const c = variableProduct( `Accuracy C ${ STAMP }`, { small: 'outofstock' } );
		ids.c = c.id;
		ids.cVariation = c.variations[ 0 ] ?? 0;
		const grouped = groupedProduct( `Accuracy D ${ STAMP }`, [ 'outofstock' ] );
		ids.d = grouped.children[ 0 ] ?? 0;
		made.push( grouped.id, ...grouped.children );
		ids.e = Number(
			testsCli(
				`wp eval '$p = new WC_Product_Simple(); $p->set_name( "Accuracy E ${ STAMP }" ); $p->set_status( "publish" ); $p->set_manage_stock( true ); $p->set_stock_quantity( 1 ); $p->save(); echo $p->get_id();'`
			).trim()
		);
		ids.f = soldOutProduct( `Accuracy F ${ STAMP }` ).id;
		ids.gone = soldOutProduct( `Accuracy G ${ STAMP }` ).id;
		made.push( ids.a, ids.b, ids.c, ids.e, ids.f, ids.gone );

		addRows( ids.a, ids.a, 3, 'a' );
		addRows( ids.b, ids.b, 1, 'b' );
		addRows( ids.cVariation, ids.c, 2, 'c' );
		addRows( ids.d, ids.d, 1, 'd' );
		addRows( ids.e, ids.e, 2, 'e' );
		addRows( ids.gone, ids.gone, 1, 'g' );
		testsCli( `wp post delete ${ ids.gone } --force` );
	} );

	test.afterAll( () => {
		mailRecorder( 'off' );
		testsCli( 'rm -f wp-content/mu-plugins/perfbis-mail-fails.php' );
		const owned = [ ...made, ids.cVariation ].filter( ( id ) => id > 0 ).join( ',' );
		sql( `DELETE FROM ${ table } WHERE product_id IN (${ owned })` );
		sql( `DELETE FROM ${ table } WHERE email LIKE 'acc-%-${ STAMP }@example.com' OR email = 'accexport-${ STAMP }@example.com'` );
		for ( const id of [ ids.cVariation, ...made ].filter( ( x ) => x > 0 && x !== ids.gone ) ) {
			testsCli( `wp post delete ${ Number( id ) } --force 2>/dev/null || true` ); // A variation may have gone with its parent.
		}
		testsCli(
			`wp eval '$b = get_option( "perfbis_acc_backup" ); foreach ( array( "state", "log" ) as $k ) { null === $b[ $k ] ? delete_option( "perfbis_" . $k ) : update_option( "perfbis_" . $k, $b[ $k ], false ); } delete_option( "perfbis_acc_backup" );'`
		);
		testsCli( `wp eval '\\Performant\\BackInStock\\Settings::save( array( "sending" => ${ sendingBefore }, "fair_sending" => ${ fairBefore } ) );'` );
		expect( count(), 'the requests table is back to its size before the spec' ).toBe( rowsBefore );
	} );

	test( 'each row\'s waiting count and each view\'s count match the table', async ( { admin, page } ) => {
		const want = expected();
		expect( want.groups.length, 'the known state is there' ).toBeGreaterThanOrEqual( 6 );
		await admin.visitAdminPage( 'admin.php', 'page=perfbis' );
		for ( const g of want.groups ) {
			await expect( page.locator( `tr[data-perfbis-product="${ g.id }"] td` ).nth( 2 ), `waiting for product ${ g.id }` ).toHaveText( String( g.waiting ) );
		}
		const labels = { all: 'All', soldout: 'Sold out', instock: 'In stock, rows waiting', short: 'In stock, fewer units than rows' } as const;
		for ( const [ view, label ] of Object.entries( labels ) ) {
			const link = page.locator( '.subsubsub a', { hasText: label } );
			await expect( link.locator( '.count' ).first(), `the ${ view } view` ).toHaveText( `(${ want.views[ view as keyof typeof labels ] })` );
		}
	} );

	test( 'a deleted product shows as deleted and is in no stock view', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php', 'page=perfbis' );
		const row = page.locator( `tr[data-perfbis-product="${ ids.gone }"]` );
		await expect( row ).toContainText( `Deleted product #${ ids.gone }` );
		for ( const view of [ 'soldout', 'instock', 'short' ] ) {
			await admin.visitAdminPage( 'admin.php', `page=perfbis&perfbis_view=${ view }` );
			await expect( page.locator( `tr[data-perfbis-product="${ ids.gone }"]` ), `not in ${ view }` ).toHaveCount( 0 );
		}
	} );

	test( 'the remove-all confirm text carries the table\'s count', async ( { admin, page } ) => {
		const rows = count( `product_id = ${ ids.a } AND state = 'waiting'` );
		await admin.visitAdminPage( 'admin.php', 'page=perfbis' );
		let asked = '';
		page.once( 'dialog', ( dialog ) => {
			asked = dialog.message();
			void dialog.dismiss(); // Dismissed: the rows stay for the next tests.
		} );
		await page.locator( `tr[data-perfbis-product="${ ids.a }"]` ).getByRole( 'button', { name: 'Remove all waiting' } ).click();
		expect( asked ).toContain( `Remove all ${ rows } waiting requests for this product?` );
		expect( count( `product_id = ${ ids.a }` ) ).toBe( rows );
	} );

	test( 'the header\'s waiting count, the failed count and the newest result after a failed send', async ( { admin, page } ) => {
		// The failing mail is in place before the restock, so no sender run can deliver this row first.
		testsCli( 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-back-in-stock/tests/e2e/fixtures/mail-fails.php wp-content/mu-plugins/perfbis-mail-fails.php' );
		addRows( ids.f, ids.f, 1, 'f' );
		setStock( ids.f, 'instock' );
		testsCli( `wp eval '\\Performant\\BackInStock\\Signups::make_due( ${ ids.f } ); \\Performant\\BackInStock\\Jobs\\SendJob::run();'` );
		testsCli( 'rm -f wp-content/mu-plugins/perfbis-mail-fails.php' );
		sql( `DELETE FROM ${ table } WHERE product_id = ${ ids.f }` ); // The retry would be due in an hour; the log keeps the failure.

		const want = expected();
		await admin.visitAdminPage( 'admin.php', 'page=perfbis&perfbis_diagnostics=1' );
		await expect( page.locator( '[data-perfbis-status] [data-perfbis-cause]' ) ).toContainText( `${ want.total } waiting,` );
		await expect( page.locator( '#perfbis-diagnostics' ) ).toHaveValue( /failed in 30 days: 1\n/ );

		const results = page.locator( '[data-perfbis-results] tbody tr' );
		await expect( results, 'one result so far: the failed send' ).toHaveCount( 1 );
		await expect( results.first().locator( 'td' ).nth( 1 ) ).toHaveText( `Accuracy F ${ STAMP }` );
		await expect( results.first().locator( 'td' ).nth( 2 ) ).toContainText( 'failed' );
	} );

	test( 'with fair sending, Send now reports the rows still waiting, and the email subject is right', async ( { admin, page } ) => {
		testsCli( `wp eval '\\Performant\\BackInStock\\Settings::save( array( "sending" => true, "fair_sending" => true ) );'` );
		mailRecorder( 'on' );
		testsCli( `wp eval '$p = wc_get_product( ${ ids.e } ); $p->set_manage_stock( true ); $p->set_stock_quantity( 1 ); $p->set_stock_status( "instock" ); $p->save();'` );
		await admin.visitAdminPage( 'admin.php', 'page=perfbis' );
		await page.locator( `tr[data-perfbis-product="${ ids.e }"]` ).getByRole( 'button', { name: 'Send now' } ).click();
		await expect( page.locator( '.notice-success:not([data-perfbis-status])' ) ).toBeVisible();
		const left = count( `product_id = ${ ids.e } AND state = 'waiting'` );
		expect( left, 'one unit leaves one row waiting' ).toBe( 1 );
		await expect( page.locator( '.notice-success:not([data-perfbis-status])' ) ).toContainText( `Sending to 1 person has started. ${ left } are still waiting` );

		await expect
			.poll(
				() => {
					// The sender itself, not the queue: the failed send above left its retry action pending an
					// hour out, and Send now does not enqueue a run while any is pending (#115).
					testsCli( `wp eval '\\Performant\\BackInStock\\Jobs\\SendJob::run();'` );
					return recordedMails().length;
				},
				{ timeout: 60_000 }
			)
			.toBe( 1 );
		const configured = ( testsCli( `wp option get woocommerce_perfbis_back_in_stock_settings --format=json 2>/dev/null || true` ).match( /"subject":"([^"]*)"/ ) ?? [] )[ 1 ] || SUBJECT_DEFAULT;
		const title = testsCli( `wp post get ${ ids.e } --field=post_title` ).trim();
		expect( recordedMails()[ 0 ]?.subject ).toBe( configured.replace( '{product_name}', title ) );

		await page.reload();
		const results = page.locator( '[data-perfbis-results] tbody tr' );
		await expect( results, 'the failed send and the one sent message' ).toHaveCount( recordedMails().length + 1 );
		await expect( results.first().locator( 'td' ).nth( 1 ) ).toHaveText( title );
		await expect( results.first().locator( 'td' ).nth( 2 ) ).toContainText( 'sent' );
	} );

	test( 'the export lists as many items as the address has rows', () => {
		const address = `accexport-${ STAMP }@example.com`;
		testsCli( `wp eval '\\Performant\\BackInStock\\Signups::add( ${ ids.a }, ${ ids.a }, "${ address }", 1 ); \\Performant\\BackInStock\\Signups::add( ${ ids.b }, ${ ids.b }, "${ address }", 1 );'` );
		const rows = count( `email = '${ address }'` );
		expect( rows ).toBe( 2 );
		const items = Number(
			testsCli(
				`wp eval '$n = 0; $e = apply_filters( "wp_privacy_personal_data_exporters", array() )[ "performant-back-in-stock" ]; $r = call_user_func( $e["callback"], "${ address }", 1 ); echo count( $r["data"] );'`
			)
				.trim()
				.split( '\n' )
				.pop()
		);
		expect( items ).toBe( rows );
	} );
} );
