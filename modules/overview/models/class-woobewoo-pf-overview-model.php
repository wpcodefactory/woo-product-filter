<?php
/**
 * Product Filter by WBW - WooBeWoo_PF_Overview_Model Class
 *
 * @version 3.4.0
 *
 * @author woobewoo
 */

defined( 'ABSPATH' ) || exit;

class WooBeWoo_PF_Overview_Model extends WooBeWoo_PF_Model {

	/**
	 * _apiUrl.
	 */
	private $_apiUrl = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->_initApiUrl();
		if ( ! $this->getFirstOverview() ) {
			update_option( '_overview_' . WPF_CODE, time() );
		}
	}

	/**
	 * subscribe.
	 */
	public function subscribe( $params ) {
		$email = empty( $params['email'] ) ? '' : $params['email'];
		if ( ! filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			$this->pushError( esc_html__( 'Invalid email format', 'woo-product-filter' ) );
			return false;
		}
		$resData = $this->_req(
			'subscribe',
			array(
				'url'         => WPF_SITE_URL,
				'plugin_code' => 'woofilters',
				'email'       => $email,
				'data'        => $this->getPluginData(),
			)
		);
		if ( $resData ) {
			update_option( '_subscribe_' . WPF_CODE, time() );
			return true;
		}

		return false;
	}

	/**
	 * contactus.
	 */
	public function contactus( $params ) {
		$email   = empty( $params['email'] ) ? '' : $params['email'];
		$uname   = empty( $params['name'] ) ? '' : $params['name'];
		$subject = empty( $params['subject'] ) ? '' : $params['subject'];
		$desc    = empty( $params['desc'] ) ? '' : $params['desc'];
		if ( ! filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			$this->pushError( esc_html__( 'Invalid email format', 'woo-product-filter' ) );
			return false;
		}
		if ( empty( $desc ) ) {
			$this->pushError( esc_html__( 'Empty description', 'woo-product-filter' ) );
			return false;
		}
		$resData = $this->_req(
			'contactus',
			array(
				'url'         => WPF_SITE_URL,
				'plugin_code' => 'woofilters',
				'email'       => $email,
				'data'        => array_merge(
					array(
						'user_name' => $uname,
						'subject'   => $subject,
						'desc'      => $desc,
					),
					$this->getPluginData()
				),
			)
		);

		return false;
	}

	/**
	 * rating.
	 */
	public function rating( $params ) {
		$rate = empty( $params['rate'] ) ? 0 : $params['rate'];
		if ( 5 == $rate ) {
			update_option( '_rating_' . WPF_CODE, time() );
			return true;
		}
		$email = empty( $params['email'] ) ? '' : $params['email'];
		if ( ! filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			$this->pushError( esc_html__( 'Invalid email format', 'woo-product-filter' ) );
			return false;
		}
		$problem = empty( $params['problem'] ) ? '' : $params['problem'];
		if ( empty( $problem ) || strlen( $problem ) < 5 ) {
			$this->pushError( esc_html__( 'Describe ideas and problems, please', 'woo-product-filter' ) );
			return false;
		}

		$resData = $this->_req(
			'rating',
			array(
				'url'         => WPF_SITE_URL,
				'plugin_code' => 'woofilters',
				'email'       => $email,
				'data'        => array_merge(
					array(
						'rate'    => $rate,
						'problem' => $problem,
					),
					$this->getPluginData()
				),
			)
		);
		if ( $resData ) {
			update_option( '_rating_' . WPF_CODE, time() );
			return true;
		}

		return false;
	}

	/**
	 * getFirstOverview.
	 */
	public function getFirstOverview() {
		return (int) get_option( '_overview_' . WPF_CODE );
	}

	/**
	 * isSubscribe.
	 */
	public function isSubscribe() {
		return (int) get_option( '_subscribe_' . WPF_CODE );
	}

	/**
	 * isRating.
	 */
	public function isRating() {
		return (int) get_option( '_rating_' . WPF_CODE );
	}

	/**
	 * getPluginData.
	 *
	 * @version 3.4.0
	 */
	public function getPluginData() {
		return array(
			'license_type'  => WooBeWoo_PF_Frame::_()->getModule( 'options' )->get( 'license_type' ),
			'license_email' => WooBeWoo_PF_Frame::_()->getModule( 'options' )->get( 'license_email' ),
			'license_key'   => WooBeWoo_PF_Frame::_()->getModule( 'options' )->get( 'license_key' ),
			'license_name'  => WooBeWoo_PF_Frame::_()->getModule( 'options' )->get( 'license_name' ),
		);
	}

	/**
	 * overviewHttpRequestTimeout.
	 */
	public function overviewHttpRequestTimeout( $handle ) {
		curl_setopt( $handle, CURLOPT_CONNECTTIMEOUT, 30 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
		curl_setopt( $handle, CURLOPT_TIMEOUT, 30 );        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
	}

	/**
	 * _req.
	 *
	 * @version 3.4.0
	 */
	private function _req( $action, $data = array() ) {
		add_filter( 'http_api_curl', array( $this, 'overviewHttpRequestTimeout' ), 100, 1 );

		$data = array_merge(
			$data,
			array(
				'mod'    => 'feedback',
				'pl'     => 'lms',
				'action' => $action,
			)
		);

		$response = wp_remote_post(
			$this->_apiUrl,
			array(
				'body'    => $data,
				'timeout' => 30,
			)
		);

		remove_filter( 'http_api_curl', array( $this, 'overviewHttpRequestTimeout' ) );
		if ( ! is_wp_error( $response ) ) {
			$resArr = WooBeWoo_PF_Utils::jsonDecode( $response['body'] );
			if ( isset( $response['body'] ) && ! empty( $response['body'] ) && $resArr ) {
				if ( ! $resArr['error'] ) {
					return $resArr;
				} else {
					// 4.2.0: the server's words are shown as plain text only.
					$errors = array();
					foreach ( ( isset( $resArr['errors'] ) && is_array( $resArr['errors'] ) ? $resArr['errors'] : array() ) as $e ) {
						if ( is_scalar( $e ) && '' !== sanitize_text_field( (string) $e ) ) {
							$errors[] = substr( sanitize_text_field( (string) $e ), 0, 300 );
						}
					}
					$this->pushError( $errors ? $errors : array( esc_html__( 'There was a problem with sending request to our authentication server. Please try later.', 'woo-product-filter' ) ) );
				}
			} else {
				$this->pushError( esc_html__( 'There was a problem with sending request to our authentication server. Please try later.', 'woo-product-filter' ) );
			}
		} else {
			$this->pushError( sanitize_text_field( $response->get_error_message() ) );
		}
		return false;
	}

	/**
	 * _initApiUrl.
	 */
	private function _initApiUrl() {
		if ( empty( $this->_apiUrl ) ) {
			$this->_apiUrl = 'https://' . WPF_WP_PLUGIN_URL . '/';
		}
	}
}
