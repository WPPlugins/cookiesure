/* Cookie declaration block: the editor shows the same table visitors see. */
( function ( wp ) {
	var el = wp.element.createElement;
	wp.blocks.registerBlockType( 'cookiesure/declaration', {
		edit: function () {
			return el( 'div', wp.blockEditor.useBlockProps(), el( wp.serverSideRender, { block: 'cookiesure/declaration' } ) );
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
