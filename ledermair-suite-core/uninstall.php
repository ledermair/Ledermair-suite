<?php
/**
 * Beim Löschen des Plugins: Daten nur entfernen, wenn das in den Einstellungen angehakt ist.
 *
 * @package Ledermair\Suite\Core
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'ldm_mail_protokoll_aufraeumen' );

$ldm_einstellungen = get_option( 'ldm_einstellungen', array() );
if ( empty( $ldm_einstellungen['daten_loeschen'] ) ) {
	return;
}

global $wpdb;
foreach ( array( 'bustypen', 'fahrzeuge', 'mail_log' ) as $ldm_tabelle ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'ldm_' . $ldm_tabelle ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange
}
foreach ( array( 'ldm_saetze', 'ldm_saetze_vorher', 'ldm_einstellungen', 'ldm_import_zuordnung', 'ldm_import_protokoll', 'ldm_mail_vorlagen', 'ldm_core_db_version', 'ldm_core_version' ) as $ldm_option ) {
	delete_option( $ldm_option );
}
foreach ( array( 'ldm_zugang', 'ldm_fuhrpark_bearbeiten', 'ldm_saetze_bearbeiten', 'ldm_einstellungen_bearbeiten' ) as $ldm_recht ) {
	$ldm_admin = get_role( 'administrator' );
	if ( $ldm_admin ) {
		$ldm_admin->remove_cap( $ldm_recht );
	}
}
remove_role( 'ldm_team' );
