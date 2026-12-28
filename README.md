# Admin Theme

Dark theme for wp-admin and the block editor. The CSS in `assets/build/` is generated from WordPress 7.2.

## Themes

Go to **Settings → Admin Theme** to activate, edit, duplicate and create themes. The active theme applies to
users who have not chosen one in their profile, or to everyone if the option that makes it mandatory is on.
"WordPress default" leaves the original dashboard as is. Modified built-in themes can be restored to their original.

To add a built-in theme from code:

```php
add_filter( 'admin_theme_presets', function ( $presets ) {
  $presets['company'] = [
    'name'   => 'Company',
    'colors' => [ 'canvas' => '#101820', 'surface' => '#182430', 'accent' => '#c8102e' ],
  ];
  return $presets;
} );
```

Colors you leave out use the defaults. The available keys are in `colors.php`.

## Excluding a screen

```php
add_filter( 'admin_theme_is_active', function ( $active, $screen ) {
  return $screen && 'toplevel_page_my-plugin' === $screen->id ? false : $active;
}, 10, 2 );
```

## Multisite

The plugin can be activated on the whole network or on single sites. Each site has its own themes, active theme and
"mandatory" option, managed by its administrators. Users choose a theme for each site, while automatic, light or dark
applies everywhere. Uninstalling the plugin removes its data from every site.

## After a major WordPress update

```
php tools/build.php /path/to/wordpress
```

This regenerates the CSS from the stylesheets of the installed version. Then increase `VERSION` in `admin-theme.php`
to refresh browser caches.

## Translations

The strings in the code are in English. The `languages/` folder has the translations for Italian (`it_IT`), French (`fr_FR`),
Spanish (`es_ES`), Portuguese (`pt_PT`, `pt_BR`), German (`de_DE`), Russian (`ru_RU`), Arabic (`ar`), Hindi (`hi_IN`),
Simplified Chinese (`zh_CN`) and Japanese (`ja`). For another language, copy `languages/admin-theme.pot` to `languages/admin-theme-<locale>.po`, translate it and compile it.
For example, for Italian:

```
msgfmt --check -o languages/admin-theme-it_IT.mo languages/admin-theme-it_IT.po
```
