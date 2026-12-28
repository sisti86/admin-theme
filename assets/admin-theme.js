/**
 * Mode switch in the toolbar.
 *
 * @typedef {Object} AdminThemeConfig
 * @property {string}                 url    URL of admin-ajax.php.
 * @property {string}                 action Ajax action.
 * @property {string}                 nonce  Nonce of the action.
 * @property {Record<string, string>} labels Labels by mode.
 * @property {string}                 error  Error message.
 */
( () => {
  const link = document.querySelector( '#wp-admin-bar-admin-theme > a' );
  /** @type {AdminThemeConfig|undefined} */
  const config = window.adminTheme;
  if ( ! link || ! config || ! window.adminThemeApply ) {
    return;
  }

  const label = link.querySelector( '.adk-label' );
  const order = [ 'auto', 'light', 'dark' ];

  link.setAttribute( 'role', 'button' );
  /**
   * Moves to the next mode and saves it.
   *
   * @param {MouseEvent} event Click.
   * @return {Promise<void>}
   */
  const changeMode = async ( event ) => {
    event.preventDefault();
    const current = document.documentElement.dataset.adminTheme;
    const next = order[ ( order.indexOf( current ) + 1 ) % order.length ];

    window.adminThemeApply( next );
    label.textContent = config.labels[ next ];

    try {
      const response = await fetch( config.url, {
        method: 'POST',
        credentials: 'same-origin',
        body: new URLSearchParams( { action: config.action, nonce: config.nonce, mode: next } ),
      } );
      if ( ! response.ok ) {
        throw new Error( String( response.status ) );
      }
    } catch ( error ) {
      label.textContent = config.error;
    }
  };
  link.addEventListener( 'click', changeMode );
} )();
