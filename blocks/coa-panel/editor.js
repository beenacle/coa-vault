/* global wp */
// Editor registration for the server-rendered coa-vault/panel block. Title, icon and
// attributes come from block.json via the server; the storefront markup comes from
// RenderService (render_callback), so this file only provides the editing UI.
(function (wp) {
  'use strict';
  var el = wp.element.createElement;
  var __ = wp.i18n.__;
  var be = wp.blockEditor;
  var c = wp.components;
  var ServerSideRender = wp.serverSideRender;

  wp.blocks.registerBlockType('coa-vault/panel', {
    edit: function (props) {
      var id = parseInt(props.attributes.productId, 10) || 0;
      var controls = el(be.InspectorControls, null,
        el(c.PanelBody, { title: __('Product', 'coa-vault') },
          el(c.TextControl, {
            label: __('Product ID', 'coa-vault'),
            help: __('Leave at 0 to show the certificates of the product being viewed.', 'coa-vault'),
            type: 'number',
            min: 0,
            value: String(id),
            onChange: function (v) { props.setAttributes({ productId: Math.max(0, parseInt(v, 10) || 0) }); }
          })
        )
      );
      // With no fixed product (a single-product template) there is nothing to preview
      // in the editor: the product is only known on the storefront.
      var body = id
        ? el(ServerSideRender, { block: 'coa-vault/panel', attributes: { productId: id } })
        : el(c.Placeholder, {
            icon: 'clipboard',
            label: __('COA Panel', 'coa-vault'),
            instructions: __('Shows the Certificates of Analysis of the product being viewed, switching with the selected size.', 'coa-vault')
          });
      return el('div', be.useBlockProps(), controls, body);
    },
    save: function () {
      return null;
    }
  });
})(window.wp);
