<?php
/**
 * Editable colors of a theme and the CSS derived from them.
 *
 * @package AdminTheme
 */

declare( strict_types=1 );

namespace AdminTheme;

defined( 'ABSPATH' ) || exit;

/**
 * Editable colors. Empty "default": the color follows the scheme chosen in the profile.
 * "on" is the background the contrast is measured against.
 *
 * @return array<string, array<string, array{label: string, default: string, on?: string, help?: string}>>
 */
function color_groups(): array {
  return [
    __( 'Backgrounds', 'admin-theme' ) => [
      'canvas'  => [ 'label' => __( 'Page background', 'admin-theme' ), 'default' => '#17191c' ],
      'surface' => [ 'label' => __( 'Panels and tables', 'admin-theme' ), 'default' => '#212429' ],
      'border'  => [ 'label' => __( 'Borders', 'admin-theme' ), 'default' => '#3d424a' ],
    ],
    __( 'Text and links', 'admin-theme' ) => [
      'text'       => [ 'label' => __( 'Main text', 'admin-theme' ), 'default' => '#e4e6e9', 'on' => 'surface' ],
      'muted'      => [ 'label' => __( 'Secondary text', 'admin-theme' ), 'default' => '#a9afb9', 'on' => 'surface', 'help' => __( 'Descriptions, dates and notes.', 'admin-theme' ) ],
      'link'       => [ 'label' => __( 'Links and list titles', 'admin-theme' ), 'default' => '', 'on' => 'surface' ],
      'link_hover' => [ 'label' => __( 'Links on hover', 'admin-theme' ), 'default' => '', 'on' => 'surface' ],
    ],
    __( 'Input fields', 'admin-theme' ) => [
      'field_bg'   => [ 'label' => __( 'Field background', 'admin-theme' ), 'default' => '#212429' ],
      'field_text' => [ 'label' => __( 'Field text', 'admin-theme' ), 'default' => '#e4e6e9', 'on' => 'field_bg' ],
    ],
    __( 'WordPress colors', 'admin-theme' ) => [
      'accent'      => [ 'label' => __( 'Primary buttons', 'admin-theme' ), 'default' => '' ],
      'menu_bg'     => [ 'label' => __( 'Menu and toolbar background', 'admin-theme' ), 'default' => '' ],
      'menu_text'   => [ 'label' => __( 'Menu and toolbar text', 'admin-theme' ), 'default' => '', 'on' => 'menu_bg' ],
      'menu_active' => [ 'label' => __( 'Active menu item', 'admin-theme' ), 'default' => '' ],
    ],
  ];
}

/**
 * Keeps only hexadecimal colors with known keys.
 *
 * @param mixed $input Raw value.
 * @return array<string, string> Colors by key, without those equal to the default.
 */
function sanitize_colors( mixed $input ): array {
  if ( ! is_array( $input ) ) {
    return [];
  }

  $clean = [];
  foreach ( array_merge( ...array_values( color_groups() ) ) as $key => $field ) {
    $color = is_string( $input[ $key ] ?? null ) ? sanitize_hex_color( trim( $input[ $key ] ) ) : '';
    if ( $color && strtolower( $color ) !== $field['default'] ) {
      $clean[ $key ] = strtolower( $color );
    }
  }

  return $clean;
}

/**
 * Splits a hexadecimal color into its channels.
 *
 * @param string $hex Color as #rgb or #rrggbb.
 * @return array{int, int, int} Red, green and blue, from 0 to 255.
 */
function rgb( string $hex ): array {
  $hex = ltrim( $hex, '#' );
  if ( 3 === strlen( $hex ) ) {
    $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
  }

  return [
    (int) hexdec( substr( $hex, 0, 2 ) ),
    (int) hexdec( substr( $hex, 2, 2 ) ),
    (int) hexdec( substr( $hex, 4, 2 ) ),
  ];
}

/**
 * White or near black: whichever reads better on the given color.
 *
 * @param string $hex Background color as #rgb or #rrggbb.
 * @return string Text color as #rrggbb.
 */
function readable_on( string $hex ): string {
  $l = array_map(
    /**
     * Linearizes an sRGB channel.
     *
     * @param int $v Channel, from 0 to 255.
     * @return float Linear value, from 0 to 1.
     */
    static function ( int $v ): float {
      $v /= 255;
      return $v <= 0.04045 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4;
    },
    rgb( $hex )
  );

  return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2] > 0.179 ? '#111111' : '#ffffff';
}

/**
 * CSS with the chosen colors. The same logic is in assets/settings.js for the preview.
 *
 * @param array<string, string> $colors Already sanitized colors.
 * @return string CSS rule, or an empty string if there are no colors.
 */
function colors_css( array $colors ): string {
  $vars = '';
  foreach ( $colors as $key => $color ) {
    $vars .= '--adk-' . str_replace( '_', '-', $key ) . ":$color;";
  }
  if ( isset( $colors['accent'] ) ) {
    $vars .= '--adk-accent-rgb:' . implode( ',', rgb( $colors['accent'] ) ) . ';--adk-on-accent:' . readable_on( $colors['accent'] ) . ';';
  }
  if ( isset( $colors['menu_active'] ) ) {
    $vars .= '--adk-on-menu-active:' . readable_on( $colors['menu_active'] ) . ';';
  }

  return $vars ? "html.adk-dark,html.adk-dark body{{$vars}}" : '';
}
