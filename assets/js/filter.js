(function ($) {
  'use strict';
  var searchDebounceTimer = null;

  function buildFilteredFormData($form) {
    var raw = $form.serializeArray();
    var filtered = raw.filter(function (item) {
      return String(item.value || '') !== '';
    });
    return stripDefaultPriceFilters(filtered, $form);
  }

  function stripDefaultPriceFilters(data, $form) {
    if (!$form || !$form.length || !data || !data.length) {
      return data;
    }

    var bounds = {};
    $form.find('.kpf-price-slider').each(function () {
      var $row = $(this);
      var minDefault = String($row.data('min') || '');
      var maxDefault = String($row.data('max') || '');
      var $minInput = $row.find('input[name^="kpf_price["][name$="[min]"]').first();
      var match = $minInput.length ? String($minInput.attr('name') || '').match(/^kpf_price\[([^\]]+)\]\[min\]$/) : null;
      if (!match || !match[1]) {
        return;
      }
      bounds[match[1]] = {
        min: minDefault,
        max: maxDefault
      };
    });

    if (!Object.keys(bounds).length) {
      return data;
    }

    var byId = {};
    data.forEach(function (item, idx) {
      var m = String(item.name || '').match(/^kpf_price\[([^\]]+)\]\[(min|max)\]$/);
      if (!m || !m[1] || !m[2] || !bounds[m[1]]) {
        return;
      }
      if (!byId[m[1]]) {
        byId[m[1]] = { indexes: [], min: '', max: '' };
      }
      byId[m[1]].indexes.push(idx);
      byId[m[1]][m[2]] = String(item.value || '');
    });

    var removeIndexes = {};
    Object.keys(byId).forEach(function (id) {
      var vals = byId[id];
      var def = bounds[id];
      var minIsDefault = vals.min === '' || vals.min === def.min;
      var maxIsDefault = vals.max === '' || vals.max === def.max;
      if (minIsDefault && maxIsDefault) {
        vals.indexes.forEach(function (i) { removeIndexes[i] = true; });
      }
    });

    if (!Object.keys(removeIndexes).length) {
      return data;
    }

    return data.filter(function (item, idx) {
      return !removeIndexes[idx];
    });
  }

  function toQueryString(data) {
    return $.param(data);
  }

  function filterOnClickEnabled() {
    return typeof KeywpFilter !== 'undefined' && !!KeywpFilter.filterOnClick;
  }

  function stringLength(value) {
    var text = String(value || '');
    if (typeof Array.from === 'function') {
      return Array.from(text).length;
    }
    return text.length;
  }

  function ajaxEnabled() {
    return typeof KeywpFilter !== 'undefined' && !!KeywpFilter.ajaxEnabled;
  }

  function submitFilterForm($form) {
    if (!$form || !$form.length) {
      return;
    }
    $form.trigger('submit');
  }

  function extractPageFromUrl(href) {
    if (!href) {
      return 1;
    }
    try {
      var url = new URL(href, window.location.origin);
      var paged = parseInt(String(url.searchParams.get('paged') || url.searchParams.get('page') || '1'), 10);
      if (!isNaN(paged) && paged > 0) {
        return paged;
      }
      var match = url.pathname.match(/\/page\/(\d+)\/?$/);
      if (match && match[1]) {
        return parseInt(match[1], 10) || 1;
      }
    } catch (e) {
      return 1;
    }
    return 1;
  }

  function mergeFilterQueryIntoUrl(href, data) {
    try {
      var url = new URL(href, window.location.origin);
      var keysToDelete = [];
      url.searchParams.forEach(function (value, key) {
        if (
          key === 'kpf_price' || key.indexOf('kpf_price[') === 0 ||
          key === 'kpf_tax' || key.indexOf('kpf_tax[') === 0 ||
          key === 'kpf_flag' || key.indexOf('kpf_flag[') === 0 ||
          key === 'kpf_sort' || key.indexOf('kpf_sort[') === 0 ||
          key === 'kpf_search' || key.indexOf('kpf_search[') === 0 ||
          key === 'kpf_rating' || key.indexOf('kpf_rating[') === 0
        ) {
          keysToDelete.push(key);
        }
      });
      keysToDelete.forEach(function (key) {
        url.searchParams.delete(key);
      });

      data.forEach(function (item) {
        if (!item || !item.name) {
          return;
        }
        url.searchParams.append(String(item.name), String(item.value || ''));
      });

      return url.toString();
    } catch (e) {
      var query = toQueryString(data);
      return query ? (href + (href.indexOf('?') === -1 ? '?' : '&') + query) : href;
    }
  }

  function initEnhancedSelect($root) {
    if (typeof KeywpFilter === 'undefined' || !KeywpFilter.hasSelect2) {
      return;
    }

    var $selects = $root.find('select.kpf-select2');
    if (!$selects.length) {
      return;
    }

    $selects.each(function () {
      var $el = $(this);
      if ($el.data('kpf-init')) {
        return;
      }
      var placeholder = String($el.data('placeholder') || '');
      var allowClear = String($el.data('allow-clear') || '0') === '1';
      var opts = { width: '100%' };
      if (placeholder) {
        opts.placeholder = placeholder;
      }
      if (allowClear) {
        opts.allowClear = true;
      }
      if ($el.prop('multiple')) {
        opts.closeOnSelect = false;
      }
      if (typeof $el.selectWoo === 'function') {
        $el.selectWoo(opts);
      } else if (typeof $el.select2 === 'function') {
        $el.select2(opts);
      }
      $el.data('kpf-init', 1);
    });
  }

  function initPriceSlider($root) {
    $root.find('.kpf-price-slider').each(function () {
      var $wrap = $(this);
      var $input = $wrap.find('.kpf-ion-range');
      var $minHidden = $wrap.find('.kpf-min-price-hidden');
      var $maxHidden = $wrap.find('.kpf-max-price-hidden');
      var $minLabel = $wrap.find('.kpf-slider-min-label');
      var $maxLabel = $wrap.find('.kpf-slider-max-label');
      if (!$input.length) {
        return;
      }

      if (typeof $input.ionRangeSlider !== 'function') {
        return;
      }

      var minLimit = parseFloat($input.data('min') || '0');
      var maxLimit = parseFloat($input.data('max') || '0');
      var fromVal = parseFloat($input.data('from') || String(minLimit));
      var toVal = parseFloat($input.data('to') || String(maxLimit));
      if (isNaN(fromVal)) {
        fromVal = minLimit;
      }
      if (isNaN(toVal)) {
        toVal = maxLimit;
      }
      if (fromVal > toVal) {
        var swap = fromVal;
        fromVal = toVal;
        toVal = swap;
      }

      var sync = function (from, to) {
        var minVal = parseFloat(from || '0');
        var maxVal = parseFloat(to || '0');
        $minHidden.val(String(minVal));
        $maxHidden.val(String(maxVal));
        $minLabel.text(String(Math.round(minVal)));
        $maxLabel.text(String(Math.round(maxVal)));
      };

      var existing = $input.data('ionRangeSlider');
      if (existing && typeof existing.update === 'function') {
        existing.update({
          min: minLimit,
          max: maxLimit,
          from: fromVal,
          to: toVal
        });
        sync(fromVal, toVal);
        return;
      }

      $input.ionRangeSlider({
        type: 'double',
        min: minLimit,
        max: maxLimit,
        from: fromVal,
        to: toVal,
        grid: false,
        hide_min_max: true,
        skin: 'round',
        onStart: function (data) {
          sync(data.from, data.to);
        },
        onChange: function (data) {
          sync(data.from, data.to);
        },
        onFinish: function (data) {
          sync(data.from, data.to);
          if (filterOnClickEnabled()) {
            submitFilterForm($wrap.closest('form.kpf-form'));
          }
        }
      });
    });
  }

  function initTaxListSearch($root) {
    $root.find('.kpf-tax-search').off('input.kpf').on('input.kpf', function () {
      var $filter = $(this).closest('.kpf-tax-filter');
      var term = String($(this).val() || '').toLowerCase();
      updateTaxListVisibility($filter, term);
    });
  }

  function syncTaxHierarchyVisibility($filter) {
    var $list = $filter.find('.kpf-tax-list').first();
    if (!$list.length || String($list.data('hierarchy') || '0') !== '1') {
      return;
    }

    var byId = {};
    $list.find('.kpf-tax-item').each(function () {
      var id = String($(this).data('term-id') || '');
      if (id) {
        byId[id] = $(this);
      }
    });

    $list.find('.kpf-tax-item').each(function () {
      var $item = $(this);
      var depth = parseInt(String($item.data('depth') || '0'), 10);
      var hidden = false;
      if (!isNaN(depth) && depth > 0) {
        var parentId = String($item.data('parent-id') || '');
        while (parentId && byId[parentId]) {
          var $parent = byId[parentId];
          var expanded = String($parent.attr('data-expanded') || '0') === '1';
          var checked = $parent.find('input[type="checkbox"], input[type="radio"]').is(':checked');
          if (!expanded && !checked) {
            hidden = true;
            break;
          }
          parentId = String($parent.data('parent-id') || '');
        }
      }
      $item.toggleClass('kpf-hierarchy-hidden', hidden);
    });
  }

  function updateTaxListVisibility($filter, term) {
    var $list = $filter.find('.kpf-tax-list').first();
    var $items = $list.find('.kpf-tax-item');
    var $toggle = $filter.find('.kpf-more-toggle').first();
    var moreEnabled = String($list.data('more-enabled') || '0') === '1';
    var limit = parseInt(String($list.data('more-limit') || '0'), 10);
    if (isNaN(limit) || limit < 1) {
      limit = 8;
    }
    var expanded = String($toggle.attr('data-expanded') || '0') === '1';
    var searchTerm = String(term || '').toLowerCase();

    syncTaxHierarchyVisibility($filter);

    if (searchTerm) {
      $items.each(function () {
        var label = String($(this).data('term-label') || '');
        var hiddenByHierarchy = $(this).hasClass('kpf-hierarchy-hidden');
        $(this).toggle(label.indexOf(searchTerm) !== -1 && !hiddenByHierarchy);
      });
      $toggle.hide();
      return;
    }

    $items.each(function (idx) {
      var $item = $(this);
      var hiddenByHierarchy = $item.hasClass('kpf-hierarchy-hidden');
      if ((!moreEnabled || expanded || idx < limit || $item.find('input[type="checkbox"], input[type="radio"]').is(':checked')) && !hiddenByHierarchy) {
        $item.show();
      } else {
        $item.hide();
      }
    });
    if (moreEnabled && $items.length > limit) {
      $toggle.show();
    } else {
      $toggle.hide();
    }
  }

  function syncSwatchSelection($root) {
    $root.find('.kpf-tax-list--swatches .kpf-tax-item').each(function () {
      var $item = $(this);
      var checked = $item.find('input[type="checkbox"], input[type="radio"]').is(':checked');
      $item.toggleClass('is-selected', checked);
      $item.attr('aria-checked', checked ? 'true' : 'false');
    });
  }

  function initMoreLess($root) {
    $root.find('.kpf-tax-filter').each(function () {
      var $filter = $(this);
      var searchTerm = String($filter.find('.kpf-tax-search').val() || '').toLowerCase();
      updateTaxListVisibility($filter, searchTerm);
    });
    syncSwatchSelection($root);
  }

  function initTaxCollapse($root) {
    $root.find('.kpf-tax-filter--collapsible').each(function () {
      var $filter = $(this);
      var $toggle = $filter.find('.kpf-tax-toggle').first();
      var key = 'kpf_tax_toggle_' + window.location.pathname + '_' + String($filter.data('tax-index') || '');
      if (window.sessionStorage && key) {
        var saved = window.sessionStorage.getItem(key);
        if (saved === '1') {
          $filter.addClass('is-collapsed');
          $toggle.attr('aria-expanded', 'false');
        } else if (saved === '0') {
          $filter.removeClass('is-collapsed');
          $toggle.attr('aria-expanded', 'true');
        }
      }
    });
  }

  function reinitializeForm($form) {
    if (!$form || !$form.length) {
      return;
    }
    initEnhancedSelect($form);
    initPriceSlider($form);
    initTaxListSearch($form);
    initTaxCollapse($form);
    initMoreLess($form);
  }

  function pageNumberFromElement($el) {
    if (!$el || !$el.length) {
      return 0;
    }
    var text = String($.trim($el.text() || ''));
    if (!/^\d+$/.test(text)) {
      return 0;
    }
    var n = parseInt(text, 10);
    return isNaN(n) ? 0 : n;
  }

  function syncPaginationCurrent(currentPage) {
    var page = parseInt(String(currentPage || '1'), 10);
    if (isNaN(page) || page < 1) {
      page = 1;
    }

    var $allNav = $('.woocommerce-pagination');
    if (!$allNav.length) {
      return;
    }
    $allNav.each(function () {
      var $nav = $(this);
      var $items = $nav.find('.page-numbers');
      if (!$items.length) {
        return;
      }

      $items.each(function () {
        var $el = $(this);
        $el.removeClass('current');
        $el.removeAttr('aria-current');
      });

      var targetText = String(page);
      var $target = $items.filter(function () {
        var $el = $(this);
        var n = pageNumberFromElement($el);
        return n > 0 && String(n) === targetText;
      }).first();

      if (!$target.length) {
        return;
      }

      if ($target.is('a')) {
        var text = String($.trim($target.text() || targetText));
        var $span = $('<span class="page-numbers current" aria-current="page"></span>').text(text);
        $target.replaceWith($span);
        return;
      }

      $target.addClass('current');
      $target.attr('aria-current', 'page');
    });
  }

  function restoreSearchFocus($form, focusState) {
    if (!$form || !$form.length || !focusState || !focusState.name) {
      return;
    }
    var selector = '.kpf-search-input[name="' + String(focusState.name).replace(/"/g, '\\"') + '"]';
    var $target = $form.find(selector).first();
    if (!$target.length) {
      return;
    }
    $target.trigger('focus');
    try {
      var el = $target.get(0);
      if (!el || typeof el.setSelectionRange !== 'function') {
        return;
      }
      var valueLength = String($target.val() || '').length;
      var start = parseInt(String(focusState.start || valueLength), 10);
      var end = parseInt(String(focusState.end || start), 10);
      if (isNaN(start) || start < 0) {
        start = valueLength;
      }
      if (isNaN(end) || end < start) {
        end = start;
      }
      start = Math.min(start, valueLength);
      end = Math.min(end, valueLength);
      el.setSelectionRange(start, end);
    } catch (e) {
      // Do nothing.
    }
  }

  function updateProducts(html, count, $form, filterHtml, paginationHtml, currentPage, focusState) {
    var $container = $('.products').first();
    if (!$container.length) {
      return;
    }

    $container.html(html);
    if (filterHtml) {
      var $newForm = $(filterHtml);
      if ($newForm.length) {
        $form.replaceWith($newForm);
        updatePagination(paginationHtml, currentPage);
        reinitializeForm($newForm);
        restoreSearchFocus($newForm, focusState);
        return;
      }
    }
    updatePagination(paginationHtml, currentPage);
    var resultsPrefix = (typeof KeywpFilter !== 'undefined' && KeywpFilter.i18n && KeywpFilter.i18n.resultsPrefix) ? String(KeywpFilter.i18n.resultsPrefix) : 'Results:';
    $form.find('.kpf-count').text(resultsPrefix + ' ' + count);
    reinitializeForm($form);
    restoreSearchFocus($form, focusState);
  }

  function updatePagination(html, currentPage) {
    var $allCurrent = $('.woocommerce-pagination');
    if (!html) {
      $allCurrent.remove();
      return;
    }
    var $newPagination = $(html);
    if (!$newPagination.length) {
      return;
    }
    if ($allCurrent.length) {
      $allCurrent.each(function (idx) {
        var $replacement = idx === 0 ? $newPagination : $newPagination.clone(true, true);
        $(this).replaceWith($replacement);
      });
      syncPaginationCurrent(currentPage);
      return;
    }
    var $products = $('.products').first();
    if ($products.length) {
      $products.after($newPagination);
      syncPaginationCurrent(currentPage);
    }
  }

  function clearFilterState($form) {
    $form.find('input[name^="kpf_price["]').val('');
    $form.find('input[name^="kpf_search["]').val('');
    $form.find('input[name^="kpf_flag["][type="checkbox"]').prop('checked', false);
    $form.find('select[name^="kpf_sort["]').val('');
    $form.find('select[name^="kpf_rating["]').val('');

    $form.find('input[name^="kpf_tax["][type="checkbox"], input[name^="kpf_tax["][type="radio"]').prop('checked', false);
    $form.find('select[name^="kpf_tax["]').each(function () {
      var $select = $(this);
      if ($select.prop('multiple')) {
        $select.val([]);
      } else {
        $select.val('');
      }
      if ($(this).hasClass('kpf-select2')) {
        $(this).trigger('change.select2');
      } else {
        $(this).trigger('change');
      }
    });
  }

  function removeFilterByChip($chip) {
    var $form = $chip.closest('form.kpf-form');
    if (!$form.length) {
      return;
    }

    var type = String($chip.data('kpf-remove-type') || '');
    var itemId = String($chip.data('kpf-item-id') || '');
    var value = String($chip.data('kpf-value') || '');
    var groupType = String($chip.data('kpf-group-type') || '');

    if (type === 'all') {
      clearFilterState($form);
      submitFilterForm($form);
      return;
    }
    if (!itemId) {
      return;
    }

    if (type === 'group') {
      if (groupType === 'price') {
        $form.find('input[name="kpf_price[' + itemId + '][min]"]').val('');
        $form.find('input[name="kpf_price[' + itemId + '][max]"]').val('');
      } else if (groupType === 'flag') {
        $form.find('input[name="kpf_flag[' + itemId + ']"]').prop('checked', false);
      } else if (groupType === 'sort') {
        $form.find('select[name="kpf_sort[' + itemId + ']"]').val('');
      } else if (groupType === 'rating') {
        $form.find('select[name="kpf_rating[' + itemId + ']"]').val('');
      } else if (groupType === 'search') {
        $form.find('input[name="kpf_search[' + itemId + ']"]').val('');
      } else if (groupType === 'tax') {
        $form.find('input[name="kpf_tax[' + itemId + '][]"], input[name="kpf_tax[' + itemId + ']"]').prop('checked', false);
        var $multi = $form.find('select[name="kpf_tax[' + itemId + '][]"]');
        if ($multi.length) {
          $multi.val([]);
          if ($multi.hasClass('kpf-select2')) {
            $multi.trigger('change.select2');
          } else {
            $multi.trigger('change');
          }
        }
        var $single = $form.find('select[name="kpf_tax[' + itemId + ']"]');
        if ($single.length) {
          $single.val('');
          if ($single.hasClass('kpf-select2')) {
            $single.trigger('change.select2');
          } else {
            $single.trigger('change');
          }
        }
      }
      submitFilterForm($form);
      return;
    }

    if (type === 'price') {
      $form.find('input[name="kpf_price[' + itemId + '][min]"]').val('');
      $form.find('input[name="kpf_price[' + itemId + '][max]"]').val('');
    } else if (type === 'flag') {
      $form.find('input[name="kpf_flag[' + itemId + ']"]').prop('checked', false);
    } else if (type === 'sort') {
      $form.find('select[name="kpf_sort[' + itemId + ']"]').val('');
    } else if (type === 'rating') {
      $form.find('select[name="kpf_rating[' + itemId + ']"]').val('');
    } else if (type === 'search') {
      $form.find('input[name="kpf_search[' + itemId + ']"]').val('');
    } else if (type === 'tax') {
      var $check = $form.find('input[name="kpf_tax[' + itemId + '][]"][value="' + value + '"]');
      if ($check.length) {
        $check.prop('checked', false);
      }
      var $single = $form.find('input[name="kpf_tax[' + itemId + ']"][value="' + value + '"]');
      if ($single.length) {
        $single.prop('checked', false);
      }
      var $select = $form.find('select[name="kpf_tax[' + itemId + '][]"]');
      if ($select.length) {
        var current = $select.val() || [];
        if (!Array.isArray(current)) {
          current = [current];
        }
        current = current.filter(function (item) { return String(item) !== value; });
        $select.val(current);
        if ($select.hasClass('kpf-select2')) {
          $select.trigger('change.select2');
        } else {
          $select.trigger('change');
        }
      }
      var $singleSelect = $form.find('select[name="kpf_tax[' + itemId + ']"]');
      if ($singleSelect.length && String($singleSelect.val() || '') === value) {
        $singleSelect.val('');
        if ($singleSelect.hasClass('kpf-select2')) {
          $singleSelect.trigger('change.select2');
        } else {
          $singleSelect.trigger('change');
        }
      }
    }

    submitFilterForm($form);
  }

  $(function () {
    var $forms = $('.kpf-form');
    reinitializeForm($forms);
  });

  $(document).on('submit', '.kpf-form', function (e) {
    if (typeof KeywpFilter === 'undefined' || !KeywpFilter.ajaxUrl || !KeywpFilter.nonce) {
      return;
    }

    if (!ajaxEnabled()) {
      return;
    }

    e.preventDefault();
    var $form = $(this);
    $form.attr('aria-busy', 'true');
    var forcedPage = parseInt(String($form.data('kpf-page') || '1'), 10);
    if (isNaN(forcedPage) || forcedPage < 1) {
      forcedPage = 1;
    }
    var targetUrl = String($form.data('kpf-target-url') || '');
    var targetPage = extractPageFromUrl(targetUrl);
    var requestedPage = forcedPage > 1 ? forcedPage : (targetPage > 1 ? targetPage : 1);
    $form.removeData('kpf-page');
    $form.removeData('kpf-target-url');
    var focusState = null;
    var activeElement = document.activeElement;
    if (activeElement && activeElement.tagName === 'INPUT') {
      var $active = $(activeElement);
      if ($active.hasClass('kpf-search-input') && $active.closest('form.kpf-form').is($form)) {
        var activeName = String($active.attr('name') || '');
        if (activeName) {
          focusState = {
            name: activeName,
            start: typeof activeElement.selectionStart === 'number' ? activeElement.selectionStart : null,
            end: typeof activeElement.selectionEnd === 'number' ? activeElement.selectionEnd : null
          };
        }
      }
    }
    var data = buildFilteredFormData($form);
    var perPage = parseInt(String($form.attr('data-kpf-per-page') || '0'), 10);
    if (!isNaN(perPage) && perPage > 0) {
      data.push({ name: 'per_page', value: String(perPage) });
    }
    if (requestedPage > 1) {
      data.push({ name: 'paged', value: String(requestedPage) });
    }
    data.push({ name: 'current_url', value: window.location.href });
    if (targetUrl) {
      data.push({ name: 'target_url', value: targetUrl });
    }
    data.push({ name: 'action', value: 'keywp_filter_products' });
    data.push({ name: 'nonce', value: KeywpFilter.nonce });

    $.post(KeywpFilter.ajaxUrl, data)
      .done(function (resp) {
        if (resp && resp.success && resp.data) {
          updateProducts(resp.data.html, resp.data.count || 0, $form, resp.data.filter_html || '', resp.data.pagination_html || '', resp.data.current_page || requestedPage, focusState);
          if (window.history && window.history.pushState) {
            if (targetUrl) {
              window.history.pushState({}, '', targetUrl);
            } else {
              var $activeForm = $('.kpf-form').first();
              var query = toQueryString(buildFilteredFormData($activeForm));
              var base = window.location.href.split('?')[0];
              window.history.pushState({}, '', query ? base + '?' + query : base);
            }
          }
        }
      })
      .always(function () {
        $form.attr('aria-busy', 'false');
      });
  });

  $(document).on('change', '.kpf-form select, .kpf-form input[type="checkbox"], .kpf-form input[type="radio"], .kpf-form input[type="number"]', function () {
    if (!filterOnClickEnabled()) {
      return;
    }
    submitFilterForm($(this).closest('form.kpf-form'));
  });

  $(document).on('input', '.kpf-form .kpf-search-input', function () {
    if (!filterOnClickEnabled()) {
      return;
    }
    var $input = $(this);
    var $form = $input.closest('form.kpf-form');
    var minChars = parseInt(String($input.data('kpf-min-chars') || '3'), 10);
    if (isNaN(minChars) || minChars < 1) {
      minChars = 3;
    }
    var term = String($input.val() || '').trim();
    var length = stringLength(term);

    if (searchDebounceTimer) {
      window.clearTimeout(searchDebounceTimer);
    }

    if (length > 0 && length < minChars) {
      return;
    }

    var wait = length === 0 ? 120 : 300;
    searchDebounceTimer = window.setTimeout(function () {
      submitFilterForm($form);
    }, wait);
  });

  $(document).on('click', '.kpf-chip-remove, .kpf-chip-clear', function (e) {
    if (!ajaxEnabled()) {
      return;
    }
    e.preventDefault();
    removeFilterByChip($(this));
  });

  $(document).on('click', '.kpf-tax-toggle', function () {
    var $btn = $(this);
    var $filter = $btn.closest('.kpf-tax-filter--collapsible');
    if (!$filter.length) {
      return;
    }
    var collapsed = !$filter.hasClass('is-collapsed');
    $filter.toggleClass('is-collapsed', collapsed);
    $btn.attr('aria-expanded', collapsed ? 'false' : 'true');

    var key = 'kpf_tax_toggle_' + window.location.pathname + '_' + String($filter.data('tax-index') || '');
    if (window.sessionStorage && key) {
      window.sessionStorage.setItem(key, collapsed ? '1' : '0');
    }
  });

  $(document).on('click', '.kpf-more-toggle', function () {
    var $btn = $(this);
    var expanded = String($btn.attr('data-expanded') || '0') === '1';
    var nextExpanded = !expanded;
    $btn.attr('data-expanded', nextExpanded ? '1' : '0');
    $btn.text(nextExpanded ? String($btn.data('less-text') || 'Show less') : String($btn.data('more-text') || 'Show more'));

    var $filter = $btn.closest('.kpf-tax-filter');
    var searchTerm = String($filter.find('.kpf-tax-search').val() || '').toLowerCase();
    updateTaxListVisibility($filter, searchTerm);
  });

  $(document).on('keydown', '.kpf-tax-item--swatch', function (e) {
    if (e.key !== 'Enter' && e.key !== ' ') {
      return;
    }
    e.preventDefault();
    var $item = $(this);
    var $input = $item.find('input[type="checkbox"], input[type="radio"]').first();
    if (!$input.length) {
      return;
    }
    if ($input.attr('type') === 'radio') {
      $input.prop('checked', true).trigger('change');
      return;
    }
    $input.prop('checked', !$input.is(':checked')).trigger('change');
  });

  $(document).on('click', '.kpf-term-toggle', function (e) {
    e.preventDefault();
    e.stopPropagation();
    var $btn = $(this);
    var $item = $btn.closest('.kpf-tax-item');
    var expanded = String($item.attr('data-expanded') || '0') === '1';
    var nextExpanded = !expanded;
    $item.attr('data-expanded', nextExpanded ? '1' : '0');
    $btn.attr('aria-expanded', nextExpanded ? 'true' : 'false');
    var $filter = $btn.closest('.kpf-tax-filter');
    var searchTerm = String($filter.find('.kpf-tax-search').val() || '').toLowerCase();
    updateTaxListVisibility($filter, searchTerm);
  });

  $(document).on('change', '.kpf-tax-list input[type="checkbox"], .kpf-tax-list input[type="radio"]', function () {
    var $input = $(this);
    var $item = $input.closest('.kpf-tax-item');
    var $filter = $input.closest('.kpf-tax-filter');
    if (!$item.length || !$filter.length) {
      return;
    }

    if ($input.is(':checked')) {
      if ($item.hasClass('kpf-tax-item--has-children')) {
        $item.attr('data-expanded', '1');
        $item.find('.kpf-term-toggle').attr('aria-expanded', 'true');
      }
      var $list = $filter.find('.kpf-tax-list').first();
      var byId = {};
      $list.find('.kpf-tax-item').each(function () {
        var id = String($(this).data('term-id') || '');
        if (id) {
          byId[id] = $(this);
        }
      });
      var parentId = String($item.data('parent-id') || '');
      while (parentId && byId[parentId]) {
        byId[parentId].attr('data-expanded', '1');
        byId[parentId].find('.kpf-term-toggle').attr('aria-expanded', 'true');
        parentId = String(byId[parentId].data('parent-id') || '');
      }
    }

    var searchTerm = String($filter.find('.kpf-tax-search').val() || '').toLowerCase();
    updateTaxListVisibility($filter, searchTerm);
    syncSwatchSelection($filter);
  });

  $(document).on('click', '.woocommerce-pagination a.page-numbers', function (e) {
    var href = String($(this).attr('href') || '');
    if (!href) {
      return;
    }
    var $form = $('.kpf-form').first();
    if (!$form.length) {
      return;
    }

    if (ajaxEnabled()) {
      e.preventDefault();
      $form.data('kpf-page', extractPageFromUrl(href));
      $form.data('kpf-target-url', href);
      submitFilterForm($form);
      return;
    }

    e.preventDefault();
    var data = buildFilteredFormData($form);
    window.location.href = mergeFilterQueryIntoUrl(href, data);
  });
})(jQuery);
