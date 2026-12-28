<?php
/**
 * Themes: built-in ones, custom ones and the active theme.
 *
 * @package AdminTheme
 */

declare( strict_types=1 );

namespace AdminTheme;

defined( 'ABSPATH' ) || exit;

const THEMES_OPTION = 'admin_theme_themes';
const DEFAULT_THEME = 'grafite';

/**
 * User option with the chosen theme. Themes belong to a site, so in a network each site has its own choice;
 * a value without the site prefix, saved by pre-release versions, is still read when the site has none.
 */
const THEME_META = 'admin_theme_theme';

/** Marks that the Admin Dark data has already been moved. */
const MIGRATED_OPTION = 'admin_theme_migrated';

/** Not a dark theme: leaves the dashboard as WordPress draws it. */
const WORDPRESS_THEME = 'wordpress';

/**
 * Built-in themes. Omitted colors use the defaults from color_groups().
 *
 * @return array<string, array{name: string, colors: array<string, string>}>
 */
function presets(): array {
  $presets = [
    'grafite'   => [
      'name'   => __( 'Graphite', 'admin-theme' ),
      'colors' => [],
    ],
    'notte'     => [
      'name'   => __( 'Night', 'admin-theme' ),
      'colors' => [
        'canvas'      => '#0e1525',
        'surface'     => '#172033',
        'border'      => '#2f3e5c',
        'text'        => '#e3e9f4',
        'muted'       => '#a3b1ca',
        'link'        => '#8ab8ff',
        'link_hover'  => '#d3e4ff',
        'field_bg'    => '#0e1525',
        'field_text'  => '#f2f6ff',
        'accent'      => '#3a66d4',
        'menu_bg'     => '#0a101d',
        'menu_text'   => '#d5deee',
        'menu_active' => '#3a66d4',
      ],
    ],
    'bosco'     => [
      'name'   => __( 'Forest', 'admin-theme' ),
      'colors' => [
        'canvas'      => '#0f1a17',
        'surface'     => '#16241f',
        'border'      => '#2f4a40',
        'text'        => '#e2ebe6',
        'muted'       => '#a2b8ae',
        'link'        => '#7fd6b0',
        'link_hover'  => '#ffd479',
        'field_bg'    => '#0b1411',
        'field_text'  => '#f3faf6',
        'accent'      => '#e0a93b',
        'menu_bg'     => '#0b1411',
        'menu_text'   => '#cfe5db',
        'menu_active' => '#2f7d5e',
      ],
    ],
    'espresso'  => [
      'name'   => __( 'Espresso', 'admin-theme' ),
      'colors' => [
        'canvas'      => '#1b1613',
        'surface'     => '#27201b',
        'border'      => '#4a3d33',
        'text'        => '#efe6dd',
        'muted'       => '#bfae9f',
        'link'        => '#f0b27a',
        'link_hover'  => '#ffdcb8',
        'field_bg'    => '#1b1613',
        'field_text'  => '#fbf5ef',
        'accent'      => '#a85526',
        'menu_bg'     => '#14100d',
        'menu_text'   => '#e6d9cc',
        'menu_active' => '#a85526',
      ],
    ],
    'contrasto' => [
      'name'   => __( 'High contrast', 'admin-theme' ),
      'colors' => [
        'canvas'      => '#000000',
        'surface'     => '#0a0a0a',
        'border'      => '#8a8a8a',
        'text'        => '#ffffff',
        'muted'       => '#d6d6d6',
        'link'        => '#7cc4ff',
        'link_hover'  => '#ffe45c',
        'field_bg'    => '#000000',
        'field_text'  => '#ffffff',
        'accent'      => '#ffe45c',
        'menu_bg'     => '#000000',
        'menu_text'   => '#ffffff',
        'menu_active' => '#ffe45c',
      ],
    ],
  ];

  /**
   * Allows adding or removing built-in themes.
   *
   * @param array<string, array{name: string, colors: array<string, string>}> $presets Built-in themes by id.
   */
  $filtered = apply_filters( 'admin_theme_presets', $presets );

  return sanitize_themes( $filtered );
}

/**
 * Keeps only well-formed themes: other plugins and the database can return anything.
 *
 * @param mixed $input Raw value.
 * @return array<string, array{name: string, colors: array<string, string>}> Themes by id.
 */
function sanitize_themes( mixed $input ): array {
  $themes = [];
  foreach ( is_array( $input ) ? $input : [] as $id => $theme ) {
    if ( ! is_array( $theme ) ) {
      continue;
    }
    $name = $theme['name'] ?? null;

    $themes[ (string) $id ] = [
      'name'   => is_scalar( $name ) ? (string) $name : (string) $id,
      'colors' => sanitize_colors( $theme['colors'] ?? [] ),
    ];
  }

  return $themes;
}

/**
 * Saved data: active theme, custom themes and changes to built-in themes.
 *
 * @return array{active: string, force: bool, themes: array<string, array{name: string, colors: array<string, string>}>}
 */
function stored(): array {
  $data   = get_option( THEMES_OPTION, [] );
  $data   = is_array( $data ) ? $data : [];
  $active = $data['active'] ?? null;

  return [
    'active' => is_scalar( $active ) ? (string) $active : DEFAULT_THEME,
    'force'  => ! empty( $data['force'] ),
    'themes' => sanitize_themes( $data['themes'] ?? [] ),
  ];
}

/**
 * All themes, built-in ones first.
 *
 * @return array<string, array{name: string, colors: array<string, string>, preset: bool, changed: bool}>
 */
function themes(): array {
  $saved = stored()['themes'];
  $all   = [
    WORDPRESS_THEME => [
      'name'    => __( 'WordPress default', 'admin-theme' ),
      'colors'  => [ // Only for the thumbnail: no CSS is loaded with this theme.
        'canvas'  => '#f0f0f1',
        'surface' => '#ffffff',
        'border'  => '#c3c4c7',
        'text'    => '#1d2327',
        'muted'   => '#646970',
        'link'    => '#3858e9',
      ],
      'preset'  => true,
      'changed' => false,
    ],
  ];
  unset( $saved[ WORDPRESS_THEME ] );
  foreach ( array_diff_key( presets(), $all ) as $id => $preset ) {
    $all[ $id ] = [
      'name'    => $saved[ $id ]['name'] ?? $preset['name'],
      'colors'  => $saved[ $id ]['colors'] ?? $preset['colors'],
      'preset'  => true,
      'changed' => isset( $saved[ $id ] ),
    ];
  }
  foreach ( array_diff_key( $saved, $all ) as $id => $theme ) {
    $all[ $id ] = $theme + [
      'preset'  => false,
      'changed' => false,
    ];
  }

  return $all;
}

/**
 * Id of the site's active theme; the default one if it no longer exists.
 *
 * @return string Theme id.
 */
function active_theme(): string {
  $themes = themes();
  foreach ( [ stored()['active'], DEFAULT_THEME ] as $id ) {
    if ( isset( $themes[ $id ] ) ) {
      return $id;
    }
  }

  return WORDPRESS_THEME;
}

/**
 * Whether the site theme is mandatory for everyone.
 *
 * @return bool True if users cannot choose their own theme.
 */
function is_forced(): bool {
  return stored()['force'];
}

/**
 * Theme chosen by the user in the profile of the current site; empty when using the site theme.
 *
 * @param int $user_id User id; 0 for the current user.
 * @return string Theme id, or an empty string.
 */
function user_theme( int $user_id = 0 ): string {
  $theme = get_user_option( THEME_META, $user_id );

  return is_string( $theme ) && isset( themes()[ $theme ] ) ? $theme : '';
}

/**
 * Theme to apply to the current user.
 *
 * @return string Theme id.
 */
function current_theme(): string {
  $own = is_forced() ? '' : user_theme();

  return '' !== $own ? $own : active_theme();
}

/**
 * Colors to apply: those of the current theme or, in the editor, of the theme being edited.
 *
 * @return array<string, string> Colors by key.
 */
function current_colors(): array {
  $editing = edited_theme();
  if ( $editing ) {
    return $editing['colors'];
  }
  $theme = current_theme();

  return WORDPRESS_THEME === $theme ? [] : themes()[ $theme ]['colors'];
}

add_action(
  'admin_init',
  /**
   * The plugin was previously called Admin Dark: moves the data saved under the old names, only once.
   *
   * @return void
   */
  static function (): void {
    if ( get_option( MIGRATED_OPTION ) ) {
      return;
    }

    $old = get_option( 'admin_dark_themes', null );
    if ( null !== $old ) {
      if ( false === get_option( THEMES_OPTION ) ) {
        update_option( THEMES_OPTION, $old );
      }
      delete_option( 'admin_dark_themes' );
    }

    $keys = [
      'admin_dark_mode'  => META_KEY,
      'admin_dark_theme' => THEME_META,
    ];
    foreach ( $keys as $old_key => $new_key ) {
      $users = get_users(
        [
          'blog_id'      => 0,
          'fields'       => 'ID',
          'meta_key'     => $old_key,
          'meta_compare' => 'EXISTS',
        ]
      );
      foreach ( array_map( 'intval', $users ) as $user_id ) {
        if ( $user_id < 1 ) {
          continue;
        }
        if ( ! metadata_exists( 'user', $user_id, $new_key ) ) {
          update_user_meta( $user_id, $new_key, get_user_meta( $user_id, $old_key, true ) );
        }
        delete_user_meta( $user_id, $old_key );
      }
    }

    update_option( MIGRATED_OPTION, '1' );
  },
  0
);

add_action(
  'admin_init',
  /**
   * Colors saved by the first versions of Admin Dark become a custom theme.
   *
   * @return void
   */
  static function (): void {
    $old = get_option( 'admin_dark_colors', null );
    if ( null === $old ) {
      return;
    }
    $colors = sanitize_colors( $old );
    if ( $colors && false === get_option( THEMES_OPTION ) ) {
      update_option(
        THEMES_OPTION,
        [
          'active' => 'custom-1',
          'themes' => [
            'custom-1' => [
              'name'   => __( 'My colors', 'admin-theme' ),
              'colors' => $colors,
            ],
          ],
        ]
      );
    }
    delete_option( 'admin_dark_colors' );
  },
  1
);

add_action(
  'wp_uninitialize_site',
  /**
   * When a site is deleted from the network, removes the themes that users had chosen for it.
   *
   * @param \WP_Site $site Deleted site.
   * @return void
   */
  static function ( \WP_Site $site ): void {
    /** @var \wpdb $wpdb */
    global $wpdb;

    delete_metadata( 'user', 0, $wpdb->get_blog_prefix( (int) $site->blog_id ) . THEME_META, '', true );
  }
);

add_filter(
  'admin_body_class',
  /**
   * Adds a class for each chosen color.
   *
   * @param mixed $classes Classes separated by spaces; other plugins may return any type.
   * @return string Classes separated by spaces.
   */
  static function ( mixed $classes ): string {
    $classes = is_string( $classes ) ? $classes : '';
    foreach ( array_keys( current_colors() ) as $key ) {
      $classes .= " adk-has-$key";
    }
    return $classes;
  }
);
