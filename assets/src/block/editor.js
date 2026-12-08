/**
 * The quote form's block in the editor. The form needs a real upload to show anything useful,
 * so the editor shows a labelled placeholder where it will appear, and the form itself is drawn on the site.
 * It uses the editor's own libraries, which WordPress provides as globals.
 */
const { registerBlockType } = wp.blocks;
const { InspectorControls, useBlockProps } = wp.blockEditor;
const { PanelBody, Placeholder, SelectControl } = wp.components;
const { createElement, Fragment } = wp.element;
const { __ } = wp.i18n;

const cube = createElement(
  'svg',
  // The editor fills block icons by default; this one is an outline, so the fill is switched off on the element itself.
  { viewBox: '0 0 24 24', width: 24, height: 24, style: { fill: 'none' }, stroke: 'currentColor', strokeWidth: 1.5, strokeLinejoin: 'round' },
  createElement('path', { d: 'M12 2.5 3.5 7v10l8.5 4.5 8.5-4.5V7L12 2.5Z' }),
  createElement('path', { d: 'M3.5 7 12 11.5 20.5 7M12 11.5v10' }),
);

/** What the block can show, sent by the server. A service the shop has switched off shows nothing on the site. */
const SERVICES = window.tdpqBlockServices;

registerBlockType('tdpq/quote', {
  icon: cube,
  edit: ({ attributes, setAttributes }) =>
    createElement(
      Fragment,
      {},
      createElement(
        InspectorControls,
        {},
        createElement(
          PanelBody,
          { title: __('Quote form', 'cad-quote-lite') },
          createElement(SelectControl, {
            label: __('Show', 'cad-quote-lite'),
            help: __('Use one service per page to give each its own page.', 'cad-quote-lite'),
            value: attributes.service,
            options: SERVICES,
            onChange: (service) => setAttributes({ service }),
          }),
        ),
      ),
      createElement(
        'div',
        useBlockProps(),
        createElement(Placeholder, {
          icon: cube,
          label: SERVICES.find(({ value }) => value === attributes.service).label,
          instructions: __('Customers will upload a file, choose their options and see a price or ask for a quote here. Services, materials, prices and the look of the form are set under CAD Quote in the admin menu.', 'cad-quote-lite'),
        }),
      ),
    ),
  // The form is drawn by the server each time the page is shown, so nothing is saved into the page.
  save: () => null,
});
