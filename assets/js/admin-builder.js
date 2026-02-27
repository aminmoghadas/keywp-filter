(function ($) {
  'use strict';
  var taxTermsMap = {};
  var adminI18n = (typeof KeywpFilterAdmin !== 'undefined' && KeywpFilterAdmin && KeywpFilterAdmin.i18n) ? KeywpFilterAdmin.i18n : {};

  function t(key, fallback) {
    if (Object.prototype.hasOwnProperty.call(adminI18n, key) && String(adminI18n[key] || '') !== '') {
      return String(adminI18n[key]);
    }
    return String(fallback || '');
  }

  function sprintf(text, value) {
    return String(text || '').replace('%d', String(value));
  }

  function switchMainTab($tab) {
    var tab = $tab.data('kpf-tab');
    $('.kpf-tabs-main .nav-tab').removeClass('nav-tab-active');
    $tab.addClass('nav-tab-active');
    $('.kpf-tab-panel').removeClass('is-active');
    $('.kpf-tab-panel[data-kpf-panel="' + tab + '"]').addClass('is-active');
  }

  function switchSubTab($tab) {
    var subtab = $tab.data('kpf-subtab');
    $('.kpf-tabs-sub .nav-tab').removeClass('nav-tab-active');
    $tab.addClass('nav-tab-active');
    $('.kpf-subpanel').removeClass('is-active');
    $('.kpf-subpanel[data-kpf-subpanel="' + subtab + '"]').addClass('is-active');
  }

  function replaceToken(template, key, value) {
    return template.split(key).join(String(value));
  }

  function buildPriceRow(index) {
    var template = $('#kpf-price-item-template').html() || '';
    if (!template) {
      return null;
    }
    template = replaceToken(template, '__INDEX__', index);
    return $(template);
  }

  function buildTaxRow(index) {
    var template = $('#kpf-tax-item-template').html() || '';
    if (!template) {
      return null;
    }
    var optionsHtml = $('#kpf-tax-options-html').val() || '';
    template = replaceToken(template, '__INDEX__', index);
    template = replaceToken(template, '__TAX_OPTIONS__', optionsHtml);
    return $(template);
  }

  function buildOnSaleRow(index) {
    var template = $('#kpf-on-sale-item-template').html() || '';
    if (!template) {
      return null;
    }
    template = replaceToken(template, '__INDEX__', index);
    return $(template);
  }

  function buildInStockRow(index) {
    var template = $('#kpf-in-stock-item-template').html() || '';
    if (!template) {
      return null;
    }
    template = replaceToken(template, '__INDEX__', index);
    return $(template);
  }

  function buildFeaturedRow(index) {
    var template = $('#kpf-featured-item-template').html() || '';
    if (!template) {
      return null;
    }
    template = replaceToken(template, '__INDEX__', index);
    return $(template);
  }

  function buildSortRow(index) {
    var template = $('#kpf-sort-item-template').html() || '';
    if (!template) {
      return null;
    }
    template = replaceToken(template, '__INDEX__', index);
    return $(template);
  }

  function buildSearchRow(index) {
    var template = $('#kpf-search-item-template').html() || '';
    if (!template) {
      return null;
    }
    template = replaceToken(template, '__INDEX__', index);
    return $(template);
  }

  function buildRatingRow(index) {
    var template = $('#kpf-rating-item-template').html() || '';
    if (!template) {
      return null;
    }
    template = replaceToken(template, '__INDEX__', index);
    return $(template);
  }

  function nextRowIndex($container) {
    var max = -1;
    $container.find('.kpf-tax-row').each(function () {
      var val = parseInt($(this).attr('data-row-index'), 10);
      if (!isNaN(val) && val > max) {
        max = val;
      }
    });
    return max + 1;
  }

  function renumberRows() {
    $('#kpf-filter-items .kpf-tax-row').each(function (idx) {
      var $row = $(this);
      var type = String($row.find('input[name*="[type]"]').val() || 'taxonomy');
      var newPrefix = 'filter_items[' + idx + ']';

      $row.attr('data-row-index', String(idx));
      $row.find('[name]').each(function () {
        var $field = $(this);
        var name = String($field.attr('name') || '');
        var updated = name.replace(/^filter_items\[\d+\]/, newPrefix);
        if (updated !== name) {
          $field.attr('name', updated);
        }
      });

      var idPrefix = 'tax_';
      if (type === 'price') {
        idPrefix = 'price_';
      } else if (type === 'on_sale') {
        idPrefix = 'onsale_';
      } else if (type === 'in_stock') {
        idPrefix = 'instock_';
      } else if (type === 'featured') {
        idPrefix = 'featured_';
      } else if (type === 'search') {
        idPrefix = 'search_';
      } else if (type === 'rating') {
        idPrefix = 'rating_';
      }
      var idValue = idPrefix + (idx + 1);
      $row.find('input[name="filter_items[' + idx + '][id]"]').val(idValue);
    });
  }

  function refreshRowTitles() {
    $('#kpf-filter-items .kpf-tax-row').each(function () {
      var $row = $(this);
      var type = $row.find('input[name*="[type]"]').val();
      if (type === 'price' || type === 'on_sale' || type === 'in_stock' || type === 'featured' || type === 'sort' || type === 'search' || type === 'rating') {
        var defaults = {
          price: t('priceRange', 'Price Range'),
          on_sale: t('onlyOnSale', 'Only On Sale'),
          in_stock: t('onlyInStock', 'Only In Stock'),
          featured: t('featured', 'Featured'),
          sort: t('sortBy', 'Sort By'),
          search: t('search', 'Search'),
          rating: t('rating', 'Rating')
        };
        var labelText = $row.find('input[name*="[label]"]').val() || defaults[type] || t('filter', 'Filter');
        $row.find('.kpf-tax-title').text(String(labelText));
        return;
      }
      var customLabel = $row.find('input[name*="[label]"]').val();
      if (customLabel) {
        $row.find('.kpf-tax-title').text(String(customLabel));
        return;
      }
      var taxLabel = $row.find('select[name*="[settings][taxonomy]"] option:selected').text() || t('taxonomy', 'Taxonomy');
      $row.find('.kpf-tax-title').text(taxLabel);
    });
  }

  function taxSettingLabel($row, token) {
    var $field = $row.find('[name*="' + token + '"]').first();
    return $field.length ? $field.closest('label') : $();
  }

  function applyTaxonomySettingVisibility($row) {
    if (!$row || !$row.length) {
      return;
    }
    var type = String($row.find('input[name*="[type]"]').val() || '');
    if (type !== 'taxonomy') {
      return;
    }

    var ui = String($row.find('select[name*="[settings][ui]"]').val() || 'dropdown');
    var collapsibleChecked = $row.find('input[name*="[settings][collapsible]"]').is(':checked');

    var $hierarchy = taxSettingLabel($row, '[settings][hierarchy]');
    var $moreLess = taxSettingLabel($row, '[settings][more_less]');
    var $moreLessLimit = taxSettingLabel($row, '[settings][more_less_limit]');
    var $collapsedDefault = taxSettingLabel($row, '[settings][collapsed_default]');
    var $swatchSize = taxSettingLabel($row, '[settings][swatch_size]');
    var $swatchRadius = taxSettingLabel($row, '[settings][swatch_radius]');
    var $swatchShape = taxSettingLabel($row, '[settings][swatch_shape]');
    var $swatchStyle = taxSettingLabel($row, '[settings][swatch_style]');
    var $swatchColor = taxSettingLabel($row, '[settings][swatch_color]');
    var $swatchSelectedColor = taxSettingLabel($row, '[settings][swatch_selected_color]');
    var $swatchShowText = taxSettingLabel($row, '[settings][swatch_show_text]');

    var hierarchyVisible = ui === 'list' || ui === 'radio';
    var moreLessVisible = ui === 'list' || ui === 'radio' || ui === 'swatches';
    var swatchVisible = ui === 'swatches';

    $hierarchy.toggleClass('kpf-setting-hidden', !hierarchyVisible);
    $moreLess.toggleClass('kpf-setting-hidden', !moreLessVisible);
    $moreLessLimit.toggleClass('kpf-setting-hidden', !moreLessVisible);
    $collapsedDefault.toggleClass('kpf-setting-hidden', !collapsibleChecked);
    $swatchSize.toggleClass('kpf-setting-hidden', !swatchVisible);
    $swatchRadius.toggleClass('kpf-setting-hidden', !swatchVisible);
    $swatchShape.toggleClass('kpf-setting-hidden', !swatchVisible);
    $swatchStyle.toggleClass('kpf-setting-hidden', !swatchVisible);
    $swatchColor.toggleClass('kpf-setting-hidden', !swatchVisible);
    $swatchSelectedColor.toggleClass('kpf-setting-hidden', !swatchVisible);
    $swatchShowText.toggleClass('kpf-setting-hidden', !swatchVisible);
  }

  function refreshTaxonomySettingsVisibility() {
    $('#kpf-filter-items .kpf-tax-row').each(function () {
      applyTaxonomySettingVisibility($(this));
    });
  }

  function ensureSearchSettingsField($row) {
    var type = String($row.find('input[name*="[type]"]').val() || '');
    if (type !== 'search') {
      return;
    }
    var $grid = $row.find('.kpf-tax-row-grid').first();
    if (!$grid.length || $grid.find('input[name*="[settings][min_chars]"]').length) {
      return;
    }
    var modeName = String($grid.find('select[name*="[settings][mode]"]').attr('name') || '');
    if (!modeName) {
      return;
    }
    var minName = modeName.replace('[settings][mode]', '[settings][min_chars]');
    var $label = $('<label>' + t('minimumCharacters', 'Minimum Characters') + ' <input type="number" min="1" max="10" value="3" /></label>');
    $label.find('input').attr('name', minName);
    $grid.append($label);
  }

  function parseTaxTermsMap() {
    var raw = $('#kpf-tax-terms-map-json').val() || '{}';
    try {
      var parsed = JSON.parse(String(raw));
      return parsed && typeof parsed === 'object' ? parsed : {};
    } catch (e) {
      return {};
    }
  }

  function selectedHiddenTermsFromInput($input) {
    var text = String($input.val() || '');
    if (!text) {
      return [];
    }
    return text.split(',').map(function (item) {
      return String(item || '').trim();
    }).filter(function (item) {
      return item !== '';
    });
  }

  function syncHiddenTermsInput($row, selected) {
    var $input = $row.find('input[name*="[exclude_terms_text]"]').first();
    if (!$input.length) {
      return;
    }
    var values = Array.isArray(selected) ? selected : [];
    $input.val(values.join(', '));
  }

  function updateHiddenTermsSummary($row) {
    var $picker = $row.find('select.kpf-hidden-terms-picker').first();
    var $summary = $row.find('.kpf-hidden-terms-summary').first();
    if (!$picker.length || !$summary.length) {
      return;
    }
    var count = Array.isArray($picker.val()) ? $picker.val().length : 0;
    if (count === 0) {
      $summary.text(t('noTermsSelected', 'No terms selected'));
    } else if (count === 1) {
      $summary.text(t('oneTermSelected', '1 term selected'));
    } else {
      $summary.text(sprintf(t('termsSelected', '%d terms selected'), count));
    }
  }

  function ensureHiddenTermsUi($row, $input) {
    var $wrap = $row.find('.kpf-hidden-terms-wrap').first();
    if ($wrap.length) {
      return $wrap;
    }

    $wrap = $('<div class="kpf-hidden-terms-wrap"></div>');
    var $toolbar = $('<div class="kpf-hidden-terms-toolbar"></div>');
    var $search = $('<input type="text" class="kpf-hidden-terms-search" placeholder="' + t('searchTerms', 'Search terms...') + '" />');
    var $actions = $('<div class="kpf-hidden-terms-actions"></div>');
    var $selectAll = $('<button type="button" class="button button-secondary button-small kpf-hidden-select-all">' + t('selectAll', 'Select all') + '</button>');
    var $clear = $('<button type="button" class="button button-small kpf-hidden-clear-all">' + t('clearAll', 'Clear all') + '</button>');
    var $picker = $('<select class="kpf-hidden-terms-picker" multiple size="8"></select>');
    var $summary = $('<div class="kpf-hidden-terms-summary">' + t('noTermsSelected', 'No terms selected') + '</div>');

    $actions.append($selectAll).append($clear);
    $toolbar.append($search).append($actions);
    $wrap.append($toolbar).append($picker).append($summary);
    $input.after($wrap);
    $input.css('display', 'none');

    return $wrap;
  }

  function refreshHiddenTermsPicker($row) {
    var type = String($row.find('input[name*="[type]"]').val() || '');
    if (type !== 'taxonomy') {
      return;
    }

    var $input = $row.find('input[name*="[exclude_terms_text]"]').first();
    if (!$input.length) {
      return;
    }

    var taxonomy = String($row.find('select[name*="[settings][taxonomy]"]').val() || '');
    var terms = Array.isArray(taxTermsMap[taxonomy]) ? taxTermsMap[taxonomy] : [];
    var $wrap = ensureHiddenTermsUi($row, $input);
    var $picker = $wrap.find('select.kpf-hidden-terms-picker').first();

    var previous = $picker.val();
    if (!Array.isArray(previous) || !previous.length) {
      previous = selectedHiddenTermsFromInput($input);
    }

    $picker.empty();
    terms.forEach(function (term) {
      var slug = String((term && term.slug) || '');
      if (!slug) {
        return;
      }
      var name = String((term && term.name) || slug);
      $picker.append($('<option></option>').attr('value', slug).text(name));
    });

    var allowed = {};
    terms.forEach(function (term) {
      var slug = String((term && term.slug) || '');
      if (slug) {
        allowed[slug] = true;
      }
    });
    var nextSelected = previous.filter(function (slug) {
      return !!allowed[String(slug || '')];
    });
    $picker.val(nextSelected);
    syncHiddenTermsInput($row, nextSelected);
    updateHiddenTermsSummary($row);
  }

  function initHiddenTermsPickers() {
    $('#kpf-filter-items .kpf-tax-row').each(function () {
      refreshHiddenTermsPicker($(this));
    });
  }

  function initSearchSettingFields() {
    $('#kpf-filter-items .kpf-tax-row').each(function () {
      ensureSearchSettingsField($(this));
    });
  }

  function isColorFieldByName(name) {
    var text = String(name || '');
    return (
      text.indexOf('keywp_filter_settings[accent_color]') !== -1 ||
      text.indexOf('keywp_filter_settings[button_text_color]') !== -1 ||
      text.indexOf('keywp_filter_settings[border_color]') !== -1 ||
      text.indexOf('keywp_filter_settings[form_background_color]') !== -1 ||
      text.indexOf('keywp_filter_settings[form_text_color]') !== -1 ||
      text.indexOf('keywp_filter_settings[input_background_color]') !== -1 ||
      text.indexOf('keywp_filter_settings[input_text_color]') !== -1 ||
      text.indexOf('keywp_filter_settings[reset_button_bg_color]') !== -1 ||
      text.indexOf('keywp_filter_settings[reset_button_text_color]') !== -1 ||
      text.indexOf('keywp_filter_settings[reset_button_border_color]') !== -1 ||
      text.indexOf('[settings][swatch_color]') !== -1 ||
      text.indexOf('[settings][swatch_selected_color]') !== -1
    );
  }

  function componentToHex(value) {
    var v = parseInt(String(value || '0'), 10);
    if (isNaN(v)) {
      v = 0;
    }
    v = Math.max(0, Math.min(255, v));
    var hex = v.toString(16);
    return hex.length === 1 ? ('0' + hex) : hex;
  }

  function parseColorValue(value) {
    var text = String(value || '').trim();
    var result = { hex: '#7c3aed', alpha: 1 };
    if (!text) {
      return result;
    }

    var hexMatch = text.match(/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i);
    if (hexMatch) {
      var token = String(hexMatch[1] || '').toLowerCase();
      if (token.length === 3) {
        result.hex = '#' + token.charAt(0) + token.charAt(0) + token.charAt(1) + token.charAt(1) + token.charAt(2) + token.charAt(2);
        result.alpha = 1;
        return result;
      }
      if (token.length === 6) {
        result.hex = '#' + token;
        result.alpha = 1;
        return result;
      }
      if (token.length === 8) {
        result.hex = '#' + token.substring(0, 6);
        result.alpha = Math.round((parseInt(token.substring(6, 8), 16) / 255) * 100) / 100;
        return result;
      }
    }

    var rgbMatch = text.match(/^rgba?\(\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})(?:\s*,\s*((?:0|1)(?:\.\d+)?|0?\.\d+))?\s*\)$/i);
    if (rgbMatch) {
      var r = Math.max(0, Math.min(255, parseInt(String(rgbMatch[1] || '0'), 10) || 0));
      var g = Math.max(0, Math.min(255, parseInt(String(rgbMatch[2] || '0'), 10) || 0));
      var b = Math.max(0, Math.min(255, parseInt(String(rgbMatch[3] || '0'), 10) || 0));
      var a = 1;
      if (typeof rgbMatch[4] !== 'undefined' && rgbMatch[4] !== '') {
        a = parseFloat(String(rgbMatch[4] || '1'));
        if (isNaN(a)) {
          a = 1;
        }
      }
      a = Math.max(0, Math.min(1, a));
      result.hex = '#' + componentToHex(r) + componentToHex(g) + componentToHex(b);
      result.alpha = a;
      return result;
    }

    return result;
  }

  function hexToRgb(hex) {
    var parsed = parseColorValue(hex);
    var m = String(parsed.hex || '').match(/^#([0-9a-f]{6})$/i);
    if (!m) {
      return { r: 124, g: 58, b: 237 };
    }
    var token = String(m[1] || '');
    return {
      r: parseInt(token.substring(0, 2), 16),
      g: parseInt(token.substring(2, 4), 16),
      b: parseInt(token.substring(4, 6), 16)
    };
  }

  function alphaToText(alpha) {
    var a = parseFloat(String(alpha || '1'));
    if (isNaN(a)) {
      a = 1;
    }
    a = Math.max(0, Math.min(1, a));
    var fixed = a.toFixed(2).replace(/0+$/, '').replace(/\.$/, '');
    return fixed || '0';
  }

  function buildOutputColor(hex, alpha) {
    var a = parseFloat(String(alpha || '1'));
    if (isNaN(a)) {
      a = 1;
    }
    a = Math.max(0, Math.min(1, a));
    var normalizedHex = parseColorValue(hex).hex;
    if (a >= 0.999) {
      return normalizedHex;
    }
    var rgb = hexToRgb(normalizedHex);
    return 'rgba(' + String(rgb.r) + ', ' + String(rgb.g) + ', ' + String(rgb.b) + ', ' + alphaToText(a) + ')';
  }

  function markColorFields($root) {
    $root.find('input[type="text"]').each(function () {
      var $input = $(this);
      if (isColorFieldByName($input.attr('name'))) {
        $input.addClass('kpf-color-field');
      }
    });
  }

  function initColorPickers($root) {
    if (typeof window.Pickr === 'undefined' || !window.Pickr || typeof window.Pickr.create !== 'function') {
      return;
    }
    markColorFields($root);
    $root.find('input.kpf-color-field').each(function () {
      var $input = $(this);
      if ($input.data('kpfColorInit')) {
        return;
      }
      var parsed = parseColorValue($input.val());
      var defaultColor = buildOutputColor(parsed.hex, parsed.alpha);
      var $host = $('<span class="kpf-pickr-host"></span>');
      $input.after($host);
      $input.hide();

      var pickr = window.Pickr.create({
        el: $host.get(0),
        theme: 'monolith',
        default: defaultColor,
        container: document.body,
        position: 'bottom-middle',
        comparison: false,
        lockOpacity: false,
        components: {
          preview: true,
          opacity: true,
          hue: true,
          interaction: {
            hex: true,
            rgba: true,
            input: true,
            clear: true,
            save: true
          }
        }
      });

      var resolvePickrColor = function (colorArg) {
        if (colorArg && typeof colorArg.toRGBA === 'function') {
          return colorArg;
        }
        if (pickr && typeof pickr.getColor === 'function') {
          var current = pickr.getColor();
          if (current && typeof current.toRGBA === 'function') {
            return current;
          }
        }
        return null;
      };

      var syncFromColor = function (colorArg) {
        var color = resolvePickrColor(colorArg);
        if (!color) {
          $input.val('');
          return;
        }
        var rgba = color.toRGBA();
        var r = Math.max(0, Math.min(255, parseInt(String(rgba[0] || '0'), 10) || 0));
        var g = Math.max(0, Math.min(255, parseInt(String(rgba[1] || '0'), 10) || 0));
        var b = Math.max(0, Math.min(255, parseInt(String(rgba[2] || '0'), 10) || 0));
        var a = Math.max(0, Math.min(1, parseFloat(String(rgba[3] || '1')) || 1));
        var hex = '#' + componentToHex(r) + componentToHex(g) + componentToHex(b);
        $input.val(buildOutputColor(hex, a));
      };

      pickr.on('save', function (color) {
        syncFromColor(color);
        pickr.hide();
      });
      pickr.on('change', function (color) {
        syncFromColor(color);
      });
      pickr.on('changestop', function () {
        syncFromColor(null);
      });
      pickr.on('clear', function () {
        $input.val('');
      });

      $input.data('kpfPickr', pickr);
      $input.data('kpfColorInit', 1);
    });
  }

  function resetPickrFields($root) {
    $root.find('.kpf-pickr-host').remove();
    $root.find('input.kpf-color-field').each(function () {
      $(this).removeData('kpfPickr').removeData('kpfColorInit').show();
    });
  }

  function setRowExpanded($row, expanded) {
    $row.toggleClass('is-collapsed', !expanded);
    $row.toggleClass('is-expanded', expanded);
    $row.find('.kpf-row-toggle').attr('aria-expanded', expanded ? 'true' : 'false');
  }

  function initSortable() {
    var $container = $('#kpf-filter-items');
    if (!$container.length || typeof $container.sortable !== 'function') {
      return;
    }

    if ($container.data('ui-sortable')) {
      $container.sortable('destroy');
    }

    $container.sortable({
      items: '> .kpf-tax-row',
      handle: '.kpf-drag-handle',
      cancel: 'input,select,textarea,button:not(.kpf-drag-handle),.kpf-pickr-host,.kpf-pickr-host *,.pcr-app,.pcr-app *',
      placeholder: 'kpf-sort-placeholder',
      forcePlaceholderSize: true,
      helper: 'clone',
      tolerance: 'pointer',
      distance: 4,
      start: function (event, ui) {
        ui.item.addClass('is-dragging');
      },
      stop: function (event, ui) {
        ui.item.removeClass('is-dragging');
      },
      update: function () {
        renumberRows();
        refreshRowTitles();
      }
    });
  }

  $(document).on('click', '.kpf-tabs-main .nav-tab', function (e) {
    e.preventDefault();
    switchMainTab($(this));
  });

  $(document).on('click', '.kpf-tabs-sub .nav-tab', function (e) {
    e.preventDefault();
    switchSubTab($(this));
  });

  $(document).on('click', '#kpf-top-save', function () {
    var activePanel = $('.kpf-tab-panel.is-active').data('kpf-panel');
    if (activePanel === 'settings') {
      $('#kpf-settings-form').trigger('submit');
      return;
    }
    if (activePanel === 'filters') {
      $('#kpf-builder-form').trigger('submit');
    }
  });

  $(document).on('click', '#kpf-add-filter-item', function () {
    var $container = $('#kpf-filter-items');
    var index = nextRowIndex($container);
    var type = $('#kpf-new-filter-type').val();
    var $row = null;
    if (type === 'price') {
      $row = buildPriceRow(index);
    } else if (type === 'taxonomy') {
      $row = buildTaxRow(index);
    } else if (type === 'on_sale') {
      $row = buildOnSaleRow(index);
    } else if (type === 'in_stock') {
      $row = buildInStockRow(index);
    } else if (type === 'featured') {
      $row = buildFeaturedRow(index);
    } else if (type === 'sort') {
      $row = buildSortRow(index);
    } else if (type === 'search') {
      $row = buildSearchRow(index);
    } else if (type === 'rating') {
      $row = buildRatingRow(index);
    }
    if (!$row || !$row.length) {
      return;
    }
    $container.append($row);
    ensureSearchSettingsField($row);
    initColorPickers($row);
    renumberRows();
    refreshRowTitles();
    refreshTaxonomySettingsVisibility();
    refreshHiddenTermsPicker($row);
  });

  $(document).on('change', '#kpf-filter-items select[name*="[settings][taxonomy]"]', function () {
    var $row = $(this).closest('.kpf-tax-row');
    refreshRowTitles();
    refreshHiddenTermsPicker($row);
  });

  $(document).on('change', '#kpf-filter-items .kpf-hidden-terms-picker', function () {
    var $row = $(this).closest('.kpf-tax-row');
    var selected = $(this).val();
    syncHiddenTermsInput($row, Array.isArray(selected) ? selected : []);
    updateHiddenTermsSummary($row);
  });

  $(document).on('mousedown', '#kpf-filter-items .kpf-hidden-terms-picker option', function (e) {
    e.preventDefault();
    var $option = $(this);
    $option.prop('selected', !$option.prop('selected'));
    var $picker = $option.parent();
    $picker.trigger('change');
    return false;
  });

  $(document).on('input', '#kpf-filter-items .kpf-hidden-terms-search', function () {
    var term = String($(this).val() || '').toLowerCase();
    var $row = $(this).closest('.kpf-tax-row');
    $row.find('.kpf-hidden-terms-picker option').each(function () {
      var txt = String($(this).text() || '').toLowerCase();
      $(this).prop('hidden', term !== '' && txt.indexOf(term) === -1);
    });
  });

  $(document).on('click', '#kpf-filter-items .kpf-hidden-select-all', function () {
    var $row = $(this).closest('.kpf-tax-row');
    $row.find('.kpf-hidden-terms-picker option:not([hidden])').prop('selected', true);
    $row.find('.kpf-hidden-terms-picker').trigger('change');
  });

  $(document).on('click', '#kpf-filter-items .kpf-hidden-clear-all', function () {
    var $row = $(this).closest('.kpf-tax-row');
    $row.find('.kpf-hidden-terms-picker option').prop('selected', false);
    $row.find('.kpf-hidden-terms-picker').trigger('change');
  });

  $(document).on('change', '#kpf-filter-items select[name*="[settings][ui]"]', function () {
    applyTaxonomySettingVisibility($(this).closest('.kpf-tax-row'));
  });

  $(document).on('change', '#kpf-filter-items input[name*="[settings][collapsible]"]', function () {
    applyTaxonomySettingVisibility($(this).closest('.kpf-tax-row'));
  });

  $(document).on('input', '#kpf-filter-items input[name*="[label]"]', function () {
    refreshRowTitles();
  });

  $(document).on('click', '.kpf-remove-filter-row', function () {
    $(this).closest('.kpf-tax-row').remove();
    renumberRows();
    refreshRowTitles();
    refreshTaxonomySettingsVisibility();
  });

  $(document).on('click', '.kpf-duplicate-filter-row', function () {
    var $row = $(this).closest('.kpf-tax-row');
    var $clone = $row.clone(true, true);
    resetPickrFields($clone);
    setRowExpanded($clone, true);
    $row.after($clone);
    ensureSearchSettingsField($clone);
    initColorPickers($clone);
    renumberRows();
    refreshRowTitles();
    refreshTaxonomySettingsVisibility();
    refreshHiddenTermsPicker($clone);
  });

  $(document).on('click', '.kpf-row-toggle', function () {
    var $row = $(this).closest('.kpf-tax-row');
    setRowExpanded($row, $row.hasClass('is-collapsed'));
  });

  $(document).on('click', '#kpf-expand-all', function () {
    $('#kpf-filter-items .kpf-tax-row').each(function () {
      setRowExpanded($(this), true);
    });
  });

  $(document).on('click', '#kpf-collapse-all', function () {
    $('#kpf-filter-items .kpf-tax-row').each(function () {
      setRowExpanded($(this), false);
    });
  });

  $(function () {
    taxTermsMap = parseTaxTermsMap();
    initSortable();
    initSearchSettingFields();
    renumberRows();
    refreshRowTitles();
    refreshTaxonomySettingsVisibility();
    initHiddenTermsPickers();
    initColorPickers($(document));
  });
})(jQuery);
