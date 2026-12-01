<?php
/**
 * Product Filter by WBW - WooBeWoo_PF_Meta_Controller Class
 *
 * @version 3.4.0
 *
 * @author woobewoo
 */

defined( 'ABSPATH' ) || exit;

class WooBeWoo_PF_Meta_Controller extends WooBeWoo_PF_Controller {

	protected $_code = 'meta';

	/**
	 * woobewoo_pf_do_meta_indexing_free.
	 *
	 * @version 3.3.0
	 */
	public function woobewoo_pf_do_meta_indexing_free() {
		// 4.0.2: the URL printed on the Settings screen carries a nonce of its own (not the master admin nonce), and
		// the request still needs the admin capability.
		$nonce = isset( $_REQUEST['wpfNonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['wpfNonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'wpf_cron_indexing' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'woo-product-filter' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Sorry, you are not allowed to perform this action.', 'woo-product-filter' ),
				),
				403
			);
		}
		return $this->runMetaIndexing();
	}

	/**
	 * woobewoo_pf_do_meta_indexing.
	 *
	 * @version 3.4.0
	 */
	public function woobewoo_pf_do_meta_indexing() {
		// Always the master nonce here: WordPress calls wp_ajax_* handlers with an empty string argument, so a
		// "$realAjax = true" parameter arrived as '' and skipped the nonce check.
		WooBeWoo_PF_Req::verifyRequest();
		return $this->runMetaIndexing();
	}

	/**
	 * The indexing itself, after the caller checked its nonce and the capability. Not a route (protected).
	 *
	 * @since 4.0.2
	 */
	protected function runMetaIndexing() {
		$res = new WooBeWoo_PF_Response();

		if ( WooBeWoo_PF_Req::getVar( 'inCron' ) ) {
			if ( ! wp_next_scheduled( 'wpf_calc_meta_indexing' ) ) {
				wp_schedule_single_event( time() + 3, 'wpf_calc_meta_indexing' );
			}
			$result = true;
		} else {
			$result = $this->getModel()->recalcMetaValues();
		}
		if ( false != $result ) {
			$res->addMessage( esc_html__( 'Done', 'woo-product-filter' ) );
		} else {
			$res->pushError( $this->getModel()->getErrors() );
		}

		return $res->ajaxExec();
	}

	/**
	 * woobewoo_pf_do_meta_optimizing.
	 *
	 * @version 3.4.0
	 */
	public function woobewoo_pf_do_meta_optimizing() {
		WooBeWoo_PF_Req::verifyRequest();

		$res = new WooBeWoo_PF_Response();
		if ( $this->getModel()->optimizeMetaTables() ) {
			$res->addMessage( esc_html__( 'Done', 'woo-product-filter' ) );
		} else {
			$res->pushError( $this->getModel()->getErrors() );
		}

		return $res->ajaxExec();
	}

	/**
	 * getPermissions.
	 *
	 * @version 3.3.0
	 * @since   3.1.3
	 *
	 * @return array
	 */
	public function getPermissions() {
		return array(
			WPF_USERLEVELS => array(
				WPF_ADMIN => array(
					'woobewoo_pf_do_meta_indexing_free',
					'woobewoo_pf_do_meta_indexing',
					'woobewoo_pf_do_meta_optimizing',
				),
			),
		);
	}
}
