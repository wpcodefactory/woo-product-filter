<?php
/**
 * Product Filter by WBW - WooBeWoo_PF_Woofilters_Widget_View Class
 *
 * @version 3.4.0
 *
 * @author woobewoo
 */

defined( 'ABSPATH' ) || exit;

class WooBeWoo_PF_Woofilters_Widget_View extends WooBeWoo_PF_View {

	/**
	 * displayWidget.
	 *
	 * @version 3.3.0
	 */
	public function displayWidget( $instance, $args ) {
		if ( isset( $instance['id'] ) && $instance['id'] ) {
			// now disabled rule: if is_shop() or is_product_category() or is_product_tag() or is_customize_preview()
			$widget = do_shortcode( '[' . WPF_SHORTCODE . ' id=' . absint( $instance['id'] ) . ' mode="widget"]' ); // 4.0.3: see the shortcode handler
			if ( '' !== $widget ) {
				if ( isset( $args['before_widget'] ) && isset( $args['after_widget'] ) ) {
					$widget = $args['before_widget'] . $widget . $args['after_widget'];
				}
				// 4.1.4: wp_kses() first, the brackets as entities last (as the Elementor widget).
				echo WooBeWoo_PF_Html::withoutShortcodeBrackets( WooBeWoo_PF_Html::escapedHtml( $widget ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() with the plugin's allowed tags, then brackets as entities.
			}
		}
	}

	/**
	 * displayForm.
	 *
	 * @version 3.4.0
	 */
	public function displayForm( $data, $widget ) {
		WooBeWoo_PF_Frame::_()->addStyle( 'woofilters_widget', $this->getModule()->getModPath() . 'css/gmap_widget.css' );
		$filters     = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getModel()->getFromTbl();
		$filtersOpts = array();
		if ( empty( $filters ) ) {
			$filtersOpts[0] = esc_html__( 'You have no filters', 'woo-product-filter' );
		} else {
			$filtersOpts[0] = esc_html__( 'Select filter', 'woo-product-filter' );
			foreach ( $filters as $filter ) {
				$filtersOpts[ $filter['id'] ] = $filter['title'];
			}
		}
		$this->assign( 'filtersOpts', $filtersOpts );
		$this->displayWidgetForm( $data, $widget );
	}
}
