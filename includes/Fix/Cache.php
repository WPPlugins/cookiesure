<?php
/**
 * Clears page caches after a fix changes what pages contain.
 *
 * @package CookieSure
 */

namespace CookieSure\Fix;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Without this, cache plugins keep serving pages with the old Google links.
 */
final class Cache {

	/**
	 * Purges the common page caches that are active.
	 */
	public static function purge() {
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache own purge hook.
		do_action( 'breeze_clear_all_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Breeze own purge hook.
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
		if ( class_exists( '\\FlyingPress\\Purge' ) && method_exists( '\\FlyingPress\\Purge', 'purge_everything' ) ) {
			\FlyingPress\Purge::purge_everything();
		}
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache( true );
		}
	}
}
