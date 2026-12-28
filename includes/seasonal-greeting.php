<?php
/**
 * Holiday season (1.0.26, lights, snow and three messages since 1.0.27).
 *
 * Every year from 7 December 00:00 until 7 January 00:00 (Central European Time, whatever the site's
 * own time zone):
 * - the top of the home page shows a greeting with two buttons in place of the usual hero. Its message
 *   changes by itself: Christmas (7–26 December), the days to New Year's Eve (27–31 December) and
 *   New Year (1–6 January); at the end the usual hero comes back by itself;
 * - on every page a string of lights hangs under the menu and snow falls, some flakes with a chain
 *   sprocket at the centre (assets/ws-season.js). The script works the dates out in the visitor's browser,
 *   in Central European Time, so pages kept in a cache still start and stop on time. Visitors who turn
 *   off motion get still lights and still snow.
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
const WS_SEASON_START = '12-07';
const WS_SEASON_END   = '01-07';

/** 'auto' (7 Dec 00:00 – 7 Jan 00:00 CET), 'on' or 'off'. */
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

/** Which message shows: 'christmas' (7–26 Dec), 'eve' (27–31 Dec) or 'newyear' (1–6 Jan); outside the dates 'christmas'. */
function ws_season_phase( $now = null ) {
	$md = ( $now ?: ws_season_now() )->format( 'm-d' );
	if ( $md < WS_SEASON_END ) {
		return 'newyear';
	}
	return $md >= '12-27' ? 'eve' : 'christmas';
}

/** The next start or end of the automatic dates, or change of message, as a Unix time. */
function ws_season_next_switch() {
	$now = ws_season_now();
	$y   = (int) $now->format( 'Y' );
	$tz  = $now->getTimezone();
	foreach ( array( "$y-01-01", "$y-" . WS_SEASON_END, "$y-" . WS_SEASON_START, "$y-12-27", ( $y + 1 ) . '-01-01' ) as $d ) {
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
			'auto' => __( 'Automatic: 7 December until 7 January, 00:00 CET', 'ws-chapters' ),
			'on'   => __( 'Always on', 'ws-chapters' ),
			'off'  => __( 'Off', 'ws-chapters' ),
		);
		echo '<select id="ws_season_greeting" name="ws_season_greeting">';
		foreach ( $choices as $k => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $mode, $k, false ), esc_html( $label ) );
		}
		echo '</select><p class="description">' . esc_html__( 'The top of the home page shows a Christmas and New Year greeting instead of the usual title, and every page gets lights under the menu and falling snow.', 'ws-chapters' ) . '</p>';
	}, 'general' );
} );

// Clear the page cache when the greeting starts, ends or the setting changes.
function ws_season_state() {
	return ws_season_active() ? ws_season_phase() : '0';
}
add_action( 'update_option_ws_season_greeting', function () {
	update_option( 'ws_season_state', ws_season_state(), false );
	if ( function_exists( 'ws_purge_page_cache' ) ) {
		ws_purge_page_cache();
	}
} );
add_action( 'ws_season_check', function () {
	$now = ws_season_state();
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
	$phase = ws_season_phase();
	if ( 'christmas' === $phase ) {
		/* translators: %d: the year of this Christmas, e.g. 2026. */
		$eyebrow = sprintf( __( 'Christmas %d', 'ws-chapters' ), $year - 1 );
		$title   = __( 'Merry Christmas', 'ws-chapters' );
		$lead    = __( 'To every brother, sister and family across our European chapters: peace at home, warmth at the table and safe roads this Christmas.', 'ws-chapters' );
	} elseif ( 'eve' === $phase ) {
		$eyebrow = ( $year - 1 ) . ' – ' . $year;
		/* translators: %d: the new year, e.g. 2027. */
		$title = sprintf( __( 'Ride safe into %d', 'ws-chapters' ), $year );
		$lead  = __( 'Thank you for a year on the road together. However you see the old year out, get home safe. See you at the first ride of the new one.', 'ws-chapters' );
	} else {
		$eyebrow = (string) $year;
		/* translators: %d: the new year, e.g. 2027. */
		$title = sprintf( __( 'Happy New Year %d', 'ws-chapters' ), $year );
		$lead  = __( 'A new year, new roads, the same brotherhood. Health, good company and many safe miles to every brother, sister and family.', 'ws-chapters' );
	}
	return '<section class="alignfull ws-season ws-season--' . esc_attr( $phase ) . '" aria-labelledby="ws-season-title">'
		. '<div class="ws-season__inner">'
		. '<p class="ws-season__eyebrow">Widows Sons Europe · ' . esc_html( $eyebrow ) . '</p>'
		. '<h1 class="ws-season__title" id="ws-season-title">' . esc_html( $title ) . '</h1>'
		. '<p class="ws-season__lead">' . esc_html( $lead ) . '</p>'
		. '<p class="ws-season__buttons"><a class="ws-btn-gold" href="' . esc_url( get_post_type_archive_link( 'ws_event' ) ) . '">' . esc_html__( 'Holiday rides & events', 'ws-chapters' ) . '</a>'
		. '<a class="ws-btn-ghost" href="' . esc_url( get_post_type_archive_link( 'ws_chapter' ) ) . '">' . esc_html__( 'Find your chapter', 'ws-chapters' ) . '</a></p>'
		. '</div></section>';
}, 10, 2 );

// Lights under the menu and falling snow on every page (the script decides whether it is the season).
add_action( 'wp_enqueue_scripts', function () {
	if ( 'off' === ws_season_mode() ) {
		return;
	}
	$dir = plugin_dir_path( __DIR__ );
	$url = plugin_dir_url( __DIR__ );
	wp_enqueue_script( 'ws-season', $url . 'assets/ws-season.js', array(), filemtime( $dir . 'assets/ws-season.js' ), array( 'strategy' => 'defer', 'in_footer' => true ) );
	wp_localize_script( 'ws-season', 'wsSeason', array(
		'mode'  => ws_season_mode(),
		'start' => WS_SEASON_START,
		'end'   => WS_SEASON_END,
		'img'   => $url . 'assets/',
	) );
} );
