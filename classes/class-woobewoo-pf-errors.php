<?php
/**
 * Product Filter by WBW - WooBeWoo_PF_Errors Class
 *
 * @version 3.4.0
 *
 * @author woobewoo
 */

defined( 'ABSPATH' ) || exit;

class WooBeWoo_PF_Errors {
	const FATAL                = 'fatal';
	const MOD_INSTALL          = 'mod_install';
	private static $errors     = array();
	private static $haveErrors = false;

	public static $current   = array();
	public static $displayed = false;

	public static function push( $error, $type = 'common' ) {
		if ( ! isset( self::$errors[ $type ] ) ) {
			self::$errors[ $type ] = array();
		}
		if ( is_array( $error ) ) {
			self::$errors[ $type ] = array_merge( self::$errors[ $type ], $error );
		} else {
			self::$errors[ $type ][] = $error;
		}
		self::$haveErrors = true;

		if ( 'session' == $type ) {
			self::setSession( self::$errors[ $type ] );
		}
	}
	public static function setSession( $error ) {
		$sesErrors = self::getSession();
		if ( empty( $sesErrors ) ) {
			$sesErrors = array();
		}
		if ( is_array( $error ) ) {
			$sesErrors = array_merge( $sesErrors, $error );
		} else {
			$sesErrors[] = $error;
		}
		WooBeWoo_PF_Req::setVar( 'sesErrors', $sesErrors, 'session' );
	}

	/**
	 * init.
	 *
	 * @version 3.4.0
	 */
	public static function init() {
		// 4.2.0: ?wpfErrors= is no longer read. Nothing in the plugin builds such a link, and a made-up one showed
		// any sentence as a notice of ours in wp-admin.
		$wpfErrors = array();
		if ( ! empty( $wpfErrors ) ) {
			if ( ! is_array( $wpfErrors ) ) {
				$wpfErrors = array( $wpfErrors );
			}
			$wpfErrors = array_map( 'htmlspecialchars', array_map( 'stripslashes', array_map( 'trim', $wpfErrors ) ) );
			if ( ! empty( $wpfErrors ) ) {
				self::$current = $wpfErrors;
				// 4.0.2: nothing in the plugin builds ?wpfErrors= links; reflecting it put visitor text into every
				// post body. Kept for wp-admin notices only (escaped there).
				if ( is_admin() ) {
					add_action( 'admin_notices', array( 'WooBeWoo_PF_Errors', 'showAdminErrors' ) );
				}
			}
		}
	}
	public static function showAdminErrors() {
		if ( self::$current ) {
			foreach ( self::$current as $error ) {
				echo '<div class="error notice is-dismissible"><p><strong>' . esc_html( $error ) . '</strong></p></div>';
			}
		}
	}
	public static function appendErrorsContent( $content ) {
		if ( ! self::$displayed && ! empty( self::$current ) ) {
			$content         = '<div class="toeErrorMsg">' . implode( '<br />', self::$current ) . '</div>' . $content;
			self::$displayed = true;
		}
		return $content;
	}

	/**
	 * getSession.
	 *
	 * @version 3.4.0
	 */
	public static function getSession() {
		return WooBeWoo_PF_Req::getVar( 'sesErrors', 'session' );
	}

	/**
	 * clearSession.
	 *
	 * @version 3.4.0
	 */
	public static function clearSession() {
		WooBeWoo_PF_Req::clearVar( 'sesErrors', 'session' );
	}
	public static function get( $type = '' ) {
		$res = array();
		if ( ! empty( self::$errors ) ) {
			if ( empty( $type ) ) {
				foreach ( self::$errors as $e ) {
					foreach ( $e as $error ) {
						$res[] = $error;
					}
				}
			} else {
				$res = self::$errors[ $type ];
			}
		}
		return $res;
	}
	public static function haveErrors( $type = '' ) {
		if ( empty( $type ) ) {
			return self::$haveErrors;
		} else {
			return isset( self::$errors[ $type ] );
		}
	}
}
