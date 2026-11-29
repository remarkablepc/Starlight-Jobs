#!/usr/bin/env php
<?php
/**
 * CLI cPanel Email Pipe handler for Starlight Jobs.
 * Usage in cPanel Forwarders -> Pipe to a Program:
 *   php -q /path/to/wp-content/plugins/starlight-jobs/bin/email-intake.php
 */

if ( 'cli' !== PHP_SAPI ) {
	http_response_code( 403 );
	exit( 'CLI only.' );
}

$raw = stream_get_contents( STDIN );
if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
	exit( 0 );
}

// Locate wp-load.php walking upward from plugin directory.
$dir     = dirname( __DIR__, 4 );
$wp_load = '';
for ( $i = 0; $i < 4; $i++ ) {
	if ( file_exists( $dir . '/wp-load.php' ) ) {
		$wp_load = $dir . '/wp-load.php';
		break;
	}
	$dir = dirname( $dir );
}
if ( '' === $wp_load ) {
	fwrite( STDERR, "wp-load.php not found.\n" );
	exit( 1 );
}

define( 'WP_USE_THEMES', false );
require_once $wp_load;

if ( ! class_exists( 'JB_Importer' ) ) {
	exit( 1 );
}

$parts   = preg_split( "/\r?\n\r?\n/", $raw, 2 );
$headers = preg_replace( "/\r?\n[ \t]+/", ' ', $parts[0] ?? '' );
$body    = $parts[1] ?? '';

$subject = '';
$from    = '';
if ( preg_match( '/^Subject:\s*(.+)$/im', $headers, $m ) ) {
	$subject = function_exists( 'iconv_mime_decode' ) ? (string) iconv_mime_decode( trim( $m[1] ), 0, 'UTF-8' ) : trim( $m[1] );
}
if ( preg_match( '/^From:\s*(.+)$/im', $headers, $m ) ) {
	$from = trim( $m[1] );
}

// Extract text/html or text/plain part if multipart, or decode single-part transfer encoding.
if ( preg_match( '/boundary="?([^"\r\n;]+)"?/i', $headers, $bm ) ) {
	$chunks = explode( '--' . $bm[1], $body );
	$plain  = '';
	$html   = '';
	foreach ( $chunks as $chunk ) {
		$sub = preg_split( "/\r?\n\r?\n/", ltrim( $chunk ), 2 );
		if ( count( $sub ) < 2 ) {
			continue;
		}
		$ch = $sub[0];
		$cb = $sub[1];
		if ( false !== stripos( $ch, 'Content-Transfer-Encoding: base64' ) ) {
			$cb = (string) base64_decode( $cb );
		} elseif ( false !== stripos( $ch, 'Content-Transfer-Encoding: quoted-printable' ) ) {
			$cb = quoted_printable_decode( $cb );
		}
		if ( false !== stripos( $ch, 'text/html' ) && '' === $html ) {
			$html = $cb;
		} elseif ( false !== stripos( $ch, 'text/plain' ) && '' === $plain ) {
			$plain = $cb;
		}
	}
	$body = '' !== $html ? $html : $plain;
} elseif ( false !== stripos( $headers, 'Content-Transfer-Encoding: base64' ) ) {
	$body = (string) base64_decode( $body );
} elseif ( false !== stripos( $headers, 'Content-Transfer-Encoding: quoted-printable' ) ) {
	$body = quoted_printable_decode( $body );
}

JB_Importer::ingest_raw_email( $subject, $body, $from );
exit( 0 );
