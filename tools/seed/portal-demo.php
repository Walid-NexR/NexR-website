<?php
/**
 * Voorbeelddata voor het klantenportaal (ALLEEN LOKAAL, om het portaal te kunnen bekijken en testen).
 *
 * Alles is fictief en heet "(voorbeeld)". Draai met: tools\local\portal-demo.ps1
 * - Drie fictieve klantaccounts (één zonder materiaal) en één fictieve NexR-beheerder. De wachtwoorden worden willekeurig gemaakt en alleen weggeschreven naar
 *   PORTAAL-TESTACCOUNTS.txt naast de LocalWP-site (buiten Git, nooit in chat of repository).
 * - Voorbeeldmateriaal (kleine pdf's die dit script zelf maakt), afspraken, twee trainingen en drie merchartikelen.
 * - Opnieuw draaien werkt het bij; "--remove" haalt alle voorbeelddata weer weg.
 */

if ( ! defined( 'WP_CLI' ) ) {
	exit;
}

$remove = in_array( '--remove', $GLOBALS['argv'] ?? [], true ) || getenv( 'NEXR_DEMO_REMOVE' );

// Opruimen van eerdere voorbeelddata.
foreach ( [ 'nexr_portal_item', 'nexr_training', 'nexr_product' ] as $pt ) {
	foreach ( get_posts( [ 'post_type' => $pt, 'post_status' => 'any', 'posts_per_page' => -1, 'meta_key' => 'nexr_demo', 'meta_value' => '1' ] ) as $old ) { // phpcs:ignore
		wp_delete_post( $old->ID, true );
	}
}
if ( $remove ) {
	foreach ( get_users( [ 'meta_key' => 'nexr_demo', 'meta_value' => '1' ] ) as $u ) { // phpcs:ignore
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $u->ID );
	}
	WP_CLI::success( 'Voorbeelddata van het portaal verwijderd.' );
	return;
}

/** Heel kleine, geldige pdf met een paar regels tekst. */
function nxd_pdf( string $title, array $lines ): string {
	$esc  = static fn( $t ) => str_replace( [ '\\', '(', ')' ], [ '\\\\', '\\(', '\\)' ], iconv( 'UTF-8', 'Windows-1252//TRANSLIT', $t ) );
	$text = "BT /F1 20 Tf 60 770 Td (" . $esc( $title ) . ") Tj ET\n";
	$y    = 730;
	foreach ( $lines as $l ) {
		$text .= "BT /F1 12 Tf 60 {$y} Td (" . $esc( $l ) . ") Tj ET\n";
		$y    -= 20;
	}
	$objs = [
		'<< /Type /Catalog /Pages 2 0 R >>',
		'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
		'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
		'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
		'<< /Length ' . strlen( $text ) . " >>\nstream\n" . $text . "endstream",
	];
	$pdf  = "%PDF-1.4\n";
	$offs = [];
	foreach ( $objs as $i => $o ) {
		$offs[] = strlen( $pdf );
		$pdf   .= ( $i + 1 ) . " 0 obj\n" . $o . "\nendobj\n";
	}
	$xref = strlen( $pdf );
	$pdf .= "xref\n0 " . ( count( $objs ) + 1 ) . "\n0000000000 65535 f \n";
	foreach ( $offs as $o ) {
		$pdf .= sprintf( "%010d 00000 n \n", $o );
	}
	return $pdf . "trailer << /Size " . ( count( $objs ) + 1 ) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
}

// Klantaccounts --------------------------------------------------------------------------------
$accounts = [
	[ 'login' => 'voorbeeld-klant-a', 'email' => 'klant-a@voorbeeld.example', 'first' => 'Sanne', 'last' => 'Voorbeeld', 'org' => 'Voorbeeld Zorggroep (fictief)' ],
	[ 'login' => 'voorbeeld-klant-b', 'email' => 'klant-b@voorbeeld.example', 'first' => 'Joris', 'last' => 'Voorbeeld', 'org' => 'Voorbeeld Techniek BV (fictief)' ],
	[ 'login' => 'voorbeeld-klant-c', 'email' => 'klant-c@voorbeeld.example', 'first' => 'Noor', 'last' => 'Voorbeeld', 'org' => 'Nieuwe klant zonder materiaal (fictief)' ],
	[ 'login' => 'voorbeeld-beheerder', 'email' => 'beheer@voorbeeld.example', 'first' => 'Bo', 'last' => 'Beheerder', 'org' => 'NexR (fictieve beheerder om te testen)', 'role' => 'nexr_manager' ],
];
$creds = [];
$ids   = [];
foreach ( $accounts as $a ) {
	$pass = wp_generate_password( 20, false, false );
	$user = get_user_by( 'login', $a['login'] );
	$data = [
		'user_login'   => $a['login'],
		'user_email'   => $a['email'],
		'user_pass'    => $pass,
		'first_name'   => $a['first'],
		'last_name'    => $a['last'],
		'display_name' => $a['first'] . ' ' . $a['last'],
		'role'         => $a['role'] ?? Nexr_Portal::ROLE,
	];
	if ( $user ) {
		$data['ID'] = $user->ID;
		$id         = wp_update_user( $data );
	} else {
		$id = wp_insert_user( $data );
	}
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( $id->get_error_message() );
	}
	update_user_meta( $id, 'nexr_org', $a['org'] );
	update_user_meta( $id, 'nexr_demo', '1' );
	update_user_meta( $id, 'show_admin_bar_front', 'false' );
	$ids[ $a['login'] ] = (int) $id;
	$creds[]            = sprintf( "%s (%s)\n  gebruikersnaam: %s\n  wachtwoord:     %s\n", $a['first'] . ' ' . $a['last'], $a['org'], $a['login'], $pass );
}
$file = dirname( untrailingslashit( ABSPATH ), 2 ) . '/PORTAAL-TESTACCOUNTS.txt';
file_put_contents( $file, "Fictieve testaccounts voor het klantenportaal op " . home_url( '/klantenportaal/' ) . "\nAlleen lokaal. Niet delen of in Git zetten. Opnieuw maken: tools\\local\\portal-demo.ps1\n\n" . implode( "\n", $creds ) ); // phpcs:ignore

// Materiaal ------------------------------------------------------------------------------------
$tmp  = get_temp_dir();
$item = static function ( string $title, string $kind, array $clients, string $excerpt, array $meta = [], ?array $pdf = null ) use ( $tmp ): int {
	$id = wp_insert_post( [ 'post_type' => 'nexr_portal_item', 'post_status' => 'publish', 'post_title' => $title, 'post_excerpt' => $excerpt ], true );
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( $id->get_error_message() );
	}
	update_post_meta( $id, 'nexr_demo', '1' );
	update_post_meta( $id, 'nexr_kind', $kind );
	update_post_meta( $id, 'nexr_clients', $clients );
	foreach ( $meta as $k => $v ) {
		update_post_meta( $id, $k, $v );
	}
	if ( $pdf ) {
		$path = $tmp . 'nexr-voorbeeld-' . $id . '.pdf';
		file_put_contents( $path, nxd_pdf( $pdf[0], $pdf[1] ) ); // phpcs:ignore
		Nexr_Portal::store_file( $id, $path, sanitize_title( $title ) . '.pdf' );
		@unlink( $path ); // phpcs:ignore
	}
	return (int) $id;
};
$a     = $ids['voorbeeld-klant-a'];
$b     = $ids['voorbeeld-klant-b'];
$note  = [ 'Dit is een fictief voorbeelddocument voor het klantenportaal.', 'Hier komt straks het echte document van NexR te staan.' ];
$d     = static fn( int $days ): string => wp_date( 'Y-m-d', time() + $days * DAY_IN_SECONDS );

$item( 'Teamanalyse (voorbeeld)', 'rapport', [ $a ], 'Overzicht van de gedragspatronen in het team, met aandachtspunten voor de samenwerking.', [ 'nexr_date' => $d( -12 ) ], [ 'Teamanalyse (voorbeeld)', $note ] );
$item( 'Verslag kick-off (voorbeeld)', 'verslag', [ $a ], 'Afspraken en vervolgstappen uit de eerste bijeenkomst.', [ 'nexr_date' => $d( -20 ) ], [ 'Verslag kick-off (voorbeeld)', $note ] );
$item( 'Organisatiescan (voorbeeld)', 'rapport', [ $b ], 'Uitkomsten van de scan op bedoeling, strategie, structuur en mens & leiderschap.', [ 'nexr_date' => $d( -5 ) ], [ 'Organisatiescan (voorbeeld)', $note ] );
$item( 'Verslag teamdag (voorbeeld)', 'verslag', [ $b ], 'Wat we op de teamdag hebben besproken en wat jullie nu oppakken.', [ 'nexr_date' => $d( -2 ) ], [ 'Verslag teamdag (voorbeeld)', $note ] );
$booklets = Nexr_Booklets::available();
if ( $booklets ) {
	$bid = (int) array_key_first( $booklets );
	$item( reset( $booklets ), 'boekje', [], 'Het boekje van NexR, voor alle klanten.', [ 'nexr_booklet_id' => $bid ] );
}
$item( 'Coachgesprek leidinggevenden (voorbeeld)', 'planning', [ $a ], 'Tweede gesprek in het coachingstraject.', [ 'nexr_date' => $d( 9 ), 'nexr_time' => '09:30 - 11:00', 'nexr_place' => 'Kantoor NexR, Enschede' ] );
$item( 'Terugkoppeling teamanalyse (voorbeeld)', 'planning', [ $a ], 'We bespreken de teamanalyse met het hele team.', [ 'nexr_date' => $d( 23 ), 'nexr_time' => '13:00 - 16:00', 'nexr_place' => 'Bij jullie op locatie' ] );
$item( 'Tussenevaluatie (voorbeeld)', 'planning', [ $b ], 'Waar staan we, en wat is de volgende stap?', [ 'nexr_date' => $d( 14 ), 'nexr_time' => '10:00 - 11:00', 'nexr_place' => 'Microsoft Teams' ] );

// Trainingen (omschrijving vult NexR zelf in) ---------------------------------------------------
$training = static function ( string $title, string $excerpt, string $mode, string $price, string $duration, string $sessions = '' ): void {
	$id = wp_insert_post( [
		'post_type'    => 'nexr_training',
		'post_status'  => 'publish',
		'post_title'   => $title,
		'post_excerpt' => $excerpt,
	], true );
	update_post_meta( $id, 'nexr_demo', '1' );
	update_post_meta( $id, 'nexr_sessions', $sessions );
	update_post_meta( $id, 'nexr_mode', $mode );
	update_post_meta( $id, 'nexr_price_note', $price );
	update_post_meta( $id, 'nexr_duration', $duration );
	if ( 'signup' === $mode ) {
		update_post_meta( $id, 'nexr_capacity', 12 ); // Voorbeeld: maximaal 12 deelnemers per datum.
	}
};
$training( 'PIP-training', 'De volledige training over The Predictive Index®, waarmee je gecertificeerd wordt. Aan deze training zijn kosten verbonden. Geef je interesse door, dan nemen we contact met je op.', 'contact', 'Op aanvraag', '' );
$training( 'APiK', 'Een opfrisuur over The Predictive Index®. Zoals je auto een APK krijgt, krijgt jouw kennis van The Predictive Index® een APiK.', 'signup', 'Gratis', '1 uur', $d( 41 ) . " | 13:00 - 14:00 | Enschede (voorbeelddatum)\n" . $d( 72 ) . ' | 13:00 - 14:00 | Online (voorbeelddatum)' );

// Merch -----------------------------------------------------------------------------------------
foreach ( [
	[ 'Stickervel NexR-iconen (voorbeeld)', 'Vierkant, pijl, hart en cirkel als stickers.', 20 ],
	[ 'NexR-mok (voorbeeld)', 'Voor bij de koffie tijdens het volgende overleg.', 10 ],
	[ 'Notitieboek NexR (voorbeeld)', 'Voor aantekeningen tijdens trainingen en teamdagen.', 10 ],
] as $i => [ $title, $excerpt, $max ] ) {
	$id = wp_insert_post( [ 'post_type' => 'nexr_product', 'post_status' => 'publish', 'post_title' => $title, 'post_excerpt' => $excerpt, 'menu_order' => $i ], true );
	update_post_meta( $id, 'nexr_demo', '1' );
	update_post_meta( $id, 'nexr_max', $max );
}

WP_CLI::success( 'Voorbeelddata voor het klantenportaal staat klaar. Testaccounts: ' . $file );
