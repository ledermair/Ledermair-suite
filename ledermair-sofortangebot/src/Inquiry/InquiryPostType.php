<?php
/**
 * Beitragstyp „Anfragen“ samt Liste und Detailansicht im Admin.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Inquiry;

use Ledermair\Quote\Admin\SettingsPage;
use Ledermair\Quote\Plugin;

/**
 * Anfragen erscheinen im Menü „Sofortangebot → Anfragen“. Sie sind nie öffentlich sichtbar,
 * können im Admin nicht neu angelegt werden (nur über das Formular) und sind nur mit der
 * Berechtigung „Sofortangebot verwalten“ zugänglich.
 */
final class InquiryPostType {

	private const NONCE = 'lmq_inquiry_status';

	/**
	 * Konstruktor.
	 *
	 * @param InquiryRepository $repository Anfragen.
	 */
	public function __construct( private readonly InquiryRepository $repository ) {
	}

	/**
	 * Bei WordPress anmelden.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_type' ) );
		add_filter( 'map_meta_cap', array( $this, 'map_caps' ) );
		if ( is_admin() ) {
			add_filter( 'manage_' . InquiryRepository::TYPE . '_posts_columns', array( $this, 'columns' ) );
			add_action( 'manage_' . InquiryRepository::TYPE . '_posts_custom_column', array( $this, 'column' ), 10, 2 );
			add_action( 'restrict_manage_posts', array( $this, 'status_filter' ) );
			add_action( 'pre_get_posts', array( $this, 'apply_filter' ) );
			add_action( 'add_meta_boxes_' . InquiryRepository::TYPE, array( $this, 'meta_boxes' ) );
			add_action( 'save_post_' . InquiryRepository::TYPE, array( $this, 'save' ) );
			add_filter( 'post_row_actions', array( $this, 'row_actions' ), 10, 2 );
		}
	}

	/**
	 * Beitragstyp registrieren.
	 */
	public function register_type(): void {
		register_post_type(
			InquiryRepository::TYPE,
			array(
				'labels'              => array(
					'name'               => __( 'Anfragen', 'ledermair-quote' ),
					'singular_name'      => __( 'Anfrage', 'ledermair-quote' ),
					'menu_name'          => __( 'Anfragen', 'ledermair-quote' ),
					'all_items'          => __( 'Anfragen', 'ledermair-quote' ),
					'edit_item'          => __( 'Anfrage ansehen', 'ledermair-quote' ),
					'search_items'       => __( 'Anfragen durchsuchen', 'ledermair-quote' ),
					'not_found'          => __( 'Noch keine Anfragen.', 'ledermair-quote' ),
					'not_found_in_trash' => __( 'Keine Anfragen im Papierkorb.', 'ledermair-quote' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => SettingsPage::SLUG,
				'show_in_rest'        => false,
				'show_in_nav_menus'   => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				'capability_type'     => array( 'lmq_inquiry', 'lmq_inquiries' ),
				'map_meta_cap'        => true,
				'capabilities'        => array( 'create_posts' => 'do_not_allow' ),
			)
		);
	}

	/**
	 * Alle Rechte des Beitragstyps auf „Sofortangebot verwalten“ abbilden.
	 *
	 * @param array<int, string> $caps Benötigte Rechte.
	 *
	 * @return array<int, string>
	 */
	public function map_caps( array $caps ): array {
		$mapped = array();
		foreach ( $caps as $required ) {
			$mapped[] = str_contains( $required, 'lmq_inquir' ) ? Plugin::CAPABILITY : $required;
		}
		return $mapped;
	}

	/**
	 * Spalten der Liste.
	 *
	 * @param array<string, string> $columns Spalten.
	 *
	 * @return array<string, string>
	 */
	public function columns( array $columns ): array {
		return array(
			'cb'           => $columns['cb'] ?? '',
			'title'        => __( 'Anfrage', 'ledermair-quote' ),
			'lmq_customer' => __( 'Kunde', 'ledermair-quote' ),
			'lmq_trip'     => __( 'Fahrt', 'ledermair-quote' ),
			'lmq_range'    => __( 'Spanne', 'ledermair-quote' ),
			'lmq_status'   => __( 'Status', 'ledermair-quote' ),
			'date'         => __( 'Eingang', 'ledermair-quote' ),
		);
	}

	/**
	 * Inhalt einer Spalte.
	 *
	 * @param string $column Spalte.
	 * @param int    $id     Anfrage.
	 */
	public function column( string $column, int $id ): void {
		$record = $this->repository->record( $id ) ?? array();
		$c      = (array) ( $record['contact'] ?? array() );
		$trip   = (array) ( $record['request']['trip'] ?? array() );
		switch ( $column ) {
			case 'lmq_customer':
				echo '<strong>' . esc_html( (string) ( $c['name'] ?? '' ) ) . '</strong>';
				if ( ! empty( $c['organization'] ) ) {
					echo '<br />' . esc_html( (string) $c['organization'] );
				}
				if ( ! empty( $c['email'] ) ) {
					echo '<br /><a href="' . esc_url( 'mailto:' . $c['email'] ) . '">' . esc_html( (string) $c['email'] ) . '</a>';
				}
				if ( ! empty( $c['phone'] ) ) {
					echo '<br /><a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', (string) $c['phone'] ) ) . '">' . esc_html( (string) $c['phone'] ) . '</a>';
				}
				break;
			case 'lmq_trip':
				echo esc_html( InquiryView::route( $record ) ) . '<br />';
				echo esc_html( InquiryView::when( (string) ( $trip['out_date'] ?? '' ) ) );
				if ( ( $trip['back_date'] ?? '' ) !== ( $trip['out_date'] ?? '' ) ) {
					echo ' – ' . esc_html( InquiryView::when( (string) ( $trip['back_date'] ?? '' ) ) );
				}
				/* translators: %d: persons */
				echo '<br />' . esc_html( sprintf( __( '%d Personen', 'ledermair-quote' ), (int) ( $trip['persons'] ?? 0 ) ) );
				break;
			case 'lmq_range':
				echo esc_html( InquiryView::range( $record ) );
				break;
			case 'lmq_status':
				$status = $this->repository->status( $id );
				echo '<span class="lmq-status lmq-status-' . esc_attr( $status ) . '">' . esc_html( InquiryRepository::statuses()[ $status ] ) . '</span>';
				break;
		}//end switch
	}

	/**
	 * Filter nach Status über der Liste.
	 *
	 * @param string $post_type Beitragstyp.
	 */
	public function status_filter( string $post_type ): void {
		if ( InquiryRepository::TYPE !== $post_type ) {
			return;
		}
		$current = isset( $_GET['lmq_status'] ) ? sanitize_key( wp_unslash( $_GET['lmq_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Filter.
		echo '<select name="lmq_status"><option value="">' . esc_html__( 'Alle Status', 'ledermair-quote' ) . '</option>';
		foreach ( InquiryRepository::statuses() as $key => $label ) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $key ), selected( $key, $current, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	/**
	 * Status-Filter anwenden.
	 *
	 * @param \WP_Query $query Abfrage.
	 */
	public function apply_filter( \WP_Query $query ): void {
		if ( ! $query->is_main_query() || InquiryRepository::TYPE !== $query->get( 'post_type' ) ) {
			return;
		}
		$status = isset( $_GET['lmq_status'] ) ? sanitize_key( wp_unslash( $_GET['lmq_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Filter.
		if ( isset( InquiryRepository::statuses()[ $status ] ) ) {
			$query->set( 'meta_key', '_lmq_status' );
			$query->set( 'meta_value', $status );
		}
	}

	/**
	 * Zeilen-Aktionen: „Ansehen“ statt „Bearbeiten“, keine Schnellbearbeitung.
	 *
	 * @param array<string, string> $actions Aktionen.
	 * @param \WP_Post              $post    Beitrag.
	 *
	 * @return array<string, string>
	 */
	public function row_actions( array $actions, \WP_Post $post ): array {
		if ( InquiryRepository::TYPE !== $post->post_type ) {
			return $actions;
		}
		unset( $actions['inline hide-if-no-js'], $actions['view'] );
		if ( isset( $actions['edit'] ) ) {
			$actions['edit'] = '<a href="' . esc_url( (string) get_edit_post_link( $post->ID ) ) . '">' . esc_html__( 'Ansehen', 'ledermair-quote' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Detailansicht.
	 */
	public function meta_boxes(): void {
		add_meta_box( 'lmq_contact', __( 'Kunde', 'ledermair-quote' ), array( $this, 'box_contact' ), null, 'normal', 'high' );
		add_meta_box( 'lmq_trip', __( 'Fahrt', 'ledermair-quote' ), array( $this, 'box_trip' ), null, 'normal', 'high' );
		add_meta_box( 'lmq_calc', __( 'Preisberechnung (intern)', 'ledermair-quote' ), array( $this, 'box_calc' ), null, 'normal', 'default' );
		add_meta_box( 'lmq_status', __( 'Status', 'ledermair-quote' ), array( $this, 'box_status' ), null, 'side', 'high' );
	}

	/**
	 * Box Kunde.
	 *
	 * @param \WP_Post $post Anfrage.
	 */
	public function box_contact( \WP_Post $post ): void {
		$record = $this->repository->record( $post->ID ) ?? array();
		echo InquiryView::table( InquiryView::contact_rows( $record ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- In InquiryView maskiert.
		$consent = (array) ( $record['consent'] ?? array() );
		if ( ! empty( $consent['time'] ) ) {
			/* translators: %s: date and time */
			echo '<p class="description">' . esc_html( sprintf( __( 'Datenschutz-Einwilligung erteilt am %s', 'ledermair-quote' ), wp_date( 'd.m.Y, H:i', (int) $consent['time'] ) ) ) . '</p>';
		}
	}

	/**
	 * Box Fahrt.
	 *
	 * @param \WP_Post $post Anfrage.
	 */
	public function box_trip( \WP_Post $post ): void {
		$record = $this->repository->record( $post->ID ) ?? array();
		echo InquiryView::table( InquiryView::trip_rows( $record ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- In InquiryView maskiert.
	}

	/**
	 * Box Preisberechnung.
	 *
	 * @param \WP_Post $post Anfrage.
	 */
	public function box_calc( \WP_Post $post ): void {
		$record = $this->repository->record( $post->ID ) ?? array();
		echo InquiryView::calculation( $record, 'padding:6px 8px' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- In InquiryView maskiert.
	}

	/**
	 * Box Status und Schnittstelle.
	 *
	 * @param \WP_Post $post Anfrage.
	 */
	public function box_status( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE, 'lmq_status_nonce' );
		$current = $this->repository->status( $post->ID );
		echo '<p><select name="lmq_status" style="width:100%">';
		foreach ( InquiryRepository::statuses() as $key => $label ) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $key ), selected( $key, $current, false ), esc_html( $label ) );
		}
		echo '</select></p>';
		echo '<p class="description">' . esc_html__( 'Mit „Aktualisieren“ speichern.', 'ledermair-quote' ) . '</p>';

		$sync   = $this->repository->sync( $post->ID );
		$labels = array(
			'pending'  => __( 'wartet', 'ledermair-quote' ),
			'sent'     => __( 'übertragen', 'ledermair-quote' ),
			'failed'   => __( 'fehlgeschlagen – neuer Versuch folgt', 'ledermair-quote' ),
			'gave_up'  => __( 'fehlgeschlagen (aufgegeben)', 'ledermair-quote' ),
			'disabled' => __( 'keine Schnittstelle eingerichtet', 'ledermair-quote' ),
		);
		echo '<hr /><p><strong>' . esc_html__( 'Schnittstelle', 'ledermair-quote' ) . ':</strong> ' . esc_html( $labels[ $sync['status'] ?? 'pending' ] ?? (string) ( $sync['status'] ?? '' ) );
		if ( ! empty( $sync['last_error'] ) ) {
			echo '<br /><span class="description">' . esc_html( (string) $sync['last_error'] ) . '</span>';
		}
		echo '</p>';

		$end = (string) get_post_meta( $post->ID, '_lmq_travel_end', true );
		if ( '' !== $end ) {
			/* translators: %s: date */
			echo '<p class="description">' . esc_html( sprintf( __( 'Wird nach dem Reiseende (%s) automatisch gelöscht.', 'ledermair-quote' ), InquiryView::when( $end ) ) ) . '</p>';
		}
	}

	/**
	 * Status speichern.
	 *
	 * @param int $post_id Anfrage.
	 */
	public function save( int $post_id ): void {
		if ( ! isset( $_POST['lmq_status_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lmq_status_nonce'] ) ), self::NONCE ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( Plugin::CAPABILITY ) ) {
			return;
		}
		$status = isset( $_POST['lmq_status'] ) ? sanitize_key( wp_unslash( $_POST['lmq_status'] ) ) : '';
		$this->repository->set_status( $post_id, $status );
	}
}
