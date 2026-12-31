import { testsCli } from './debug-log';

// The classic lab theme (tests/e2e/fixtures/themes/perfbis-lab-classic) and a sold-out simple product,
// for the form's specs. Every command is built from constants or numbers, never from test input.
const THEME = 'perfbis-lab-classic';
const FIXTURE = `wp-content/plugins/performant-back-in-stock/tests/e2e/fixtures/themes/${ THEME }`;

/**
 * Copy and activate the lab theme, and open the store to guests (WooCommerce's "coming soon" mode hides
 * product pages from them); returns what to restore afterwards.
 */
export function useLabTheme(): string {
	const theme = testsCli( 'wp option get stylesheet' ).trim();
	const comingSoon = testsCli( 'wp option get woocommerce_coming_soon 2>/dev/null || true' ).trim();
	testsCli( `rm -rf wp-content/themes/${ THEME } && cp -r ${ FIXTURE } wp-content/themes/${ THEME } && wp theme activate ${ THEME }` );
	testsCli( 'wp option update woocommerce_coming_soon no' );
	return `${ theme } ${ comingSoon }`;
}

/** Activate WordPress's current default block theme and open the store to guests; returns what to restore. */
export function useBlockTheme(): string {
	const theme = testsCli( 'wp option get stylesheet' ).trim();
	const comingSoon = testsCli( 'wp option get woocommerce_coming_soon 2>/dev/null || true' ).trim();
	testsCli( 'wp theme activate twentytwentyfive' );
	testsCli( 'wp option update woocommerce_coming_soon no' );
	return `${ theme } ${ comingSoon }`;
}

/** The active theme and store mode, in the form restoreTheme() takes back. */
export function currentTheme(): string {
	const theme = testsCli( 'wp option get stylesheet' ).trim();
	const comingSoon = testsCli( 'wp option get woocommerce_coming_soon 2>/dev/null || true' ).trim();
	return `${ theme } ${ comingSoon }`;
}

/** Activate an installed theme by slug and open the store to guests. */
export function useTheme( slug: string ): void {
	testsCli( `wp theme activate ${ slug }` );
	testsCli( 'wp option update woocommerce_coming_soon no' );
}

/** Put the previous theme and store mode back and remove the lab theme. */
export function restoreTheme( previous: string ): void {
	const [ theme, comingSoon ] = previous.split( ' ' );
	if ( /^[a-z0-9_-]+$/i.test( theme ?? '' ) ) {
		testsCli( `wp theme activate ${ theme }` );
	}
	if ( comingSoon === 'yes' || comingSoon === 'no' ) {
		testsCli( `wp option update woocommerce_coming_soon ${ comingSoon }` );
	}
	testsCli( `rm -rf wp-content/themes/${ THEME }` );
	testsCli( `wp option delete theme_mods_${ THEME }` ); // the theme's own option, which uninstall checks do not expect.
}

/** Switch sending on or off (the form shows only when on, SPEC F1). */
export function sending( on: boolean ): void {
	testsCli( `wp eval '\\Performant\\BackInStock\\Settings::save( array( "sending" => ${ on ? 'true' : 'false' } ) );'` );
}

/** A published, sold-out simple product; returns its ID and permalink. */
export function soldOutProduct( name: string ): { id: number; link: string } {
	const safe = name.replace( /[^A-Za-z0-9 ]/g, '' );
	const json = testsCli(
		`wp eval '$p = new WC_Product_Simple(); $p->set_name( "${ safe }" ); $p->set_status( "publish" ); $p->set_manage_stock( false ); $p->set_stock_status( "outofstock" ); $p->save(); echo wp_json_encode( array( "id" => $p->get_id(), "link" => get_permalink( $p->get_id() ) ) );'`
	);
	return JSON.parse( json.trim().split( '\n' ).pop() ?? '{}' );
}

export function deleteProduct( id: number ): void {
	testsCli( `wp post delete ${ Number( id ) } --force` );
}

/** Our rows for a product, as `wp db query` prints them (tab-separated, no header). */
export function signupRows( id: number ): string[][] {
	const table = testsCli( `wp eval 'echo \\Performant\\BackInStock\\Signups::table();'` ).trim();
	const out = testsCli( `wp db query "SELECT product_id, consent_at FROM ${ table } WHERE product_id = ${ Number( id ) }" --skip-column-names` );
	return out.split( '\n' ).filter( ( line ) => line.trim() ).map( ( line ) => line.split( '\t' ) );
}

/** Delete our rows for a product. */
export function deleteRows( id: number ): void {
	const table = testsCli( `wp eval 'echo \\Performant\\BackInStock\\Signups::table();'` ).trim();
	testsCli( `wp db query "DELETE FROM ${ table } WHERE product_id = ${ Number( id ) }"` );
}

/** A published variable product with one variation per stock status given; returns its permalink and IDs. */
export function variableProduct( name: string, statuses: Record< string, 'instock' | 'outofstock' > ): { id: number; link: string; variations: number[] } {
	const safe = name.replace( /[^A-Za-z0-9 ]/g, '' );
	const sizes = Object.keys( statuses ).map( ( s ) => s.replace( /[^a-z]/g, '' ) );
	const stock = Object.values( statuses ).map( ( s ) => ( s === 'instock' ? 'instock' : 'outofstock' ) );
	const json = testsCli(
		`wp eval '$sizes = array( ${ sizes.map( ( x ) => `"${ x }"` ).join( ', ' ) } ); $stock = array( ${ stock.map( ( x ) => `"${ x }"` ).join( ', ' ) } );` +
			` $a = new WC_Product_Attribute(); $a->set_name( "Size" ); $a->set_options( $sizes ); $a->set_visible( true ); $a->set_variation( true );` +
			` $p = new WC_Product_Variable(); $p->set_name( "${ safe }" ); $p->set_status( "publish" ); $p->set_attributes( array( $a ) ); $p->save(); $ids = array();` +
			` foreach ( $sizes as $i => $s ) { $v = new WC_Product_Variation(); $v->set_parent_id( $p->get_id() ); $v->set_attributes( array( "size" => $s ) ); $v->set_status( "publish" ); $v->set_regular_price( "5" ); $v->set_manage_stock( false ); $v->set_stock_status( $stock[ $i ] ); $v->save(); $ids[] = $v->get_id(); }` +
			` WC_Product_Variable::sync( $p->get_id() ); echo wp_json_encode( array( "id" => $p->get_id(), "link" => get_permalink( $p->get_id() ), "variations" => $ids ) );'`
	);
	return JSON.parse( json.trim().split( '\n' ).pop() ?? '{}' );
}

/** Record each outgoing message's recipient instead of sending (tests/e2e/fixtures/mail-recorder.php). */
export function mailRecorder( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-back-in-stock/tests/e2e/fixtures/mail-recorder.php wp-content/mu-plugins/perfbis-mail-recorder.php && rm -f wp-content/perfbis-mail.jsonl'
			: 'rm -f wp-content/mu-plugins/perfbis-mail-recorder.php wp-content/perfbis-mail.jsonl'
	);
}

/** The recipients recorded so far. */
export function recordedRecipients(): string[] {
	const lines = testsCli( 'cat wp-content/perfbis-mail.jsonl 2>/dev/null || true' );
	return lines.split( '\n' ).filter( ( line ) => line.trim() ).map( ( line ) => ( JSON.parse( line ) as { to: string } ).to );
}

/** Every recorded message, recipient and subject, in the order sent. */
export function recordedMails(): { to: string; subject: string }[] {
	const lines = testsCli( 'cat wp-content/perfbis-mail.jsonl 2>/dev/null || true' );
	return lines.split( '\n' ).filter( ( line ) => line.trim() ).map( ( line ) => JSON.parse( line ) as { to: string; subject: string } );
}

/**
 * Run our sender's due actions now. By hook, not `--group`: Action Scheduler refuses a group it has no
 * row for yet. WP-Cron, started by the tests' page loads, may run the same action at the same time;
 * the claim keeps that to one run, so callers wait for `sendQueueIdle()` rather than count on this run.
 */
export function runSendQueue(): void {
	testsCli( 'wp action-scheduler run --hooks=perfbis_send || true' );
}

/** No sender action is due or running, and none of our rows is due or being sent. */
export function sendQueueIdle(): boolean {
	const busy = testsCli(
		`wp eval '$now = as_get_scheduled_actions( array( "hook" => "perfbis_send", "status" => array( "pending", "in-progress" ), "date" => time(), "date_compare" => "<=", "per_page" => 1 ), "ids" );` +
			` global $wpdb; $rows = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE state IN (%s, %s)", \\Performant\\BackInStock\\Signups::table(), "due", "sending" ) ); echo count( $now ) + $rows;'`
	).trim();
	return busy.split( '\n' ).pop() === '0';
}

/** Set a product's stock status. */
export function setStock( id: number, status: 'instock' | 'outofstock' ): void {
	testsCli( `wp eval '$p = wc_get_product( ${ Number( id ) } ); $p->set_stock_status( "${ status }" ); $p->save();'` );
}

/** Turn on stock management at a quantity, as a shop manager does with "Manage stock?" ticked. */
export function manageStock( id: number, quantity: number ): void {
	testsCli( `wp eval '$p = wc_get_product( ${ Number( id ) } ); $p->set_manage_stock( true ); $p->set_stock_quantity( ${ Number( quantity ) } ); $p->save();'` );
}

/** A published grouped product with one simple child for each stock status given; returns its permalink and the children's IDs. */
export function groupedProduct( name: string, statuses: ( 'instock' | 'outofstock' )[] ): { id: number; link: string; children: number[] } {
	const safe = name.replace( /[^A-Za-z0-9 ]/g, '' );
	const stock = statuses.map( ( s ) => ( s === 'instock' ? 'instock' : 'outofstock' ) );
	const json = testsCli(
		`wp eval '$stock = array( ${ stock.map( ( x ) => `"${ x }"` ).join( ', ' ) } ); $ids = array();` +
			` foreach ( $stock as $i => $s ) { $c = new WC_Product_Simple(); $c->set_name( "${ safe } child " . ( $i + 1 ) ); $c->set_status( "publish" ); $c->set_regular_price( "5" ); $c->set_manage_stock( false ); $c->set_stock_status( $s ); $c->save(); $ids[] = $c->get_id(); }` +
			` $g = new WC_Product_Grouped(); $g->set_name( "${ safe }" ); $g->set_status( "publish" ); $g->set_children( $ids ); $g->save();` +
			` echo wp_json_encode( array( "id" => $g->get_id(), "link" => get_permalink( $g->get_id() ), "children" => $ids ) );'`
	);
	return JSON.parse( json.trim().split( '\n' ).pop() ?? '{}' );
}
