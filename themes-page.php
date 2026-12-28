<?php
/**
 * Settings > Admin Theme page: theme gallery and editor.
 *
 * @package AdminTheme
 */

declare( strict_types=1 );

namespace AdminTheme;

defined( 'ABSPATH' ) || exit;

const PAGE         = 'admin-theme';
const THEME_ACTION = 'admin_theme_theme';

/**
 * URL of the settings page.
 *
 * @param array<string, string> $args Additional parameters.
 * @return string URL, not escaped.
 */
function page_url( array $args = [] ): string {
  return add_query_arg( [ 'page' => PAGE ] + $args, admin_url( 'options-general.php' ) );
}

/**
 * Theme open in the editor, or null when elsewhere.
 *
 * @return array{id: string, name: string, colors: array<string, string>, preset: bool, changed: bool}|null
 */
function edited_theme(): ?array {
  // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read only.
  if ( ! is_admin() || PAGE !== ( $_GET['page'] ?? '' ) || ! is_string( $_GET['theme'] ?? null ) ) {
    return null;
  }
  $id     = sanitize_key( $_GET['theme'] );
  $themes = themes();
  unset( $themes[ WORDPRESS_THEME ] ); // It has no colors to edit.

  if ( 'new' === $id ) {
    $from = is_string( $_GET['from'] ?? null ) ? sanitize_key( $_GET['from'] ) : active_theme();
    $copy = isset( $_GET['from'], $themes[ $from ] );
    return [
      'id'      => 'new',
      /* translators: %s: name of the duplicated theme. */
      'name'    => $copy ? sprintf( __( '%s (copy)', 'admin-theme' ), $themes[ $from ]['name'] ) : '',
      'colors'  => $themes[ $from ]['colors'] ?? [],
      'preset'  => false,
      'changed' => false,
    ];
  }
  // phpcs:enable

  return isset( $themes[ $id ] ) ? [ 'id' => $id ] + $themes[ $id ] : null;
}

add_action(
  'admin_menu',
  /**
   * Adds the page to the Settings menu.
   *
   * @return void
   */
  static function (): void {
    add_options_page( 'Admin Theme', 'Admin Theme', 'manage_options', PAGE, __NAMESPACE__ . '\settings_page' );
  }
);

add_filter(
  'plugin_action_links_' . plugin_basename( __DIR__ . '/admin-theme.php' ),
  /**
   * Adds the link to the page in the plugin list.
   *
   * @param array<string> $links Existing links.
   * @return array<string> Links, ours first.
   */
  static function ( array $links ): array {
    array_unshift( $links, '<a href="' . esc_url( page_url() ) . '">' . esc_html__( 'Themes', 'admin-theme' ) . '</a>' );
    return $links;
  }
);

add_action(
  'admin_enqueue_scripts',
  /**
   * Loads the styles and the script of the page.
   *
   * @param string $hook Id of the current page.
   * @return void
   */
  static function ( string $hook ): void {
    $is_page = 'settings_page_' . PAGE === $hook;
    if ( $is_page || ( in_array( $hook, [ 'profile.php', 'user-edit.php' ], true ) && ! is_forced() ) ) {
      wp_enqueue_style( 'admin-theme-settings', plugins_url( 'assets/settings.css', __FILE__ ), [], VERSION );
    }
    if ( ! $is_page ) {
      return;
    }
    wp_enqueue_style( 'wp-color-picker' );
    wp_enqueue_script( 'admin-theme-settings', plugins_url( 'assets/settings.js', __FILE__ ), [ 'jquery', 'wp-color-picker' ], VERSION, [ 'in_footer' => true ] );
    wp_localize_script(
      'admin-theme-settings',
      'adminThemeSettings',
      [
        /* translators: %s: contrast ratio, for example 4.5. */
        'ok'      => __( 'Contrast %s:1, readable', 'admin-theme' ),
        /* translators: %s: contrast ratio, for example 2.1. */
        'low'     => __( 'Contrast %s:1, hard to read: at least 4.5 is needed', 'admin-theme' ),
        'confirm' => __( 'Delete this theme? This cannot be undone.', 'admin-theme' ),
      ]
    );
  }
);

add_action(
  'admin_post_' . THEME_ACTION,
  /**
   * Handles the forms of the page, then redirects.
   *
   * @return void
   */
  static function (): void {
    if ( ! current_user_can( 'manage_options' ) ) {
      wp_die( esc_html__( 'You are not allowed to edit themes.', 'admin-theme' ), '', [ 'response' => 403 ] );
    }
    check_admin_referer( THEME_ACTION );

    $do     = is_string( $_POST['do'] ?? null ) ? sanitize_key( $_POST['do'] ) : '';
    $id     = is_string( $_POST['theme'] ?? null ) ? sanitize_key( $_POST['theme'] ) : '';
    $themes = themes();
    $data   = stored();
    $data['active'] = active_theme();

    if ( 'force' === $do ) {
      $data['force'] = isset( $_POST['force'] );
      update_option( THEMES_OPTION, $data );
      wp_safe_redirect( page_url( [ 'adk' => $data['force'] ? 'forced' : 'free' ] ) );
      exit;
    }

    // The WordPress default can only be activated.
    if ( WORDPRESS_THEME === $id && 'activate' !== $do ) {
      $id = '';
    }

    if ( 'new' !== $id && ! isset( $themes[ $id ] ) ) {
      wp_safe_redirect( page_url( [ 'adk' => 'missing' ] ) );
      exit;
    }

    switch ( $do ) {
      case 'save':
      case 'save_activate':
        if ( 'new' === $id ) {
          $id = 'custom-' . strtolower( wp_generate_password( 8, false ) );
        }
        $name = is_string( $_POST['name'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
        $name = mb_substr( $name, 0, 40 );

        $data['themes'][ $id ] = [
          'name'   => '' !== $name ? $name : ( $themes[ $id ]['name'] ?? __( 'New theme', 'admin-theme' ) ),
          'colors' => sanitize_colors( wp_unslash( $_POST['colors'] ?? [] ) ),
        ];
        if ( 'save_activate' === $do ) {
          $data['active'] = $id;
        }
        $message = 'saved';
        break;

      case 'activate':
        $data['active'] = $id;
        $message        = 'activated';
        break;

      case 'remove': // Deletes a custom theme, or restores a built-in one to its original.
        unset( $data['themes'][ $id ] );
        $message = ( $themes[ $id ]['preset'] ?? false ) ? 'restored' : 'deleted';
        if ( 'deleted' === $message && $data['active'] === $id ) {
          $data['active'] = DEFAULT_THEME;
        }
        break;

      default:
        $message = 'missing';
    }

    update_option( THEMES_OPTION, $data );
    wp_safe_redirect( page_url( [ 'adk' => $message ] + ( 'save' === $do ? [ 'theme' => $id ] : [] ) ) );
    exit;
  }
);

/**
 * Opens a form with a nonce that posts to admin-post.php.
 *
 * @param string $theme            Id of the theme the form acts on.
 * @param string $attributes_class CSS classes of the form.
 * @return void
 */
function form_open( string $theme, string $attributes_class = '' ): void {
  printf( '<form method="post" action="%s" class="%s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr( $attributes_class ) );
  printf( '<input type="hidden" name="action" value="%s"><input type="hidden" name="theme" value="%s">', esc_attr( THEME_ACTION ), esc_attr( $theme ) );
  wp_nonce_field( THEME_ACTION );
}

/**
 * Dashboard thumbnail with the theme colors.
 *
 * @param array<string, string> $colors Theme colors.
 * @return void
 */
function thumbnail( array $colors ): void {
  $c = $colors + [
    'canvas'      => '#17191c',
    'surface'     => '#212429',
    'border'      => '#3d424a',
    'text'        => '#e4e6e9',
    'muted'       => '#a9afb9',
    'link'        => '#a3b1f5',
    'accent'      => '#3858e9',
    'menu_bg'     => '#1e1e1e',
    'menu_text'   => '#ffffff',
    'menu_active' => '#3858e9',
  ];
  /**
   * Prints a rectangle.
   *
   * @param string $color Fill color.
   * @param int    $x     Left position.
   * @param int    $y     Top position.
   * @param int    $w     Width.
   * @param int    $h     Height.
   * @return int Number of bytes printed.
   */
  $bar = static fn( string $color, int $x, int $y, int $w, int $h = 4 ): int => printf( '<rect x="%d" y="%d" width="%d" height="%d" rx="1" fill="%s"/>', $x, $y, $w, $h, esc_attr( $color ) );
  echo '<svg class="adk-thumb" viewBox="0 0 240 130" aria-hidden="true" focusable="false">';
  $bar( $c['canvas'], 0, 0, 240, 130 );
  $bar( $c['menu_bg'], 0, 0, 240, 10 );
  $bar( $c['menu_bg'], 0, 0, 48, 130 );
  $bar( $c['menu_active'], 0, 32, 48, 13 );
  foreach ( [ 20, 53, 67, 81 ] as $y ) {
    $bar( $c['menu_text'], 8, $y, 26 );
  }
  $bar( readable_on( $c['menu_active'] ), 8, 36, 30 );
  $bar( $c['text'], 60, 21, 50, 6 );
  $bar( $c['accent'], 198, 18, 30, 12 );
  $bar( $c['border'], 60, 38, 168, 80 );
  $bar( $c['surface'], 61, 39, 166, 78 );
  foreach ( [ 48, 72, 96 ] as $y ) {
    $bar( $c['link'], 70, $y, 62 );
    $bar( $c['muted'], 70, $y + 9, 96, 3 );
  }
  echo '</svg>';
}

/**
 * Main page.
 *
 * @return void
 */
function settings_page(): void {
  $messages = [
    'saved'     => __( 'Theme saved.', 'admin-theme' ),
    'activated' => __( 'Theme activated.', 'admin-theme' ),
    'restored'  => __( 'Theme restored to its original colors.', 'admin-theme' ),
    'deleted'   => __( 'Theme deleted.', 'admin-theme' ),
    'forced'    => __( 'All users now use the active theme.', 'admin-theme' ),
    'free'      => __( 'Each user can now choose their own theme from their profile.', 'admin-theme' ),
    'missing'   => __( 'This theme no longer exists.', 'admin-theme' ),
  ];
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects a message.
  $message = is_string( $_GET['adk'] ?? null ) ? sanitize_key( $_GET['adk'] ) : '';
  $editing = edited_theme();

  echo '<div class="wrap">';
  if ( $editing ) {
    printf( '<h1>%s</h1>', esc_html( 'new' === $editing['id'] ? __( 'New theme', 'admin-theme' ) : sprintf( /* translators: %s: theme name. */ __( 'Edit “%s”', 'admin-theme' ), $editing['name'] ) ) );
  } else {
    printf( '<h1 class="wp-heading-inline">%s</h1> <a class="page-title-action" href="%s">%s</a><hr class="wp-header-end">', esc_html__( 'Admin Theme themes', 'admin-theme' ), esc_url( page_url( [ 'theme' => 'new' ] ) ), esc_html__( 'Create a theme', 'admin-theme' ) );
  }
  if ( isset( $messages[ $message ] ) ) {
    printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', 'missing' === $message ? 'error' : 'success', esc_html( $messages[ $message ] ) );
  }
  if ( is_active() ) {
    printf( '<div class="notice notice-warning inline" id="adk-light-notice" hidden><p>%s</p></div>', esc_html__( 'You are currently using the light appearance: to see the themes, switch to dark from the toolbar at the top.', 'admin-theme' ) );
  }

  if ( $editing ) {
    render_editor( $editing );
  } else {
    render_gallery();
  }
  echo '</div>';
}

/**
 * Theme gallery.
 *
 * @return void
 */
function render_gallery(): void {
  $active = active_theme();
  $forced = is_forced();
  $own    = $forced ? '' : user_theme();
  ?>
  <p>
    <?php
    echo esc_html(
      $forced
        ? __( 'The active theme is mandatory: it applies to all users, including administrators.', 'admin-theme' )
        : __( 'The active theme applies to all users who have not chosen one in their profile.', 'admin-theme' )
    );
    if ( '' !== $own ) {
      /* translators: %s: theme name. */
      echo ' ' . esc_html( sprintf( __( 'You are using “%s”, chosen in your profile.', 'admin-theme' ), themes()[ $own ]['name'] ) );
      printf( ' <a href="%s">%s</a>', esc_url( admin_url( 'profile.php#admin-theme' ) ), esc_html__( 'Change your choice', 'admin-theme' ) );
    }
    ?>
  </p>
  <?php form_open( '', 'adk-force' ); ?>
    <label><input type="checkbox" name="force" value="1" aria-describedby="adk-force-help" <?php checked( $forced ); ?>> <?php esc_html_e( 'Require all users to use the active theme', 'admin-theme' ); ?></label>
    <p class="description" id="adk-force-help"><?php esc_html_e( 'The theme and appearance choices disappear from the profile and the toolbar. User preferences stay saved and apply again if you turn this option off.', 'admin-theme' ); ?></p>
    <button class="button" name="do" value="force"><?php esc_html_e( 'Save option', 'admin-theme' ); ?></button>
  </form>
  <ul class="adk-themes">
    <?php foreach ( themes() as $id => $theme ) : ?>
      <?php $id = (string) $id; ?>
      <li class="adk-theme<?php echo $id === $active ? ' is-active' : ''; ?>">
        <?php thumbnail( $theme['colors'] ); ?>
        <div class="adk-theme-body">
          <h2><?php echo esc_html( $theme['name'] ); ?></h2>
          <p class="description">
            <?php
            if ( $id === $active ) {
              echo '<strong>' . esc_html__( 'Active', 'admin-theme' ) . '</strong>. ';
            }
            echo esc_html( WORDPRESS_THEME === $id ? __( 'The original dashboard, unchanged', 'admin-theme' ) : ( $theme['preset'] ? ( $theme['changed'] ? __( 'Built-in theme, modified', 'admin-theme' ) : __( 'Built-in theme', 'admin-theme' ) ) : __( 'Custom theme', 'admin-theme' ) ) );
            ?>
          </p>
          <div class="adk-actions">
            <?php if ( $id !== $active ) : ?>
              <?php form_open( $id ); ?>
                <button class="button button-primary" name="do" value="activate" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: theme name. */ __( 'Activate %s', 'admin-theme' ), $theme['name'] ) ); ?>"><?php esc_html_e( 'Activate', 'admin-theme' ); ?></button>
              </form>
            <?php endif; ?>
            <?php
            if ( WORDPRESS_THEME === $id ) {
              echo '</div></div></li>';
              continue;
            }
            ?>
            <a class="button" href="<?php echo esc_url( page_url( [ 'theme' => $id ] ) ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: theme name. */ __( 'Edit %s', 'admin-theme' ), $theme['name'] ) ); ?>"><?php esc_html_e( 'Edit', 'admin-theme' ); ?></a>
            <a class="button" href="<?php echo esc_url( page_url( [ 'theme' => 'new', 'from' => $id ] ) ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: theme name. */ __( 'Duplicate %s', 'admin-theme' ), $theme['name'] ) ); ?>"><?php esc_html_e( 'Duplicate', 'admin-theme' ); ?></a>
            <?php if ( ! $theme['preset'] || $theme['changed'] ) : ?>
              <?php form_open( $id, $theme['preset'] ? '' : 'adk-delete' ); ?>
                <button class="button-link<?php echo $theme['preset'] ? '' : ' button-link-delete'; ?>" name="do" value="remove"><?php echo esc_html( $theme['preset'] ? __( 'Restore original', 'admin-theme' ) : __( 'Delete', 'admin-theme' ) ); ?></button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php
}

/**
 * Theme editor.
 *
 * @param array{id: string, name: string, colors: array<string, string>, preset: bool, changed: bool} $theme Open theme.
 * @return void
 */
function render_editor( array $theme ): void {
  $is_active = active_theme() === $theme['id'];
  ?>
  <p><a href="<?php echo esc_url( page_url() ); ?>"><?php esc_html_e( 'Back to all themes', 'admin-theme' ); ?></a></p>
  <p><?php esc_html_e( 'This page already shows the colors of the theme you are editing. The rest of the dashboard changes only when you save, for those who use this theme.', 'admin-theme' ); ?></p>
  <div id="adk-editor">
    <?php form_open( $theme['id'] ); ?>
      <table class="form-table" role="presentation">
        <tr>
          <th scope="row"><label for="adk-name"><?php esc_html_e( 'Theme name', 'admin-theme' ); ?></label></th>
          <td><input type="text" class="regular-text" id="adk-name" name="name" maxlength="40" required value="<?php echo esc_attr( $theme['name'] ); ?>"></td>
        </tr>
      </table>
      <?php foreach ( color_groups() as $title => $fields ) : ?>
        <h2><?php echo esc_html( $title ); ?></h2>
        <table class="form-table" role="presentation">
          <?php foreach ( $fields as $key => $field ) : ?>
            <tr>
              <th scope="row"><label for="adk-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
              <td>
                <input type="text" class="adk-color" id="adk-<?php echo esc_attr( $key ); ?>"
                  name="colors[<?php echo esc_attr( $key ); ?>]"
                  value="<?php echo esc_attr( $theme['colors'][ $key ] ?? $field['default'] ); ?>"
                  data-key="<?php echo esc_attr( $key ); ?>"
                  data-default-color="<?php echo esc_attr( $field['default'] ); ?>"
                  data-on="<?php echo esc_attr( $field['on'] ?? '' ); ?>">
                <?php if ( isset( $field['on'] ) ) : ?>
                  <span class="adk-contrast" aria-live="polite"></span>
                <?php endif; ?>
                <?php if ( isset( $field['help'] ) || '' === $field['default'] ) : ?>
                  <p class="description"><?php echo esc_html( $field['help'] ?? __( 'If empty, it follows the color scheme chosen in the profile.', 'admin-theme' ) ); ?></p>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </table>
      <?php endforeach; ?>
      <p class="submit adk-actions">
        <button class="button button-primary" name="do" value="save"><?php esc_html_e( 'Save', 'admin-theme' ); ?></button>
        <?php if ( ! $is_active ) : ?>
          <button class="button" name="do" value="save_activate"><?php esc_html_e( 'Save and activate', 'admin-theme' ); ?></button>
        <?php endif; ?>
      </p>
    </form>
  </div>
  <?php
}
