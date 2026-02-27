(function (blocks, element, i18n) {
  'use strict';

  var el = element.createElement;
  var __ = i18n.__;

  blocks.registerBlockType('keywp/filter', {
    title: __('KeyWP Product Filter', 'keywp-filter'),
    description: __('Displays the KeyWP WooCommerce product filter form.', 'keywp-filter'),
    icon: 'filter',
    category: 'widgets',
    supports: {
      html: false
    },
    edit: function () {
      return el(
        'div',
        {
          className: 'components-placeholder',
          style: {
            border: '1px solid #d6deeb',
            borderRadius: '10px',
            padding: '16px'
          }
        },
        el('strong', null, __('KeyWP Product Filter', 'keywp-filter')),
        el(
          'p',
          { style: { marginTop: '8px', marginBottom: 0 } },
          __('Filter form will be rendered on the frontend.', 'keywp-filter')
        )
      );
    },
    save: function () {
      return null;
    }
  });
})(window.wp.blocks, window.wp.element, window.wp.i18n);
