<?php
/**
 * Deschideri de link (fișa de service, oferta de printare): vezi dacă clientul a deschis linkul,
 * chiar dacă n-a confirmat încă.
 *
 * Nu se numără: administratorii logați, previzualizările de link (WhatsApp, Facebook, Telegram etc.)
 * și roboții. Istoricul primește o intrare cel mult o dată la 30 de minute pe IP, iar pe email
 * primești o notificare la prima deschidere după fiecare trimitere/modificare.
 */

defined( 'ABSPATH' ) || exit;

/** De când se urmăresc deschiderile (v1.3.22). */
define( 'P3D_LV_SINCE', 1796221800 );

function p3d_lv_ua() {
	return substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ), 0, 250 ); // phpcs:ignore
}

/** Previzualizări de link și roboți (WhatsApp descarcă pagina ca să facă preview-ul). */
function p3d_lv_is_bot( $ua ) {
	if ( '' === $ua ) {
		return true;
	}
	return (bool) preg_match( '/bot|crawl|spider|preview|whatsapp|facebookexternalhit|facebookcatalog|meta-externalagent|telegram|slack|discord|skype|viber|signal|linkedin|twitter|pinterest|embedly|curl|wget|python|go-http|headless|lighthouse|gtmetrix|pingdom|uptime|monitor|sg-|siteground/i', $ua );
}

/** Dispozitiv scurt, pentru istoric: „iPhone · Safari”. */
function p3d_lv_device( $ua ) {
	$os = 'necunoscut';
	foreach ( array( 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Macintosh' => 'Mac', 'Linux' => 'Linux' ) as $k => $v ) {
		if ( false !== stripos( $ua, $k ) ) {
			$os = $v;
			break;
		}
	}
	$br = '';
	foreach ( array( 'Edg/' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung', 'CriOS' => 'Chrome', 'FxiOS' => 'Firefox', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari' ) as $k => $v ) {
		if ( false !== stripos( $ua, $k ) ) {
			$br = $v;
			break;
		}
	}
	return $os . ( $br ? ' · ' . $br : '' );
}

/**
 * Înregistrează o deschidere. $meta = prefixul meta (_p3d sau _p3d_of), $log = callback( $id, $text ).
 * Returnează true dacă deschiderea a fost numărată.
 */
function p3d_lv_track( $id, $meta, $log, $label, $notify_subject = '' ) {
	if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) { // phpcs:ignore
		return false;
	}
	if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
		return false;
	}
	$ua = p3d_lv_ua();
	if ( p3d_lv_is_bot( $ua ) ) {
		return false;
	}
	$ip  = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ); // phpcs:ignore
	$now = time();
	$v   = get_post_meta( $id, $meta . '_views', true );
	$v   = is_array( $v ) ? $v : array( 'n' => 0, 'first' => 0 );
	$v['n']     = (int) $v['n'] + 1;
	$v['first'] = $v['first'] ? $v['first'] : $now;
	$v['last']  = $now;
	$v['ip']    = $ip;
	$v['dev']   = p3d_lv_device( $ua );
	update_post_meta( $id, $meta . '_views', $v );

	$rk = 'p3d_lv_' . md5( $meta . '|' . $id . '|' . $ip . '|' . $label );
	if ( ! get_transient( $rk ) ) {
		set_transient( $rk, 1, 30 * MINUTE_IN_SECONDS );
		call_user_func( $log, $id, $label . ' — ' . $v['dev'] . ', IP ' . $ip );
	}

	// Email la prima deschidere după ultima trimitere / modificare.
	$round = max( (int) get_post_meta( $id, '_p3d_sent', true ), (int) get_post_modified_time( 'U', true, $id ) );
	if ( $notify_subject && (int) get_post_meta( $id, $meta . '_view_notified', true ) < $round ) {
		update_post_meta( $id, $meta . '_view_notified', $now );
		wp_mail(
			p3d_opt( 'email' ),
			$notify_subject,
			"Clientul a deschis linkul (încă nu a confirmat).\n\nData: " . wp_date( 'j F Y, H:i', $now ) . "\nDispozitiv: {$v['dev']}\nIP: {$ip}\nDeschideri în total: {$v['n']}\n\n" . admin_url( 'post.php?post=' . $id . '&action=edit' ),
			array( 'Content-Type: text/plain; charset=UTF-8' )
		);
	}
	return true;
}

/** Rândul afișat în admin: „Deschisă de 3 ori · ultima: 2 dec, 14:20 (iPhone · Safari)”. */
function p3d_lv_summary( $id, $meta, $short = false ) {
	$v = get_post_meta( $id, $meta . '_views', true );
	if ( ! is_array( $v ) || empty( $v['n'] ) ) {
		return '';
	}
	$n = (int) $v['n'];
	$x = 1 === $n ? 'o dată' : 'de ' . $n . ( $n >= 20 ? ' de' : '' ) . ' ori';
	if ( $short ) {
		return 'deschisă ' . $x . ' · ' . wp_date( 'j M, H:i', $v['last'] );
	}
	return 'Deschisă de client ' . $x . '. Prima: ' . wp_date( 'j M, H:i', $v['first'] ) . ', ultima: ' . wp_date( 'j M Y, H:i', $v['last'] ) . ' (' . $v['dev'] . ').';
}
