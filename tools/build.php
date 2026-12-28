<?php
/**
 * Regenerates assets/build/ from the CSS of a WordPress copy.
 *
 * Usage: php tools/build.php /path/to/wordpress
 *
 * Every core rule that sets colors is rewritten with the same selector, prefixed with
 * html.adk-dark. The prefix raises the specificity of all rules equally, so the original
 * order of precedence stays intact; this is why unchanged rules are rewritten too.
 */

declare( strict_types=1 );

if ( 'cli' !== PHP_SAPI ) {
  exit;
}

const SCOPE = 'html.adk-dark';

$root = rtrim( $argv[1] ?? '', '/' );
if ( ! is_file( "$root/wp-includes/version.php" ) ) {
  fwrite( STDERR, "Usage: php tools/build.php /path/to/wordpress\n" );
  exit( 1 );
}
require "$root/wp-includes/version.php";

/**
 * Splits a string on a separator, ignoring those inside brackets and quotes.
 *
 * @param string $text      Text to split.
 * @param string $separator Separator, one character.
 * @return list<string> Non-empty parts, trimmed.
 */
function split_top( string $text, string $separator ): array {
  $parts = [];
  $depth = 0;
  $quote = '';
  $part  = '';
  for ( $i = 0, $n = strlen( $text ); $i < $n; $i++ ) {
    $c = $text[ $i ];
    if ( '\\' === $c ) {
      $part .= $c . ( $text[ ++$i ] ?? '' );
      continue;
    }
    if ( $quote ) {
      $quote = $c === $quote ? '' : $quote;
    } elseif ( '"' === $c || "'" === $c ) {
      $quote = $c;
    } elseif ( '(' === $c || '[' === $c ) {
      ++$depth;
    } elseif ( ')' === $c || ']' === $c ) {
      --$depth;
    } elseif ( $c === $separator && 0 === $depth ) {
      $parts[] = trim( $part );
      $part    = '';
      continue;
    }
    $part .= $c;
  }
  $parts[] = trim( $part );

  return array_values( array_filter( $parts, static fn( string $p ): bool => '' !== $p ) );
}

/**
 * Splits a stylesheet into [prelude, body] pairs.
 *
 * @param string $css Stylesheet without comments.
 * @return list<array{string, string}> Pairs in source order.
 */
function blocks( string $css ): array {
  $out     = [];
  $prelude = '';
  $body    = '';
  $depth   = 0;
  $quote   = '';
  $paren   = 0;
  for ( $i = 0, $n = strlen( $css ); $i < $n; $i++ ) {
    $c   = $css[ $i ];
    $add = $c;
    if ( '\\' === $c ) {
      $add .= $css[ ++$i ] ?? '';
    } elseif ( $quote ) {
      $quote = $c === $quote ? '' : $quote;
    } elseif ( '"' === $c || "'" === $c ) {
      $quote = $c;
    } elseif ( '(' === $c ) {
      ++$paren;
    } elseif ( ')' === $c ) {
      --$paren;
    } elseif ( 0 === $paren && '{' === $c && 1 === ++$depth ) {
      continue;
    } elseif ( 0 === $paren && '}' === $c && 0 === --$depth ) {
      $out[]   = [ trim( $prelude ), $body ];
      $prelude = '';
      $body    = '';
      continue;
    } elseif ( 0 === $paren && ';' === $c && 0 === $depth ) {
      $prelude = ''; // @charset, @import.
      continue;
    }
    if ( $depth ) {
      $body .= $add;
    } else {
      $prelude .= $add;
    }
  }

  return $out;
}

/**
 * Parses a color into [r, g, b, alpha], or null.
 *
 * @param string $text CSS color.
 * @return array{int, int, int, float}|null Channels from 0 to 255 and alpha from 0 to 1.
 */
function parse_color( string $text ): ?array {
  $text  = strtolower( $text );
  $named = [ 'white' => '#fff', 'black' => '#000', 'red' => '#f00', 'gray' => '#808080', 'green' => '#008000', 'blue' => '#00f' ];
  $text  = $named[ $text ] ?? $text;
  if ( preg_match( '/^#([0-9a-f]{3,8})$/', $text, $m ) ) {
    $h = $m[1];
    if ( strlen( $h ) < 5 ) {
      $h = implode( '', array_map( static fn( string $x ): string => $x . $x, str_split( $h ) ) );
    }
    if ( 6 !== strlen( $h ) && 8 !== strlen( $h ) ) {
      return null;
    }
    $v = array_map( static fn( string $x ): int => (int) hexdec( $x ), str_split( $h, 2 ) );
    return [ $v[0], $v[1], $v[2], isset( $v[3] ) ? (float) ( $v[3] / 255 ) : 1.0 ];
  }
  if ( ! preg_match( '/^(rgb|hsl)a?\(([^()]+)\)$/', $text, $m ) ) {
    return null;
  }
  $v = preg_split( '/[\s,\/]+/', trim( $m[2] ) );
  if ( ! $v || count( $v ) < 3 || array_filter( $v, static fn( string $x ): bool => ! preg_match( '/^-?[\d.]+(%|deg)?$/', $x ) ) ) {
    return null;
  }
  $alpha = isset( $v[3] ) ? (float) $v[3] / ( str_ends_with( $v[3], '%' ) ? 100 : 1 ) : 1.0;
  if ( 'rgb' === $m[1] ) {
    $rgb = array_map( static fn( string $x ): int => (int) round( (float) $x * ( str_ends_with( $x, '%' ) ? 2.55 : 1 ) ), array_slice( $v, 0, 3 ) );
    return [ $rgb[0], $rgb[1], $rgb[2], $alpha ];
  }
  $l   = (float) $v[2] / 100;
  $amp = (float) $v[1] / 100 * min( $l, 1 - $l );
  /**
   * HSL to RGB conversion for one channel.
   *
   * @param int $n Channel offset: 0 red, 8 green, 4 blue.
   * @return int Channel, from 0 to 255.
   */
  $f   = static function ( int $n ) use ( $v, $l, $amp ): int {
    $k = fmod( $n + (float) $v[0] / 30, 12 );
    return (int) round( 255 * ( $l - $amp * max( -1, min( $k - 3, 9 - $k, 1 ) ) ) );
  };

  return [ $f( 0 ), $f( 8 ), $f( 4 ), $alpha ];
}

/**
 * Hue of a color that is not gray.
 *
 * @param int $r Red, from 0 to 255.
 * @param int $g Green, from 0 to 255.
 * @param int $b Blue, from 0 to 255.
 * @return float Hue in degrees, from 0 to 360.
 */
function hue( int $r, int $g, int $b ): float {
  $max = max( $r, $g, $b );
  $d   = $max - min( $r, $g, $b );
  $h   = match ( $max ) {
    $r      => fmod( ( $g - $b ) / $d + 6, 6 ),
    $g      => ( $b - $r ) / $d + 2,
    default => ( $r - $g ) / $d + 4,
  };

  return round( $h * 60 );
}

/**
 * Converts a color according to its role: bg, text, border or shadow.
 *
 * @param string $source CSS color.
 * @param string $role   Role of the color: bg, text, border or shadow.
 * @return string Converted color, or the original one if it needs no change.
 */
function convert( string $source, string $role ): string {
  $color = parse_color( $source );
  if ( ! $color || 0.0 === $color[3] ) {
    return $source;
  }
  [ $r, $g, $b, $a ] = $color;
  $light   = ( max( $r, $g, $b ) + min( $r, $g, $b ) ) / 510;
  $neutral = max( $r, $g, $b ) - min( $r, $g, $b ) <= 14;

  if ( $a < 1 ) {
    if ( ! $neutral ) {
      return $source;
    }
    $alpha = round( $a, 3 );
    if ( 'bg' === $role ) {
      return match ( true ) {
        $light > 0.6                => "rgba(33,36,41,$alpha)",
        $light < 0.4 && $a <= 0.2   => "rgba(255,255,255,$alpha)",
        default                     => $source,
      };
    }
    return 'shadow' !== $role && $light < 0.4 ? "rgba(255,255,255,$alpha)" : $source;
  }

  if ( $neutral ) {
    $name = match ( $role ) {
      'bg'    => match ( true ) {
        $light >= 0.985 => 'surface',
        $light >= 0.9   => 'raised',
        $light >= 0.65  => 'raised-2',
        default         => null,
      },
      'text'  => match ( true ) {
        $light < 0.35 => 'text',
        $light < 0.56 => 'muted',
        $light < 0.72 => 'faint',
        default       => null,
      },
      default => match ( true ) {
        $light >= 0.985 => 'surface',
        $light >= 0.7   => 'border',
        $light >= 0.25  => 'border-strong',
        default         => 'shadow' === $role ? null : 'text',
      },
    };
    return $name ? "var(--adk-$name)" : $source;
  }

  $h = hue( $r, $g, $b );

  return match ( true ) {
    'bg' === $role && $light > 0.8         => "hsl($h 32% 18%)",
    'text' === $role && $light < 0.72 && $h >= 190 && $h <= 245 => 'var(--adk-link)', // Link blue.
    'text' === $role && $light < 0.7       => "hsl($h 85% 74%)",
    in_array( $role, [ 'border', 'shadow' ], true ) && $light > 0.8  => "hsl($h 35% 36%)",
    in_array( $role, [ 'border', 'shadow' ], true ) && $light < 0.35 => "hsl($h 60% 60%)",
    default                                => $source,
  };
}

/**
 * preg_replace() that stops the script on error, instead of returning null.
 *
 * @param string $pattern     Regular expression.
 * @param string $replacement Replacement.
 * @param string $subject     Text to change.
 * @return string Changed text.
 */
function replace( string $pattern, string $replacement, string $subject ): string {
  return preg_replace( $pattern, $replacement, $subject ) ?? throw new RuntimeException( preg_last_error_msg() );
}

/**
 * Converts all colors in a value, skipping url() and the variables already handled by the tokens.
 *
 * @param string $value Property value.
 * @param string $role  Role of the color: bg, text, border or shadow.
 * @return string Converted value.
 */
function convert_value( string $value, string $role ): string {
  if ( 'bg' !== $role ) {
    $value = replace( '/var\(--wp-admin-theme-color(?:-darker-[12]0)?(?:\s*,\s*#[0-9a-f]+)?\)/i', 'var(--adk-link)', $value );
    $value = replace( '/var\(--wp-components-color-accent(?:-darker-[12]0)?(?:\s*,\s*(?:var\(--adk-link\)|#[0-9a-f]+))?\)/i', 'var(--adk-link)', $value );
  }

  $converted = preg_replace_callback(
    '/url\((?:"[^"]*"|\'[^\']*\'|[^)]*)\)|(?:rgb|hsl)a?\([^()]*\)|#[0-9a-f]{3,8}\b|(?<![\w-])(?:white|black|red|gray|green|blue)(?![\w-])/i',
    static fn( array $m ): string => convert( $m[0], $role ),
    $value
  );

  return $converted ?? throw new RuntimeException( preg_last_error_msg() );
}

/**
 * Returns only the color of a shorthand property, or null.
 *
 * @param string $value Property value.
 * @return string|null CSS color.
 */
function pick_color( string $value ): ?string {
  foreach ( split_top( replace( '/\s+/', ' ', $value ), ' ' ) as $part ) {
    if ( parse_color( $part ) || preg_match( '/^(var\(--[\w-]*color|(?:rgb|hsl)a?\(|transparent$|currentcolor$|inherit$)/i', $part ) ) {
      return $part;
    }
  }

  return null;
}

/**
 * Rewrites a declaration keeping only the color.
 *
 * @param string $text Declaration, as "property: value".
 * @return list<string> Converted declarations; empty if there are no colors.
 */
function declaration( string $text ): array {
  $pair      = explode( ':', $text, 2 );
  $property  = strtolower( trim( $pair[0] ) );
  // Logical sides: in right-to-left languages core mirrors its borders, and the color must follow them.
  $property  = str_replace( [ 'border-left', 'border-right' ], [ 'border-inline-start', 'border-inline-end' ], $property );
  $value     = $pair[1] ?? '';
  $important = (bool) preg_match( '/!\s*important\s*$/i', $value );
  $value     = trim( replace( '/!\s*important\s*$/i', '', $value ) );
  $end       = $important ? '!important' : '';
  /**
   * Builds the converted declaration.
   *
   * @param string $p    Property.
   * @param string $v    Value.
   * @param string $role Role of the color: bg, text, border or shadow.
   * @return list<string> Declaration.
   */
  $make      = static fn( string $p, string $v, string $role ): array => [ "$p:" . convert_value( $v, $role ) . $end ];

  if ( '' === $value || str_starts_with( $property, '--' ) ) {
    return [];
  }
  if ( in_array( $property, [ 'color', 'fill', 'stroke', 'caret-color', 'text-decoration-color' ], true ) ) {
    return $make( $property, $value, 'text' );
  }
  if ( 'background-color' === $property ) {
    return $make( $property, $value, 'bg' );
  }
  if ( 'background' === $property ) {
    $out = $make( 'background-color', pick_color( $value ) ?? 'transparent', 'bg' );
    if ( str_contains( $value, 'gradient(' ) && ! str_contains( $value, 'url(' ) && 1 === count( split_top( $value, ' ' ) ) ) {
      $out = array_merge( $out, $make( 'background-image', $value, 'bg' ) );
    }
    return $out;
  }
  if ( 'background-image' === $property && str_contains( $value, 'gradient(' ) ) {
    return $make( $property, $value, 'bg' );
  }
  if ( 'box-shadow' === $property ) {
    return $make( $property, $value, 'shadow' );
  }
  if ( preg_match( '/^(border|outline)(-[a-z-]+)?-color$/', $property ) ) {
    return $make( $property, $value, 'border' );
  }
  if ( preg_match( '/^(outline|border(-(top|right|bottom|left|block|inline)(-(start|end))?)?)$/', $property ) ) {
    $color = pick_color( $value );
    return $color ? $make( "$property-color", $color, 'border' ) : [];
  }

  return [];
}

/**
 * Adds the prefix to a selector; null if it must be ignored.
 *
 * @param string $selector Selector.
 * @return string|null Selector with the prefix.
 */
function scope( string $selector ): ?string {
  if ( preg_match( '/editor-styles-wrapper|#adminmenu|#wpadminbar|#collapse-|^:root|^html$|:host/', $selector ) ) {
    return null; // Site content and menus: left as they are.
  }
  if ( preg_match( '/^html(?=[.\s:\[#])/', $selector ) ) {
    return SCOPE . substr( $selector, 4 );
  }

  return SCOPE . ' ' . $selector;
}

/**
 * Rewrites a stylesheet keeping only the converted colors.
 *
 * @param string $css Stylesheet without comments.
 * @return string Converted CSS.
 */
function transform( string $css ): string {
  $out = '';
  foreach ( blocks( $css ) as [ $prelude, $body ] ) {
    if ( str_starts_with( $prelude, '@' ) ) {
      if ( preg_match( '/^@(media|supports|container|layer)\b/', $prelude ) && ! preg_match( '/^@media\s+print/', $prelude ) ) {
        $inner = transform( $body );
        $out  .= '' === $inner ? '' : "$prelude{\n$inner}\n";
      }
      continue;
    }
    $rules = [];
    foreach ( split_top( $body, ';' ) as $text ) {
      $rules = array_merge( $rules, declaration( $text ) );
    }
    $selectors = array_filter( array_map( scope( ... ), split_top( replace( '/\s+/', ' ', $prelude ), ',' ) ) );
    if ( ! array_filter( $selectors, static fn( string $x ): bool => ! preg_match( '/:(hover|active|focus)/', $x ) ) ) {
      $rules = array_map( static fn( string $rule ): string => replace( '/^((?:color|fill|stroke):.*)var\(--adk-link\)/', '$1var(--adk-link-hover)', $rule ), $rules );
    }
    if ( $rules && $selectors ) {
      $out .= implode( ',', $selectors ) . '{' . implode( ';', $rules ) . "}\n";
    }
  }

  return $out;
}

/**
 * Reads a stylesheet without its comments.
 *
 * @param string $file File path.
 * @return string CSS, or an empty string if the file is missing.
 */
function read_css( string $file ): string {
  if ( ! is_file( $file ) ) {
    fwrite( STDERR, "Missing, skipping: $file\n" );
    return '';
  }

  $css = file_get_contents( $file );
  if ( false === $css ) {
    throw new RuntimeException( "Cannot read $file" );
  }

  return replace( '#/\*.*?\*/#s', '', $css );
}

/**
 * Writes a file in assets/build/.
 *
 * @param string $name File name, without extension.
 * @param string $css  Rules to write.
 * @return void
 */
function write_css( string $name, string $css ): void {
  global $wp_version;
  $version = is_string( $wp_version ) ? $wp_version : 'unknown';
  $file    = dirname( __DIR__ ) . "/assets/build/$name.css";
  $content = "/* Generated by tools/build.php with WordPress $version. Do not edit by hand. */\n@media screen{\n$css}\n";
  if ( false === file_put_contents( $file, $content ) ) {
    throw new RuntimeException( "Cannot write $file" );
  }
  printf( "%-28s %6.1f KB\n", basename( $file ), strlen( $content ) / 1024 );
}

$admin = array_map(
  static fn( string $n ): string => "wp-admin/css/$n.css",
  [ 'common', 'forms', 'dashboard', 'list-tables', 'edit', 'revisions', 'media', 'themes', 'about', 'nav-menus', 'widgets', 'site-icon', 'site-health', 'code-editor', 'color-picker', 'wp-tooltip' ]
);
$admin = array_merge(
  $admin,
  [
    'wp-includes/css/buttons.css',
    'wp-includes/css/editor.css',
    'wp-includes/css/media-views.css',
    'wp-includes/css/jquery-ui-dialog.css',
    'wp-includes/css/wp-pointer.css',
    'wp-includes/css/wp-auth-check.css',
    'wp-includes/js/thickbox/thickbox.css',
    'wp-includes/js/codemirror/codemirror.min.css',
    'wp-includes/js/tinymce/skins/lightgray/skin.min.css',
  ]
);
$blocks = array_map(
  static fn( string $n ): string => "wp-includes/css/dist/$n/style.css",
  [ 'components', 'preferences', 'block-editor', 'patterns', 'media-utils', 'editor', 'commands', 'block-directory', 'widgets', 'edit-post', 'edit-widgets', 'edit-site' ]
);

foreach ( [ 'admin' => $admin, 'blocks' => $blocks ] as $name => $files ) {
  write_css( $name, implode( '', array_map( static fn( string $f ): string => transform( read_css( "$root/$f" ) ), $files ) ) );
}
foreach ( glob( "$root/wp-admin/css/colors/*/colors.css" ) ?: [] as $file ) {
  write_css( 'scheme-' . basename( dirname( $file ) ), transform( read_css( $file ) ) );
}

// Design system tokens: !important because the editor also sets them inline.
$tokens     = '';
$tokens_map = [];
preg_match_all( '/(--wpds-color-([a-z]+)-[a-z0-9-]+)\s*:\s*([^;}]+)/', read_css( "$root/wp-includes/css/dist/theme/design-tokens.css" ), $found, PREG_SET_ORDER );
foreach ( $found as $token ) {
  $role = match ( $token[2] ) {
    'background' => 'bg',
    'foreground' => 'text',
    default      => 'border',
  };
  $tokens_map[ $token[1] ] = convert_value( trim( $token[3] ), $role );
}
foreach ( $tokens_map as $name => $value ) {
  $tokens .= "$name:$value!important;\n";
}
write_css( 'tokens', SCOPE . ',' . SCOPE . " [style*=\"--wpds-color\"]{\n$tokens}\n" );
