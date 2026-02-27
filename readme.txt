=== KeyWP Filter ===
Contributors: keywp
Tags: woocommerce, product filter, ajax, faceted search, shortcode
Requires at least: 6.6
Tested up to: 6.9
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Advanced WooCommerce product filters with AJAX, URL state, and a visual filter builder.

== Description ==

KeyWP Filter helps customers find products faster on WooCommerce shop, category, tag, and search archives.

Lite features included now:
- Visual filter builder (drag & drop, accordion rows, duplicate/remove)
- Price filter:
  - Min/Max inputs
  - Range slider (Ion.RangeSlider)
- Taxonomy filter:
  - Dropdown or list mode
  - Optional search
  - Hidden terms support
  - Multiple taxonomy filter blocks
- Toggle filters:
  - Only On Sale
  - Only In Stock
- Sort filter (frontend sorting select)
- Taxonomy relation control (AND / OR)
- AJAX filtering (optional on/off)
- Filter on click mode (optional on/off)
- Custom Apply button text
- Results count display (optional on/off)
- URL state support (shareable filter URLs)
- Shortcode: `[keywp_filter]`
- Gutenberg block: `KeyWP Product Filter`
- Elementor widget: `KeyWP Product Filter`
- Classic widget support
- Dependency check for WooCommerce on activation
- Debug page and diagnostic export

Pro version (separate plugin) is planned to add more advanced conditions, templates, analytics, import/export, and integrations.

Third-party libraries bundled in this plugin:
- Ion.RangeSlider (v2.3.1), MIT License
  - Source: https://github.com/IonDen/ion.rangeSlider
  - Local files: `assets/vendor/ion-rangeslider/ion.rangeSlider.min.js`, `assets/vendor/ion-rangeslider/ion.rangeSlider.min.css`
- Pickr (v1.8.2), MIT License
  - Source: https://github.com/simonwep/pickr
  - Local files: `assets/vendor/pickr/pickr.min.js`, `assets/vendor/pickr/themes/monolith.min.css`

License and attribution details are documented in `THIRD-PARTY-LICENSES.txt`.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`.
2. Activate **KeyWP Filter** from the Plugins screen.
3. Make sure WooCommerce is active.
4. Open **KeyWP Filter** in admin and build your filters.
5. Place `[keywp_filter]` in a sidebar/content area, or use the widget.

== Frequently Asked Questions ==

= Does it work without WooCommerce? =
No. WooCommerce must be installed and active.

= Can I disable AJAX and use normal page reload filtering? =
Yes. Use **Enable AJAX Filtering** in Settings.

= Can filters apply automatically without clicking Apply? =
Yes. Enable **Filter On Click** in Settings.

= Can I remove plugin data on uninstall? =
Yes. Enable **Cleanup On Uninstall** in Settings.

= Which pages are supported? =
Shop archive, product category, product tag, and product search pages.

== Screenshots ==

1. Frontend filter UI on shop page
2. Filter builder in admin
3. Settings tab (UI and behavior controls)

== Changelog ==

= 1.0.0 =
- Initial public baseline
- Visual filter builder
- Price, taxonomy, on-sale, in-stock, and sort filters
- AJAX filtering + non-AJAX mode
- URL state handling
- Shortcode and widget output
- Settings for behavior and UI
- Debug and diagnostic tools

== Upgrade Notice ==

= 1.0.0 =
Initial stable production release.
