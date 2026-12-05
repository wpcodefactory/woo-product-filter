<?php
/**
 * Product Filter by WBW - Block
 *
 * @version 3.4.0
 * @since   3.1.7
 *
 * @author woobewoo
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	function () {
		register_block_type(
			'wbw/woofilters',
			array(
				'attributes'      => array(
					'filter_id' => array(
						'type'    => 'string',
						'default' => '',
					),
				),

				// Dynamic render (same as widget)
				'render_callback' => function ( $attributes ) {
					if ( empty( $attributes['filter_id'] ) ) {
						return '';
					}

					$html = WooBeWoo_PF_Html::escapedHtml(
						do_shortcode( '[wpf-filters id="' . absint( $attributes['filter_id'] ) . '"]' )
					);

					// 4.0.2: WordPress runs do_shortcode() over block output again (the_content and the block widget
					// filter widget_block_content), and the filter markup carries request values (search term, prefilter).
					// Square brackets outside <script>/<style> become entities, so nothing from the request is read
					// as a shortcode; browsers show and decode them unchanged. 4.0.3: the shortcode handler itself does
					// this for every block, builder and widget; kept here for a 4.0.2 handler (idempotent).
					return WooBeWoo_PF_Html::withoutShortcodeBrackets( $html );
				},
			)
		);
	}
);
