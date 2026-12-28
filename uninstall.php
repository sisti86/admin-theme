<?php
/**
 * Removes the saved data, from every site in a network.
 *
 * @package AdminTheme
 */

declare( strict_types=1 );

namespace AdminTheme;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Removes the data of the current site.
 *
 * @return void
 */
function uninstall_site(): void {
  /** @var \wpdb $wpdb */
  global $wpdb;

  delete_option( 'admin_theme_migrated' );
  delete_option( 'admin_theme_themes' );
  delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'admin_theme_theme', '', true );
}

/**
 * Removes the data of all sites, in batches so that large networks do not run out of memory.
 *
 * @return void
 */
function uninstall_network(): void {
  $batch  = 100;
  $offset = 0;
  do {
    $sites = get_sites(
      [
        'fields'  => 'ids',
        'number'  => $batch,
        'offset'  => $offset,
        'orderby' => 'id',
      ]
    );
    foreach ( $sites as $site_id ) {
      switch_to_blog( $site_id );
      uninstall_site();
      restore_current_blog();
    }
    $offset += $batch;
  } while ( count( $sites ) === $batch );
}

if ( is_multisite() ) {
  uninstall_network();
} else {
  uninstall_site();
}

// Shared by the whole network: the mode, and the themes saved without the site prefix.
delete_metadata( 'user', 0, 'admin_theme_mode', '', true );
delete_metadata( 'user', 0, 'admin_theme_theme', '', true );
