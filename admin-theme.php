<?php
/**
 * Plugin Name:       Admin Theme
 * Description:       Dark theme for wp-admin and the block editor, with built-in themes, custom themes and a per-user choice: automatic, light or dark.
 * Version:           1.0.0
 * Requires at least: 7.2
 * Requires PHP:      8.2
 * Author:            sisti86
 * Author URI:        https://github.com/sisti86
 * License:           GPL-2.0-or-later
 * Text Domain:       admin-theme
 * Domain Path:       /languages
 * Update URI:        false
 *
 * @package AdminTheme
 */

declare( strict_types=1 );

namespace AdminTheme;

defined( 'ABSPATH' ) || exit;

const VERSION  = '1.0.0';
const META_KEY = 'admin_theme_mode';
const ACTION   = 'admin_theme_save';

require __DIR__ . '/colors.php';
require __DIR__ . '/themes.php';
require __DIR__ . '/themes-page.php';

add_action(
  'init',
  /**
   * Loads the translations.
   *
   * @return void
   */
  static function (): void {
    load_plugin_textdomain( 'admin-theme', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
  }
);

/**
 * Available modes, with their labels.
 *
 * @return array<string, string>
 */
function modes(): array {
  return [
    'auto'  => __( 'Automatic', 'admin-theme' ),
    'light' => __( 'Light', 'admin-theme' ),
    'dark'  => __( 'Dark', 'admin-theme' ),
  ];
}

/**
 * Mode chosen by the user. Default: automatic (follows the system).
 *
 * @param int $user_id User id; 0 for the current user.
 * @return string One of the keys of modes().
 */
function user_mode( int $user_id = 0 ): string {
  $mode = get_user_meta( $user_id ?: get_current_user_id(), META_KEY, true );

  return is_string( $mode ) && isset( modes()[ $mode ] ) ? $mode : 'auto';
}

/**
 * Mode to apply: when the theme is mandatory it is always dark, the same for everyone.
 *
 * @return string One of the keys of modes().
 */
function current_mode(): string {
  return is_forced() ? 'dark' : user_mode();
}

/**
 * Allows excluding single screens, for example those of incompatible plugins.
 *
 * @return bool True if the dark theme applies to the current screen.
 */
function is_active(): bool {
  $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
  $active = WORDPRESS_THEME !== current_theme() || null !== edited_theme();

  /**
   * Filters whether the dark theme is applied to the current screen.
   *
   * @param bool            $active Whether the dark theme can be applied.
   * @param \WP_Screen|null $screen Current screen.
   */
  return (bool) apply_filters( 'admin_theme_is_active', $active, $screen );
}

add_action(
  'admin_enqueue_scripts',
  /**
   * Loads the styles and the script of the toolbar switch.
   *
   * @return void
   */
  static function (): void {
    if ( ! is_active() ) {
      return;
    }

    $files = [
      'admin-theme-tokens' => 'assets/build/tokens.css',
      'admin-theme-admin'  => 'assets/build/admin.css',
      'admin-theme-blocks' => 'assets/build/blocks.css',
    ];

    // Rules for the color scheme chosen in the profile (third-party schemes have no file).
    $scheme = get_user_option( 'admin_color' );
    $scheme = is_string( $scheme ) ? sanitize_key( $scheme ) : '';
    if ( '' !== $scheme && is_readable( __DIR__ . "/assets/build/scheme-$scheme.css" ) ) {
      $files['admin-theme-scheme'] = "assets/build/scheme-$scheme.css";
    }

    $files['admin-theme'] = 'assets/admin-theme.css';

    foreach ( $files as $handle => $file ) {
      wp_enqueue_style( $handle, plugins_url( $file, __FILE__ ), [], VERSION );
    }
    wp_add_inline_style( 'admin-theme', colors_css( current_colors() ) );

    wp_enqueue_script( 'admin-theme', plugins_url( 'assets/admin-theme.js', __FILE__ ), [], VERSION, [ 'in_footer' => true ] );
    wp_add_inline_script(
      'admin-theme',
      'window.adminTheme = ' . wp_json_encode(
        [
          'url'    => admin_url( 'admin-ajax.php' ),
          'action' => ACTION,
          'nonce'  => wp_create_nonce( ACTION ),
          'labels' => modes(),
          'error'  => __( 'Preference not saved', 'admin-theme' ),
        ],
        JSON_HEX_TAG | JSON_HEX_AMP
      ) . ';',
      'before'
    );
  },
  999
);

add_action(
  'admin_head',
  /**
   * Applies the mode in the <head>, before the page is painted: avoids the white flash.
   *
   * @return void
   */
  static function (): void {
    if ( ! is_active() ) {
      return;
    }

    wp_print_inline_script_tag(
      sprintf(
        '(function(){var r=document.documentElement,q=matchMedia("(prefers-color-scheme: dark)");' .
        'window.adminThemeApply=function(m){r.dataset.adminTheme=m;r.classList.toggle("adk-dark",m==="dark"||(m==="auto"&&q.matches));};' .
        'q.addEventListener("change",function(){adminThemeApply(r.dataset.adminTheme);});adminThemeApply(%s);})();',
        wp_json_encode( current_mode() )
      )
    );
  },
  0
);

add_action(
  'admin_bar_menu',
  /**
   * Adds the switch to the toolbar.
   *
   * @param \WP_Admin_Bar $bar Toolbar.
   * @return void
   */
  static function ( \WP_Admin_Bar $bar ): void {
    if ( ! is_admin() || is_forced() || ! is_active() ) {
      return;
    }

    $bar->add_node(
      [
        'id'     => 'admin-theme',
        'parent' => 'top-secondary',
        /* translators: %s: active mode. */
        'title'  => sprintf( esc_html__( 'Theme: %s', 'admin-theme' ), '<span class="adk-label" aria-live="polite">' . esc_html( modes()[ user_mode() ] ) . '</span>' ),
        'href'   => admin_url( 'profile.php#admin-theme' ),
        'meta'   => [ 'title' => __( 'Change theme: automatic, light, dark', 'admin-theme' ) ],
      ]
    );
  },
  5
);

add_action(
  'wp_ajax_' . ACTION,
  /**
   * Saves the mode chosen by the current user from the toolbar.
   *
   * @return void
   */
  static function (): void {
    check_ajax_referer( ACTION, 'nonce' );

    $mode = sanitize_key( wp_unslash( $_POST['mode'] ?? '' ) );
    if ( is_forced() || ! isset( modes()[ $mode ] ) ) {
      wp_send_json_error( null, 400 );
    }

    update_user_meta( get_current_user_id(), META_KEY, $mode );
    wp_send_json_success();
  }
);

/**
 * Field on the profile page.
 *
 * @param \WP_User $user User being edited.
 * @return void
 */
function profile_field( \WP_User $user ): void {
  if ( is_forced() ) {
    return; // Theme set by the administrator: nothing to choose.
  }

  $current = user_mode( $user->ID );
  $chosen  = user_theme( $user->ID );
  $themes  = themes();
  ?>
  <h2 id="admin-theme"><?php esc_html_e( 'Dashboard theme', 'admin-theme' ); ?></h2>
  <table class="form-table" role="presentation">
    <tr>
      <th scope="row"><?php esc_html_e( 'Theme', 'admin-theme' ); ?></th>
      <td>
        <fieldset>
          <legend class="screen-reader-text"><?php esc_html_e( 'Theme', 'admin-theme' ); ?></legend>
          <div class="adk-picker">
            <label class="adk-choice">
              <?php thumbnail( $themes[ active_theme() ]['colors'] ); ?>
              <span><input type="radio" name="admin_theme_theme" value="" <?php checked( $chosen, '' ); ?>>
              <?php
              /* translators: %s: name of the active site theme. */
              echo esc_html( sprintf( __( 'Site theme (currently %s)', 'admin-theme' ), $themes[ active_theme() ]['name'] ) );
              ?>
              </span>
            </label>
            <?php foreach ( $themes as $id => $theme ) : ?>
              <label class="adk-choice">
                <?php thumbnail( $theme['colors'] ); ?>
                <span><input type="radio" name="admin_theme_theme" value="<?php echo esc_attr( (string) $id ); ?>" <?php checked( $chosen, (string) $id ); ?>> <?php echo esc_html( $theme['name'] ); ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </fieldset>
      </td>
    </tr>
    <tr>
      <th scope="row"><?php esc_html_e( 'Appearance', 'admin-theme' ); ?></th>
      <td>
        <fieldset>
          <legend class="screen-reader-text"><?php esc_html_e( 'Appearance', 'admin-theme' ); ?></legend>
          <?php foreach ( modes() as $value => $label ) : ?>
            <label><input type="radio" name="admin_theme_mode" value="<?php echo esc_attr( $value ); ?>" <?php checked( $current, $value ); ?>> <?php echo esc_html( $label ); ?></label><br>
          <?php endforeach; ?>
          <p class="description"><?php esc_html_e( 'Themes color the dark appearance. Automatic follows your operating system setting. With the WordPress default, this choice has no effect.', 'admin-theme' ); ?></p>
        </fieldset>
      </td>
    </tr>
  </table>
  <?php
}
add_action( 'show_user_profile', __NAMESPACE__ . '\profile_field' );
add_action( 'edit_user_profile', __NAMESPACE__ . '\profile_field' );

/**
 * Saves the profile field.
 *
 * @param int $user_id Id of the user being saved.
 * @return void
 */
function save_profile_field( int $user_id ): void {
  if ( $user_id < 1 || is_forced() || ! current_user_can( 'edit_user', $user_id ) ) {
    return;
  }
  // The nonce is the one user-edit.php uses for its form; stops the request if it is not valid.
  check_admin_referer( 'update-user_' . $user_id );

  $mode = sanitize_key( wp_unslash( $_POST['admin_theme_mode'] ?? '' ) );
  if ( isset( modes()[ $mode ] ) ) {
    update_user_meta( $user_id, META_KEY, $mode );
  }

  if ( is_string( $_POST['admin_theme_theme'] ?? null ) ) {
    $theme = sanitize_key( $_POST['admin_theme_theme'] );
    // An empty value is saved too: it means "site theme" and hides a choice saved without the site prefix.
    if ( '' === $theme || isset( themes()[ $theme ] ) ) {
      update_user_option( $user_id, THEME_META, $theme );
    }
  }
}
add_action( 'personal_options_update', __NAMESPACE__ . '\save_profile_field' );
add_action( 'edit_user_profile_update', __NAMESPACE__ . '\save_profile_field' );
