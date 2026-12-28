/**
 * Theme gallery, live preview and contrast check. The variables are the same as in colors_css() in colors.php.
 *
 * @param {JQueryStatic} $ jQuery.
 * @return {void}
 */
jQuery( ( $ ) => {
  const root = document.documentElement;

  $( '.adk-delete' ).on( 'submit', () => window.confirm( window.adminThemeSettings.confirm ) );
  const notice = document.getElementById( 'adk-light-notice' );
  /**
   * Shows the notice only in the light appearance.
   *
   * @return {void}
   */
  const checkMode = () => {
    if ( notice ) {
      notice.hidden = root.classList.contains( 'adk-dark' );
    }
  };
  new MutationObserver( checkMode ).observe( root, { attributeFilter: [ 'class' ] } );
  checkMode();

  if ( ! document.querySelector( '.adk-color' ) ) {
    return;
  }

  // From here on the preview handles the colors: the saved ones must not remain underneath.
  document.getElementById( 'admin-theme-inline-css' )?.remove();
  const fields = $( '.adk-color' );
  const style = document.createElement( 'style' );
  document.head.append( style );

  /**
   * Splits a hexadecimal color into its channels.
   *
   * @param {string} hex Color as #rgb or #rrggbb.
   * @return {number[]} Red, green and blue, from 0 to 255.
   */
  const rgb = ( hex ) => {
    const h = hex.length === 4 ? hex.replace( /[0-9a-f]/gi, '$&$&' ) : hex;
    return [ 1, 3, 5 ].map( ( i ) => parseInt( h.slice( i, i + 2 ), 16 ) );
  };
  /**
   * Relative luminance, as defined by WCAG.
   *
   * @param {number[]} color Red, green and blue, from 0 to 255.
   * @return {number} Luminance, from 0 to 1.
   */
  const luminance = ( color ) => {
    const [ r, g, b ] = color.map( ( v ) => ( v / 255 <= 0.04045 ? v / 255 / 12.92 : ( ( v / 255 + 0.055 ) / 1.055 ) ** 2.4 ) );
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
  };
  /**
   * White or near black: whichever reads better on the given color.
   *
   * @param {string} hex Background color.
   * @return {string} Text color.
   */
  const readableOn = ( hex ) => ( luminance( rgb( hex ) ) > 0.179 ? '#111111' : '#ffffff' );

  /**
   * Updates the preview and the contrast values from the fields.
   *
   * @return {void}
   */
  const refresh = () => {
    let vars = '';
    /** @type {Record<string, string>} */
    const values = {};

    fields.each( function () {
      const key = this.dataset.key;
      const value = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test( this.value ) ? this.value : this.dataset.defaultColor;
      const custom = value && value.toLowerCase() !== this.dataset.defaultColor;
      values[ key ] = value;
      document.body.classList.toggle( 'adk-has-' + key, Boolean( custom ) );

      // The "follow the scheme" defaults recompute themselves; the others must be rewritten.
      if ( ! value || ( ! custom && key.startsWith( 'field_' ) ) ) {
        return;
      }
      vars += `--adk-${ key.replace( '_', '-' ) }:${ value };`;
      if ( key === 'accent' ) {
        vars += `--adk-accent-rgb:${ rgb( value ).join( ',' ) };--adk-on-accent:${ readableOn( value ) };`;
      }
      if ( key === 'menu_active' ) {
        vars += `--adk-on-menu-active:${ readableOn( value ) };`;
      }
    } );
    style.textContent = `html.adk-dark,html.adk-dark body{${ vars }}`;

    fields.filter( '[data-on!=""]' ).each( function () {
      const out = this.closest( 'td' ).querySelector( '.adk-contrast' );
      let background = values[ this.dataset.on ];
      if ( this.dataset.on === 'field_bg' && background === '#212429' ) {
        background = values.surface;
      }
      const color = values[ this.dataset.key ];
      if ( ! color || ! background ) {
        out.textContent = '';
        return;
      }
      const [ a, b ] = [ luminance( rgb( color ) ), luminance( rgb( background ) ) ].sort( ( x, y ) => y - x );
      const ratio = ( a + 0.05 ) / ( b + 0.05 );
      const low = ratio < 4.5;
      out.classList.toggle( 'is-low', low );
      out.textContent = window.adminThemeSettings[ low ? 'low' : 'ok' ].replace( '%s', ( Math.floor( ratio * 10 ) / 10 ).toFixed( 1 ) );
    } );
  };

  /**
   * Refreshes after the color picker has updated its field.
   *
   * @return {void}
   */
  const later = () => {
    setTimeout( refresh );
  };
  fields.wpColorPicker( { change: later, clear: later } );
  fields.on( 'input', later );
  $( '#adk-editor' ).on( 'click', '.wp-picker-default, .wp-picker-clear', later );

  refresh();
} );
