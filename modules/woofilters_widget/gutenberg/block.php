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
					// as a shortcode; browsers show and decode them unchanged.
					$parts = preg_split( '#(<(script|style)\b[^>]*>.*?</\2\s*>)#is', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE );
					$out   = '';
					$count = count( $parts );
					for ( $i = 0; $i < $count; $i += 3 ) {
						$out .= strtr(
							$parts[ $i ],
							array(
								'[' => '&#91;',
								']' => '&#93;',
							)
						);
						if ( isset( $parts[ $i + 1 ] ) ) {
							$out .= $parts[ $i + 1 ];
						}
					}
					return $out;
				},
			)
		);
	}
);
