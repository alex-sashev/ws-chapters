<?php
/**
 * Holiday greeting on the home page (1.0.26).
 *
 * Every year from 10 December 00:00 until 3 January 00:00 (Central European Time, whatever the site's
 * own time zone) the top of the home page shows "Season's Greetings" with a short message and two buttons,
 * in place of the usual hero; at the end the usual hero comes back by itself.
 * Settings → General → "Holiday greeting": automatic (those dates every year), always on, or off.
 *
 * The home page is kept in the page cache and in visitors' browsers, so at the switch the change has to
 * reach both: the page cache is told to keep the home page no later than the next switch, browsers may keep
 * it at most an hour (never past the switch), and the cache is cleared at the switch itself (a scheduled job
 * at that minute, plus an hourly check) and when the setting changes.
 *
 * @package ws-chapters
 */

defined( 'ABSPATH' ) || exit;

/** Start and end of the season: month-day, from 00:00 Central European Time. */
const WS_SEASON_START = '12-10';
const WS_SEASON_END   = '01-03';

/** 'auto' (10 Dec 00:00 – 3 Jan 00:00 CET), 'on' or 'off'. */
function ws_season_mode() {
	$m = (string) get_option( 'ws_season_greeting', 'auto' );
	return in_array( $m, array( 'auto', 'on', 'off' ), true ) ? $m : 'auto';
}

/** Now, in Central European Time. */
function ws_season_now() {
	return new DateTimeImmutable( 'now', new DateTimeZone( 'Europe/Berlin' ) );
}

/** The automatic dates include this moment. */
function ws_season_in_dates( $now = null ) {
	$md = ( $now ?: ws_season_now() )->format( 'm-d' );
	return $md >= WS_SEASON_START || $md < WS_SEASON_END;
}

/** The greeting shows now. */
function ws_season_active() {
	$mode = ws_season_mode();
	return 'auto' === $mode ? ws_season_in_dates() : 'on' === $mode;
}

/** The next start or end of the automatic dates, as a Unix time. */
function ws_season_next_switch() {
	$now = ws_season_now();
	$y   = (int) $now->format( 'Y' );
	$tz  = $now->getTimezone();
	foreach ( array( "$y-" . WS_SEASON_END, "$y-" . WS_SEASON_START, ( $y + 1 ) . '-' . WS_SEASON_END ) as $d ) {
		$t = new DateTimeImmutable( $d . ' 00:00:00', $tz );
		if ( $t > $now ) {
			return $t->getTimestamp();
		}
	}
	return $now->getTimestamp() + DAY_IN_SECONDS;
}

/** The year being ridden into: next year in December, this year in January. */
function ws_season_new_year() {
	$now = ws_season_now();
	$y   = (int) $now->format( 'Y' );
	return 12 === (int) $now->format( 'n' ) ? $y + 1 : $y;
}

// Settings → General.
add_action( 'admin_init', function () {
	register_setting( 'general', 'ws_season_greeting', array(
		'type'              => 'string',
		'default'           => 'auto',
		'sanitize_callback' => function ( $v ) {
			return in_array( $v, array( 'auto', 'on', 'off' ), true ) ? $v : 'auto';
		},
	) );
	add_settings_field( 'ws_season_greeting', '<label for="ws_season_greeting">' . esc_html__( 'Holiday greeting', 'ws-chapters' ) . '</label>', function () {
		$mode    = ws_season_mode();
		$choices = array(
			'auto' => __( 'Automatic: 10 December until 3 January, 00:00 CET', 'ws-chapters' ),
			'on'   => __( 'Always on', 'ws-chapters' ),
			'off'  => __( 'Off', 'ws-chapters' ),
		);
		echo '<select id="ws_season_greeting" name="ws_season_greeting">';
		foreach ( $choices as $k => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $mode, $k, false ), esc_html( $label ) );
		}
		echo '</select><p class="description">' . esc_html__( 'The top of the home page shows "Season\'s Greetings" with a short message instead of the usual title.', 'ws-chapters' ) . '</p>';
	}, 'general' );
} );

// Clear the page cache when the greeting starts, ends or the setting changes.
add_action( 'update_option_ws_season_greeting', function () {
	update_option( 'ws_season_state', ws_season_active() ? '1' : '0', false );
	if ( function_exists( 'ws_purge_page_cache' ) ) {
		ws_purge_page_cache();
	}
} );
add_action( 'ws_season_check', function () {
	$now = ws_season_active() ? '1' : '0';
	if ( get_option( 'ws_season_state', '' ) !== $now ) {
		update_option( 'ws_season_state', $now, false );
		if ( function_exists( 'ws_purge_page_cache' ) ) {
			ws_purge_page_cache();
		}
	}
} );
add_action( 'ws_season_switch', function () {
	do_action( 'ws_season_check' );
} );
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'ws_season_check' ) ) {
		wp_schedule_event( time() + 60, 'hourly', 'ws_season_check' );
	}
	// A job at the exact minute of the next start or end.
	$next = ws_season_next_switch() + 5;
	if ( (int) wp_next_scheduled( 'ws_season_switch' ) !== $next ) {
		wp_clear_scheduled_hook( 'ws_season_switch' );
		wp_schedule_single_event( $next, 'ws_season_switch' );
	}
} );

// The home page may not be kept past the next switch: in the page cache, or (at most an hour) in browsers.
add_action( 'template_redirect', function () {
	if ( ! is_front_page() || 'auto' !== ws_season_mode() ) {
		return;
	}
	$left = max( 60, ws_season_next_switch() - time() );
	if ( $left < WEEK_IN_SECONDS ) {
		do_action( 'litespeed_control_set_ttl', $left );
	}
	header( 'Cache-Control: public, max-age=' . min( HOUR_IN_SECONDS, $left ) );
	header( 'Expires: ' . gmdate( 'D, d M Y H:i:s', time() + min( HOUR_IN_SECONDS, $left ) ) . ' GMT' );
}, 99 );

// The home page hero (the cover block with the class ws-hero) becomes the greeting.
add_filter( 'render_block_core/cover', function ( $html, $block ) {
	if ( false === strpos( (string) ( $block['attrs']['className'] ?? '' ), 'ws-hero' ) || ! is_front_page() || ! ws_season_active() ) {
		return $html;
	}
	$year  = ws_season_new_year();
	$star  = '<path d="M12 0 L14.2 9.8 L24 12 L14.2 14.2 L12 24 L9.8 14.2 L0 12 L9.8 9.8 Z"/>';
	$stars = '';
	foreach ( array( array( 11, 18, 30, .9 ), array( 84, 12, 22, .7 ), array( 90, 58, 34, .9 ), array( 18, 76, 14, .6 ), array( 77, 82, 14, .6 ), array( 30, 34, 6, .5 ), array( 68, 28, 6, .5 ) ) as $s ) {
		$stars .= sprintf( '<svg class="ws-season__star" style="left:%d%%;top:%d%%;width:%dpx;opacity:%s" viewBox="0 0 24 24" aria-hidden="true">%s</svg>', $s[0], $s[1], $s[2], $s[3], $star );
	}
	return '<section class="alignfull ws-season" aria-labelledby="ws-season-title">' . $stars
		. '<div class="ws-season__inner">'
		. '<p class="ws-season__eyebrow">Widows Sons Europe · ' . esc_html( ( $year - 1 ) . ' – ' . $year ) . '</p>'
		. '<h1 class="ws-season__title" id="ws-season-title">' . esc_html__( 'Season\'s Greetings', 'ws-chapters' ) . '</h1>'
		/* translators: %d: the new year, e.g. 2027. */
		. '<p class="ws-season__lead">' . esc_html( sprintf( __( 'To every brother, sister and family across our European chapters: thank you for a year on the road together. Ride safe into %d.', 'ws-chapters' ), $year ) ) . '</p>'
		. '<p class="ws-season__buttons"><a class="ws-btn-gold" href="' . esc_url( get_post_type_archive_link( 'ws_event' ) ) . '">' . esc_html__( 'Holiday rides & events', 'ws-chapters' ) . '</a>'
		. '<a class="ws-btn-ghost" href="' . esc_url( get_post_type_archive_link( 'ws_chapter' ) ) . '">' . esc_html__( 'Find your chapter', 'ws-chapters' ) . '</a></p>'
		. '</div></section>';
}, 10, 2 );
