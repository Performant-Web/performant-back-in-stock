/**
 * The debug.log lines a plugin's files wrote: a fatal, warning, notice or deprecation whose line names
 * /wp-content/plugins/. Core and themes are not counted here; conflict.spec.ts asserts on this list.
 */
export function pluginNotices( log: string ): string[] {
	return log
		.split( '\n' )
		.filter( ( line ) => /PHP (Fatal error|Warning|Notice|Deprecated)/.test( line ) && line.includes( '/wp-content/plugins/' ) );
}
